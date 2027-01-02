<?php

namespace App\Services\Banking;

use App\Models\Account;
use App\Models\PlaidConnection;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Billing\PaidAccess;
use App\Services\Categorization\MerchantRules;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\Review\PurchaseAutoApproval;
use App\Services\Review\VendorRefunds;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlaidSync
{
    public function __construct(
        private PlaidClient $client,
        private TransactionSuggestion $suggestions,
        private MerchantRules $rules,
        private PurchaseAutoApproval $automation,
        private PaidAccess $access,
        private VendorRefunds $refunds,
    ) {}

    public function run(int $connectionId): void
    {
        $connection = PlaidConnection::with('user')->find($connectionId);
        if (! $connection || $connection->status === 'disconnected' || $connection->user->is_admin || $connection->user->status !== 'active') {
            return;
        }
        if (! $this->access->allows($connection->user_id)) {
            return;
        }

        try {
            $delta = $this->delta($connection);
        } catch (PlaidFailure $failure) {
            if ($failure->providerCode !== 'ITEM_LOGIN_REQUIRED') {
                throw $failure;
            }

            PlaidConnection::query()->whereKey($connection->id)->where('status', '!=', 'disconnected')->where('cursor', $connection->cursor)
                ->update(['status' => 'reconnect_required']);

            return;
        }

        DB::transaction(function () use ($connection, $delta): void {
            $owner = User::query()->lockForUpdate()->findOrFail($connection->user_id);
            $current = PlaidConnection::query()->lockForUpdate()->findOrFail($connection->id);
            if ($current->status === 'disconnected' || $owner->is_admin || $owner->status !== 'active' || ! $this->access->allows($owner->id)) {
                return;
            }
            if ($current->cursor !== $connection->cursor) {
                throw new PlaidFailure;
            }

            $accounts = $this->mapAccounts($owner, $current, $delta['accounts']);
            $merchantCategories = $this->rules->categoriesFor($owner);

            $purchases = [];
            foreach ($delta['updates'] as $id => $change) {
                $purchase = $this->apply($owner, $current, (string) $id, $change['row'], $accounts, $merchantCategories, $change['added']);
                if ($purchase !== null) {
                    $purchases[] = $purchase;
                }
            }
            if ($purchases !== []) {
                $this->automation->applyExactPurchases($owner->id, $purchases);
                $this->refunds->applyNew($owner, $purchases);
            }

            $current->update([
                'cursor' => $delta['cursor'],
                'last_synced_at' => now(),
                'status' => $delta['ready'] ? 'connected' : 'pending',
            ]);
        }, attempts: 3);
    }

    private function delta(PlaidConnection $connection): array
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return $this->pages($connection);
            } catch (PlaidFailure $failure) {
                if ($failure->providerCode !== 'TRANSACTIONS_SYNC_MUTATION_DURING_PAGINATION' || $attempt === 2) {
                    throw $failure;
                }
            }
        }

        throw new PlaidFailure;
    }

    private function pages(PlaidConnection $connection): array
    {
        $cursor = $connection->cursor;
        $accounts = $updates = [];
        for ($count = 0; $count < 100; $count++) {
            $page = $this->client->sync($connection->access_token, $cursor);
            if (! is_string($page['next_cursor'] ?? null) || ! is_bool($page['has_more'] ?? null)) {
                throw new PlaidFailure;
            }
            foreach ($page['accounts'] ?? [] as $account) {
                $accounts[$account['account_id']] = $account;
            }
            foreach ($page['added'] ?? [] as $row) {
                $id = $row['transaction_id'];
                $updates[$id] = ['row' => $row, 'added' => $updates[$id]['added'] ?? true];
            }
            foreach ($page['modified'] ?? [] as $row) {
                $updates[$row['transaction_id']] = ['row' => $row, 'added' => false];
            }
            foreach ($page['removed'] ?? [] as $row) {
                $updates[$row['transaction_id']] = ['row' => null, 'added' => false];
            }
            if (! $page['has_more']) {
                return [
                    'cursor' => $page['next_cursor'], 'accounts' => $accounts,
                    'updates' => $updates, 'ready' => ($page['transactions_update_status'] ?? null) !== 'NOT_READY',
                ];
            }
            if ($page['next_cursor'] === $cursor) {
                throw new PlaidFailure;
            }
            $cursor = $page['next_cursor'];
        }

        throw new PlaidFailure;
    }

    private function mapAccounts(User $owner, PlaidConnection $connection, array $providerAccounts): Collection
    {
        $accounts = $owner->accounts()->where('plaid_connection_id', $connection->id)->get()->keyBy('plaid_account_id');
        foreach ($providerAccounts as $key => $payload) {
            $type = match ($payload['type'] ?? null) {
                'depository' => 'asset',
                'credit' => 'liability',
                default => null,
            };
            if ($type === null || $accounts->has($key)) {
                continue;
            }

            $account = $owner->accounts()->make([
                'name' => mb_substr($payload['name'] ?? 'Connected account', 0, 255),
                'type' => $type,
                'code' => $this->accountCode($owner, (string) $key),
            ]);
            $account->forceFill(['plaid_connection_id' => $connection->id, 'plaid_account_id' => $key])->save();
            $accounts->put($key, $account);
        }

        return $accounts;
    }

    private function accountCode(User $owner, string $key): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = 'P'.strtoupper(substr(hash('sha256', "$key:$attempt"), 0, 9));
            if (! $owner->accounts()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new PlaidFailure;
    }

    private function apply(
        User $owner,
        PlaidConnection $connection,
        string $id,
        ?array $row,
        Collection $accounts,
        Collection $merchantCategories,
        bool $added,
    ): ?Transaction {
        $existing = $owner->transactions()->where('plaid_connection_id', $connection->id)
            ->where('plaid_transaction_id', $id)->lockForUpdate()->first();

        if ($row === null) {
            $state = $existing?->status === 'approved' ? 'needs_attention' : 'removed';
            if ($existing && $existing->bank_feed_state !== $state) {
                $existing->update(['bank_feed_state' => $state]);
                $this->reopenLinkedDuplicates($owner, $existing);
            }

            return null;
        }

        $account = $accounts->get($row['account_id'] ?? '');
        if (! $account || ($row['pending'] ?? true) || ($row['iso_currency_code'] ?? null) !== 'USD') {
            return null;
        }
        $fields = $this->attributes($row, $account);
        if ($existing && $existing->status === 'approved') {
            if ($existing->fill($fields)->isDirty()) {
                $existing->refresh()->update(['bank_feed_state' => 'needs_attention']);
                $this->reopenLinkedDuplicates($owner, $existing);
            }

            return null;
        }

        if ($existing) {
            $existing->fill($fields + ['bank_feed_state' => null]);
            if (! $existing->isDirty()) {
                return null;
            }
            if ($existing->review_resolution !== 'reconciliation') {
                $existing->fill(['review_resolution' => null, 'duplicate_of_transaction_id' => null]);
            }
            $existing->save();
            $this->reopenLinkedDuplicates($owner, $existing);
            $existing->pendingSuggestion()->first()?->update($this->suggestions->attributes($existing, $merchantCategories));

            return null;
        }

        $transaction = $owner->transactions()->create($fields + [
            'status' => 'pending',
            'fingerprint' => hash('sha256', 'plaid:'.$connection->id.':'.$id),
            'plaid_connection_id' => $connection->id,
            'plaid_transaction_id' => $id,
        ]);
        $transaction->suggestions()->create($this->suggestions->attributes($transaction, $merchantCategories, $added)
            + ['user_id' => $owner->id, 'status' => 'pending']);

        return $added ? $transaction : null;
    }

    private function reopenLinkedDuplicates(User $owner, Transaction $changed): void
    {
        foreach ($owner->transactions()->where('duplicate_of_transaction_id', $changed->id)->lockForUpdate()->get() as $copy) {
            $copy->update(['review_resolution' => 'reconciliation', 'duplicate_of_transaction_id' => null]);
        }
    }

    private function attributes(array $row, Account $account): array
    {
        $amount = $row['amount'] ?? null;
        $date = $row['date'] ?? '';
        if ((! is_int($amount) && ! is_float($amount)) || ! is_finite((float) $amount) || abs($amount) > 1e12
            || ! preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new PlaidFailure;
        }

        return [
            'account_id' => $account->id,
            'transacted_at' => $date,
            'description' => mb_substr($row['name'] ?? $row['merchant_name'] ?? 'Bank transaction', 0, 255),
            'merchant' => isset($row['merchant_name']) ? mb_substr($row['merchant_name'], 0, 255) : null,
            'amount_cents' => (int) round(-$amount * 100),
        ];
    }
}

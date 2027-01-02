<?php

namespace App\Services\Review;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewResolution
{
    public function __construct(private VendorRefunds $refunds) {}

    public function resolve(User $user, int $id, array $input): Transaction
    {
        if ($input['action'] === 'record_refund') {
            return $this->refunds->record($user, $id, (int) $input['original_purchase_id'], $input['revision']);
        }

        return DB::transaction(function () use ($user, $id, $input): Transaction {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $action = $input['action'];
            $row = $owner->transactions()->pendingFeed()->withOverlap()->lockForUpdate()->findOrFail($id);
            $row->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()]);
            abort_unless(hash_equals(ReviewRevision::for($row), $input['revision']) && ! $row->journalEntries()->exists(), 409,
                'This transaction changed. Refresh the review queue.');
            if ($action === 'restore') {
                abort_unless($row->review_resolution !== null, 409, 'This transaction is already in review.');
                $row->update(['review_resolution' => null, 'duplicate_of_transaction_id' => null]);

                return $row;
            }

            abort_unless(in_array($row->review_resolution, [null, 'reconciliation'], true), 409,
                'Return this transaction to review first.');
            if ($action === 'change_source') {
                $this->changeSource($owner, $row, (int) $input['account_id']);

                return $row;
            }
            if (in_array($action, ['duplicate', 'match_existing'], true)) {
                $match = $owner->transactions()->lockForUpdate()->findOrFail($input['duplicate_of_transaction_id']);
                abort_unless((int) $row->possible_overlap === $match->id && $match->bank_feed_state === null
                    && $match->review_resolution === null && $row->bank_feed_state === null, 409,
                    'The matching transaction changed. Refresh and compare it again.');
                $this->requireNoLinkedDuplicates($owner, $row);
                if ($action === 'match_existing') {
                    abort_unless($match->status === 'approved' && $match->journalEntries()->where('user_id', $owner->id)->sharedLock()->first(),
                        409, 'The matching entry has no posting. Refresh and compare it again.');
                }
                $row->update([
                    'review_resolution' => $action === 'match_existing' ? 'matched' : 'duplicate',
                    'duplicate_of_transaction_id' => $match->id,
                ]);
            } else {
                abort_if($action === 'zero_amount' && $row->amount_cents !== 0, 422, 'Only a zero amount can be excluded here.');
                $row->update(['review_resolution' => $action]);
            }

            return $row;
        }, attempts: 3);
    }

    public function reconcileMany(User $user, array $ids, array $expected): array
    {
        return DB::transaction(function () use ($user, $ids, $expected): array {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $rows = $owner->transactions()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count() === count($ids), 404);
            $rows->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()])->loadExists('journalEntries');
            foreach ($rows as $row) {
                abort_unless($row->status === 'pending' && $row->review_resolution === null
                    && $row->bank_feed_state !== 'removed' && ! $row->journal_entries_exists
                    && hash_equals(ReviewRevision::for($row), $expected[$row->id] ?? ''), 409,
                    'The selection changed. Refresh the queue and choose the transactions again.');
                $row->update(['review_resolution' => 'reconciliation']);
            }

            return $rows->modelKeys();
        }, attempts: 3);
    }

    private function changeSource(User $user, Transaction $row, int $accountId): void
    {
        abort_unless($row->import_batch_id !== null && $row->plaid_connection_id === null
            && $row->plaid_transaction_id === null && $row->bank_feed_state === null, 422,
            'Only transactions from an uploaded statement can change source here.');
        abort_if($row->account_id === $accountId, 422, 'Choose a different statement account.');
        $this->requireNoLinkedDuplicates($user, $row);
        $account = $user->accounts()->importable()->lockForUpdate()->findOrFail($accountId);
        abort_if($user->transactions()->where('account_id', $account->id)->where('fingerprint', $row->fingerprint)->exists(),
            409, 'That account already has this transaction. Compare the records before changing the source.');
        $row->update(['account_id' => $account->id]);
    }

    private function requireNoLinkedDuplicates(User $user, Transaction $row): void
    {
        abort_if($user->transactions()->where('duplicate_of_transaction_id', $row->id)->exists(), 409,
            'Restore the duplicate linked to this transaction before changing it.');
    }
}

<?php

namespace App\Services\Review;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use App\Services\Accounting\LedgerIntegrityService;
use App\Services\Accounting\UnsupportedPosting;
use App\Services\Accounting\VendorRefundLink;
use App\Services\AuditLogger;
use App\Services\Categorization\MerchantRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class VendorRefunds
{
    public function __construct(
        private MerchantRules $merchants,
        private LedgerIntegrityService $integrity,
        private ApprovalPosting $posting,
        private AuditLogger $audit,
    ) {}

    // Intake holds the customer lock and has inserted the entire statement or bank update.
    // Check all plausible matches before an automatic posting can reach the books.
    public function applyNew(User $owner, iterable $credits): void
    {
        if (! $this->available()) {
            return;
        }

        foreach ($credits as $refund) {
            if (! VendorRefundLink::isCredit($refund) || $this->merchantKey($refund) === '') {
                continue;
            }
            $candidates = $this->purchases($refund)->lazyById(100)
                ->filter(fn (Transaction $purchase) => $this->merchantKey($purchase) === $this->merchantKey($refund))->take(2)->collect();
            if ($candidates->count() !== 1 || $this->hasMatchingCredit($refund)) {
                continue;
            }

            try {
                $this->record($owner, $refund->id, $candidates->first()->id);
            } catch (UnsupportedPosting) {
                // The unsupported posting rolled back. The statement item remains open.
            } catch (HttpExceptionInterface $error) {
                if (! in_array($error->getStatusCode(), [409, 422], true)) {
                    throw $error;
                }
            }
        }
    }

    public function review(Transaction $refund): ?array
    {
        if (! VendorRefundLink::isCredit($refund)) {
            return null;
        }
        if (! $this->available() || $refund->bank_feed_state !== null || $refund->possible_overlap
            || $refund->account?->type !== 'liability' || ! $refund->account->is_active) {
            return ['purchases' => []];
        }

        $purchases = $this->purchases($refund)->where('status', 'approved')
            ->whereNull('bank_feed_state')->whereDoesntHave('journalEntries', fn ($entry) => $entry->where('user_id', '!=', $refund->user_id))
            ->whereHas('journalEntries')->whereHas('category', fn ($category) => $category->where('kind', 'expense')->where('is_active', true))
            ->whereNotIn('id', Transaction::query()->select('refund_of_transaction_id')->whereNotNull('refund_of_transaction_id'))
            ->with('category')->lazyById(100)->filter(fn (Transaction $purchase) => $this->sameMerchant($refund, $purchase))
            ->take(20)->map(fn (Transaction $purchase) => [
                'id' => $purchase->id, 'description' => $purchase->description,
                'date' => $purchase->transacted_at->toDateString(), 'category' => $purchase->category->name,
            ])->values()->all();

        return ['purchases' => $purchases];
    }

    public function record(User $owner, int $refundId, int $purchaseId, ?string $revision = null): Transaction
    {
        abort_unless($this->available(), 503, 'Refund matching is unavailable.');

        return DB::transaction(function () use ($owner, $refundId, $purchaseId, $revision): Transaction {
            $owner = User::query()->customers()->whereNull('suspended_at')->whereNull('anonymized_at')
                ->lockForUpdate()->findOrFail($owner->id);
            $refund = $owner->transactions()->availableForReview()->withOverlap()->lockForUpdate()->findOrFail($refundId);
            $refund->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()]);
            abort_unless(VendorRefundLink::isCredit($refund) && $refund->bank_feed_state === null && ! $refund->possible_overlap
                && ! $refund->journalEntries()->exists() && ($revision === null || hash_equals(ReviewRevision::for($refund), $revision)),
                409, 'This credit changed or may be a duplicate. Refresh Review and check it again.');

            $purchase = $owner->transactions()->lockForUpdate()->findOrFail($purchaseId);
            $card = $owner->accounts()->where('type', 'liability')->where('is_active', true)->sharedLock()->find($refund->account_id);
            $category = $purchase->category()->visibleTo($owner)->where('is_active', true)->sharedLock()->first();
            abort_unless($card && $category && VendorRefundLink::isFullCardRefund($refund, $purchase, $category)
                && $this->sameMerchant($refund, $purchase)
                && ! $owner->transactions()->where('refund_of_transaction_id', $purchaseId)->exists(),
                409, 'Choose an available original purchase from this card for the same amount.');

            $entries = $purchase->journalEntries()->where('user_id', $owner->id)->limit(2)->get();
            $this->integrity->requireMatch($entries->count() === 1);
            $entry = $entries->first()->load('lines');
            $accounts = $owner->accounts()->whereKey($entry->lines->pluck('account_id'))->sharedLock()->get()->keyBy('id');
            $this->integrity->verify($purchase, $category, $entry, $accounts);

            $refund->forceFill([
                'status' => 'approved', 'category_id' => $category->id, 'refund_of_transaction_id' => $purchase->id,
                'review_resolution' => null,
            ])->save();
            $refund->pendingSuggestion?->update(['status' => 'approved', 'approved_category_id' => $category->id, 'approved_at' => now()]);
            $this->posting->post($refund);
            $this->audit->log('transaction.refund_recorded', $refund, afterValues: ['purchase_id' => $purchaseId],
                actor: $revision === null ? 'system' : null);

            return $refund->setRelation('category', $category)->unsetRelation('pendingSuggestion');
        }, attempts: 3);
    }

    private function available(): bool
    {
        return Schema::hasColumn('transactions', 'refund_of_transaction_id');
    }

    private function purchases(Transaction $refund): Builder
    {
        return Transaction::query()->where('user_id', $refund->user_id)->where('account_id', $refund->account_id)
            ->where('amount_cents', -$refund->amount_cents)
            ->whereBetween('transacted_at', [$refund->transacted_at->copy()->startOfYear()->toDateString(), $refund->transacted_at->toDateString()])
            ->where(fn ($rows) => $rows->where('status', 'approved')->orWhere(fn ($pending) => $pending->availableForReview()));
    }

    private function hasMatchingCredit(Transaction $refund): bool
    {
        return Transaction::query()->where('user_id', $refund->user_id)->where('id', '!=', $refund->id)
            ->where('transacted_at', $refund->transacted_at->toDateString())->where('amount_cents', $refund->amount_cents)
            ->where(fn ($rows) => $rows->where('status', 'approved')->orWhere(fn ($pending) => $pending->availableForReview()))
            ->cursor()->contains(fn (Transaction $credit) => $this->sameMerchant($refund, $credit));
    }

    private function sameMerchant(Transaction $refund, Transaction $purchase): bool
    {
        $merchant = $this->merchantKey($refund);

        return $merchant !== '' && $merchant === $this->merchantKey($purchase);
    }

    private function merchantKey(Transaction $row): string
    {
        $name = $this->merchants->normalize($row->merchant ?? '');

        return $name !== '' ? $name : $this->merchants->normalize(preg_replace('/\b(?:vendor )?refund(?:ed)?\b/i', '', $row->description));
    }
}

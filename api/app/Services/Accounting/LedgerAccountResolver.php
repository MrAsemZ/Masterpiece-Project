<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;

class LedgerAccountResolver
{
    private const EQUITY_CODE = '3000';

    public function __construct(private VendorRefundLink $refunds) {}

    // Check the final category and direction before committing the approval.
    // A payment between accounts or a refund needs more evidence than a category.
    public function unsupportedReason(Transaction $transaction, Category $category, Account $source): ?string
    {
        if ($transaction->amount_cents === 0) {
            return 'A zero amount cannot be posted.';
        }

        if ($transaction->bank_feed_state !== null) {
            return 'Resolve the bank feed change before approving this transaction.';
        }

        if ($transaction->refund_of_transaction_id !== null) {
            return $source->type === 'liability' && $this->refunds->expenseAccountId($transaction, $category) !== null
                ? null : 'Match this refund to its original card purchase before recording it.';
        }

        if ($category->kind === 'excluded' && ! $this->isOwnerWithdrawal($category)) {
            return 'This exclusion has no supported equity mapping.';
        }

        if ($category->kind === 'income') {
            if ($transaction->amount_cents < 0 || $source->type !== 'asset') {
                return 'Income requires a deposit into a bank account. Check for a refund or card payment.';
            }
        } elseif ($transaction->amount_cents > 0) {
            return 'Incoming refunds, transfers and contributions require separate review.';
        }

        if ($category->kind === 'excluded' && $source->type !== 'asset') {
            return 'Owner withdrawals require a bank account.';
        }

        return null;
    }

    // Resolve both sides within the same customer and reject missing or ambiguous links.
    // A bank name or a similar category name cannot identify the right ledger account.
    public function resolve(Transaction $transaction, Category $category): array
    {
        $accounts = Account::query()->where('user_id', $transaction->user_id)->where('is_active', true);
        $source = $transaction->account()->where('user_id', $transaction->user_id)->sharedLock()->firstOrFail();
        abort_unless($source->is_active && in_array($source->type, ['asset', 'liability'], true), 409,
            'An active bank or card account is required.');

        $reason = $transaction->refund_of_transaction_id === null && VendorRefundLink::isCredit($transaction)
            ? 'Match this refund to its original card purchase before recording it.'
            : $this->unsupportedReason($transaction, $category, $source);
        if ($reason !== null) {
            throw UnsupportedPosting::withMessages(['category_id' => $reason]);
        }

        if ($transaction->refund_of_transaction_id !== null) {
            $counter = $accounts->where('type', 'expense')->where('category_id', $category->id)
                ->sharedLock()->find($this->refunds->expenseAccountId($transaction, $category));
            abort_unless($counter, 409, 'The original expense account is unavailable.');

            return [$source, $counter];
        }

        // Explicit descriptions of multi-part movements can only block a new posting.
        // No keyword supplies a missing split, transfer destination or original purchase.
        $label = $category->name.' | '.$transaction->description.' | '.$transaction->merchant;
        if (preg_match('/\b(internal transfer|transfer between accounts|credit card (re)?payment|card repayment|'
            .'loan (principal|payment|repayment)|owner(?:\'s)? contribution|customer refund|vendor refund|'
            .'processor settlement|stripe payout|mixed[- ]use|capital equipment)\b/i', $label)) {
            throw UnsupportedPosting::withMessages([
                'category_id' => 'This movement may require matching or a split. Keep it pending for reconciliation.',
            ]);
        }

        if ($this->isOwnerWithdrawal($category)) {
            $accounts->where('code', self::EQUITY_CODE)->where('type', 'equity')->whereNull('category_id');
        } else {
            $accounts->where('category_id', $category->id)->where('type', $category->kind);
        }

        $matches = $accounts->sharedLock()->limit(2)->get();
        abort_unless($matches->count() === 1, 409, 'The category must map to exactly one active account.');

        return [$source, $matches->first()];
    }

    // Validate the original posting without requiring an old account to still be active.
    // Closing an account later must leave its recorded amounts in the books.
    public function matches(Category $category, Account $counter, ?Transaction $transaction = null): bool
    {
        if ($transaction?->refund_of_transaction_id !== null && $counter->id !== $this->refunds->expenseAccountId($transaction, $category)) {
            return false;
        }
        if ($category->kind === 'excluded') {
            return $this->isOwnerWithdrawal($category) && $counter->type === 'equity'
                && $counter->code === self::EQUITY_CODE && $counter->category_id === null;
        }

        return $counter->category_id === $category->id && $counter->type === $category->kind;
    }

    // Only the two seeded exclusions have an explicit counterpart in owner equity.
    // Personal payments reduce the owner's stake without reducing business profit.
    private function isOwnerWithdrawal(Category $category): bool
    {
        return $category->kind === 'excluded' && $category->user_id === null
            && $category->created_by === 'system'
            && in_array($category->name, ["Owner's draw", 'Income tax payment'], true);
    }
}

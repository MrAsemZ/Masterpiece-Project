<?php

namespace App\Services\Accounting;

use App\Models\Category;
use App\Models\JournalEntry;
use App\Models\Transaction;
use Illuminate\Support\Collection;

class LedgerIntegrityService
{
    private const MAX_CENTS = 9_007_199_254_740_991;

    public function __construct(private LedgerAccountResolver $accounts) {}

    // Bound operands before adding, including the exact integer range of the JSON client.
    // Very large balances must never silently round or change sign.
    public function add(int $balance, int $movement): int
    {
        $this->checkAmount($balance);
        $this->checkAmount($movement);
        $total = $balance + $movement;
        $this->checkAmount($total);

        return $total;
    }

    public function checkAmount(int $amount): void
    {
        abort_if($amount < -self::MAX_CENTS || $amount > self::MAX_CENTS, 409,
            'The amount exceeds the supported range for exact cents.');
    }

    // Compare both persisted lines to the signed source, date, owner and final category.
    // Equal totals alone cannot detect a posting to the wrong customer's account.
    public function verify(Transaction $transaction, ?Category $category, JournalEntry $entry, Collection $accounts): void
    {
        $this->checkAmount($transaction->amount_cents);
        $this->requireMatch($transaction->status === 'approved'
            && $category !== null && $category->id === $transaction->category_id
            && ($category->user_id === null || $category->user_id === $transaction->user_id)
            && $entry->user_id === $transaction->user_id && $entry->transaction_id === $transaction->id
            && $entry->posted_at->equalTo($transaction->transacted_at)
            && $entry->lines->count() === 2);

        $source = $accounts->get($transaction->account_id);
        $sourceLine = $entry->lines->firstWhere('account_id', $transaction->account_id);
        $otherLine = $entry->lines->first(fn ($line) => $line->account_id !== $transaction->account_id);
        $counter = $accounts->get($otherLine?->account_id);
        $this->requireMatch($source !== null && $sourceLine !== null && $counter !== null
            && $source->user_id === $transaction->user_id && $counter->user_id === $transaction->user_id
            && in_array($source->type, ['asset', 'liability'], true)
            && $this->accounts->matches($category, $counter, $transaction));

        abort_if($transaction->bank_feed_state === 'needs_attention', 409,
            'A posted bank transaction changed. Reconcile it before using these figures.');
        $this->requireMatch($this->accounts->unsupportedReason($transaction, $category, $source) === null);

        $debit = max(0, $transaction->amount_cents);
        $credit = max(0, -$transaction->amount_cents);
        $this->requireMatch($sourceLine->debit_cents === $debit && $sourceLine->credit_cents === $credit
            && $otherLine->debit_cents === $credit && $otherLine->credit_cents === $debit);
    }

    public function requireMatch(bool $valid): void
    {
        abort_unless($valid, 409, 'The journal is incomplete or inconsistent. Reconcile the affected transactions.');
    }
}

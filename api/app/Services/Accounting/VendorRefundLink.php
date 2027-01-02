<?php

namespace App\Services\Accounting;

use App\Models\Category;
use App\Models\Transaction;

class VendorRefundLink
{
    public static function isCredit(Transaction $refund): bool
    {
        return $refund->amount_cents > 0
            && preg_match('/\brefund(?:ed)?\b/i', $refund->description)
            && ! preg_match('/\b(?:tax refund|customer refund|chargeback|transfer|repayment)\b/i', $refund->description);
    }

    public static function isFullCardRefund(Transaction $refund, Transaction $purchase, Category $category): bool
    {
        return $refund->amount_cents > 0 && $purchase->amount_cents === -$refund->amount_cents
            && $purchase->id !== $refund->id && $purchase->user_id === $refund->user_id
            && $purchase->account_id === $refund->account_id && $purchase->status === 'approved'
            && $purchase->bank_feed_state === null && $purchase->category_id === $category->id && $category->kind === 'expense'
            && $purchase->transacted_at->year === $refund->transacted_at->year
            && $purchase->transacted_at->lte($refund->transacted_at);
    }

    public function expenseAccountId(Transaction $refund, Category $category): ?int
    {
        $purchase = $refund->refundedPurchase;
        if (! $purchase || ! self::isFullCardRefund($refund, $purchase, $category)) {
            return null;
        }

        $line = $purchase->journalEntries()->where('user_id', $refund->user_id)
            ->whereDate('posted_at', $purchase->transacted_at->toDateString())->first()?->lines()
            ->where('account_id', '!=', $refund->account_id)->where('debit_cents', $refund->amount_cents)
            ->where('credit_cents', 0)->first();

        return $line?->account_id;
    }
}

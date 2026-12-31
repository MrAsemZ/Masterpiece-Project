<?php

namespace App\Services\Review;

use App\Models\Transaction;

final class ReviewRevision
{
    // Fingerprint the bank fields before dispatch without putting their contents on the queue.
    // If a sync revises a pending purchase, only the new version should reach Gemini.
    public static function bankInput(Transaction $transaction): string
    {
        $input = $transaction->only(['account_id', 'merchant', 'description', 'amount_cents']);
        $input['date'] = $transaction->transacted_at?->toDateString();

        return hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR), config('app.key'));
    }

    // Bind the confirmation to the source and pending suggestion, independent of timestamp precision.
    // Another tab or a bank update can change what the customer is about to approve.
    public static function for(Transaction $transaction): string
    {
        $source = $transaction->only([
            'id', 'user_id', 'account_id', 'description', 'merchant', 'amount_cents',
            'category_id', 'status', 'bank_feed_state', 'plaid_transaction_id', 'review_resolution', 'duplicate_of_transaction_id',
        ]);
        $source['date'] = $transaction->transacted_at->toDateString();
        $source['suggestion'] = $transaction->pendingSuggestion?->only([
            'id', 'suggested_category_id', 'confidence', 'source', 'ai_model', 'reason', 'status',
        ]);

        return hash_hmac('sha256', json_encode($source, JSON_THROW_ON_ERROR), config('app.key'));
    }
}

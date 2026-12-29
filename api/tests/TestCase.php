<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function revision(\App\Models\Transaction $transaction): string
    {
        return \App\Services\Review\ReviewRevision::for($transaction->fresh('pendingSuggestion'));
    }

    protected function bulkRequest(array $ids): array
    {
        $expected = [];
        foreach (\App\Models\Transaction::with('pendingSuggestion')->whereKey($ids)->get() as $item) {
            $expected[$item->id] = [
                'revision' => \App\Services\Review\ReviewRevision::for($item),
                'category_id' => $item->category_id ?? $item->pendingSuggestion?->suggested_category_id,
            ];
        }

        return ['transaction_ids' => $ids, 'expected' => $expected];
    }
}

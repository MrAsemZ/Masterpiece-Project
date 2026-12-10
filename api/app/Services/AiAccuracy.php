<?php

namespace App\Services;

use App\Models\Suggestion;
use Illuminate\Support\Collection;

class AiAccuracy
{
    /** @return Collection<int, Suggestion> */
    public function approvedSuggestions(bool $customersOnly = false): Collection
    {
        return Suggestion::query()
            ->where('status', 'approved')
            ->when($customersOnly, fn ($query) => $query->whereHas('user', fn ($users) => $users->customers()))
            ->get(['suggested_category_id', 'approved_category_id', 'ai_model', 'confidence']);
    }

    /** @param Collection<int, Suggestion> $suggestions @return array{approved:int, approved_without_category_change:int, accuracy_percentage:float} */
    public function summarize(Collection $suggestions): array
    {
        $count = $suggestions->count();
        $unchanged = $suggestions->filter(
            fn (Suggestion $suggestion) => $suggestion->suggested_category_id === $suggestion->approved_category_id
        )->count();

        return [
            'approved' => $count,
            'approved_without_category_change' => $unchanged,
            'accuracy_percentage' => $count === 0 ? 0.0 : round(($unchanged / $count) * 100, 2),
        ];
    }
}

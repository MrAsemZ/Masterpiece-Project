<?php

namespace App\Services;

use App\Models\User;

class AdminOverviewMetrics
{
    private const MONTHLY_PLAN_CENTS = 1999;

    public function __construct(private readonly AiAccuracy $accuracy) {}

    public function collect(): array
    {
        $now = now();
        $accuracy = $this->accuracy->summarize($this->accuracy->approvedSuggestions(customersOnly: true));

        return [
            'mrr_cents' => User::query()->customers()->paying()->count() * self::MONTHLY_PLAN_CENTS,
            'signups_this_week' => User::query()->customers()
                ->whereBetween('created_at', [$now->copy()->subDays(7), $now])
                ->count(),
            'ai_accuracy_percentage' => $accuracy['accuracy_percentage'],
            'accuracy_approved' => $accuracy['approved_without_category_change'],
            'accuracy_total' => $accuracy['approved'],
        ];
    }
}

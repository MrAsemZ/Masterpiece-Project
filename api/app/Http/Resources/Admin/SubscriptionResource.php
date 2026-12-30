<?php

namespace App\Http\Resources\Admin;

use App\Models\StripeSubscription;
use App\Services\Billing\BillingPlans;

class SubscriptionResource
{
    public static function row(StripeSubscription $subscription): array
    {
        $plan = BillingPlans::forPrice($subscription->stripe_price_id);

        return [
            'id' => (string) $subscription->id,
            'user_id' => $subscription->user_id,
            'user_name' => $subscription->user->name,
            'email' => $subscription->user->email,
            'plan' => $plan['name'] ?? 'Unknown plan',
            'status' => match ($subscription->status) {
                'trialing' => 'trial',
                'canceled', 'incomplete_expired' => 'cancelled',
                default => $subscription->status,
            },
            'amount_cents' => $plan['amount_cents'] ?? null,
            'current_period_end' => $subscription->current_period_end?->toISOString(),
        ];
    }
}

<?php

namespace App\Services\Billing;

use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

class SubscriptionReport
{
    public function __construct(private PaidAccess $access) {}

    public function plans(int $perPage, int $page): LengthAwarePaginator
    {
        return StripeSubscription::query()->whereHas('user', fn ($query) => $query->where('is_admin', false))
            ->with('user:id,name,email')->latest('id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function totals(CarbonImmutable $month): ?array
    {
        if (! BillingPlans::checkoutConfigured()) {
            return null;
        }

        $now = CarbonImmutable::now('UTC');
        $paid = StripeInvoice::query()->paidUsd()->whereNotNull('stripe_subscription_id')
            ->whereHas('user', fn ($query) => $query->where('is_admin', false))
            ->where('paid_at', '>=', $month)->where('paid_at', '<', $month->addMonth())->where('paid_at', '<=', $now);
        $active = $this->access->currentCoverage($now)
            ->whereHas('user', fn ($query) => $query->where('is_admin', false));

        return [
            'month' => $month->format('Y-m'),
            'mode' => 'sandbox',
            'currency' => 'USD',
            'payments_received_cents' => (int) $paid->sum('stripe_invoices.amount_cents'),
            'active_monthly' => (clone $active)->whereIn('subscription.stripe_price_id', array_filter([
                BillingPlans::priceId('monthly'), BillingPlans::priceId('legacy'),
            ]))->distinct()->count('stripe_invoices.user_id'),
            'active_yearly' => $active->where('subscription.stripe_price_id', BillingPlans::priceId('yearly'))
                ->distinct()->count('stripe_invoices.user_id'),
        ];
    }
}

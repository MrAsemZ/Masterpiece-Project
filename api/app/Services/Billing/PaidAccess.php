<?php

namespace App\Services\Billing;

use App\Models\StripeInvoice;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class PaidAccess
{
    public function allows(int $ownerId): bool
    {
        return $this->status($ownerId)['state'] === 'active';
    }

    public function status(int $ownerId): array
    {
        if (! $this->recordsAvailable()) {
            return ['state' => 'unavailable', 'paid_until' => null];
        }

        $now = now();
        $current = $this->currentCoverage($now)->where('stripe_invoices.user_id', $ownerId)
            ->selectRaw('MAX(CASE WHEN coverage_end < subscription.current_period_end THEN coverage_end ELSE subscription.current_period_end END) AS paid_until')
            ->first();

        if ($current?->paid_until) {
            return ['state' => 'active', 'paid_until' => Carbon::parse($current->paid_until)->toISOString()];
        }

        $paid = $this->coveredInvoices($now)->where('stripe_invoices.user_id', $ownerId)->exists();

        return ['state' => $paid ? 'expired' : 'locked', 'paid_until' => null];
    }

    public function recordsAvailable(): bool
    {
        return Schema::hasTable('stripe_subscriptions') && Schema::hasColumns('stripe_invoices', ['coverage_start', 'coverage_end']);
    }

    public function currentCoverage(CarbonInterface $now): Builder
    {
        return $this->coveredInvoices($now)->join('stripe_subscriptions as subscription', function ($join): void {
            $join->on('subscription.stripe_subscription_id', '=', 'stripe_invoices.stripe_subscription_id')
                ->on('subscription.stripe_customer_id', '=', 'stripe_invoices.stripe_customer_id')
                ->on('subscription.user_id', '=', 'stripe_invoices.user_id');
        })->whereIn('subscription.status', ['active', 'past_due'])->where('subscription.current_period_end', '>', $now)
            ->where('coverage_start', '<=', $now)->where('coverage_end', '>', $now);
    }

    private function coveredInvoices(CarbonInterface $now): Builder
    {
        return StripeInvoice::query()->paidUsd()->where('paid_at', '<=', $now)
            ->whereNotNull('coverage_start')->whereNotNull('coverage_end');
    }
}

<?php

namespace App\Http\Resources\Api;

use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Services\Billing\BillingPlans;
use Illuminate\Pagination\LengthAwarePaginator;

class BillingResource
{
    public static function make(?StripeSubscription $subscription, LengthAwarePaginator $invoices, bool $readOnly): array
    {
        return [
            'subscription' => $subscription ? self::plan($subscription) : null,
            'invoices' => CustomerPage::make($invoices, fn (StripeInvoice $invoice) => [
                'id' => $invoice->stripe_invoice_id,
                'issued_on' => $invoice->issued_at?->toDateString(),
                'amount_cents' => $invoice->amount_cents,
                'status' => $invoice->status,
                'downloadable' => ! $readOnly && $invoice->status === 'paid',
            ]),
        ];
    }

    private static function plan(StripeSubscription $subscription): array
    {
        $status = match ($subscription->status) {
            'trialing' => 'trial',
            'canceled', 'incomplete_expired' => 'cancelled',
            default => $subscription->status,
        };
        $renews = in_array($status, ['active', 'trial'], true) && ! $subscription->cancel_at_period_end;
        $plan = BillingPlans::forPrice($subscription->stripe_price_id);

        return [
            'name' => $plan['name'] ?? 'Rasin plan',
            'status' => $status,
            'amount_cents' => $plan['amount_cents'] ?? null,
            'currency' => $plan['currency'] ?? null,
            'interval' => $plan['interval'] ?? null,
            'next_charge_on' => $renews ? $subscription->current_period_end?->toDateString() : null,
            'ends_on' => $subscription->cancel_at_period_end ? $subscription->current_period_end?->toDateString() : null,
            'payment_method' => $subscription->card_last_four && $subscription->card_brand ? [
                'brand' => $subscription->card_brand,
                'last_four' => $subscription->card_last_four,
            ] : null,
        ];
    }
}

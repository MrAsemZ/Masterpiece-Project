<?php

namespace App\Services\Billing;

class BillingPlans
{
    public const OPTIONS = [
        'monthly' => ['name' => 'Monthly', 'amount_cents' => 2500, 'currency' => 'USD', 'interval' => 'month'],
        'yearly' => ['name' => 'Yearly', 'amount_cents' => 30000, 'currency' => 'USD', 'interval' => 'year'],
    ];

    public static function priceId(string $plan): ?string
    {
        $id = config('rasin.stripe.prices.'.$plan);

        return is_string($id) && preg_match('/\Aprice_[A-Za-z0-9_]+\z/', $id) ? $id : null;
    }

    public static function checkoutConfigured(): bool
    {
        $monthly = self::priceId('monthly');
        $yearly = self::priceId('yearly');
        $legacy = self::priceId('legacy');

        return $monthly !== null && $yearly !== null && $monthly !== $yearly && $monthly !== $legacy && $yearly !== $legacy;
    }

    public static function forPrice(string $id): ?array
    {
        if (self::priceId('legacy') === $id) {
            return ['name' => 'Legacy monthly', 'amount_cents' => 1999, 'currency' => 'USD', 'interval' => 'month'];
        }
        foreach (self::OPTIONS as $key => $plan) {
            if (self::priceId($key) === $id) {
                return $plan;
            }
        }

        return null;
    }
}

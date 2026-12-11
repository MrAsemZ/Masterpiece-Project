<?php

namespace App\Services\Billing;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class StripeService
{
    public const PLAN_CENTS = 1999;

    public function priceId(): string
    {
        $priceId = (string) config('rasin.stripe.price_id');
        if (! str_starts_with($priceId, 'price_')) {
            throw new BillingFailure('The Sandbox price is missing or invalid.');
        }

        return $priceId;
    }

    public function client(): StripeClient
    {
        $key = (string) config('rasin.stripe.secret_key');
        if (! str_starts_with($key, 'sk_test_')) {
            throw new BillingFailure('Billing requires a Stripe Sandbox key.');
        }

        return new StripeClient($key);
    }

    public function signingSecret(): string
    {
        $secret = (string) config('rasin.stripe.webhook_secret');
        if (! str_starts_with($secret, 'whsec_')) {
            throw new BillingFailure('Stripe Sandbox webhook verification is not configured.');
        }

        return $secret;
    }

    public function requireConfiguration(): void
    {
        $this->client();
        $this->priceId();
        $this->signingSecret();
    }

    public function validatePrice(): void
    {
        $id = $this->priceId();
        try {
            $price = $this->client()->prices->retrieve($id);
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not verify the Stripe Sandbox price.');
        }

        if ($price->id !== $id || $price->livemode !== false || ! $price->active
            || $price->unit_amount !== self::PLAN_CENTS || $price->currency !== 'usd'
            || $price->recurring?->interval !== 'month' || $price->recurring?->interval_count !== 1
            || $price->recurring?->usage_type !== 'licensed' || $price->transform_quantity !== null) {
            throw new BillingFailure('The plan requires an active $19.99 USD monthly Sandbox price.');
        }
    }

    public function checkout(User $user): string
    {
        $this->requireConfiguration();

        try {
            $client = $this->client();
            $customer = DB::transaction(function () use ($user, $client) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->ensureCanSubscribe($user);
                $customer = $user->stripeCustomer()->first();
                if ($customer) {
                    return $customer;
                }

                $this->validatePrice();
                $key = 'customer:'.$user->id.':'.$user->getRawOriginal('created_at');
                $remote = $client->customers->create([
                    'email' => $user->email,
                    'metadata' => ['rasin_user_id' => (string) $user->id],
                ], ['idempotency_key' => hash_hmac('sha256', $key, config('app.key'))]);

                return $user->stripeCustomer()->create(['stripe_customer_id' => $remote->id]);
            });

            // Keep the customer mapping committed across a failed Checkout call.
            // A second click or newly delivered subscription is checked under the same customer lock.
            return DB::transaction(function () use ($user, $client, $customer) {
                $locked = StripeCustomer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
                $this->ensureCanSubscribe($user);
                if (! $customer->wasRecentlyCreated) {
                    $this->validatePrice();
                }

                return $this->openSession($client, $locked);
            });
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not open Checkout. Please try again.');
        }
    }

    private function ensureCanSubscribe(User $user): void
    {
        if ($user->activeStripeSubscription()->exists()) {
            throw new BillingFailure('A subscription already exists. Check your billing status.', 409);
        }
    }

    private function openSession(StripeClient $client, StripeCustomer $customer): string
    {
        $previous = $customer->checkout_session_id;
        $sessions = $client->checkout->sessions;
        if ($previous) {
            $session = $sessions->retrieve($previous);
            if ($session->customer !== $customer->stripe_customer_id || $session->livemode !== false) {
                throw new BillingFailure();
            }
            if ($session->status === 'open') {
                if (($session->metadata->rasin_price_id ?? null) !== $this->priceId()) {
                    throw new BillingFailure('Please wait for the previous Checkout session to expire.', 409);
                }

                return $this->trustedUrl($session->url, 'checkout.stripe.com');
            }
            if ($session->status !== 'expired') {
                $ended = $session->subscription && StripeSubscription::where('user_id', $customer->user_id)
                    ->where('stripe_subscription_id', $session->subscription)
                    ->whereIn('status', StripeSubscription::TERMINAL_STATUSES)->exists();
                if (! $ended) {
                    throw new BillingFailure('Checkout is awaiting confirmation. Refresh billing shortly.', 409);
                }
            }
        }

        // The last persisted session identifies its successor across retries.
        // An interrupted request can safely ask again for that same Checkout.
        $key = hash('sha256', 'checkout:'.$customer->stripe_customer_id.':'.($previous ?? 'first'));
        $profile = $this->profileUrl();
        $session = $sessions->create([
            'customer' => $customer->stripe_customer_id,
            'mode' => 'subscription',
            'line_items' => [['price' => $this->priceId(), 'quantity' => 1]],
            'success_url' => $profile.'?billing=success#billing',
            'cancel_url' => $profile.'?billing=canceled#billing',
            'metadata' => ['rasin_price_id' => $this->priceId()],
            'subscription_data' => ['metadata' => ['rasin_user_id' => (string) $customer->user_id]],
        ], ['idempotency_key' => $key]);

        $url = $this->trustedUrl($session->url, 'checkout.stripe.com');
        $customer->update(['checkout_session_id' => $session->id]);

        return $url;
    }

    public function portal(User $user): string
    {
        $this->requireConfiguration();
        $id = $user->stripeCustomer?->stripe_customer_id;
        if (! $id) {
            throw new BillingFailure('Billing profile not available. Please subscribe first.', 409);
        }

        try {
            $session = $this->client()->billingPortal->sessions->create([
                'customer' => $id,
                'return_url' => $this->profileUrl().'#billing',
            ]);

            return $this->trustedUrl($session->url, 'billing.stripe.com');
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not open the billing portal. Please try again.');
        }
    }

    public function receipt(StripeInvoice $invoice): string
    {
        try {
            $remote = $this->client()->invoices->retrieve($invoice->stripe_invoice_id);
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not retrieve the receipt.');
        }

        if ($remote->livemode !== false || $remote->id !== $invoice->stripe_invoice_id
            || $remote->customer !== $invoice->stripe_customer_id || $remote->status !== 'paid') {
            throw new BillingFailure('Receipt unavailable.');
        }

        return $this->trustedUrl($remote->hosted_invoice_url, 'invoice.stripe.com');
    }

    private function trustedUrl(?string $url, string $host): string
    {
        if (! $url || ! str_starts_with($url, 'https://'.$host.'/')) {
            throw new BillingFailure('The billing link is unavailable.');
        }

        return $url;
    }

    private function profileUrl(): string
    {
        $url = rtrim(config('rasin.stripe.frontend_url'), '/');
        if ($url !== 'http://localhost:5173') {
            throw new BillingFailure('Configure the local billing return address.');
        }

        return $url.'/app/profile';
    }
}

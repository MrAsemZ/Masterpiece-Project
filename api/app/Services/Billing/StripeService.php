<?php

namespace App\Services\Billing;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

class StripeService
{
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
        $this->signingSecret();
    }

    private function validatePrice(StripeClient $client, string $id, array $plan): void
    {
        try {
            $price = $client->prices->retrieve($id);
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not verify the Stripe Sandbox price.');
        }

        if ($price->id !== $id || $price->livemode !== false || ! $price->active
            || $price->unit_amount !== $plan['amount_cents'] || $price->currency !== strtolower($plan['currency'])
            || $price->recurring?->interval !== $plan['interval'] || $price->recurring?->interval_count !== 1
            || $price->recurring?->usage_type !== 'licensed' || $price->transform_quantity !== null) {
            throw new BillingFailure('The selected Sandbox price does not match the Rasin plan.');
        }
    }

    public function checkout(User $user, string $plan, StripeReconciler $reconciler): array
    {
        $this->requireConfiguration();
        $priceId = isset(BillingPlans::OPTIONS[$plan]) ? BillingPlans::priceId($plan) : null;
        if (! $priceId || ! BillingPlans::checkoutConfigured()) {
            throw new BillingFailure('Configure distinct monthly and yearly Sandbox prices before starting Checkout.');
        }

        try {
            $client = $this->client();
            $customer = DB::transaction(function () use ($user, $client, $priceId, $plan) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if ($user->activeStripeSubscription()->exists()) {
                    return null;
                }
                $customer = $user->stripeCustomer()->first();
                if ($customer) {
                    return $customer;
                }

                $this->validatePrice($client, $priceId, BillingPlans::OPTIONS[$plan]);
                $key = 'customer:'.$user->id.':'.$user->getRawOriginal('created_at');
                $remote = $client->customers->create([
                    'email' => $user->email,
                    'metadata' => ['rasin_user_id' => (string) $user->id],
                ], ['idempotency_key' => hash_hmac('sha256', $key, config('app.key'))]);

                return $user->stripeCustomer()->create(['stripe_customer_id' => $remote->id]);
            });
            if (! $customer) {
                return ['subscription_exists' => true];
            }

            // Keep the customer mapping committed across a failed Checkout call.
            // A second click or newly delivered subscription is checked under the same customer lock.
            return DB::transaction(function () use ($user, $client, $customer, $priceId, $plan, $reconciler): array {
                $locked = StripeCustomer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if ($user->activeStripeSubscription()->exists()) {
                    return ['subscription_exists' => true];
                }
                if (! $customer->wasRecentlyCreated) {
                    $this->validatePrice($client, $priceId, BillingPlans::OPTIONS[$plan]);
                }

                return $this->openSession($client, $locked, $priceId, $reconciler);
            });
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not open Stripe. Please try again.');
        }
    }

    private function openSession(StripeClient $client, StripeCustomer $customer, string $priceId, StripeReconciler $reconciler): array
    {
        $previous = $customer->checkout_session_id;
        $sessions = $client->checkout->sessions;
        if ($previous) {
            $session = $sessions->retrieve($previous);
            if ($session->id !== $previous || $session->customer !== $customer->stripe_customer_id || $session->livemode !== false) {
                throw new BillingFailure();
            }
            if ($session->status === 'open') {
                if (($session->metadata->rasin_price_id ?? null) === $priceId) {
                    return ['url' => $this->trustedUrl($session->url, 'checkout.stripe.com')];
                }

                try {
                    $session = $sessions->expire($previous);
                } catch (InvalidRequestException $failure) {
                    $session = $sessions->retrieve($previous);
                    if (! in_array($session->status, ['complete', 'expired'], true)) {
                        throw $failure;
                    }
                }
            }
            if ($session->status === 'complete') {
                if (! $reconciler->syncCompletedSession($customer, $session)) {
                    throw new BillingFailure('Could not load your subscription. Please try again.');
                }
                $ended = StripeSubscription::where('user_id', $customer->user_id)
                    ->where('stripe_subscription_id', $session->subscription)
                    ->whereIn('status', StripeSubscription::TERMINAL_STATUSES)->exists();
                if (! $ended) {
                    return ['subscription_exists' => true];
                }
            } elseif ($session->status !== 'expired') {
                throw new BillingFailure('Could not open Stripe. Please try again.');
            }
        }

        // The last persisted session identifies its successor across retries.
        // An interrupted request can safely ask again for that same Checkout.
        $key = hash('sha256', 'checkout:'.$customer->stripe_customer_id.':'.($previous ?? 'first').':'.$priceId);
        $profile = $this->profileUrl();
        $session = $sessions->create([
            'customer' => $customer->stripe_customer_id,
            'mode' => 'subscription',
            'line_items' => [['price' => $priceId, 'quantity' => 1]],
            'success_url' => $profile.'?billing=success#billing',
            'cancel_url' => $profile.'?billing=canceled#billing',
            'metadata' => ['rasin_price_id' => $priceId],
            'subscription_data' => ['metadata' => ['rasin_user_id' => (string) $customer->user_id]],
        ], ['idempotency_key' => $key]);

        $url = $this->trustedUrl($session->url, 'checkout.stripe.com');
        $customer->update(['checkout_session_id' => $session->id]);

        return ['url' => $url];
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

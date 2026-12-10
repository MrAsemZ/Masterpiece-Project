<?php

namespace App\Services\Billing;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Stripe;
use Stripe\StripeClient;

class StripeService
{
    private ?StripeClient $stripe = null;

    public function __construct()
    {
        // Defer Stripe client initialization until needed
    }

    private function ensureClient(): void
    {
        if ($this->stripe !== null) {
            return;
        }

        $secretKey = Config::get('rasin.stripe.secret_key');
        if (! $secretKey) {
            throw new \RuntimeException('Stripe secret key not configured');
        }
        $this->stripe = new StripeClient($secretKey);
        Stripe::setApiKey($secretKey);
    }

    public function getConfiguredPriceId(): string
    {
        $this->ensureClient();
        $priceId = Config::get('rasin.stripe.price_id');
        if (! $priceId) {
            throw new \RuntimeException('Stripe price ID not configured');
        }
        return $priceId;
    }

    public function createOrGetStripeCustomer(User $user): StripeCustomer
    {
        $this->ensureClient();
        $existing = $user->stripeCustomer;
        if ($existing) {
            return $existing;
        }

        $stripeCustomer = $this->stripe->customers->create([
            'email' => $user->email,
            'name' => $user->name,
            'metadata' => [
                'rasin_user_id' => (string) $user->id,
            ],
        ]);

        return StripeCustomer::create([
            'user_id' => $user->id,
            'stripe_customer_id' => $stripeCustomer->id,
        ]);
    }

    public function getStripeCustomerId(User $user): ?string
    {
        return $user->stripeCustomer?->stripe_customer_id;
    }

    public function createCheckoutSession(User $user, string $successUrl, string $cancelUrl): array
    {
        $this->ensureClient();
        $priceId = $this->getConfiguredPriceId();
        $stripeCustomer = $this->createOrGetStripeCustomer($user);

        // Check for existing active subscription
        $activeSub = $user->activeStripeSubscription;
        if ($activeSub && $activeSub->isActive()) {
            throw new \RuntimeException('Customer already has an active subscription');
        }

        // Check for pending checkout session (incomplete subscription)
        $pendingSub = $user->stripeSubscriptions()
            ->whereIn('status', ['incomplete', 'incomplete_expired'])
            ->latest()
            ->first();

        $idempotencyKey = "user:{$user->id}:checkout";

        try {
            $session = $this->stripe->checkout->sessions->create([
                'customer' => $stripeCustomer->stripe_customer_id,
                'mode' => 'subscription',
                'line_items' => [[
                    'price' => $priceId,
                    'quantity' => 1,
                ]],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'subscription_data' => [
                    'metadata' => [
                        'rasin_user_id' => (string) $user->id,
                    ],
                ],
                'metadata' => [
                    'rasin_user_id' => (string) $user->id,
                ],
            ], [
                'idempotency_key' => $idempotencyKey,
            ]);

            return [
                'url' => $session->url,
                'session_id' => $session->id,
            ];
        } catch (ApiErrorException $e) {
            Log::error('Stripe checkout session creation failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Unable to create checkout session. Please try again.');
        }
    }

    public function createPortalSession(User $user, string $returnUrl): string
    {
        $this->ensureClient();
        $stripeCustomerId = $this->getStripeCustomerId($user);
        if (! $stripeCustomerId) {
            throw new \RuntimeException('Billing profile not found');
        }

        try {
            $session = $this->stripe->billingPortal->sessions->create([
                'customer' => $stripeCustomerId,
                'return_url' => $returnUrl,
            ]);

            return $session->url;
        } catch (ApiErrorException $e) {
            Log::error('Stripe portal session creation failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Unable to open billing portal. Please try again.');
        }
    }

    public function syncSubscriptionFromStripe(string $stripeSubscriptionId): ?StripeSubscription
    {
        $this->ensureClient();
        try {
            $stripeSub = $this->stripe->subscriptions->retrieve($stripeSubscriptionId);
        } catch (ApiErrorException $e) {
            Log::error('Failed to retrieve Stripe subscription', [
                'stripe_subscription_id' => $stripeSubscriptionId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }

        $userId = $stripeSub->metadata['rasin_user_id'] ?? null;
        if (! $userId) {
            Log::warning('Stripe subscription missing rasin_user_id metadata', [
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return null;
        }

        $user = User::find($userId);
        if (! $user) {
            Log::warning('User not found for Stripe subscription', [
                'user_id' => $userId,
                'stripe_subscription_id' => $stripeSubscriptionId,
            ]);
            return null;
        }

        $currentPeriodStart = $stripeSub->current_period_start ? \Carbon\CarbonImmutable::createFromTimestamp($stripeSub->current_period_start) : null;
        $currentPeriodEnd = $stripeSub->current_period_end ? \Carbon\CarbonImmutable::createFromTimestamp($stripeSub->current_period_end) : null;
        $canceledAt = $stripeSub->canceled_at ? \Carbon\CarbonImmutable::createFromTimestamp($stripeSub->canceled_at) : null;

        $subscription = StripeSubscription::updateOrCreate(
            ['stripe_subscription_id' => $stripeSubscriptionId],
            [
                'user_id' => $user->id,
                'stripe_customer_id' => $stripeSub->customer,
                'stripe_price_id' => $stripeSub->items->data[0]->price->id ?? '',
                'status' => $stripeSub->status,
                'current_period_start' => $currentPeriodStart,
                'current_period_end' => $currentPeriodEnd,
                'canceled_at' => $canceledAt,
                'cancel_at_period_end' => $stripeSub->cancel_at_period_end ?? false,
            ]
        );

        return $subscription;
    }

    public function syncInvoiceFromStripe(string $stripeInvoiceId): ?StripeInvoice
    {
        $this->ensureClient();
        try {
            $stripeInvoice = $this->stripe->invoices->retrieve($stripeInvoiceId);
        } catch (ApiErrorException $e) {
            Log::error('Failed to retrieve Stripe invoice', [
                'stripe_invoice_id' => $stripeInvoiceId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }

        $userId = $stripeInvoice->metadata['rasin_user_id'] ?? null;
        if (! $userId && $stripeInvoice->subscription) {
            // Try to get from subscription metadata
            try {
                $stripeSub = $this->stripe->subscriptions->retrieve($stripeInvoice->subscription);
                $userId = $stripeSub->metadata['rasin_user_id'] ?? null;
            } catch (ApiErrorException) {
                // Ignore
            }
        }

        if (! $userId) {
            Log::warning('Stripe invoice missing rasin_user_id metadata', [
                'stripe_invoice_id' => $stripeInvoiceId,
            ]);
            return null;
        }

        $user = User::find($userId);
        if (! $user) {
            Log::warning('User not found for Stripe invoice', [
                'user_id' => $userId,
                'stripe_invoice_id' => $stripeInvoiceId,
            ]);
            return null;
        }

        $issuedAt = $stripeInvoice->created ? \Carbon\CarbonImmutable::createFromTimestamp($stripeInvoice->created) : null;
        $paidAt = $stripeInvoice->status_transitions->paid_at ? \Carbon\CarbonImmutable::createFromTimestamp($stripeInvoice->status_transitions->paid_at) : null;

        $invoice = StripeInvoice::updateOrCreate(
            ['stripe_invoice_id' => $stripeInvoiceId],
            [
                'user_id' => $user->id,
                'stripe_customer_id' => $stripeInvoice->customer,
                'stripe_subscription_id' => $stripeInvoice->subscription,
                'amount_cents' => $stripeInvoice->amount_paid,
                'currency' => strtolower($stripeInvoice->currency),
                'status' => $stripeInvoice->status,
                'hosted_invoice_url' => $stripeInvoice->hosted_invoice_url,
                'invoice_pdf' => $stripeInvoice->invoice_pdf,
                'issued_at' => $issuedAt,
                'paid_at' => $paidAt,
            ]
        );

        return $invoice;
    }

    /**
     * @return \Stripe\Event
     */
    public function verifyWebhookSignature(string $payload, string $signature): object
    {
        $webhookSecret = Config::get('rasin.stripe.webhook_secret');
        if (! $webhookSecret) {
            throw new \RuntimeException('Stripe webhook secret not configured');
        }

        try {
            return \Stripe\Webhook::constructEvent($payload, $signature, $webhookSecret);
        } catch (\UnexpectedValueException $e) {
            throw new \RuntimeException('Invalid payload');
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            throw new \RuntimeException('Invalid signature');
        }
    }

    public function isLiveMode(): bool
    {
        $secretKey = Config::get('rasin.stripe.secret_key');
        return str_starts_with($secretKey, 'sk_live_');
    }

    public function rejectLiveMode(): void
    {
        if ($this->isLiveMode()) {
            throw new \RuntimeException('Live Stripe credentials are not allowed in this environment');
        }
    }
}
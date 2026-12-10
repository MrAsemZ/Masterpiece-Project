<?php

namespace Tests\Feature;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Services\Billing\StripeService;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Stripe\Event;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
        Config::set('rasin.stripe.secret_key', 'sk_test_fake');
        Config::set('rasin.stripe.price_id', 'price_test_monthly');
        Config::set('rasin.stripe.webhook_secret', 'whsec_test');
    }

    /**
     * Create a mock Stripe Event for testing.
     * Stripe Event objects are immutable, so we create an anonymous class that mimics the structure.
     */
    private function makeEvent(string $type, array $data): object
    {
        return $this->makeEventWithId('evt_' . uniqid(), $type, $data);
    }

    /**
     * Create a mock Stripe Event with a specific ID.
     */
    private function makeEventWithId(string $id, string $type, array $data): object
    {
        return new class($id, $type, $data) {
            public string $id;
            public string $type;
            public object $data;
            public int $created;

            public function __construct(string $id, string $type, array $data)
            {
                $this->id = $id;
                $this->type = $type;
                $this->data = (object) ['object' => (object) $data];
                $this->created = time();
            }

            public function toArray(): array
            {
                return [
                    'id' => $this->id,
                    'type' => $this->type,
                    'data' => ['object' => (array) $this->data->object],
                    'created' => $this->created,
                ];
            }
        };
    }

    public function test_webhook_rejects_missing_signature(): void
    {
        $this->post('/api/billing/webhook/stripe', [], ['Content-Type' => 'application/json'])
            ->assertBadRequest()
            ->assertJsonPath('message', 'Missing signature');
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 'invalid',
        ])->assertBadRequest()
          ->assertJsonPath('message', 'Invalid signature');
    }

    public function test_webhook_rejects_live_events(): void
    {
        Config::set('rasin.stripe.secret_key', 'sk_live_fake');
        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once()->andThrow(new \RuntimeException('Live Stripe credentials are not allowed in this environment'));

        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertStatus(503)
          ->assertJsonPath('message', 'Live Stripe credentials are not allowed in this environment');
    }

    public function test_webhook_idempotency_duplicate_event(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $eventId = 'evt_duplicate';
        StripeWebhookEvent::create([
            'stripe_event_id' => $eventId,
            'type' => 'checkout.session.completed',
            'processed_at' => now(),
        ]);

        $event = $this->makeEventWithId($eventId, 'checkout.session.completed', [
            'id' => 'cs_test123',
            'customer' => 'cus_test123',
            'subscription' => 'sub_test123',
        ]);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('verifyWebhookSignature')->once()->andReturn($event);

        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk()
          ->assertJson(['received' => true]);
    }

    public function test_checkout_completed_creates_subscription(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $event = $this->makeEvent('checkout.session.completed', [
            'id' => 'cs_test123',
            'customer' => 'cus_test123',
            'subscription' => 'sub_test123',
        ]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id' => 'sub_test123',
                'customer' => 'cus_test123',
                'status' => 'active',
                'current_period_start' => time(),
                'current_period_end' => time() + 2592000,
                'cancel_at_period_end' => false,
                'canceled_at' => null,
                'items' => ['data' => [['price' => ['id' => 'price_test_monthly']]]],
                'metadata' => ['rasin_user_id' => (string) $customer->id],
            ], 200),
        ]);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('verifyWebhookSignature')->once()->andReturn($event);
        $stripeService->shouldReceive('syncSubscriptionFromStripe')->once()->with('sub_test123')->andReturn(
            StripeSubscription::create([
                'user_id' => $customer->id,
                'stripe_subscription_id' => 'sub_test123',
                'stripe_customer_id' => 'cus_test123',
                'stripe_price_id' => 'price_test_monthly',
                'status' => 'active',
                'current_period_end' => now()->addMonth(),
            ])
        );

        $this->withoutExceptionHandling();
        $response = $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ]);
        $response->assertOk();

        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'user_id' => $customer->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('stripe_webhook_events', [
            'stripe_event_id' => $event->id,
        ]);
    }

    public function test_subscription_updated_syncs_status(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $subscription = StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_test123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_end' => now()->addMonth(),
        ]);

        $event = $this->makeEvent('customer.subscription.updated', ['id' => 'sub_test123']);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('verifyWebhookSignature')->once()->andReturn($event);
        $stripeService->shouldReceive('syncSubscriptionFromStripe')->once()->with('sub_test123')->andReturnUsing(function () use ($subscription) {
            $subscription->update(['status' => 'past_due']);
            return $subscription->fresh();
        });

        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'status' => 'past_due',
        ]);
    }

    public function test_subscription_deleted_marks_canceled(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $subscription = StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_test123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_end' => now()->addMonth(),
        ]);

        $event = $this->makeEvent('customer.subscription.deleted', ['id' => 'sub_test123', 'latest_invoice' => 'in_test123']);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('verifyWebhookSignature')->once()->andReturn($event);
        $stripeService->shouldReceive('syncSubscriptionFromStripe')->once()->with('sub_test123')->andReturnUsing(function () use ($subscription) {
            $subscription->update(['status' => 'canceled']);
            return $subscription->fresh();
        });
        $stripeService->shouldReceive('syncInvoiceFromStripe')->once()->with('in_test123')->andReturnNull();

        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'status' => 'canceled',
        ]);
    }

    public function test_invoice_paid_creates_invoice_record(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $event = $this->makeEvent('invoice.paid', ['id' => 'in_test123']);

        Http::fake([
            'api.stripe.com/v1/invoices/in_test123' => Http::response([
                'id' => 'in_test123',
                'customer' => 'cus_test123',
                'subscription' => 'sub_test123',
                'amount_paid' => 1999,
                'currency' => 'usd',
                'status' => 'paid',
                'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
                'invoice_pdf' => 'https://invoice.stripe.com/i/test/pdf',
                'created' => time(),
                'status_transitions' => ['paid_at' => time()],
                'metadata' => ['rasin_user_id' => (string) $customer->id],
            ], 200),
        ]);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('verifyWebhookSignature')->once()->andReturn($event);
        $stripeService->shouldReceive('syncInvoiceFromStripe')->once()->with('in_test123')->andReturn(
            StripeInvoice::create([
                'user_id' => $customer->id,
                'stripe_invoice_id' => 'in_test123',
                'stripe_customer_id' => 'cus_test123',
                'stripe_subscription_id' => 'sub_test123',
                'amount_cents' => 1999,
                'currency' => 'usd',
                'status' => 'paid',
                'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
            ])
        );

        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        $this->assertDatabaseHas('stripe_invoices', [
            'stripe_invoice_id' => 'in_test123',
            'user_id' => $customer->id,
            'amount_cents' => 1999,
            'status' => 'paid',
        ]);
    }

    public function test_webhook_handles_out_of_order_events(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        // Create initial subscription (active)
        $subscription = StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_test123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_end' => now()->addMonth(),
        ]);

        // First event: subscription.updated (past_due) - arrives first but is older
        $event1 = $this->makeEventWithId('evt_older', 'customer.subscription.updated', ['id' => 'sub_test123']);

        // Second event: checkout.session.completed (active) - arrives second but is newer
        $event2 = $this->makeEventWithId('evt_newer', 'checkout.session.completed', [
            'id' => 'cs_test123',
            'customer' => 'cus_test123',
            'subscription' => 'sub_test123',
        ]);

        $callCount = 0;
        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->twice();
        $stripeService->shouldReceive('verifyWebhookSignature')->twice()->andReturn($event1, $event2);
        $stripeService->shouldReceive('syncSubscriptionFromStripe')->twice()->with('sub_test123')->andReturnUsing(function () use ($subscription, &$callCount) {
            $callCount++;
            if ($callCount === 1) {
                $subscription->update(['status' => 'past_due']);
            } elseif ($callCount === 2) {
                $subscription->update(['status' => 'active']);
            }
            return $subscription->fresh();
        });

        // First request
        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        // Verify first update applied (past_due)
        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'status' => 'past_due',
        ]);

        // Second request
        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        // Latest state from Stripe (active) should win
        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'status' => 'active',
        ]);
    }

    public function test_webhook_retry_after_failure_succeeds(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $eventId = 'evt_retry_test';
        $event = $this->makeEventWithId($eventId, 'checkout.session.completed', [
            'id' => 'cs_test123',
            'customer' => 'cus_test123',
            'subscription' => 'sub_test123',
        ]);

        $callCount = 0;
        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->twice();
        $stripeService->shouldReceive('verifyWebhookSignature')->twice()->andReturn($event, $event);
        $stripeService->shouldReceive('syncSubscriptionFromStripe')->twice()->with('sub_test123')->andReturnUsing(function () use ($customer, &$callCount) {
            $callCount++;
            if ($callCount === 1) {
                throw new \RuntimeException('Stripe API error');
            }
            return StripeSubscription::create([
                'user_id' => $customer->id,
                'stripe_subscription_id' => 'sub_test123',
                'stripe_customer_id' => 'cus_test123',
                'stripe_price_id' => 'price_test_monthly',
                'status' => 'active',
                'current_period_end' => now()->addMonth(),
            ]);
        });

        // First attempt - fails
        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertStatus(500);

        // Event should NOT be marked processed
        $this->assertDatabaseMissing('stripe_webhook_events', [
            'stripe_event_id' => $eventId,
            'processed_at' => now(),
        ]);

        // Second attempt - succeeds
        $this->post('/api/billing/webhook/stripe', [], [
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=123,v1=sig',
        ])->assertOk();

        $this->assertDatabaseHas('stripe_subscriptions', [
            'stripe_subscription_id' => 'sub_test123',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('stripe_webhook_events', [
            'stripe_event_id' => $eventId,
        ]);
    }

    public function test_cross_customer_invoice_access_prevented(): void
    {
        $customer1 = User::factory()->create();
        $customer2 = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer1->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeInvoice::create([
            'user_id' => $customer1->id,
            'stripe_invoice_id' => 'in_test123',
            'stripe_customer_id' => 'cus_test123',
            'amount_cents' => 1999,
            'currency' => 'usd',
            'status' => 'paid',
            'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
        ]);

        $this->actingAs($customer2)->get('/api/billing/invoices/in_test123/receipt')
            ->assertNotFound();
    }
}
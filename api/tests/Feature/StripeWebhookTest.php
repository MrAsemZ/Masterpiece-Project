<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use FakesStripe, RefreshDatabase;

    private User $customer;
    private const PATH = '/api/billing/webhook/stripe';
    private const CONFIRM = '/api/billing/checkout/confirm';

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create();
        $this->customer->stripeCustomer()->create([
            'stripe_customer_id' => 'cus_one', 'checkout_session_id' => 'cs_one',
        ]);
    }

    public function test_invalid_missing_stale_and_live_deliveries_are_rejected(): void
    {
        $this->postJson(self::PATH)->assertBadRequest();
        $this->postJson(self::PATH, [], ['Stripe-Signature' => 'invalid'])->assertBadRequest();
        $this->sendEvent(timestamp: time() - 600)->assertBadRequest();
        $this->sendEvent(live: true)->assertBadRequest();
        $this->assertDatabaseCount('stripe_webhook_events', 0);
    }

    public function test_live_or_unconfigured_keys_are_rejected(): void
    {
        config(['rasin.stripe.secret_key' => 'sk_live_'.bin2hex(random_bytes(8))]);
        $this->sendEvent()->assertStatus(503);
        $this->assertDatabaseCount('stripe_webhook_events', 0);
    }

    public function test_checkout_completed_uses_matching_session_and_current_plan(): void
    {
        $checkout = ['object' => 'checkout.session', 'mode' => 'subscription', 'subscription' => 'sub_one', 'invoice' => null];
        $this->sendEvent('checkout.session.completed', ['id' => 'cs_wrong'] + $checkout)->assertOk();
        $this->assertDatabaseCount('stripe_subscriptions', 0);

        $this->subscription();
        $this->sendEvent('checkout.session.completed', ['id' => 'cs_one'] + $checkout)->assertOk();
        $this->assertNull($this->customer->refresh()->stripe_id);
        $this->actingAs($this->customer)->getJson('/api/billing')->assertOk()
            ->assertJsonPath('subscription.status', 'active')
            ->assertJsonPath('subscription.payment_method.brand', 'visa')
            ->assertJsonPath('subscription.payment_method.last_four', '4242')
            ->assertJsonPath('subscription.next_charge_on', '2027-02-01');
    }

    public function test_checkout_and_invoice_duplicate_deliveries_share_the_same_records(): void
    {
        $this->invoice('paid');
        $this->subscription();
        $this->sendEvent('invoice.paid', ['object' => 'invoice', 'id' => 'in_one'])->assertOk();

        $this->invoice('paid');
        $this->subscription();
        $this->sendEvent('checkout.session.completed', [
            'id' => 'cs_one', 'object' => 'checkout.session', 'mode' => 'subscription',
            'subscription' => 'sub_one', 'invoice' => 'in_one',
        ], 'evt_checkout')->assertOk();
        $this->assertDatabaseCount('stripe_subscriptions', 1);
        $this->assertDatabaseCount('stripe_invoices', 1);
        $this->assertSame(2, AuditLog::where('action', 'like', 'billing.%')->count());
    }

    public function test_portal_customer_update_refreshes_masked_payment_method(): void
    {
        $this->subscription();
        $this->sendEvent()->assertOk();
        $this->subscription([
            'default_payment_method' => null,
            'customer' => [
                'id' => 'cus_one', 'object' => 'customer',
                'invoice_settings' => ['default_payment_method' => [
                    'object' => 'payment_method', 'card' => ['brand' => 'mastercard', 'last4' => '1234'],
                ]],
            ],
        ]);
        $this->sendEvent('customer.updated', ['object' => 'customer', 'id' => 'cus_one'], 'evt_card')->assertOk();
        $this->actingAs($this->customer)->getJson('/api/billing')
            ->assertJsonPath('subscription.payment_method.brand', 'mastercard')
            ->assertJsonPath('subscription.payment_method.last_four', '1234');
    }

    public function test_duplicate_delivery_and_same_state_do_not_repeat_writes(): void
    {
        $this->subscription();
        $this->sendEvent()->assertOk();
        $this->sendEvent()->assertOk();
        $this->subscription();
        $this->sendEvent(id: 'evt_same_state')->assertOk();
        $this->assertDatabaseCount('stripe_subscriptions', 1);
        $this->assertDatabaseCount('stripe_webhook_events', 2);
        $this->assertDatabaseHas('stripe_webhook_events', ['stripe_event_id' => 'evt_one', 'payload' => null]);
        $log = AuditLog::where('action', 'billing.subscription_updated')->sole();
        $this->assertSame('system', $log->actor);
        $this->assertSame($this->customer->id, $log->user_id);
        $this->assertArrayNotHasKey('card_last_four', $log->after_values);
    }

    public function test_late_update_cannot_reactivate_cancelled_subscription(): void
    {
        $this->subscription(['status' => 'canceled']);
        $this->sendEvent('customer.subscription.deleted')->assertOk();
        $this->subscription(['status' => 'canceled']);
        $this->sendEvent(object: ['status' => 'active'], id: 'evt_late')->assertOk();
        $this->actingAs($this->customer)->getJson('/api/billing')
            ->assertJsonPath('subscription.status', 'cancelled')
            ->assertJsonPath('subscription.next_charge_on', null);
    }

    public function test_scheduled_end_does_not_show_a_renewal_date(): void
    {
        $this->subscription(['cancel_at_period_end' => true]);
        $this->sendEvent()->assertOk();
        $this->actingAs($this->customer)->getJson('/api/billing')
            ->assertJsonPath('subscription.ends_on', '2027-02-01')
            ->assertJsonPath('subscription.next_charge_on', null);
    }

    public function test_invoice_failure_then_payment_refreshes_plan_and_does_not_keep_receipt_urls(): void
    {
        $object = ['object' => 'invoice', 'id' => 'in_one'];
        $this->invoice('open');
        $this->subscription(['status' => 'past_due']);
        $this->sendEvent('invoice.payment_failed', $object)->assertOk();
        $this->assertDatabaseHas('stripe_invoices', ['status' => 'open', 'amount_cents' => 1999]);
        $this->assertDatabaseHas('stripe_subscriptions', ['status' => 'past_due']);

        $this->invoice('paid');
        $this->subscription();
        $this->sendEvent('invoice.paid', $object, 'evt_paid')->assertOk();
        $this->assertDatabaseCount('stripe_invoices', 1);
        $this->assertDatabaseHas('stripe_invoices', [
            'status' => 'paid', 'hosted_invoice_url' => null, 'stripe_subscription_id' => 'sub_one',
        ]);
        $this->assertDatabaseHas('stripe_subscriptions', ['status' => 'active']);
        $this->assertSame(2, AuditLog::where('action', 'billing.invoice_updated')->count());
        $this->actingAs(User::factory()->create())->getJson('/api/billing')
            ->assertJsonPath('subscription', null)->assertJsonCount(0, 'invoices.data');
    }

    public function test_retry_after_stripe_failure_can_process_the_same_delivery(): void
    {
        $this->reply('GET /v1/subscriptions/sub_one', [
            'error' => ['type' => 'api_error', 'message' => 'private diagnostic'],
        ], 500);
        $this->sendEvent()->assertStatus(503)->assertDontSee('private diagnostic');
        $this->assertDatabaseCount('stripe_webhook_events', 0);
        $this->subscription();
        $this->sendEvent()->assertOk();
        $this->assertDatabaseCount('stripe_subscriptions', 1);
        $this->assertDatabaseCount('stripe_webhook_events', 1);
    }

    public function test_yearly_payment_is_shown_after_the_paid_invoice_is_reconciled(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 UTC'));
        $yearly = ['items' => ['data' => [[
            'price' => ['id' => 'price_test_yearly'],
            'current_period_start' => strtotime('2027-01-01 UTC'),
            'current_period_end' => strtotime('2028-01-01 UTC'),
        ]]]];
        $this->subscription($yearly);
        $this->sendEvent()->assertOk();
        $this->actingAs($this->customer)->getJson('/api/billing')->assertOk()
            ->assertJsonPath('checkout_configured', true)->assertJsonPath('plans.monthly.amount_cents', 2500)
            ->assertJsonPath('subscription.interval', 'year')->assertJsonPath('subscription.amount_cents', 30000)
            ->assertJsonPath('payment_recorded', false);
        $this->getJson('/api/paid-access')->assertOk()->assertJsonPath('state', 'locked');

        $this->invoice('paid', 30000, 'price_test_yearly');
        $this->subscription($yearly);
        $this->sendEvent('invoice.paid', ['object' => 'invoice', 'id' => 'in_one'], 'evt_yearly_paid')->assertOk();
        $this->getJson('/api/billing')->assertOk()->assertJsonPath('payment_recorded', true)
            ->assertJsonPath('invoices.data.0.amount_cents', 30000);
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'active')
            ->assertJsonPath('paid_until', '2028-01-01T00:00:00.000000Z');
    }

    public function test_unrelated_customers_prices_and_metadata_cannot_grant_a_subscription(): void
    {
        $this->sendEvent(object: ['customer' => 'cus_unmapped'])->assertOk();
        $this->sendEvent('charge.succeeded')->assertOk();
        foreach ([
            ['customer' => 'cus_wrong'], ['livemode' => true],
            ['metadata' => ['rasin_user_id' => 'invalid']],
            ['items' => ['data' => [['price' => ['id' => 'price_other']]]]],
        ] as $i => $changes) {
            $this->subscription($changes);
            $this->sendEvent(id: 'evt_mismatch'.$i)->assertOk();
        }
        $this->assertDatabaseCount('stripe_subscriptions', 0);
    }

    public function test_resending_a_pre_coverage_paid_event_verifies_the_invoice_window(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 UTC'));
        $invoice = ['object' => 'invoice', 'id' => 'in_one'];
        $this->invoice('paid', 2500);
        $this->subscription();
        $this->sendEvent('invoice.paid', $invoice, 'evt_previous_payment')->assertOk();
        $this->actingAs($this->customer)->getJson('/api/paid-access')->assertJsonPath('state', 'locked');

        $this->invoice('paid', 2500, 'price_test_monthly');
        $this->subscription();
        $this->sendEvent('invoice.paid', $invoice, 'evt_previous_payment')->assertOk();
        $this->sendEvent('invoice.paid', $invoice, 'evt_previous_payment')->assertOk();
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'active');
        $this->assertDatabaseCount('stripe_webhook_events', 1);
        $this->assertDatabaseCount('stripe_invoices', 1);
    }

    public function test_checkout_return_unlocks_a_confirmed_payment_before_the_webhook(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 UTC'));
        $this->actingAs($this->customer)->getJson('/api/paid-access')->assertJsonPath('state', 'locked');
        $this->checkoutSession();
        $this->invoice('paid', 2500, 'price_test_monthly');
        $this->subscription();

        $this->postJson(self::CONFIRM)->assertOk()->assertJsonPath('active', true);
        $this->assertDatabaseCount('stripe_webhook_events', 0);
        $this->getJson('/api/paid-access')->assertOk()->assertJsonPath('state', 'active');
        $this->postJson(self::CONFIRM)->assertOk()->assertJsonPath('active', true);

        $this->invoice('paid', 2500, 'price_test_monthly');
        $this->subscription();
        $this->sendEvent('invoice.paid', ['object' => 'invoice', 'id' => 'in_one'])->assertOk();
        $this->assertDatabaseCount('stripe_invoices', 1);
        $this->assertSame(2, AuditLog::where('action', 'like', 'billing.%')->count());
    }

    public function test_checkout_return_cannot_unlock_an_unpaid_or_unrelated_session(): void
    {
        $this->postJson(self::CONFIRM)->assertUnauthorized();
        $other = User::factory()->create();
        $this->actingAs($other)->postJson(self::CONFIRM, ['session_id' => 'cs_one', 'active' => true])
            ->assertOk()->assertJsonPath('active', false);

        $this->actingAs($this->customer);
        foreach ([['payment_status' => 'unpaid'], ['customer' => 'cus_other'], ['livemode' => true]] as $changes) {
            $this->checkoutSession($changes);
            $this->postJson(self::CONFIRM)->assertOk()->assertJsonPath('active', false);
        }

        $this->checkoutSession(['subscription' => 'sub_other']);
        $this->invoice('paid', 2500, 'price_test_monthly');
        $this->postJson(self::CONFIRM)->assertOk()->assertJsonPath('active', false);
        $this->postJson('/api/imports')->assertStatus(402);
        $this->assertDatabaseCount('stripe_invoices', 0);
        $this->assertDatabaseCount('stripe_subscriptions', 0);
    }

    private function checkoutSession(array $changes = []): void
    {
        $this->reply('GET /v1/checkout/sessions/cs_one', $changes + [
            'object' => 'checkout.session', 'id' => 'cs_one', 'customer' => 'cus_one', 'livemode' => false,
            'mode' => 'subscription', 'status' => 'complete', 'payment_status' => 'paid',
            'invoice' => 'in_one', 'subscription' => 'sub_one',
        ]);
    }

    private function sendEvent(
        string $type = 'customer.subscription.updated',
        array $object = [],
        string $id = 'evt_one',
        bool $live = false,
        ?int $timestamp = null,
    ): TestResponse {
        $payload = json_encode([
            'object' => 'event', 'id' => $id, 'type' => $type, 'livemode' => $live,
            'data' => ['object' => $object + ['object' => 'subscription', 'id' => 'sub_one', 'customer' => 'cus_one']],
        ], JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, config('rasin.stripe.webhook_secret'));

        return $this->call('POST', self::PATH, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
        ], $payload);
    }

    private function subscription(array $changes = []): void
    {
        $this->reply('GET /v1/subscriptions/sub_one', $changes + [
            'id' => 'sub_one', 'object' => 'subscription', 'livemode' => false, 'status' => 'active',
            'customer' => ['object' => 'customer', 'id' => 'cus_one'],
            'metadata' => ['rasin_user_id' => (string) $this->customer->id],
            'items' => ['object' => 'list', 'data' => [[
                'object' => 'subscription_item', 'price' => ['object' => 'price', 'id' => 'price_test_monthly'],
                'current_period_start' => strtotime('2027-01-01 UTC'), 'current_period_end' => strtotime('2027-02-01 UTC'),
            ]]],
            'default_payment_method' => ['object' => 'payment_method', 'card' => ['brand' => 'visa', 'last4' => '4242']],
            'cancel_at_period_end' => false, 'canceled_at' => null,
        ]);
    }

    private function invoice(string $status, int $amount = 1999, ?string $price = null): void
    {
        $this->reply('GET /v1/invoices/in_one', [
            'id' => 'in_one', 'object' => 'invoice', 'customer' => 'cus_one', 'livemode' => false,
            'parent' => ['subscription_details' => ['subscription' => 'sub_one']],
            'amount_due' => $amount, 'amount_paid' => $status === 'paid' ? $amount : 0,
            'currency' => 'usd', 'status' => $status, 'created' => strtotime('2027-01-01 UTC'),
            'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
            'status_transitions' => ['paid_at' => $status === 'paid' ? strtotime('2027-01-01 UTC') : null],
            'lines' => ['data' => $price ? [[
                'amount' => $amount,
                'parent' => ['subscription_item_details' => ['subscription' => 'sub_one', 'proration' => false]],
                'pricing' => ['price_details' => ['price' => $price]],
                'period' => [
                    'start' => strtotime('2027-01-01 UTC'),
                    'end' => strtotime($price === 'price_test_yearly' ? '2028-01-01 UTC' : '2027-02-01 UTC'),
                ],
            ]] : []],
        ]);
    }
}

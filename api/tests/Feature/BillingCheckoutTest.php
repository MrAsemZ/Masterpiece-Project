<?php

namespace Tests\Feature;

use App\Models\StripeCustomer;
use App\Models\StripeSubscription;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Stripe\Exception\ApiConnectionException;
use Tests\TestCase;

class BillingCheckoutTest extends TestCase
{
    use FakesStripe, RefreshDatabase;

    private const MONTHLY = ['plan' => 'monthly'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
    }

    public function test_checkout_requires_authentication(): void
    {
        $this->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertUnauthorized();
    }

    public function test_checkout_blocked_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertForbidden();
    }

    public function test_checkout_blocked_during_impersonation(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($customer, 'web')
            ->withSession(['admin_impersonator_id' => $admin->id]);

        $this->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertForbidden()
            ->assertJsonPath('message', 'Customer impersonation is paused.');
    }

    public function test_checkout_rejects_live_credentials(): void
    {
        $customer = User::factory()->create();
        Config::set('rasin.stripe.secret_key', 'sk_live_fake');

        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertStatus(503)
            ->assertJsonPath('message', 'Billing requires a Stripe Sandbox key.');
    }

    public function test_checkout_returns_503_when_config_missing(): void
    {
        $customer = User::factory()->create();
        Config::set('rasin.stripe.secret_key', null);

        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertStatus(503);
    }

    public function test_checkout_prevents_duplicate_active_subscription(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_active123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_end' => now()->addMonth(),
        ]);

        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertOk()->assertExactJson(['subscription_exists' => true]);
    }

    public function test_checkout_prevents_duplicate_pending_checkout(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_pending123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'incomplete',
            'current_period_end' => now()->addHour(),
        ]);

        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertOk()->assertExactJson(['subscription_exists' => true]);
    }

    public function test_missing_webhook_secret_stops_checkout_before_contacting_stripe(): void
    {
        Config::set('rasin.stripe.webhook_secret', '');
        $this->actingAs(User::factory()->create())->postJson('/api/billing/checkout', self::MONTHLY)->assertStatus(503);
    }

    public function test_checkout_rejects_wrong_or_inactive_sandbox_price(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['active' => false], ['unit_amount' => 999], ['livemode' => true],
            ['currency' => 'eur'], ['recurring' => ['interval' => 'year']]] as $override) {
            $this->price($override);
            $this->postJson('/api/billing/checkout', self::MONTHLY)->assertStatus(503);
        }
        $this->assertDatabaseCount('stripe_customers', 0);
    }

    public function test_checkout_reuses_an_open_session_then_replaces_expired_checkout_once(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer);
        $this->price();
        $this->reply('POST /v1/customers', ['id' => 'cus_one', 'object' => 'customer']);
        $this->checkoutSession('cs_first');
        $this->postJson('/api/billing/checkout', self::MONTHLY + ['price_id' => 'price_other', 'user_id' => 999])
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_first');
        $this->assertSame((string) $customer->id, $this->calls[1]['params']['metadata']['rasin_user_id']);
        $this->assertNotEmpty($this->calls[1]['key']);
        $checkout = $this->calls[2];
        $this->assertNotEmpty($checkout['key']);
        $this->assertSame('subscription', $checkout['params']['mode']);
        $this->assertSame('price_test_monthly_v2', $checkout['params']['line_items'][0]['price']);
        $this->assertSame('http://localhost:5173/app/profile?billing=success#billing', $checkout['params']['success_url']);
        $this->assertSame('http://localhost:5173/app/profile?billing=canceled#billing', $checkout['params']['cancel_url']);
        $this->assertNull($customer->refresh()->stripe_id);

        $this->price();
        $this->checkoutSession('cs_first', 'open');
        $this->postJson('/api/billing/checkout', self::MONTHLY)->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_first');

        $this->price();
        $this->checkoutSession('cs_first', 'expired');
        $this->checkoutSession('cs_second');
        $this->postJson('/api/billing/checkout', self::MONTHLY)->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_second');
        $this->assertNotSame($checkout['key'], $this->calls[7]['key']);
        $this->assertDatabaseCount('stripe_customers', 1);
        $this->assertSame('cs_second', $customer->stripeCustomer->checkout_session_id);
    }

    public function test_pay_button_recovers_a_paid_subscription_that_rasin_did_not_record(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 UTC'));
        $customer = User::factory()->create();
        $customer->stripeCustomer()->create(['stripe_customer_id' => 'cus_one', 'checkout_session_id' => 'cs_one']);
        $this->price();
        $this->checkoutSession('cs_one', 'complete');
        $this->paidInvoice($customer);

        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertOk()->assertExactJson(['subscription_exists' => true]);
        $this->getJson('/api/paid-access')->assertOk()->assertJsonPath('state', 'active');
        $this->assertDatabaseCount('stripe_webhook_events', 0);
        $this->assertDatabaseCount('stripe_invoices', 1);
    }

    public function test_pay_button_opens_a_new_page_after_stripe_confirms_the_old_subscription_ended(): void
    {
        $customer = User::factory()->create();
        $customer->stripeCustomer()->create(['stripe_customer_id' => 'cus_one', 'checkout_session_id' => 'cs_one']);
        $this->price();
        $this->checkoutSession('cs_one', 'complete');
        $this->paidInvoice($customer, 'canceled');
        $this->checkoutSession('cs_new');
        $this->actingAs($customer)->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertOk()->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_new']);
    }

    public function test_payment_that_completes_during_a_plan_switch_is_recovered_once(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 UTC'));
        $customer = User::factory()->create();
        $customer->stripeCustomer()->create(['stripe_customer_id' => 'cus_one', 'checkout_session_id' => 'cs_one']);
        $this->price(yearly: true);
        $this->checkoutSession('cs_one', 'open');
        $this->reply('POST /v1/checkout/sessions/cs_one/expire', ['error' => ['message' => 'Already complete.']], 400);
        $this->checkoutSession('cs_one', 'complete');
        $this->paidInvoice($customer);

        $this->actingAs($customer)->postJson('/api/billing/checkout', ['plan' => 'yearly'])
            ->assertOk()->assertExactJson(['subscription_exists' => true]);
        $this->assertDatabaseCount('stripe_invoices', 1);
    }

    public function test_interrupted_checkout_keeps_the_customer_and_reuses_the_same_attempt_key(): void
    {
        $user = User::factory()->create();
        $this->price();
        $this->reply('POST /v1/customers', ['id' => 'cus_one', 'object' => 'customer']);
        $this->reply('POST /v1/checkout/sessions', ApiConnectionException::factory('Connection interrupted'));
        $this->actingAs($user)->postJson('/api/billing/checkout', self::MONTHLY)->assertStatus(503);
        $this->assertDatabaseHas('stripe_customers', [
            'user_id' => $user->id, 'stripe_customer_id' => 'cus_one', 'checkout_session_id' => null,
        ]);
        $this->price();
        $this->checkoutSession('cs_retry');
        $this->postJson('/api/billing/checkout', self::MONTHLY)->assertOk();
        $this->assertNotEmpty($this->calls[2]['key']);
        $this->assertSame($this->calls[2]['key'], $this->calls[4]['key']);
        $this->assertDatabaseCount('stripe_customers', 1);
    }

    public function test_only_supported_plans_can_be_selected_and_both_prices_must_be_configured(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/billing/checkout')->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->postJson('/api/billing/checkout', ['plan' => 'legacy'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        Config::set('rasin.stripe.prices.yearly', 'price_test_monthly_v2');
        $this->postJson('/api/billing/checkout', self::MONTHLY)->assertServiceUnavailable();
        $this->assertEmpty($this->calls);
    }

    public function test_yearly_checkout_uses_the_server_price_and_can_switch_to_monthly_before_payment(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer);
        $this->price(yearly: true);
        $this->reply('POST /v1/customers', ['id' => 'cus_one', 'object' => 'customer']);
        $this->checkoutSession('cs_yearly', yearly: true);
        $this->postJson('/api/billing/checkout', ['plan' => 'yearly', 'price_id' => 'price_test_monthly_v2'])->assertOk();
        $this->assertSame('price_test_yearly', $this->calls[2]['params']['line_items'][0]['price']);

        $this->price();
        $this->checkoutSession('cs_yearly', 'open', yearly: true);
        $this->reply('POST /v1/checkout/sessions/cs_yearly/expire', ['object' => 'checkout.session', 'id' => 'cs_yearly', 'status' => 'expired']);
        $this->checkoutSession('cs_monthly');
        $this->postJson('/api/billing/checkout', self::MONTHLY)
            ->assertOk()->assertExactJson(['url' => 'https://checkout.stripe.com/c/pay/cs_monthly']);
        $this->assertSame('cs_monthly', $customer->stripeCustomer->checkout_session_id);
    }

    private function price(array $override = [], bool $yearly = false): void
    {
        $id = $yearly ? 'price_test_yearly' : 'price_test_monthly_v2';
        $this->reply('GET /v1/prices/'.$id, $override + [
            'object' => 'price', 'id' => $id, 'active' => true,
            'unit_amount' => $yearly ? 30000 : 2500, 'currency' => 'usd', 'livemode' => false, 'transform_quantity' => null,
            'recurring' => ['interval' => $yearly ? 'year' : 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
        ]);
    }

    private function checkoutSession(string $id, ?string $status = null, bool $yearly = false): void
    {
        $this->reply($status ? "GET /v1/checkout/sessions/$id" : 'POST /v1/checkout/sessions', [
            'object' => 'checkout.session', 'id' => $id, 'customer' => 'cus_one', 'livemode' => false, 'mode' => 'subscription',
            'metadata' => ['rasin_price_id' => $yearly ? 'price_test_yearly' : 'price_test_monthly_v2'], 'status' => $status ?? 'open',
            'url' => "https://checkout.stripe.com/c/pay/$id", 'subscription' => 'sub_one', 'invoice' => 'in_one',
        ]);
    }

    private function paidInvoice(User $customer, string $status = 'active'): void
    {
        $start = strtotime('2027-01-01 UTC');
        $end = strtotime('2027-02-01 UTC');
        $this->reply('GET /v1/invoices/in_one', [
            'object' => 'invoice', 'id' => 'in_one', 'customer' => 'cus_one', 'livemode' => false,
            'parent' => ['subscription_details' => ['subscription' => 'sub_one']],
            'currency' => 'usd', 'status' => 'paid', 'amount_paid' => 2500, 'created' => $start,
            'status_transitions' => ['paid_at' => $start],
            'lines' => ['data' => [[
                'amount' => 2500, 'parent' => ['subscription_item_details' => ['subscription' => 'sub_one']],
                'pricing' => ['price_details' => ['price' => 'price_test_monthly_v2']],
                'period' => ['start' => $start, 'end' => $end],
            ]]],
        ]);
        $this->reply('GET /v1/subscriptions/sub_one', [
            'object' => 'subscription', 'id' => 'sub_one', 'customer' => 'cus_one', 'livemode' => false,
            'metadata' => ['rasin_user_id' => (string) $customer->id], 'status' => $status,
            'items' => ['data' => [[
                'price' => ['id' => 'price_test_monthly_v2'], 'current_period_start' => $start, 'current_period_end' => $end,
            ]]],
        ]);
    }
}

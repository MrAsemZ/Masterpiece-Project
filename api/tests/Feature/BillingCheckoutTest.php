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

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
    }

    public function test_checkout_requires_authentication(): void
    {
        $this->postJson('/api/billing/checkout')
            ->assertUnauthorized();
    }

    public function test_checkout_blocked_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/api/billing/checkout')
            ->assertForbidden();
    }

    public function test_checkout_blocked_during_impersonation(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/' . $customer->id)->assertOk();

        $this->postJson('/api/billing/checkout')
            ->assertForbidden()
            ->assertJsonPath('message', 'Writes are blocked while impersonating.');
    }

    public function test_checkout_rejects_live_credentials(): void
    {
        $customer = User::factory()->create();
        Config::set('rasin.stripe.secret_key', 'sk_live_fake');

        $this->actingAs($customer)->postJson('/api/billing/checkout')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Billing requires a Stripe Sandbox key.');
    }

    public function test_checkout_returns_503_when_config_missing(): void
    {
        $customer = User::factory()->create();
        Config::set('rasin.stripe.secret_key', null);

        $this->actingAs($customer)->postJson('/api/billing/checkout')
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

        $this->actingAs($customer)->postJson('/api/billing/checkout')
            ->assertConflict()
            ->assertJsonPath('message', 'A subscription already exists. Check your billing status.');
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

        $this->actingAs($customer)->postJson('/api/billing/checkout')
            ->assertConflict()
            ->assertJsonPath('message', 'A subscription already exists. Check your billing status.');
    }

    public function test_missing_webhook_secret_stops_checkout_before_contacting_stripe(): void
    {
        Config::set('rasin.stripe.webhook_secret', '');
        $this->actingAs(User::factory()->create())->postJson('/api/billing/checkout')->assertStatus(503);
    }

    public function test_checkout_rejects_wrong_or_inactive_sandbox_price(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['active' => false], ['unit_amount' => 999], ['livemode' => true],
            ['currency' => 'eur'], ['recurring' => ['interval' => 'year']]] as $override) {
            $this->price($override);
            $this->postJson('/api/billing/checkout')->assertStatus(503);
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
        $this->postJson('/api/billing/checkout', ['price_id' => 'price_other', 'user_id' => 999])
            ->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_first');
        $this->assertSame((string) $customer->id, $this->calls[1]['params']['metadata']['rasin_user_id']);
        $this->assertNotEmpty($this->calls[1]['key']);
        $checkout = $this->calls[2];
        $this->assertNotEmpty($checkout['key']);
        $this->assertSame('subscription', $checkout['params']['mode']);
        $this->assertSame('price_test_monthly', $checkout['params']['line_items'][0]['price']);
        $this->assertSame('http://localhost:5173/app/profile?billing=success#billing', $checkout['params']['success_url']);
        $this->assertSame('http://localhost:5173/app/profile?billing=canceled#billing', $checkout['params']['cancel_url']);
        $this->assertNull($customer->refresh()->stripe_id);

        $this->price();
        $this->checkoutSession('cs_first', 'open');
        $this->postJson('/api/billing/checkout')->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_first');

        $this->price();
        $this->checkoutSession('cs_first', 'expired');
        $this->checkoutSession('cs_second');
        $this->postJson('/api/billing/checkout')->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_second');
        $this->assertNotSame($checkout['key'], $this->calls[7]['key']);
        $this->assertDatabaseCount('stripe_customers', 1);
        $this->assertSame('cs_second', $customer->stripeCustomer->checkout_session_id);
    }

    public function test_completed_session_blocks_a_second_checkout_until_terminal_confirmation(): void
    {
        $customer = User::factory()->create();
        $customer->stripeCustomer()->create(['stripe_customer_id' => 'cus_one', 'checkout_session_id' => 'cs_one']);
        $this->price();
        $this->checkoutSession('cs_one', 'complete');
        $this->actingAs($customer)->postJson('/api/billing/checkout')->assertConflict();
        $customer->stripeSubscriptions()->create([
            'stripe_customer_id' => 'cus_one', 'stripe_subscription_id' => 'sub_one',
            'stripe_price_id' => 'price_test_monthly', 'status' => 'incomplete_expired',
        ]);
        $this->price();
        $this->checkoutSession('cs_one', 'complete');
        $this->checkoutSession('cs_new');
        $this->postJson('/api/billing/checkout')->assertOk();
    }

    public function test_interrupted_checkout_keeps_the_customer_and_reuses_the_same_attempt_key(): void
    {
        $user = User::factory()->create();
        $this->price();
        $this->reply('POST /v1/customers', ['id' => 'cus_one', 'object' => 'customer']);
        $this->reply('POST /v1/checkout/sessions', ApiConnectionException::factory('Connection interrupted'));
        $this->actingAs($user)->postJson('/api/billing/checkout')->assertStatus(503);
        $this->assertDatabaseHas('stripe_customers', [
            'user_id' => $user->id, 'stripe_customer_id' => 'cus_one', 'checkout_session_id' => null,
        ]);
        $this->price();
        $this->checkoutSession('cs_retry');
        $this->postJson('/api/billing/checkout')->assertOk();
        $this->assertNotEmpty($this->calls[2]['key']);
        $this->assertSame($this->calls[2]['key'], $this->calls[4]['key']);
        $this->assertDatabaseCount('stripe_customers', 1);
    }

    private function price(array $override = []): void
    {
        $this->reply('GET /v1/prices/price_test_monthly', $override + [
            'object' => 'price', 'id' => 'price_test_monthly', 'active' => true,
            'unit_amount' => 1999, 'currency' => 'usd', 'livemode' => false, 'transform_quantity' => null,
            'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
        ]);
    }

    private function checkoutSession(string $id, ?string $status = null): void
    {
        $this->reply($status ? "GET /v1/checkout/sessions/$id" : 'POST /v1/checkout/sessions', [
            'object' => 'checkout.session', 'id' => $id, 'customer' => 'cus_one', 'livemode' => false,
            'metadata' => ['rasin_price_id' => 'price_test_monthly'], 'status' => $status ?? 'open',
            'url' => "https://checkout.stripe.com/c/pay/$id", 'subscription' => 'sub_one',
        ]);
    }
}

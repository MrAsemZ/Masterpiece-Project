<?php

namespace Tests\Feature;

use App\Models\StripeCustomer;
use App\Models\StripeSubscription;
use App\Models\User;
use App\Services\Billing\StripeService;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class BillingCheckoutTest extends TestCase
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
            ->assertJsonPath('message', 'Live Stripe credentials are not allowed in this environment');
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
            ->assertJsonPath('message', 'You already have an active subscription.');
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
            ->assertJsonPath('message', 'A checkout session is already in progress. Please complete or cancel it first.');
    }

    public function test_checkout_allows_new_attempt_after_pending_expires(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_expired123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'incomplete',
            'current_period_end' => now()->subHour(),
        ]);

        $stripeService = $this->mock(StripeService::class);
        $stripeService->shouldReceive('rejectLiveMode')->once();
        $stripeService->shouldReceive('createCheckoutSession')->once()->andReturn([
            'url' => 'https://checkout.stripe.com/pay/cs_test123',
            'session_id' => 'cs_test123',
        ]);

        $this->actingAs($customer)->postJson('/api/billing/checkout')
            ->assertOk()
            ->assertJsonStructure(['url']);
    }
}
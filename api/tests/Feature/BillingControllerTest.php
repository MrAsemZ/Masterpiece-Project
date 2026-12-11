<?php

namespace Tests\Feature;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingControllerTest extends TestCase
{
    use FakesStripe, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
    }

    public function test_billing_requires_authentication(): void
    {
        $this->getJson('/api/billing')->assertUnauthorized();
    }

    public function test_billing_blocked_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->getJson('/api/billing')->assertForbidden();
    }

    public function test_billing_read_only_during_impersonation(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/' . $customer->id)->assertOk();

        // GET should work
        $this->getJson('/api/billing')->assertOk();

        // POST should be forbidden
        $this->postJson('/api/billing/portal')->assertForbidden();
        $this->getJson('/api/billing/invoices/in_test123/receipt')->assertForbidden();
    }

    public function test_billing_returns_empty_when_no_subscription(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->getJson('/api/billing')
            ->assertOk()
            ->assertJson([
                'subscription' => null,
                'invoices' => [
                    'data' => [],
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 25,
                    'total' => 0,
                ],
            ]);
    }

    public function test_billing_returns_active_subscription(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_test123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_start' => now()->subMonth(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);

        StripeInvoice::create([
            'user_id' => $customer->id,
            'stripe_invoice_id' => 'in_test123',
            'stripe_customer_id' => 'cus_test123',
            'stripe_subscription_id' => 'sub_test123',
            'amount_cents' => 1999,
            'currency' => 'usd',
            'status' => 'paid',
            'issued_at' => now()->subMonth(),
            'paid_at' => now()->subMonth(),
        ]);

        $this->actingAs($customer)->getJson('/api/billing')
            ->assertOk()
            ->assertJsonPath('subscription.name', 'Rasin plan')
            ->assertJsonPath('subscription.status', 'active')
            ->assertJsonPath('subscription.amount_cents', 1999)
            ->assertJsonPath('subscription.currency', 'USD')
            ->assertJsonPath('subscription.interval', 'month')
            ->assertJsonPath('subscription.next_charge_on', now()->addMonth()->format('Y-m-d'))
            ->assertJsonCount(1, 'invoices.data')
            ->assertJsonPath('invoices.data.0.id', 'in_test123')
            ->assertJsonPath('invoices.data.0.amount_cents', 1999)
            ->assertJsonPath('invoices.data.0.status', 'paid')
            ->assertJsonPath('invoices.data.0.downloadable', true);
    }

    public function test_billing_maps_active_subscription_status(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        // Only active subscriptions are returned by the API
        StripeSubscription::create([
            'user_id' => $customer->id,
            'stripe_subscription_id' => 'sub_active',
            'stripe_customer_id' => 'cus_test123',
            'stripe_price_id' => 'price_test_monthly',
            'status' => 'active',
            'current_period_end' => now()->addMonth(),
        ]);

        $this->actingAs($customer)->getJson('/api/billing')
            ->assertOk()
            ->assertJsonPath('subscription.status', 'active');
    }

    public function test_billing_invoice_pagination(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        for ($i = 1; $i <= 30; $i++) {
            StripeInvoice::create([
                'user_id' => $customer->id,
                'stripe_invoice_id' => "in_test{$i}",
                'stripe_customer_id' => 'cus_test123',
                'amount_cents' => 1999,
                'currency' => 'usd',
                'status' => 'paid',
                    'issued_at' => now()->subMonths($i),
            ]);
        }

        $this->actingAs($customer)->getJson('/api/billing?page=1&per_page=10')
            ->assertOk()
            ->assertJsonPath('invoices.current_page', 1)
            ->assertJsonPath('invoices.per_page', 10)
            ->assertJsonPath('invoices.total', 30)
            ->assertJsonCount(10, 'invoices.data');

        $this->actingAs($customer)->getJson('/api/billing?page=2&per_page=10')
            ->assertOk()
            ->assertJsonPath('invoices.current_page', 2)
            ->assertJsonCount(10, 'invoices.data');

        $this->actingAs($customer)->getJson('/api/billing?page=4&per_page=10')
            ->assertOk()
            ->assertJsonPath('invoices.current_page', 4)
            ->assertJsonCount(0, 'invoices.data');
    }

    public function test_portal_requires_authentication(): void
    {
        $this->postJson('/api/billing/portal')->assertUnauthorized();
    }

    public function test_portal_blocked_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/api/billing/portal')->assertForbidden();
    }

    public function test_portal_blocked_during_impersonation(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/' . $customer->id)->assertOk();

        $this->postJson('/api/billing/portal')
            ->assertForbidden()
            ->assertJsonPath('message', 'Writes are blocked while impersonating.');
    }

    public function test_portal_requires_stripe_customer(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->postJson('/api/billing/portal')
            ->assertConflict()
            ->assertJsonPath('message', 'Billing profile not available. Please subscribe first.');
    }

    public function test_portal_creates_session(): void
    {
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        $this->reply('POST /v1/billing_portal/sessions', [
            'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/session/test',
        ]);

        $this->actingAs($customer)->postJson('/api/billing/portal')
            ->assertCreated()
            ->assertJsonPath('url', 'https://billing.stripe.com/session/test');
        $this->assertSame('cus_test123', $this->calls[0]['params']['customer']);
        $this->assertSame('http://localhost:5173/app/profile#billing', $this->calls[0]['params']['return_url']);
    }

    public function test_receipt_requires_authentication(): void
    {
        $this->getJson('/api/billing/invoices/in_test123/receipt')->assertUnauthorized();
    }

    public function test_receipt_blocked_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/api/billing/invoices/in_test123/receipt')->assertForbidden();
    }

    public function test_receipt_returns_404_for_unknown_invoice(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/api/billing/invoices/in_unknown/receipt')
            ->assertNotFound();
    }

    public function test_receipt_redirects_to_stripe(): void
    {
        $this->receiptReply('https://invoice.stripe.com/i/test');
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeInvoice::create([
            'user_id' => $customer->id,
            'stripe_invoice_id' => 'in_test123',
            'stripe_customer_id' => 'cus_test123',
            'amount_cents' => 1999,
            'currency' => 'usd',
            'status' => 'paid',
        ]);

        $this->actingAs($customer)->get('/api/billing/invoices/in_test123/receipt')
            ->assertRedirect('https://invoice.stripe.com/i/test');
    }

    public function test_receipt_503_when_no_hosted_url(): void
    {
        $this->receiptReply(null);
        $customer = User::factory()->create();

        StripeCustomer::create([
            'user_id' => $customer->id,
            'stripe_customer_id' => 'cus_test123',
        ]);

        StripeInvoice::create([
            'user_id' => $customer->id,
            'stripe_invoice_id' => 'in_test123',
            'stripe_customer_id' => 'cus_test123',
            'amount_cents' => 1999,
            'currency' => 'usd',
            'status' => 'paid',
        ]);

        $this->actingAs($customer)->get('/api/billing/invoices/in_test123/receipt')
            ->assertStatus(503);
    }

    public function test_cross_customer_invoice_receipt_prevented(): void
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
        ]);

        $this->actingAs($customer2)->get('/api/billing/invoices/in_test123/receipt')
            ->assertNotFound();
    }

    public function test_invalid_pagination_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/billing?per_page=0&page=-1')
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'page']);
    }

    public function test_foreign_receipt_redirect_is_rejected(): void
    {
        $user = User::factory()->create();
        $user->stripeInvoices()->create([
            'stripe_invoice_id' => 'in_test123', 'stripe_customer_id' => 'cus_test123',
            'amount_cents' => 1999, 'status' => 'paid',
        ]);
        $this->receiptReply('https://invoice.stripe.com.example.org/receipt');
        $this->actingAs($user)->getJson('/api/billing/invoices/in_test123/receipt')->assertStatus(503);
    }

    private function receiptReply(?string $url): void
    {
        $this->reply('GET /v1/invoices/in_test123', [
            'object' => 'invoice', 'id' => 'in_test123', 'livemode' => false,
            'status' => 'paid', 'customer' => 'cus_test123', 'hosted_invoice_url' => $url,
        ]);
    }
}

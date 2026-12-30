<?php

namespace Tests\Feature;

use App\Models\StripeSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/admin/subscriptions';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00 UTC'));
        config(['rasin.stripe.prices' => [
            'monthly' => 'price_test_monthly', 'yearly' => 'price_test_yearly', 'legacy' => 'price_test_legacy',
        ]]);
    }

    public function test_report_requires_an_admin_and_validates_its_month(): void
    {
        $this->getJson(self::PATH)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson(self::PATH)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach (['2027-13', '2027-03', 'next month', '0999-12'] as $month) {
            $this->getJson(self::PATH.'?month='.urlencode($month))
                ->assertUnprocessable()->assertJsonValidationErrors('month');
        }
        $this->getJson(self::PATH.'?page=0&per_page=101')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('report', [
            'month' => '2027-02', 'mode' => 'sandbox', 'currency' => 'USD',
            'payments_received_cents' => 0, 'active_monthly' => 0, 'active_yearly' => 0,
        ]);
    }

    public function test_report_totals_paid_invoices_for_the_utc_month_and_counts_current_subscribers_once(): void
    {
        $monthly = $this->subscription('monthly', ['cancel_at_period_end' => true]);
        $yearly = $this->subscription('yearly', ['status' => 'past_due']);
        $legacy = $this->subscription('legacy');
        $ended = $this->subscription('monthly', ['status' => 'canceled']);
        $expiresNow = $this->subscription('monthly');
        $withoutCoverage = $this->subscription('yearly');

        $this->invoice($monthly, '2027-01-01 00:00:00', 2500);
        $this->invoice($monthly, '2027-01-31 23:59:59', 2500);
        $this->invoice($yearly, '2027-01-15 12:00:00', 30000);
        $this->invoice($ended, '2027-01-15 12:00:00', 2500);
        $this->invoice($monthly, '2026-12-31 23:59:59', 9000);
        $this->invoice($legacy, '2027-02-01 00:00:00', 1999);
        $this->invoice($expiresNow, '2027-02-12 12:00:00', 2500, ['coverage_end' => now()]);
        $this->invoice($withoutCoverage, '2027-02-12 12:00:00', 30000, ['coverage_start' => null, 'coverage_end' => null]);
        $this->invoice($ended, '2027-01-15 12:00:00', 6000, ['status' => 'open']);
        $this->invoice($ended, '2027-01-15 12:00:00', 5000, ['currency' => 'eur']);
        $this->invoice($ended, '2027-01-15 12:00:00', 1000, ['stripe_subscription_id' => null]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $response = $this->getJson(self::PATH.'?month=2027-01&per_page=1&page=2')
            ->assertOk()->assertJsonPath('current_page', 2)->assertJsonPath('total', 6)
            ->assertJsonCount(1, 'data')->assertJsonPath('report', [
                'month' => '2027-01', 'mode' => 'sandbox', 'currency' => 'USD',
                'payments_received_cents' => 37500, 'active_monthly' => 2, 'active_yearly' => 1,
            ]);
        $this->assertSame(['id', 'user_id', 'user_name', 'email', 'plan', 'status', 'amount_cents', 'current_period_end'],
            array_keys($response->json('data.0')));
        $this->getJson(self::PATH.'?month=2027-02')->assertOk()
            ->assertJsonPath('report.payments_received_cents', 34499)
            ->assertJsonPath('report.active_monthly', 2)->assertJsonPath('report.active_yearly', 1);
    }

    private function subscription(string $plan, array $changes = []): StripeSubscription
    {
        return User::factory()->create()->stripeSubscriptions()->create($changes + [
            'stripe_customer_id' => 'cus_'.Str::uuid(), 'stripe_subscription_id' => 'sub_'.Str::uuid(),
            'stripe_price_id' => 'price_test_'.$plan, 'status' => 'active', 'current_period_end' => '2027-03-01 00:00:00',
        ]);
    }

    private function invoice(StripeSubscription $subscription, string $paidAt, int $cents, array $changes = []): void
    {
        $subscription->user->stripeInvoices()->create($changes + [
            'stripe_invoice_id' => 'in_'.Str::uuid(), 'stripe_customer_id' => $subscription->stripe_customer_id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id, 'amount_cents' => $cents,
            'status' => 'paid', 'currency' => 'usd', 'paid_at' => $paidAt,
            'coverage_start' => $paidAt, 'coverage_end' => '2027-03-01 00:00:00',
        ]);
    }
}

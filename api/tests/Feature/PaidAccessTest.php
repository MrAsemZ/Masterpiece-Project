<?php

namespace Tests\Feature;

use App\Jobs\ApplyPurchaseRules;
use App\Jobs\SuggestWithGemini;
use App\Models\PlaidConnection;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use App\Services\Banking\PlaidClient;
use App\Services\Banking\PlaidSync;
use App\Services\Categorization\GeminiCategorizer;
use App\Services\Review\PurchaseAutoApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PaidAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_customer_can_browse_and_use_support_but_cannot_write_books(): void
    {
        $this->getJson('/api/paid-access')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/paid-access')->assertOk()->assertJsonPath('state', 'locked');
        foreach (['accounts', 'transactions', 'review-queue', 'assistant/messages', 'rules', 'billing', 'bank-connections'] as $path) {
            $this->getJson('/api/'.$path)->assertOk();
        }
        $this->patchJson('/api/profile', ['name' => 'Fixture customer', 'business_name' => 'Fixture company'])->assertOk();
        $this->postJson('/api/support-reports', [])->assertUnprocessable();

        foreach (['imports', 'assistant/messages', 'categories', 'review-queue/1/approve', 'review-queue/1/suggest',
            'review-queue/approve-bulk', 'review-queue/1/reject', 'rules', 'purchase-rules', 'accounts',
            'bank-connections/plaid/link-token', 'bank-connections/1/sync', 'tax-payments'] as $path) {
            $this->postJson('/api/'.$path)->assertStatus(402)->assertJsonPath('code', 'paid_access_required');
        }
        foreach (['review-queue/1/category', 'accounts/1/parent', 'categories/1', 'rules/1', 'purchase-rules/1'] as $path) {
            $this->patchJson('/api/'.$path)->assertStatus(402);
        }
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_access_tracks_confirmed_coverage_and_locks_at_the_exact_end(): void
    {
        $this->travelTo(Carbon::parse('2027-01-28 12:00:00 UTC'));
        $customer = User::factory()->create();
        $subscription = $customer->stripeSubscriptions()->create([
            'stripe_subscription_id' => 'sub_access_fixture', 'stripe_customer_id' => 'cus_access_fixture',
            'stripe_price_id' => 'price_fixture', 'status' => 'active', 'current_period_end' => '2027-02-01 00:00:00',
        ]);
        $this->actingAs($customer)->getJson('/api/paid-access')->assertJsonPath('state', 'locked');

        $this->invoice($subscription, 'in_unverified', null, null);
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'locked');
        $this->invoice($subscription, 'in_january', '2027-01-01 00:00:00', '2027-02-01 00:00:00');
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'active')
            ->assertJsonPath('paid_until', '2027-02-01T00:00:00.000000Z');
        $this->postJson('/api/categories', ['name' => 'Paid work area', 'kind' => 'expense'])->assertCreated();

        $subscription->update(['status' => 'past_due', 'current_period_end' => '2027-03-01 00:00:00']);
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'active');
        $this->travelTo(Carbon::parse('2027-02-01 00:00:00 UTC'));
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'expired');
        $this->postJson('/api/imports')->assertStatus(402);
        $this->postJson('/api/assistant/messages')->assertStatus(402);

        $subscription->update(['status' => 'active', 'cancel_at_period_end' => true]);
        $this->invoice($subscription, 'in_february', '2027-02-01 00:00:00', '2027-03-01 00:00:00');
        $this->getJson('/api/paid-access')->assertJsonPath('state', 'active');
        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/api/paid-access')->assertJsonPath('state', 'locked');
        $subscription->update(['status' => 'canceled']);
        $this->actingAs($customer)->getJson('/api/paid-access')->assertJsonPath('state', 'expired');
    }

    public function test_unpaid_jobs_stop_before_ai_and_automatic_approval(): void
    {
        $customer = User::factory()->create();
        $categorizer = $this->mock(GeminiCategorizer::class);
        $categorizer->shouldNotReceive('enabled');
        $automation = $this->mock(PurchaseAutoApproval::class);
        $automation->shouldNotReceive('apply');

        (new SuggestWithGemini(1, $customer->id))->handle($categorizer);
        (new ApplyPurchaseRules($customer->id, [1]))->handle($automation);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_unpaid_bank_sync_keeps_its_cursor_and_skips_plaid(): void
    {
        $customer = User::factory()->create();
        $connection = PlaidConnection::query()->create([
            'user_id' => $customer->id, 'item_id' => 'paid-access-fixture',
            'access_token' => 'fixture', 'cursor' => 'current', 'status' => 'connected',
        ]);
        $this->mock(PlaidClient::class)->shouldNotReceive('sync');

        app(PlaidSync::class)->run($connection->id);

        $this->assertSame('current', $connection->fresh()->cursor);
        $this->assertNull($connection->fresh()->last_synced_at);
    }

    private function invoice(StripeSubscription $subscription, string $id, ?string $start, ?string $end): void
    {
        StripeInvoice::query()->create([
            'user_id' => $subscription->user_id, 'stripe_customer_id' => $subscription->stripe_customer_id,
            'stripe_subscription_id' => $subscription->stripe_subscription_id, 'stripe_invoice_id' => $id,
            'status' => 'paid', 'currency' => 'usd', 'amount_cents' => 2500, 'paid_at' => now(),
            'coverage_start' => $start, 'coverage_end' => $end,
        ]);
    }
}

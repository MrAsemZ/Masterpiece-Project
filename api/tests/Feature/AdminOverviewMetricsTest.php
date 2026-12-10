<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOverviewMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_metrics_require_an_admin(): void
    {
        $this->getJson('/api/admin/overview-metrics')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/overview-metrics')->assertForbidden();
    }

    public function test_overview_metrics_return_zeros_without_customers_or_suggestions(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'stripe_id' => 'admin_customer']);
        $emptySeries = ['label' => '', 'values' => []];

        $this->actingAs($admin)->getJson('/api/admin/overview-metrics')->assertOk()->assertExactJson([
            'mrr_cents' => 0,
            'signups_this_week' => 0,
            'ai_accuracy_percentage' => 0,
            'accuracy_approved' => 0,
            'accuracy_total' => 0,
            'trends' => ['users' => $emptySeries, 'paying_users' => $emptySeries, 'mrr' => $emptySeries, 'signups' => $emptySeries],
        ]);
    }

    public function test_overview_metrics_use_customer_only_counts_and_shared_paying_definition(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->create(['is_admin' => true, 'stripe_id' => 'admin_customer']);
        $recent = User::factory()->create(['stripe_id' => 'paying_recent']);
        $old = User::factory()->create(['stripe_id' => 'paying_old', 'created_at' => now()->subDays(7)->subSecond()]);
        User::factory()->create(['created_at' => now()->subDays(7)]);
        $category = Category::create(['name' => 'Example expense', 'kind' => 'expense', 'deductible_percentage' => 100]);

        $this->addSuggestion($recent, $category->id, $category->id, 'approved');
        $this->addSuggestion($old, null, $category->id, 'approved');
        $this->addSuggestion($old, $category->id, $category->id, 'pending');
        $this->addSuggestion($admin, $category->id, $category->id, 'approved');

        $this->actingAs($admin)->getJson('/api/admin/overview-metrics')
            ->assertOk()
            ->assertJsonPath('mrr_cents', 3998)
            ->assertJsonPath('signups_this_week', 2)
            ->assertJsonPath('ai_accuracy_percentage', 50)
            ->assertJsonPath('accuracy_approved', 1)
            ->assertJsonPath('accuracy_total', 2);
        $this->getJson('/api/admin/users?plan=paid')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/admin/ai-accuracy')->assertOk()
            ->assertJsonPath('overall.accuracy_percentage', 66.67)
            ->assertJsonPath('overall.approved', 3);
    }

    private function addSuggestion(User $user, ?int $suggestedId, int $approvedId, string $status): void
    {
        $account = $user->accounts()->firstOrCreate(
            ['code' => '1000'],
            ['name' => 'Checking', 'type' => 'asset'],
        );
        $transaction = $user->transactions()->create([
            'account_id' => $account->id,
            'transacted_at' => today(),
            'description' => 'Fixture transaction',
            'amount_cents' => -1000,
            'fingerprint' => hash('sha256', $status),
        ]);
        $user->suggestions()->create([
            'transaction_id' => $transaction->id,
            'suggested_category_id' => $suggestedId,
            'approved_category_id' => $approvedId,
            'confidence' => 90,
            'status' => $status,
        ]);
    }
}

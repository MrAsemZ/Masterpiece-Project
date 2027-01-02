<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Tax\FederalTaxEstimator;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

final class FederalTaxPreviewTest extends TestCase
{
    use DatabaseTransactions, WithPaidBookkeeping;

    private const QUERY = '?year=2026&scenario=single_business_2026';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('rasinmvp_test', DB::connection()->selectOne('SELECT DATABASE() AS current_db')->current_db);
        $this->travelTo(now('UTC')->setDate(2026, 12, 11));
        $this->seed(CategorySeeder::class);
        $this->customer = $this->customer();
        $this->actingAs($this->customer);
    }

    public function test_six_real_postings_reconcile_with_the_preview_and_category_confirmation(): void
    {
        $custom = $this->postJson('/api/categories', ['name' => 'Studio cost', 'kind' => 'expense'])
            ->assertCreated()->json('category.id');
        foreach ([
            [6_000_000, 'Service income'], [-950_000, 'Software & subscriptions'], [-100_000, 'Meals'],
            [-50_000, $custom], [-200_000, "Owner's draw"], [-300_000, 'Income tax payment'],
        ] as [$amount, $category]) {
            $this->postApproved($amount, $category);
        }

        $payment = $this->postJson('/api/tax-payments', [
            'amount_cents' => 300_000, 'paid_on' => '2026-09-15', 'tax_year' => 2026,
        ])->assertCreated()->json('payment');

        $defaultDashboard = $this->getJson('/api/dashboard?year=2026')->assertOk()
            ->assertJsonPath('onboarding.estimate_ready', false)->assertJsonPath('totals.net_profit_cents', 4_900_000)->json();
        $defaultChart = $this->getJson('/api/chart-of-accounts?year=2026')->assertOk()
            ->assertJsonPath('deductible_expenses_cents', null)->assertJsonPath('expenses_cents', 1_100_000)->json();
        $defaultTax = $this->getJson('/api/tax-estimate?year=2026')->assertOk()
            ->assertJsonPath('is_placeholder', true)->json();
        $audit = AuditLog::count();

        $estimate = $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()->assertExactJson([
            'profile' => ['tax_year' => 2026, 'filing_status' => 'single', 'jurisdiction' => 'US federal'],
            'payments' => [$payment],
            'estimate' => [
                'approved_transaction_count' => 6, 'net_business_profit_cents' => 5_000_000,
                'deductible_expenses_cents' => 1_000_000, 'self_employment_tax_cents' => 706_478,
                'self_employment_tax_deduction_cents' => 353_239, 'standard_deduction_cents' => 1_610_000,
                'taxable_income_cents' => 3_036_761, 'federal_income_tax_cents' => 339_611,
                'total_tax_cents' => 1_046_089, 'recorded_payments_cents' => 300_000,
                'remaining_tax_cents' => 746_089, 'next_payment' => null,
            ],
            'is_placeholder' => false,
        ])->json();
        $this->assertSame($estimate, app(FederalTaxEstimator::class)->estimate($this->customer, 2026));

        $expectedDashboard = $defaultDashboard;
        $expectedDashboard['onboarding']['estimate_ready'] = true;
        $expectedChart = $defaultChart;
        $expectedChart['deductible_expenses_cents'] = 1_000_000;
        $this->getJson('/api/dashboard'.self::QUERY)->assertExactJson($expectedDashboard);
        $this->getJson('/api/chart-of-accounts'.self::QUERY)->assertExactJson($expectedChart);
        $this->assertSame($audit, AuditLog::count());

        $this->patchJson("/api/categories/$custom", ['is_reviewed' => true, 'deductible_percentage' => 100])->assertOk();
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.net_business_profit_cents', 4_950_000)
            ->assertJsonPath('estimate.total_tax_cents', 1_033_447)
            ->assertJsonPath('estimate.remaining_tax_cents', 733_447);
        $expectedChart['deductible_expenses_cents'] = 1_050_000;
        $this->getJson('/api/dashboard'.self::QUERY)->assertExactJson($expectedDashboard);
        $this->getJson('/api/chart-of-accounts'.self::QUERY)->assertExactJson($expectedChart);
        $this->getJson('/api/dashboard?year=2026')->assertExactJson($defaultDashboard);
        $this->getJson('/api/chart-of-accounts?year=2026')->assertExactJson($defaultChart);
        $this->getJson('/api/tax-estimate?year=2026')->assertExactJson($defaultTax);
        $this->assertDatabaseCount('journal_entries', 6);
        $this->assertDatabaseCount('journal_lines', 12);
        $this->assertDatabaseCount('tax_payments', 1);
    }

    public function test_preview_parameters_are_explicit_on_all_three_routes(): void
    {
        foreach (['tax-estimate', 'dashboard', 'chart-of-accounts'] as $route) {
            $path = "/api/$route";
            $this->getJson($path.'?year=2027')->assertOk();
            $this->getJson($path.'?year=2026&scenario=other')->assertUnprocessable()->assertJsonValidationErrors('scenario');
            $this->getJson($path.'?scenario=single_business_2026')->assertUnprocessable()->assertJsonValidationErrors('year');
            $this->getJson($path.'?year=2027&scenario=single_business_2026')->assertUnprocessable()->assertJsonValidationErrors('year');
            $this->getJson($path.'?year=2026&scenario[]=single_business_2026')->assertUnprocessable()->assertJsonValidationErrors('scenario');
        }

        $this->getJson('/api/tax-payments?year=2027')->assertOk();
    }

    public function test_empty_equity_only_loss_and_real_zero_are_distinct(): void
    {
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()->assertJsonPath('estimate', null);
        $this->postApproved(-100, "Owner's draw");
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()->assertJsonPath('estimate', null);
        $this->getJson('/api/dashboard'.self::QUERY)->assertOk()->assertJsonPath('onboarding.estimate_ready', false);
        $this->getJson('/api/chart-of-accounts'.self::QUERY)->assertOk()->assertJsonPath('deductible_expenses_cents', null);

        $this->postApproved(-2_000, 'Software & subscriptions');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.net_business_profit_cents', -2_000)->assertJsonPath('estimate.total_tax_cents', 0);
        $this->postApproved(2_000, 'Service income');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.net_business_profit_cents', 0)->assertJsonPath('estimate.total_tax_cents', 0);
        $this->getJson('/api/dashboard'.self::QUERY)->assertOk()->assertJsonPath('onboarding.estimate_ready', true);

        $this->postApproved(200_000, 'Service income', '2026-12-12');
        $this->pending(500, '2026-12-13');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.approved_transaction_count', 3)
            ->assertJsonPath('estimate.net_business_profit_cents', 0);
    }

    public function test_payment_year_date_owner_and_order_use_one_snapshot(): void
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 15));
        $this->postApproved(10_000, 'Service income', '2026-12-31');
        $this->postApproved(100_000, 'Service income', '2027-01-01');
        $this->postApproved(99_000, 'Service income', '2025-12-31');
        $this->pending(200, '2027-01-01');
        $keeper = $this->customer->taxPayments()->create(['tax_year' => 2026, 'paid_on' => '2027-01-15', 'amount_cents' => 100]);
        $duplicateValue = $this->customer->taxPayments()->create(['tax_year' => 2026, 'paid_on' => '2027-01-15', 'amount_cents' => 100]);
        $future = $this->customer->taxPayments()->create(['tax_year' => 2026, 'paid_on' => '2027-01-16', 'amount_cents' => 800]);
        $this->customer->taxPayments()->create(['tax_year' => 2027, 'paid_on' => '2027-01-14', 'amount_cents' => 900]);
        $other = User::factory()->create();
        $other->taxPayments()->create(['tax_year' => 2026, 'paid_on' => '2026-12-31', 'amount_cents' => 700]);

        DB::enableQueryLog();
        try {
            $response = $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
                ->assertJsonPath('estimate.approved_transaction_count', 1)
                ->assertJsonPath('estimate.net_business_profit_cents', 10_000)
                ->assertJsonPath('estimate.recorded_payments_cents', 200)
                ->assertJsonPath('estimate.remaining_tax_cents', 0);
            $paymentQueries = array_filter(DB::getQueryLog(), fn ($entry) => str_contains($entry['query'], 'tax_payments'));
            $this->assertCount(1, $paymentQueries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame([$future->id, $duplicateValue->id, $keeper->id], array_column($response->json('payments'), 'id'));
    }

    public function test_pending_corrections_and_unsupported_costs_block_the_preview(): void
    {
        $pending = $this->pending(200);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertConflict()->assertJsonPath(
            'message', 'Resolve pending transactions in this tax period before estimating.',
        );
        $pending->update(['bank_feed_state' => 'removed']);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()->assertJsonPath('estimate', null);

        $row = $this->postApproved(-200, 'Vehicle expense');
        foreach (['tax-estimate', 'dashboard', 'chart-of-accounts'] as $route) {
            $this->getJson("/api/$route".self::QUERY)->assertConflict()
                ->assertJsonPath('message', 'Vehicle expenses require separate tax review.');
        }
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.net_profit_cents', -200);
        $this->getJson('/api/chart-of-accounts?year=2026')->assertOk();
        $this->getJson('/api/tax-payments?year=2026')->assertOk();

        $row->update(['bank_feed_state' => 'needs_attention']);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertConflict()
            ->assertJsonPath('message', 'A posted bank transaction changed. Reconcile it before using these figures.');
    }

    public function test_legacy_and_duplicate_journals_fail_closed(): void
    {
        $incomplete = $this->pending(500);
        $incomplete->update(['status' => 'approved', 'category_id' => $this->category('Service income')->id]);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertConflict();

        $incomplete->update(['transacted_at' => '2025-12-31']);
        $row = $this->postApproved(500, 'Service income');
        $entry = $row->journalEntries()->sole();
        $row->journalEntries()->create($entry->only(['user_id', 'posted_at', 'description']));
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertConflict();
        $this->assertDatabaseCount('journal_entries', 2);
    }

    public function test_combined_preview_stops_above_the_supported_income_boundary(): void
    {
        $this->postApproved(21_656_742, 'Service income');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertConflict()
            ->assertJsonPath('message', 'Net self-employment earnings exceed the supported Medicare threshold.');
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.revenue_cents', 21_656_742);
    }

    public function test_meals_group_before_rounding_and_unreviewed_percentages_do_not_count(): void
    {
        $id = $this->postJson('/api/categories', ['name' => 'Unconfirmed', 'kind' => 'expense'])
            ->assertCreated()->json('category.id');
        Category::findOrFail($id)->update(['deductible_percentage' => 90]);
        $this->postApproved(-400, $id);
        $this->postApproved(-1, 'Meals');
        $this->postApproved(-1, 'Meals');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.deductible_expenses_cents', 1);

        $meals = $this->category('Meals');
        $this->postApproved(-100, 'Meals');
        $meals->update(['deductible_percentage' => 80]);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.deductible_expenses_cents', 51);
        $meals->update(['deductible_percentage' => 25]);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()
            ->assertJsonPath('estimate.deductible_expenses_cents', 26);
    }

    public function test_preview_is_customer_scoped_and_inaccessible_during_legacy_impersonation(): void
    {
        $this->postApproved(900, 'Service income');
        $other = $this->customer();
        $this->actingAs($other);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertOk()->assertJsonPath('estimate', null);
        foreach (['suspended_at', 'anonymized_at'] as $blockedField) {
            Auth::forgetGuards();
            $this->actingAs(User::factory()->create([$blockedField => now()]));
            $this->getJson('/api/tax-estimate'.self::QUERY)->assertForbidden();
        }

        Auth::forgetGuards();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($admin, 'web');
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertForbidden();
        $this->flushSession();
        Auth::forgetGuards();
        $this->actingAs($this->customer, 'web')->withSession(['admin_impersonator_id' => $admin->id]);
        $this->getJson('/api/tax-estimate'.self::QUERY)->assertForbidden()->assertJsonPath('message', 'Customer impersonation is paused.');
        $this->postJson('/api/tax-payments', ['amount_cents' => 100, 'tax_year' => 2026, 'paid_on' => '2026-09-15'])
            ->assertForbidden();
        $this->assertDatabaseCount('tax_payments', 0);
    }

    private function customer(): User
    {
        $value = Str::random(32);

        return app(CreateNewUser::class)->create([
            'name' => 'Example Owner', 'business_name' => 'Example Studio',
            'email' => Str::uuid().'@example.test',
            'password' => $value, 'password_confirmation' => $value,
        ]);
    }

    private function pending(int $cents, string $date = '2026-04-02'): Transaction
    {
        return $this->customer->transactions()->create([
            'account_id' => $this->customer->accounts()->where('code', '1000')->sole()->id,
            'transacted_at' => $date, 'amount_cents' => $cents,
            'description' => 'Example movement', 'fingerprint' => hash('sha256', Str::uuid()),
            'status' => 'pending',
        ]);
    }

    private function category(string $name): Category
    {
        return Category::whereNull('user_id')->where('name', $name)->sole();
    }

    private function postApproved(int $amount, int|string $category, string $date = '2026-04-02'): Transaction
    {
        $row = $this->pending($amount, $date);
        $categoryId = is_int($category) ? $category : $this->category($category)->id;
        $this->postJson("/api/review-queue/{$row->id}/approve", ['revision' => $this->revision($row), 'category_id' => $categoryId])->assertOk();

        return $row->fresh();
    }
}

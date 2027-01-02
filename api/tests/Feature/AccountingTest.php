<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use App\Services\CustomCategoryCreator;
use App\Services\Review\CustomerReview;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use DatabaseTransactions, WithPaidBookkeeping;

    private User $customer;
    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('rasinmvp_test', DB::connection()->getDatabaseName());
        $this->travelTo(now()->setDate(2026, 5, 20));
        $this->seed(CategorySeeder::class);
        $this->customer = $this->customer();
        $this->bank = $this->account('1000');
        $this->actingAs($this->customer);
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

    private function account(string $code): Account
    {
        return $this->customer->accounts()->where('code', $code)->sole();
    }

    private function category(string $name): Category
    {
        return Category::whereNull('user_id')->where('name', $name)->sole();
    }

    private function pending(int $cents, string $date = '2026-02-04', ?Account $account = null): Transaction
    {
        return $this->customer->transactions()->create([
            'account_id' => ($account ?? $this->bank)->id,
            'transacted_at' => $date, 'amount_cents' => $cents,
            'description' => 'Example movement', 'fingerprint' => hash('sha256', Str::uuid()),
            'status' => 'pending',
        ]);
    }

    private function suggest(Transaction $row, Category $category, int $confidence = 90): void
    {
        $row->suggestions()->create([
            'user_id' => $row->user_id, 'suggested_category_id' => $category->id,
            'confidence' => $confidence, 'status' => 'pending', 'source' => 'rule',
        ]);
    }

    private function approve(Transaction $row, Category $category): TestResponse
    {
        return $this->postJson("/api/review-queue/{$row->id}/approve", ['revision' => $this->revision($row), 'category_id' => $category->id]);
    }

    private function chart(int $year = 2026): array
    {
        $chart = $this->getJson("/api/chart-of-accounts?year=$year")->assertOk()->json();
        $this->assertNull($chart['deductible_expenses_cents']);
        foreach ($chart['groups'] as $group) {
            $this->assertSame(array_sum(array_column($group['accounts'], 'balance_cents')), $group['total_cents']);
        }

        return $chart;
    }

    private function balances(array $chart): array
    {
        return collect($chart['groups'])->flatMap(fn ($group) => $group['accounts'])
            ->pluck('balance_cents', 'code')->all();
    }

    public function test_six_approved_movements_reconcile_through_both_reports_and_category_confirmation(): void
    {
        $custom = app(CustomCategoryCreator::class)->create($this->customer, 'Studio cost', 'expense', 'ai');
        $rows = [
            [6000000, $this->category('Service income'), '2026-01-05'],
            [-950000, $this->category('Software & subscriptions'), '2026-02-10'],
            [-100000, $this->category('Meals'), '2026-02-21'],
            [-50000, $custom, '2026-04-02'],
            [-200000, $this->category("Owner's draw"), '2026-04-03'],
            [-300000, $this->category('Income tax payment'), '2026-04-04'],
        ];

        foreach ($rows as [$amount, $category, $date]) {
            $row = $this->pending($amount, $date);
            $this->suggest($row, $category);
            $before = AuditLog::count();
            $this->approve($row, $category)->assertOk()->assertJsonPath('transaction.status', 'approved');
            $this->assertSame($before + 5, AuditLog::count());
            $entry = $row->journalEntries()->sole();
            $this->assertSame($date, $entry->posted_at->toDateString());
            $this->assertSame($this->customer->id, $entry->user_id);
            $lines = $entry->lines;
            $this->assertCount(2, $lines);
            $source = $lines->sole('account_id', $this->bank->id);
            $counter = $lines->sole('account_id', $this->account($category->account_code ?? '3000')->id);
            $this->assertSame([max($amount, 0), max(-$amount, 0)], [$source->debit_cents, $source->credit_cents]);
            $this->assertSame([$source->credit_cents, $source->debit_cents], [$counter->debit_cents, $counter->credit_cents]);
        }

        $this->assertDatabaseCount('journal_entries', 6);
        $this->assertDatabaseCount('journal_lines', 12);
        $this->assertDatabaseCount('tax_payments', 0);
        $this->assertSame(7600000, (int) JournalLine::sum('debit_cents'));
        $this->assertSame(7600000, (int) JournalLine::sum('credit_cents'));

        $before = AuditLog::count();
        $dashboard = $this->getJson('/api/dashboard?year=2026')->assertOk()
            ->assertJsonPath('onboarding.estimate_ready', false)->assertJsonPath('next_tax_payment', null)
            ->assertJsonPath('totals.tax_set_aside_cents', null)->assertJsonPath('totals.revenue_cents', 6000000)
            ->assertJsonPath('totals.expenses_cents', 1100000)->assertJsonPath('totals.net_profit_cents', 4900000)
            ->json();
        $months = array_column($dashboard['monthly_profit'], 'net_profit_cents', 'month');
        $this->assertSame([
            '2026-01' => 6000000, '2026-02' => -1050000, '2026-03' => 0, '2026-04' => -50000, '2026-05' => 0,
        ], $months);
        $this->assertSame(4900000, array_sum($months));

        $chart = $this->chart();
        $this->assertSame(6000000, $chart['revenue_cents']);
        $this->assertSame(1100000, $chart['expenses_cents']);
        $this->assertSame(4900000, $chart['revenue_cents'] - $chart['expenses_cents']);
        $this->assertSame(4400000, $this->balances($chart)['1000']);
        $this->assertSame(-500000, $this->balances($chart)['3000']);
        $groups = array_column($chart['groups'], 'total_cents', 'type');
        $this->assertSame($groups['asset'], $groups['liability'] + $groups['equity'] + array_sum($months));
        $this->assertSame($before, AuditLog::count());

        $this->patchJson("/api/categories/{$custom->id}", ['is_reviewed' => true, 'deductible_percentage' => 100])->assertOk();
        $this->assertSame($chart, $this->chart());
        $this->assertSame($dashboard, $this->getJson('/api/dashboard?year=2026')->assertOk()->json());
        $this->assertDatabaseCount('journal_entries', 6);
    }

    public function test_card_purchase_uses_final_choice_preserves_suggestion_and_rejects_repeat_approval(): void
    {
        $card = $this->account('2000');
        $row = $this->pending(-20001, account: $card);
        $this->suggest($row, $this->category('Meals'));
        $supplies = $this->category('Supplies');
        $this->approve($row, $supplies)->assertOk();
        $suggestion = $row->suggestions()->sole();
        $this->assertSame('approved', $suggestion->status);
        $this->assertSame($this->category('Meals')->id, $suggestion->suggested_category_id);
        $this->assertSame(90, $suggestion->confidence);
        $this->assertSame($supplies->id, $suggestion->approved_category_id);
        $before = AuditLog::count();
        $this->approve($row, $supplies)->assertConflict();
        app(ApprovalPosting::class)->post($row->fresh());
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->assertSame($before, AuditLog::count());
        $balances = $this->balances($this->chart());
        $this->assertSame(20001, $balances['2000']);
        $this->assertSame(20001, $balances[$supplies->account_code]);
        $this->assertSame(0, $balances['1000']);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals.net_profit_cents', -20001);
    }

    public function test_bulk_excludes_unsupported_purchases_and_rolls_back_changed_batches(): void
    {
        $travel = $this->category('Travel');
        $income = $this->pending(12345);
        $cost = $this->pending(-543);
        $refund = $this->pending(567);
        $low = $this->pending(-111);
        $bankChange = $this->pending(-112);
        $bankChange->update(['bank_feed_state' => 'needs_attention']);
        $this->suggest($income, $this->category('Service income'));
        $this->suggest($cost, $this->category('Meals'));
        $this->suggest($refund, $travel);
        $this->suggest($low, $travel, 89);
        $this->suggest($bankChange, $travel);
        $this->patchJson("/api/review-queue/{$cost->id}/category", ['category_id' => $travel->id])->assertOk();

        $candidates = $this->getJson('/api/review-queue?bulk_eligible=1&per_page=100')->assertOk()->json('data');
        $this->assertSame([$low->id, $cost->id, $income->id], array_column(array_column($candidates, 'transaction'), 'id'));
        $this->assertSame($travel->id, $candidates[1]['transaction']['category_id']);

        $before = AuditLog::count();
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$cost->id, $income->id, $refund->id]))->assertConflict();
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertSame($before, AuditLog::count());
        $this->postJson('/api/review-queue/approve-bulk',
            $this->bulkRequest([$cost->id, $income->id, $low->id, $bankChange->id]) + ['minimum_confidence' => 90])->assertConflict();
        $body = $this->bulkRequest([$cost->id, $income->id]) + ['minimum_confidence' => 90];
        $this->postJson('/api/review-queue/approve-bulk', $body)->assertOk()->assertExactJson([
            'approved_transaction_ids' => [$cost->id, $income->id],
            'skipped_transaction_ids' => [],
        ]);
        $this->postJson('/api/review-queue/approve-bulk', $body)->assertConflict();
        $this->assertSame($before + 10, AuditLog::count());
        $this->assertSame('pending', $refund->fresh()->status);
        $this->assertSame('pending', $refund->suggestions()->sole()->status);
        $this->assertSame('pending', $bankChange->fresh()->status);
        $this->assertSame('pending', $bankChange->suggestions()->sole()->status);
        $this->assertSame($travel->id, $cost->fresh()->category_id);
        $this->assertDatabaseCount('journal_entries', 2);
        $this->assertDatabaseCount('journal_lines', 4);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('pending_review_count', 3)
            ->assertJsonPath('totals.net_profit_cents', 11802);
    }

    public function test_periods_include_historical_balances_and_exclude_future_and_pending_rows(): void
    {
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('state', 'new')
            ->assertJsonPath('totals', null)->assertJsonPath('monthly_profit', []);
        $this->assertSame(0, $this->balances($this->chart())['1000']);
        $this->pending(88888);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('state', 'active')
            ->assertJsonPath('totals', null)->assertJsonPath('pending_review_count', 1);
        $this->assertDatabaseCount('journal_entries', 0);

        $income = $this->category('Service income');
        $ads = $this->category('Advertising');
        $this->approve($this->pending(2000, '2024-02-29'), $income)->assertOk();
        $this->approve($this->pending(-200, '2025-12-31', $this->account('2000')), $ads)->assertOk();
        $this->approve($this->pending(1000, '2026-01-01'), $income)->assertOk();
        $this->approve($this->pending(-1000, '2026-05-20'), $ads)->assertOk();
        $this->approve($this->pending(100, '2026-05-21'), $income)->assertOk();

        $this->account($ads->account_code)->update(['is_active' => false]);
        $this->getJson('/api/dashboard?year=2024')->assertOk()->assertJsonCount(12, 'monthly_profit')
            ->assertJsonPath('monthly_profit.1.net_profit_cents', 2000);
        $this->getJson('/api/dashboard?year=2025')->assertOk()->assertJsonPath('monthly_profit.11.net_profit_cents', -200);
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.net_profit_cents', 0)
            ->assertJsonPath('totals.revenue_cents', 1000)->assertJsonPath('totals.expenses_cents', 1000);
        $this->getJson('/api/dashboard?year=2027')->assertOk()->assertJsonPath('totals', null);
        $balances = $this->balances($this->chart());
        $this->assertSame(2000, $balances['1000']);
        $this->assertSame(200, $balances['2000']);
        $this->assertSame(1000, $balances[$ads->account_code]);
        $this->assertSame(1000, $balances[$income->account_code]);
        $this->assertSame(0, $this->balances($this->chart(2024))['2000']);
    }

    public function test_unresolved_classifications_and_zero_amounts_remain_pending(): void
    {
        $excluded = app(CustomCategoryCreator::class)->create($this->customer, 'Internal transfer', 'excluded');
        $cases = [
            [$this->pending(0), $this->category('Meals')],
            [$this->pending(2000), $this->category('Meals')],
            [$this->pending(-2000), $this->category('Service income')],
            [$this->pending(2000, account: $this->account('2000')), $this->category('Service income')],
            [$this->pending(2000), $this->category("Owner's draw")],
            [$this->pending(-5432), $excluded],
        ];
        $before = AuditLog::count();
        foreach ($cases as [$row, $category]) {
            $this->approve($row, $category)->assertUnprocessable()->assertJsonValidationErrors('category_id');
            $this->assertSame('pending', $row->fresh()->status);
        }
        $this->assertSame($before, AuditLog::count());
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_reports_batch_reads_and_issue_no_writes_as_more_entries_are_added(): void
    {
        $this->customer->forceFill(['last_active_at' => now()])->save();
        $cost = $this->category('Meals');
        $this->approve($this->pending(-201), $cost)->assertOk();
        $readCount = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->getJson('/api/dashboard')->assertOk();
                $this->getJson('/api/chart-of-accounts')->assertOk();
                $queries = DB::getQueryLog();
                foreach ($queries as $query) {
                    $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace)\b/i', $query['query']);
                }

                return count($queries);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $initial = $readCount();
        for ($i = 0; $i < 12; $i++) {
            $this->approve($this->pending(-250), $cost)->assertOk();
        }
        $this->assertSame($initial, $readCount());
    }

    public function test_missing_and_ambiguous_accounts_fail_without_creating_or_repairing_accounts(): void
    {
        $row = $this->pending(-299);
        $meals = $this->category('Meals');
        $account = $this->account($meals->account_code);
        $account->update(['is_active' => false]);
        $count = Account::count();
        $this->approve($row, $meals)->assertConflict();
        $this->assertSame($count, Account::count());

        $account->update(['is_active' => true]);
        $this->customer->accounts()->create([
            'category_id' => $meals->id, 'code' => '6999', 'type' => 'expense', 'name' => 'Ambiguous',
        ]);
        $this->approve($row, $meals)->assertConflict();
        $this->assertSame('pending', $row->fresh()->status);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_explicit_transfer_repayment_and_split_descriptions_cannot_be_forced_into_profit(): void
    {
        $labels = [
            'Internal transfer to savings', 'Credit card payment', 'Loan principal', 'Mixed-use phone bill',
            'Capital equipment', 'Owner contribution', 'Stripe payout', 'Processor settlement', 'Vendor refund',
        ];
        foreach ($labels as $label) {
            $deposit = in_array($label, ['Owner contribution', 'Stripe payout', 'Processor settlement', 'Vendor refund'], true);
            $row = $this->pending($deposit ? 10000 : -10000);
            $row->update(['description' => $label]);
            $this->approve($row, $this->category($deposit ? 'Service income' : 'Supplies'))->assertUnprocessable();
            $this->assertSame('pending', $row->fresh()->status);
        }
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_a_mismatched_suggestion_owner_cannot_be_updated_on_approval(): void
    {
        $row = $this->pending(100);
        $category = $this->category('Service income');
        $this->suggest($row, $category);
        $row->suggestions()->sole()->update(['user_id' => $this->customer()->id]);
        $before = AuditLog::count();
        $this->approve($row, $category)->assertConflict();
        $this->assertSame('pending', $row->fresh()->status);
        $this->assertSame('pending', $row->suggestions()->sole()->status);
        $this->assertSame($before, AuditLog::count());
    }

    public function test_failed_second_line_rolls_back_the_whole_batch_including_audit(): void
    {
        $first = $this->pending(-2500);
        $second = $this->pending(-1000);
        $this->suggest($first, $this->category('Supplies'));
        $this->suggest($second, $this->category('Meals'));
        $before = AuditLog::count();
        $attempts = 0;
        JournalLine::creating(function () use (&$attempts) {
            if (++$attempts === 4) {
                throw new RuntimeException('Simulated second line failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$first->id, $second->id]));
            $this->fail('Expected the second journal write to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated second line failure', $e->getMessage());
        }

        $this->assertSame(4, $attempts);
        foreach ([$first, $second] as $row) {
            $this->assertSame('pending', $row->fresh()->status);
            $this->assertNull($row->fresh()->category_id);
            $this->assertSame('pending', $row->suggestions()->sole()->status);
        }
        $this->assertSame($before, AuditLog::count());
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_lines', 0);
    }

    public function test_concurrent_approval_contends_for_the_source_lock_and_retry_cannot_duplicate(): void
    {
        $row = $this->pending(-100);
        $category = $this->category('Meals');
        $original = DB::getDefaultConnection();
        $config = DB::connection()->getConfig();
        $this->assertSame('rasinmvp_test', $config['database']);
        config(['database.connections.contender' => $config]);
        $contender = DB::connection('contender');
        $this->assertSame('rasinmvp_test', $contender->selectOne('SELECT DATABASE() AS db')->db);
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $blocked = false;
        $lockingRead = false;
        DB::listen(function ($event) use (&$lockingRead, $original) {
            if ($event->connectionName === $original && str_contains($event->sql, 'from `transactions`')
                && str_contains(strtolower($event->sql), 'for update')) {
                $lockingRead = true;
            }
        });

        // A second MySQL connection attempts approval while the first holds its source lock.
        // Neither connection has to commit test fixtures or leave accounting rows behind.
        Transaction::updating(function () use ($original, $row, $category, &$blocked, &$lockingRead) {
            $this->assertTrue($lockingRead);
            DB::setDefaultConnection('contender');
            try {
                $otherSession = $this->customer->setConnection('contender');
                app(CustomerReview::class)->approve($otherSession, $row->id, $category->id, $this->revision($row));
            } catch (QueryException $e) {
                $this->assertSame(1205, $e->errorInfo[1]);
                $this->assertStringContainsString('for update', strtolower($e->getSql()));
                $blocked = true;
            } finally {
                $this->customer->setConnection($original);
                DB::setDefaultConnection($original);
            }
        });
        try {
            $this->approve($row, $category)->assertOk();
        } finally {
            DB::purge('contender');
        }

        $this->assertTrue($blocked);
        $this->approve($row, $category)->assertConflict();
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertDatabaseCount('journal_lines', 2);
    }

    public static function brokenBooks(): array
    {
        return array_map(fn ($value) => [$value], [
            'missing', 'single line', 'duplicate', 'wrong amount', 'wrong category', 'wrong date',
            'unbalanced', 'foreign line', 'orphan', 'pending', 'bank change',
        ]);
    }

    #[DataProvider('brokenBooks')]
    public function test_incomplete_or_invalid_journals_block_reports_without_repairs(string $fault): void
    {
        $row = $this->pending(-100);
        $meals = $this->category('Meals');
        $row->update([
            'status' => $fault === 'pending' ? 'pending' : 'approved',
            'category_id' => $meals->id,
            'bank_feed_state' => $fault === 'bank change' ? 'needs_attention' : null,
        ]);

        $counter = match ($fault) {
            'foreign line' => $this->customer()->accounts()->where('code', $meals->account_code)->sole(),
            'wrong category' => $this->account('5000'),
            default => $this->account($meals->account_code),
        };

        $count = match ($fault) {
            'missing' => 0, 'duplicate' => 2, default => 1,
        };
        for ($i = 0; $i < $count; $i++) {
            $entry = $this->customer->journalEntries()->create([
                'transaction_id' => $fault === 'orphan' ? null : $row->id,
                'posted_at' => $fault === 'wrong date' ? '2025-12-31' : $row->transacted_at,
                'description' => $row->description,
            ]);
            $amount = $fault === 'wrong amount' ? 200 : 100;
            $entry->lines()->create(['account_id' => $this->bank->id, 'credit_cents' => $amount]);
            if ($fault !== 'single line') {
                $entry->lines()->create(['account_id' => $counter->id, 'debit_cents' => $fault === 'unbalanced' ? 50 : $amount]);
            }
        }

        $before = [AuditLog::count(), JournalEntry::count(), JournalLine::count()];
        $this->getJson('/api/dashboard')->assertConflict();
        $this->getJson('/api/chart-of-accounts')->assertConflict();
        if ($fault === 'pending') {
            $this->approve($row, $meals)->assertConflict();
            $this->assertSame('pending', $row->fresh()->status);
        }
        $this->assertSame($before, [AuditLog::count(), JournalEntry::count(), JournalLine::count()]);
    }

    public function test_prior_missing_coverage_only_blocks_affected_period_and_cumulative_balances(): void
    {
        $row = $this->pending(-50, '2025-12-31');
        $row->update(['status' => 'approved', 'category_id' => $this->category('Meals')->id]);
        $this->approve($this->pending(3300), $this->category('Service income'))->assertOk();
        $this->getJson('/api/dashboard?year=2025')->assertConflict();
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.net_profit_cents', 3300);
        $this->getJson('/api/chart-of-accounts?year=2026')->assertConflict();
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_internal_retries_refuse_historical_backfill_and_corrupted_existing_lines(): void
    {
        $row = $this->pending(-789);
        $row->update(['status' => 'approved', 'category_id' => $this->category('Meals')->id]);
        foreach ([0, 1, 2] as $existing) {
            if ($existing > 0) {
                $row->journalEntries()->create([
                    'user_id' => $this->customer->id, 'posted_at' => $row->transacted_at, 'description' => 'Incomplete',
                ]);
            }
            $before = AuditLog::count();
            try {
                app(ApprovalPosting::class)->post($row->fresh());
                $this->fail('Expected an integrity conflict.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
            $this->assertDatabaseCount('journal_entries', $existing);
            $this->assertDatabaseCount('journal_lines', 0);
            $this->assertSame($before, AuditLog::count());
        }
    }

    public function test_foreign_sources_and_categories_cannot_cross_the_customer_boundary(): void
    {
        $other = $this->customer();
        $foreign = $other->accounts()->where('code', '1000')->sole();
        $private = app(CustomCategoryCreator::class)->create($other, 'Private cost', 'expense');
        $bad = $this->pending(-123, account: $foreign);
        $row = $this->pending(-333);
        $before = AuditLog::count();
        $this->approve($bad, $this->category('Meals'))->assertNotFound();
        $this->approve($row, $private)->assertNotFound();
        $this->actingAs($other);
        $this->approve($row, $this->category('Meals'))->assertNotFound();
        $this->assertSame($before, AuditLog::count());
        $this->assertDatabaseCount('journal_entries', 0);
        $this->actingAs($this->customer);
        $this->approve($row, $this->category('Meals'))->assertOk();
        $this->actingAs($other);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals', null);
        $this->assertSame(0, $this->balances($this->chart())['1000']);
    }

    public function test_admin_suspended_closed_and_impersonated_sessions_cannot_post(): void
    {
        $row = $this->pending(-300);
        $category = $this->category('Meals');
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $this->approve($row, $category)->assertForbidden();
        $this->getJson('/api/chart-of-accounts')->assertForbidden();
        foreach (['suspended_at', 'anonymized_at'] as $field) {
            Auth::forgetGuards();
            $blocked = User::factory()->create([$field => now()]);
            $this->actingAs($blocked);
            $this->approve($row, $category)->assertForbidden();
            $this->getJson('/api/dashboard')->assertForbidden();
        }
        Auth::forgetGuards();
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($this->customer, 'web')
            ->withSession(['admin_impersonator_id' => $admin->id]);
        $before = AuditLog::count();
        $this->getJson('/api/chart-of-accounts')->assertForbidden();
        $this->approve($row, $category)->assertForbidden();
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$row->id]))->assertForbidden();
        $this->assertSame($before, AuditLog::count());
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_cents_near_integer_limits_never_overflow_or_round_into_inexact_json(): void
    {
        $income = $this->category('Service income');
        $this->approve($this->pending(PHP_INT_MIN), $this->category('Meals'))->assertConflict();
        $this->approve($this->pending(PHP_INT_MAX), $income)->assertConflict();
        $this->approve($this->pending(9007199254740991), $income)->assertOk();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals.net_profit_cents', 9007199254740991);
        $this->approve($this->pending(1), $income)->assertOk();
        $this->getJson('/api/dashboard')->assertConflict();
        $this->getJson('/api/chart-of-accounts')->assertConflict();
    }
}

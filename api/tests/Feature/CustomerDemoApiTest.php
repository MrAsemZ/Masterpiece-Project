<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class CustomerDemoApiTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_demo_dashboard_review_and_tax_keep_approval_posting_at_the_owner_boundary(): void
    {
        $this->seed(CategorySeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/dashboard?year=2026')->assertOk()
            ->assertJsonPath('state', 'new')->assertJsonPath('totals', null)
            ->assertJsonPath('period.from', '2026-01-01');
        $this->getJson('/api/tax-estimate?year=2026')->assertOk()
            ->assertJsonPath('estimate', null)->assertJsonPath('is_placeholder', true);
        $batch = $this->import($user);
        $rows = $user->transactions()->orderBy('id')->get();
        [$coffee, $unmatched, $income] = $rows->all();
        $meals = Category::where('name', 'Meals')->firstOrFail();
        $travel = Category::where('name', 'Travel')->firstOrFail();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('state', 'active')
            ->assertJsonPath('pending_review_count', 3)->assertJsonPath('onboarding.first_import', true);
        $this->getJson('/api/review-queue?confidence_band=high&per_page=1')->assertOk()
            ->assertJsonPath('counts', ['pending' => 3, 'reconciliation' => 0, 'excluded' => 0, 'low' => 1, 'medium' => 0, 'high' => 2])
            ->assertJsonPath('total', 2)->assertJsonPath('last_page', 2)
            ->assertJsonPath('data.0.suggestion.reason', 'Matched keyword: client payment.');
        $this->getJson('/api/review-queue?confidence_band=low')->assertOk()
            ->assertJsonPath('data.0.transaction.id', $unmatched->id)
            ->assertJsonPath('data.0.suggestion.category', null);

        $posting = $this->mock(ApprovalPosting::class);
        $posting->shouldReceive('post')->once()->withArgs(
            fn (Transaction $row) => $row->id === $coffee->id && $row->status === 'approved' && $row->category_id === $travel->id
        );
        $posting->shouldReceive('post')->once()->withArgs(fn (Transaction $row) => $row->id === $income->id);
        $posting->shouldReceive('dashboard')->andReturnNull();
        $before = AuditLog::count();
        $this->patchJson("/api/review-queue/{$coffee->id}/category", ['category_id' => $travel->id])
            ->assertOk()->assertJsonPath('transaction.status', 'pending')->assertJsonPath('transaction.category_id', $travel->id);
        $this->assertSame(++$before, AuditLog::count());
        $this->postJson("/api/review-queue/{$coffee->id}/approve", ['revision' => $this->revision($coffee), 'category_id' => $travel->id])
            ->assertOk()->assertJsonPath('transaction.status', 'approved')->assertJsonPath('transaction.category.name', 'Travel');
        $this->assertSame($before += 2, AuditLog::count());
        $this->assertDatabaseHas('suggestions', ['transaction_id' => $coffee->id, 'suggested_category_id' => $meals->id, 'approved_category_id' => $travel->id]);
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$coffee->id, $unmatched->id, $income->id]))
            ->assertConflict();
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$income->id]))
            ->assertOk()->assertExactJson([
                'approved_transaction_ids' => [$income->id],
                'skipped_transaction_ids' => [],
            ]);
        $this->assertSame($before += 2, AuditLog::count());
        $this->assertSame($income->suggestions()->first()->suggested_category_id, $income->suggestions()->first()->approved_category_id);
        $this->postJson("/api/review-queue/{$coffee->id}/approve", ['revision' => $this->revision($coffee), 'category_id' => $travel->id])->assertConflict();
        $this->assertSame($before, AuditLog::count());

        $this->getJson('/api/imports/'.$batch)->assertJsonPath('batch.pending_review_count', 1);
        $this->getJson('/api/dashboard')->assertJsonPath('onboarding.first_approval', true)->assertJsonPath('totals', null);
        $this->getJson('/api/tax-estimate?year=2026')->assertOk()->assertJsonPath('is_placeholder', true)
            ->assertJsonPath('estimate.deductible_expenses_cents', 0)->assertJsonPath('estimate.total_tax_cents', 0);
        $this->assertDatabaseCount('journal_entries', 0);

        $this->getJson('/api/transactions?status=approved&sort=amount_cents&direction=asc&per_page=1')
            ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.id', $coffee->id);
        $this->getJson("/api/transactions?category_id={$travel->id}&q=Starbucks&from=2026-11-20&to=2026-11-20")
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.merchant', 'Starbucks');
        $this->getJson('/api/transactions?category_id=uncategorized&to=2026-11-25')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $unmatched->id);
        $this->getJson('/api/transactions?from=2026-11-25&to=2026-11-20')->assertUnprocessable();

        $this->postJson("/api/review-queue/{$unmatched->id}/reject", ['suggestion_id' => $unmatched->suggestions()->first()->id])
            ->assertOk()->assertJsonPath('transaction.status', 'pending')->assertJsonPath('transaction.category', null);
        $this->assertSame($before + 1, AuditLog::count());
    }

    public function test_customer_ids_are_scoped_and_admins_are_excluded(): void
    {
        $this->seed(CategorySeeder::class);
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $batch = $this->import($owner);
        $transaction = $owner->transactions()->firstOrFail();
        $ownBatch = $this->import($viewer);
        $ownTransaction = $viewer->transactions()->firstOrFail();
        $otherCategory = app(\App\Services\CustomCategoryCreator::class)->create($owner, 'Private expense', 'expense');
        $category = Category::whereNull('user_id')->firstOrFail();

        $this->getJson('/api/imports/'.$batch)->assertNotFound();
        $this->getJson('/api/transactions?import_batch_id='.$batch)->assertNotFound();
        $this->getJson('/api/transactions?category_id='.$otherCategory->id)->assertNotFound();
        $this->getJson('/api/transactions?account_id='.$transaction->account_id)->assertNotFound();
        $this->getJson('/api/transactions?import_batch_id='.$ownBatch)->assertOk()->assertJsonPath('total', 3);
        $this->postJson("/api/review-queue/{$transaction->id}/approve", ['revision' => $this->revision($transaction), 'category_id' => $category->id])->assertNotFound();
        $this->postJson("/api/review-queue/{$ownTransaction->id}/approve", ['revision' => $this->revision($ownTransaction), 'category_id' => $otherCategory->id])->assertNotFound();
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest([$ownTransaction->id, $transaction->id]))->assertNotFound();
        $this->assertSame('pending', $ownTransaction->fresh()->status);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('counts.pending', 3);

        $auditCount = AuditLog::count();
        $this->actingAs($admin)->getJson('/api/transactions')->assertForbidden();
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_customer_reads_and_writes_are_blocked_for_a_legacy_impersonation_session(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($customer, 'web')
            ->withSession(['admin_impersonator_id' => $admin->id]);
        $auditCount = AuditLog::count();
        $this->getJson('/api/dashboard')->assertForbidden();
        $this->postJson('/api/review-queue/1/approve', ['category_id' => 1])->assertForbidden();
        $this->postJson('/api/categories', ['name' => 'Blocked', 'kind' => 'expense'])->assertForbidden();
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_customer_can_create_and_confirm_an_unreviewed_category(): void
    {
        $this->seed(CategorySeeder::class);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $private = app(\App\Services\CustomCategoryCreator::class)->create($other, 'Private expense', 'expense');
        $system = Category::whereNull('user_id')->firstOrFail();
        $baseline = AuditLog::count();

        $this->actingAs($user)->getJson('/api/categories')->assertOk()->assertJsonCount(18, 'data');
        $id = $this->postJson('/api/categories', ['name' => 'Custom expense', 'kind' => 'expense'])
            ->assertCreated()->assertJsonPath('category.created_by', 'user')
            ->assertJsonPath('category.deductible_percentage', 0)->assertJsonPath('category.is_reviewed', false)->json('category.id');
        $this->assertSame($baseline + 2, AuditLog::count());
        $this->patchJson("/api/categories/{$id}", ['is_reviewed' => true, 'deductible_percentage' => 45])
            ->assertOk()->assertJsonPath('category.is_reviewed', true)->assertJsonPath('category.deductible_percentage', 45);
        $this->assertSame($baseline + 3, AuditLog::count());
        $this->patchJson("/api/categories/{$id}", ['is_reviewed' => true, 'deductible_percentage' => 45])->assertOk();
        $this->patchJson('/api/categories/'.$private->id, ['is_reviewed' => true])->assertNotFound();
        $this->patchJson('/api/categories/'.$system->id, ['is_reviewed' => true])->assertForbidden();
        $this->assertSame($baseline + 3, AuditLog::count());
        $this->getJson('/api/accounts?importable=true')->assertOk()->assertJsonCount(0, 'data');
    }

    private function import(User $user): int
    {
        $account = $user->accounts()->create(['name' => 'Bank', 'code' => '1000', 'type' => 'asset']);
        $csv = "date,description,merchant,amount\n2026-11-20,Coffee,Starbucks,-5.90\n2026-11-21,Unknown,,-12\n2026-11-22,Client payment,,100\n";

        return $this->actingAs($user)->post('/api/imports', [
            'account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('demo.csv', $csv),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('batch.id');
    }
}

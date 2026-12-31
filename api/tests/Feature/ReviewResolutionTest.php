<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class ReviewResolutionTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_duplicate_resolution_preserves_history_and_can_be_reversed(): void
    {
        $user = $this->customer();
        $original = $this->importPurchase($user, '1000');
        $copy = $this->importPurchase($user, '2000');
        $path = "/api/review-queue/{$copy->id}/resolution";
        $stale = $this->revision($copy);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('data.0.duplicate_match.id', $original->id);
        $this->patchJson($path, ['action' => 'duplicate', 'revision' => $stale, 'duplicate_of_transaction_id' => $original->id])
            ->assertOk()->assertJsonPath('transaction.review_resolution', 'duplicate');
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('counts.pending', 1)
            ->assertJsonPath('data.0.possible_overlap', false);
        $this->getJson('/api/review-queue?resolution=excluded')->assertOk()->assertJsonPath('data.0.transaction.id', $copy->id);
        $this->getJson('/api/transactions')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonFragment(['review_resolution' => 'duplicate']);
        $this->assertDatabaseHas((new AuditLog())->getTable(), ['action' => 'model.updated', 'subject_id' => $copy->id]);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->patchJson($path, ['action' => 'restore', 'revision' => $stale])->assertConflict();
        $this->patchJson($path, ['action' => 'restore', 'revision' => $this->revision($copy)])
            ->assertOk()->assertJsonPath('transaction.review_resolution', null);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('counts.pending', 2);
    }

    public function test_wrong_csv_source_can_be_corrected_and_draw_posts_to_equity(): void
    {
        $user = $this->customer();
        $draw = $this->importPurchase($user, '2000', 'Owner withdrawal');
        $equity = $user->accounts()->where('code', '3000')->sole();
        $bank = $user->accounts()->where('code', '1000')->sole();
        $category = Category::where('name', "Owner's draw")->sole();
        $approve = "/api/review-queue/{$draw->id}/approve";
        $this->postJson($approve, ['category_id' => $category->id, 'revision' => $this->revision($draw)])
            ->assertUnprocessable();
        $this->patchJson("/api/review-queue/{$draw->id}/resolution", [
            'action' => 'reconciliation', 'revision' => $this->revision($draw),
        ])->assertOk();
        $this->patchJson("/api/review-queue/{$draw->id}/resolution", [
            'action' => 'change_source', 'account_id' => $bank->id, 'revision' => $this->revision($draw),
        ])->assertOk()->assertJsonPath('transaction.account_id', $bank->id)
            ->assertJsonPath('transaction.review_resolution', 'reconciliation');
        $this->importStatement($user, '2000', 'Owner withdrawal')->assertJsonPath('batch.skipped_rows', 1);
        $this->postJson($approve, ['category_id' => $category->id, 'revision' => $this->revision($draw)])
            ->assertOk()->assertJsonPath('transaction.review_resolution', null);
        $this->getJson('/api/review-queue?resolution=reconciliation')->assertOk()->assertJsonPath('total', 0);
        $lines = $draw->journalEntries()->sole()->lines()->get()->keyBy('account_id');
        $this->assertSame(4200, $lines[$bank->id]->credit_cents);
        $this->assertSame(4200, $lines[$equity->id]->debit_cents);
    }

    public function test_reconciliation_clears_active_review_but_preserves_unresolved_bookkeeping(): void
    {
        $user = $this->customer();
        $row = $this->importPurchase($user, '2000', 'Owner withdrawal');
        $this->patchJson("/api/review-queue/{$row->id}/resolution", [
            'action' => 'reconciliation', 'revision' => $this->revision($row),
        ])->assertOk()->assertJsonPath('transaction.review_resolution', 'reconciliation');
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('counts.pending', 0);
        $this->getJson('/api/review-queue?resolution=reconciliation')->assertOk()->assertJsonPath('data.0.transaction.id', $row->id);
        $this->assertTrue($user->transactions()->availableForReview()->whereKey($row->id)->exists());
        $this->assertDatabaseCount('journal_entries', 0);
        $draw = Category::where('name', "Owner's draw")->sole();
        $this->postJson("/api/review-queue/{$row->id}/approve", ['category_id' => $draw->id, 'revision' => $this->revision($row)])
            ->assertUnprocessable();
        $this->assertSame('reconciliation', $row->fresh()->review_resolution);
    }

    public function test_bulk_moves_selected_rows_and_filters_the_worklist_by_account(): void
    {
        $user = $this->customer();
        $bank = $this->importPurchase($user, '1000', 'Airfare');
        $card = $this->importPurchase($user, '2000', 'Hotel');
        $other = $this->importPurchase($user, '2000', 'Meals');
        $body = [
            'transaction_ids' => [$bank->id, $card->id],
            'expected' => [$bank->id => $this->revision($bank), $card->id => str_repeat('0', 64)],
        ];
        $this->patchJson('/api/review-queue/reconciliation', $body)->assertConflict();
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('counts.pending', 3);

        $body['expected'][$card->id] = $this->revision($card);
        $this->patchJson('/api/review-queue/reconciliation', $body)
            ->assertOk()->assertJsonPath('moved_transaction_ids', [$bank->id, $card->id]);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('data.0.transaction.id', $other->id);
        $this->getJson('/api/review-queue?resolution=reconciliation&account_id='.$card->account_id)
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.transaction.id', $card->id);
        $foreign = User::factory()->create()->accounts()->create(['name' => 'Foreign', 'code' => '1000', 'type' => 'asset']);
        $this->getJson('/api/review-queue?account_id='.$foreign->id)->assertNotFound();

        $travel = Category::where('name', 'Travel')->sole();
        $this->patchJson("/api/review-queue/{$card->id}/category", ['category_id' => $travel->id, 'revision' => $this->revision($card)])
            ->assertOk()->assertJsonPath('transaction.review_resolution', 'reconciliation');
        $this->postJson("/api/review-queue/{$card->id}/approve", ['category_id' => $travel->id, 'revision' => $this->revision($card)])
            ->assertOk()->assertJsonPath('transaction.review_resolution', null);
        $this->assertSame(1, $card->journalEntries()->count());
    }

    public function test_matching_in_reconciliation_links_an_existing_posting_once(): void
    {
        $user = $this->customer();
        $original = $this->importPurchase($user, '1000');
        $copy = $this->importPurchase($user, '2000');
        $travel = Category::where('name', 'Travel')->sole();
        $path = "/api/review-queue/{$copy->id}/resolution";
        $this->patchJson($path, ['action' => 'reconciliation', 'revision' => $this->revision($copy)])->assertOk();
        $body = ['action' => 'match_existing', 'revision' => $this->revision($copy), 'duplicate_of_transaction_id' => $original->id];
        $this->patchJson($path, $body)->assertConflict();
        $this->postJson("/api/review-queue/{$original->id}/approve", ['category_id' => $travel->id, 'revision' => $this->revision($original)])->assertOk();
        $this->getJson('/api/review-queue?resolution=reconciliation')->assertOk()->assertJsonPath('data.0.duplicate_match.has_posting', true);
        $this->patchJson($path, $body)->assertOk()->assertJsonPath('transaction.review_resolution', 'matched')
            ->assertJsonPath('transaction.duplicate_of_transaction_id', $original->id);
        $this->getJson('/api/review-queue?resolution=excluded')->assertOk()->assertJsonPath('data.0.transaction.review_resolution', 'matched');
        $this->getJson('/api/review-queue?resolution=reconciliation')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('journal_entries', 1);
        $this->assertFalse($copy->journalEntries()->exists());
    }

    public function test_matching_purchases_share_a_category_without_posting(): void
    {
        $user = $this->customer();
        $first = $this->importPurchase($user, '2000', 'Airline ticket one');
        $second = $this->importPurchase($user, '2000', 'Airline ticket two');
        $travel = Category::where('name', 'Travel')->sole();
        $this->patchJson('/api/review-queue/categories', [
            'transaction_ids' => [$first->id, $second->id], 'category_id' => $travel->id,
            'expected' => [$first->id => $this->revision($first), $second->id => $this->revision($second)],
        ])->assertOk()->assertJsonPath('updated_transaction_ids', [$first->id, $second->id]);
        $this->assertSame([$travel->id, $travel->id], $user->transactions()->orderBy('id')->pluck('category_id')->all());
        $this->assertDatabaseCount('journal_entries', 0);

        $this->postJson('/api/rules', ['merchant' => 'United Airlines', 'category_id' => $travel->id])->assertCreated();
        $this->importStatement($user, '2000', 'Airline ticket three')->assertAccepted();
        $this->importStatement($user, '2000', 'Refund from United Airlines', '42.00')->assertAccepted();
        $this->assertSame($travel->id, $user->transactions()->where('description', 'Airline ticket three')->sole()
            ->pendingSuggestion->suggested_category_id);
        $this->assertNull($user->transactions()->where('description', 'Refund from United Airlines')->sole()
            ->pendingSuggestion->suggested_category_id);
    }

    private function customer(): User
    {
        $this->seed(CategorySeeder::class);
        $password = Str::random(32);
        $user = app(CreateNewUser::class)->create([
            'name' => 'Review fixture', 'business_name' => 'Review fixture', 'email' => 'resolution@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function importPurchase(User $user, string $account, string $description = 'Airline ticket'): Transaction
    {
        $batch = $this->importStatement($user, $account, $description)->assertAccepted()->json('batch.id');

        return $user->transactions()->where('import_batch_id', $batch)->sole();
    }

    private function importStatement(User $user, string $account, string $description, string $amount = '-42.00'): \Illuminate\Testing\TestResponse
    {
        return $this->post('/api/imports', [
            'account_id' => $user->accounts()->where('code', $account)->sole()->id,
            'file' => UploadedFile::fake()->createWithContent('review.csv', "date,description,merchant,amount\n2026-11-20,$description,United Airlines,$amount\n"),
        ], ['Accept' => 'application/json']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use App\Services\AuditLogger;
use App\Services\Import\CustomerCsvImporter;
use App\Services\Review\CustomerReview;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class BatchOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
        $this->customer = User::factory()->create();
        $this->accountId = $this->customer->accounts()->create(['name' => 'Bank', 'code' => '1000', 'type' => 'asset'])->id;
        $this->actingAs($this->customer);
    }

    public function test_import_across_chunks_keeps_exact_audit_pairs_and_replays_without_duplicates(): void
    {
        $start = AuditLog::max('id');
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $batch = app(CustomerCsvImporter::class)->import($this->customer, $this->accountId, $this->csv(251));

        $this->assertLessThan(30, $queries);
        $transactions = $batch->transactions()->orderBy('id')->with('suggestions')->get();
        $logs = AuditLog::where('id', '>', $start)->orderBy('id')->get();
        $this->assertCount(251, $transactions);
        $this->assertCount(503, $logs);
        $this->assertSame([$batch->getMorphClass(), $batch->id], [$logs[0]->subject_type, $logs[0]->subject_id]);
        $this->assertSame(1, $logs->pluck('request_id')->unique()->count());
        $this->assertSame(['model.created'], $logs->pluck('action')->unique()->values()->all());
        $this->assertSame([$this->customer->id], $logs->pluck('user_id')->unique()->values()->all());
        $this->assertSame([$this->customer->id], $logs->pluck('actor_id')->unique()->values()->all());
        $this->assertSame(['user'], $logs->pluck('actor')->unique()->values()->all());
        foreach ($transactions as $index => $transaction) {
            $suggestion = $transaction->suggestions->sole();
            $purchase = $logs[2 * $index + 1];
            $proposal = $logs[2 * $index + 2];
            $this->assertSame([$transaction->getMorphClass(), $transaction->id], [$purchase->subject_type, $purchase->subject_id]);
            $this->assertSame([$suggestion->getMorphClass(), $suggestion->id], [$proposal->subject_type, $proposal->subject_id]);
            $this->assertSame($index, $purchase->after_values['occurrence_index']);
            $this->assertSame($transaction->fingerprint, $purchase->after_values['fingerprint']);
            $this->assertSame(-450, $purchase->after_values['amount_cents']);
            $this->assertSame($transaction->id, $proposal->after_values['transaction_id']);
            $this->assertSame($suggestion->reason, $proposal->after_values['reason']);
            $this->assertArrayNotHasKey('updated_at', $purchase->after_values);
            $this->assertArrayNotHasKey('updated_at', $proposal->after_values);
        }

        $replay = app(CustomerCsvImporter::class)->import($this->customer, $this->accountId, $this->csv(251));
        $this->assertSame([0, 251], [$replay->imported_rows, $replay->skipped_rows]);
        $this->assertSame(504, AuditLog::where('id', '>', $start)->count());
    }

    public function test_a_failed_audit_write_rolls_back_import_rows_and_batch(): void
    {
        $before = AuditLog::count();
        $this->partialMock(AuditLogger::class)->shouldReceive('logCreations')->once()
            ->andThrow(new RuntimeException('Simulated audit failure'));
        try {
            app(CustomerCsvImporter::class)->import($this->customer, $this->accountId, $this->csv(2));
            $this->fail('The import must propagate the audit failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated audit failure', $e->getMessage());
        }

        $this->assertSame($before, AuditLog::count());
        $this->assertDatabaseCount('import_batches', 0);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('suggestions', 0);
    }

    public function test_bulk_reads_are_bounded_and_preserve_the_last_locked_category_choice(): void
    {
        $batch = app(CustomerCsvImporter::class)->import($this->customer, $this->accountId, $this->csv(20));
        $ids = $batch->transactions()->orderByDesc('id')->pluck('id')->all();
        $override = Category::where('name', 'Travel')->sole();
        $this->mock(ApprovalPosting::class)->shouldReceive('post')->times(20);
        $review = app(CustomerReview::class);
        $review->changeCategory($this->customer, $ids[0], $override->id);
        $expected = $this->bulkRequest($ids)['expected'];
        $reads = [];
        DB::listen(function ($query) use (&$reads) {
            if (str_starts_with(strtolower($query->sql), 'select')) {
                $reads[] = strtolower($query->sql);
            }
        });
        $result = $review->bulkApprove($this->customer, $ids, 80, $expected);

        $this->assertSame($ids, $result['approved_transaction_ids']);
        $this->assertSame([], $result['skipped_transaction_ids']);
        $this->assertLessThanOrEqual(5, count($reads));
        $this->assertStringContainsString('for update', $reads[0]);
        $this->assertStringContainsString('lock in share mode', implode(' ', $reads));
        $suggestion = $this->customer->suggestions()->where('transaction_id', $ids[0])->sole();
        $this->assertNotSame($override->id, $suggestion->suggested_category_id);
        $this->assertSame($override->id, $suggestion->approved_category_id);
    }

    private function csv(int $count): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('batch.csv',
            "date,description,merchant,amount\n".str_repeat("2026-11-20,Coffee,Starbucks,-4.50\n", $count));
    }
}

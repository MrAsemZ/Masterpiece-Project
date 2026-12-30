<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class CustomerImportTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_partial_import_deduplicates_reuploads_and_audits_each_created_record_once(): void
    {
        $this->seed(CategorySeeder::class);
        $user = User::factory()->create();
        $account = $user->accounts()->create(['name' => 'Bank', 'code' => '1000', 'type' => 'asset']);
        $this->actingAs($user);
        $csv = "date,description,merchant,amount\n2026-11-20,Coffee,Starbucks,-4.25\n2026-11-20,Coffee,Starbucks,-4.25\n,Missing date,Shop,3\n2026-11-20,Bad amount,Shop,word\n2026-11-22,Client payment,,200.04\n";
        $auditCount = AuditLog::count();

        $batch = $this->post('/api/imports', [
            'account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('bank.csv', $csv),
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('batch.status', 'completed')
            ->assertJsonPath('batch.total_rows', 5)
            ->assertJsonPath('batch.imported_rows', 3)
            ->assertJsonPath('batch.categorized_rows', 3)
            ->assertJsonPath('batch.pending_review_count', 3)
            ->assertJsonPath('batch.skipped_rows', 2)
            ->assertJsonPath('batch.row_issues.0.line', 4)
            ->assertJsonPath('batch.row_issues.0.reason', 'Missing date.')
            ->assertJsonPath('batch.row_issues.1.reason', 'Amount must be a number with up to two decimal places.')
            ->json('batch');
        $this->assertSame($auditCount + 7, AuditLog::count());
        $rows = $user->transactions()->orderBy('id')->get();
        $this->assertSame([-425, -425, 20004], $rows->pluck('amount_cents')->all());
        $this->assertSame([0, 1, 0], $rows->pluck('occurrence_index')->all());
        $this->assertNotSame($rows[0]->fingerprint, $rows[1]->fingerprint);
        $this->assertSame(['pending', 'pending', 'pending'], $rows->pluck('status')->all());
        $this->assertSame(['rule', 'rule', 'rule'], $user->suggestions()->orderBy('id')->pluck('source')->all());

        $this->getJson('/api/imports/'.$batch['id'])->assertOk()->assertExactJson(['batch' => $batch]);
        $this->assertSame($auditCount + 7, AuditLog::count());
        $this->post('/api/imports', [
            'account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('bank.csv', $csv),
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('batch.imported_rows', 0)->assertJsonPath('batch.skipped_rows', 5);
        $this->assertSame(3, $user->transactions()->count());
        $this->assertSame($auditCount + 8, AuditLog::count());
    }

    public function test_missing_amount_header_and_foreign_account_return_errors_without_writes(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $account = $user->accounts()->create(['name' => 'Bank', 'code' => '1000', 'type' => 'asset']);
        $foreign = $other->accounts()->create(['name' => 'Card', 'code' => '2000', 'type' => 'liability']);
        $auditCount = AuditLog::count();

        $this->actingAs($user)->post('/api/imports', [
            'account_id' => $account->id,
            'file' => UploadedFile::fake()->createWithContent('bank.csv', "date,description\n2026-11-20,Test\n"),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'Line 1: Missing amount column.');
        $this->post('/api/imports', [
            'account_id' => $foreign->id,
            'file' => UploadedFile::fake()->createWithContent('bank.csv', "date,description,amount\n2026-11-20,Test,12\n"),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $this->assertDatabaseCount('import_batches', 0);
        $this->assertSame($auditCount, AuditLog::count());
    }
}

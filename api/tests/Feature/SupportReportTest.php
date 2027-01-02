<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SupportReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupportReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_customer_can_send_once_and_admin_can_read_the_previewed_details(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $data = $this->report();

        $this->actingAs($customer)->postJson('/api/support-reports', $data)->assertCreated();
        $report = SupportReport::query()->sole();
        $this->assertSame($customer->id, $report->user_id);
        $this->postJson('/api/support-reports', $data)->assertOk()->assertExactJson(['report' => ['id' => $report->id]]);
        $this->postJson('/api/support-reports', array_replace($data, ['description' => 'Changed issue']))->assertConflict();
        $this->assertDatabaseCount('support_reports', 1);

        $this->getJson('/api/admin/support-reports')->assertForbidden();
        $this->actingAs($other)->getJson('/api/admin/support-reports/'.$report->id)->assertForbidden();
        $this->actingAs($admin)->postJson('/api/support-reports', $data)->assertForbidden();

        $this->getJson('/api/admin/support-reports?status=new')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reply_email', $data['reply_email'])->assertJsonMissingPath('data.0.context');
        $detail = $this->getJson('/api/admin/support-reports/'.$report->id)->assertOk()
            ->assertJsonPath('data.description', $data['description'])->assertJsonPath('data.attempted_action', $data['attempted_action'])
            ->assertJsonPath('data.reply_email', $data['reply_email'])->assertJsonPath('data.page', '/app/import')
            ->assertJsonPath('data.page_title', 'Import')
            ->assertJsonPath('data.reporter.name', $customer->name)->assertJsonMissingPath('data.request_key');
        $this->assertEquals($data['context'], $detail->json('data.context'));

        $this->assertSame(['page' => '/app/import'], AuditLog::query()->where('action', 'support.report_created')->sole()->after_values);
    }

    public function test_report_validation_bounds_the_context_and_uses_the_signed_in_identity(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $data = $this->report();
        $this->postJson('/api/support-reports', $data)->assertUnauthorized();

        $this->actingAs($customer)->postJson('/api/support-reports', array_replace($data, [
            'page' => '/app/import?example=unapproved',
            'reply_email' => 'invalid address',
            'context' => $data['context'] + ['page_body' => 'Unapproved page snapshot'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['page', 'reply_email', 'context']);

        $this->postJson('/api/support-reports', $data + ['user_id' => $other->id, 'status' => 'resolved'])->assertCreated();
        $report = SupportReport::query()->sole();
        $this->assertSame($customer->id, $report->user_id);
        $this->assertSame('new', $report->status);

        $this->actingAs($other)->postJson('/api/support-reports', $data)->assertCreated();
        $this->assertDatabaseCount('support_reports', 2);
    }

    public function test_admin_can_resolve_and_reopen_a_report_without_duplicate_audit_events(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $id = $this->actingAs($customer)->postJson('/api/support-reports', $this->report())->assertCreated()->json('report.id');
        $url = '/api/admin/support-reports/'.$id;

        $this->patchJson($url, ['status' => 'resolved'])->assertForbidden();
        $this->actingAs($admin)->patchJson($url, ['status' => 'unknown'])->assertUnprocessable();
        $this->patchJson($url, ['status' => 'resolved'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->getJson('/api/admin/support-reports?status=new')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/support-reports?status=resolved')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson($url, ['status' => 'resolved'])->assertOk();
        $this->patchJson($url, ['status' => 'new'])->assertOk()->assertJsonPath('data.status', 'new');

        $events = AuditLog::query()->where('action', 'support.status_changed')->orderBy('id')->get();
        $this->assertSame([['status' => 'resolved'], ['status' => 'new']], $events->pluck('after_values')->all());
    }

    public function test_send_is_throttled(): void
    {
        $this->actingAs(User::factory()->create());
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/support-reports', $this->report())->assertCreated();
        }

        $this->postJson('/api/support-reports', $this->report())->assertTooManyRequests();
        $this->assertDatabaseCount('support_reports', 6);
    }

    private function report(): array
    {
        return [
            'request_key' => (string) Str::uuid(),
            'reply_email' => 'reply@example.test',
            'page' => '/app/import',
            'attempted_action' => 'Upload a CSV',
            'description' => 'The upload stopped after I selected the statement.',
            'context' => [
                'browser' => 'Edge', 'width' => 390, 'height' => 844, 'version' => '0.0.0',
                'captured_at' => '2026-12-28T10:00:00.500Z',
                'recent_error' => ['action' => 'importCreate', 'status' => 422, 'request_id' => (string) Str::uuid()],
            ],
        ];
    }
}

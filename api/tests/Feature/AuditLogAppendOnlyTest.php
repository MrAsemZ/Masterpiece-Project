<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogAppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_rejects_update(): void
    {
        $entry = AuditLog::query()->create(['actor' => 'system', 'action' => 'test.update']);

        $this->expectException(QueryException::class);
        $entry->update(['action' => 'changed']);
    }

    public function test_audit_log_rejects_delete(): void
    {
        $entry = AuditLog::query()->create(['actor' => 'system', 'action' => 'test.delete']);

        $this->expectException(QueryException::class);
        $entry->delete();
    }

    public function test_model_update_records_only_dirty_non_secret_attributes(): void
    {
        $user = User::factory()->create();

        $user->forceFill([
            'name' => 'Updated User',
            'password' => 'a-new-secret-password',
        ])->save();

        $event = AuditLog::query()
            ->where('action', 'model.updated')
            ->where('subject_type', $user->getMorphClass())
            ->where('subject_id', $user->getKey())
            ->firstOrFail();
        $this->assertSame(['name'], array_keys($event->before_values));
        $this->assertSame(['name'], array_keys($event->after_values));
        $this->assertSame('Updated User', $event->after_values['name']);
    }
}

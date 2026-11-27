<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
}

<?php

namespace App\Services;

use App\Models\SupportReport;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SupportReports
{
    public function __construct(private AuditLogger $audit) {}

    public function submit(User $reporter, array $data): SupportReport
    {
        return DB::transaction(function () use ($reporter, $data): SupportReport {
            $values = Arr::except($data, ['request_key']);
            $report = SupportReport::query()->firstOrCreate([
                'user_id' => $reporter->id,
                'request_key' => $data['request_key'],
            ], $values);
            $stored = $report->only(array_keys($values));
            abort_if(Arr::sortRecursive($stored) !== Arr::sortRecursive($values), 409,
                'This report was already sent. Start a new report to send different details.');

            if ($report->wasRecentlyCreated) {
                $this->audit->log('support.report_created', $report, afterValues: ['page' => $report->page]);
            }

            return $report;
        });
    }

    public function updateStatus(SupportReport $report, string $status): SupportReport
    {
        return DB::transaction(function () use ($report, $status): SupportReport {
            $current = SupportReport::query()->lockForUpdate()->findOrFail($report->id);
            if ($current->status !== $status) {
                $before = $current->status;
                $current->status = $status;
                $current->save();
                $this->audit->log('support.status_changed', $current, ['status' => $before], ['status' => $status]);
            }

            return $current;
        });
    }
}

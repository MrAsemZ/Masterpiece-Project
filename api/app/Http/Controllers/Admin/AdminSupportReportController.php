<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SupportReportRequest;
use App\Http\Resources\Admin\SupportReportResource;
use App\Models\SupportReport;
use App\Services\SupportReports;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminSupportReportController extends Controller
{
    public function index(SupportReportRequest $request): AnonymousResourceCollection
    {
        $reports = SupportReport::query()
            ->when($request->validated('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest('id')->paginate(20);

        return SupportReportResource::collection($reports);
    }

    public function show(SupportReport $supportReport): SupportReportResource
    {
        return SupportReportResource::make($supportReport->load('reporter:id,name'));
    }

    public function update(SupportReportRequest $request, SupportReport $supportReport, SupportReports $reports): SupportReportResource
    {
        $report = $reports->updateStatus($supportReport, $request->validated('status'));

        return SupportReportResource::make($report->load('reporter:id,name'));
    }
}

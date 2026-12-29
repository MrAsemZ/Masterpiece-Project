<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreateSupportReportRequest;
use App\Services\SupportReports;
use Illuminate\Http\JsonResponse;

class SupportReportController extends Controller
{
    public function store(CreateSupportReportRequest $request, SupportReports $reports): JsonResponse
    {
        $report = $reports->submit($request->user(), $request->validated());

        return response()->json(['report' => ['id' => $report->id]], $report->wasRecentlyCreated ? 201 : 200);
    }
}

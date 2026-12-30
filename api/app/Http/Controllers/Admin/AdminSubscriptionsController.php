<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SubscriptionsIndexRequest;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Http\Resources\Api\CustomerPage;
use App\Services\Billing\PaidAccess;
use App\Services\Billing\SubscriptionReport;
use Illuminate\Http\JsonResponse;

class AdminSubscriptionsController extends Controller
{
    public function __invoke(SubscriptionsIndexRequest $request, SubscriptionReport $report, PaidAccess $access): JsonResponse
    {
        abort_unless($access->recordsAvailable(), 503, 'Subscription reporting is temporarily unavailable.');

        $plans = $report->plans($request->integer('per_page', 25), $request->integer('page', 1));

        return response()->json(CustomerPage::make($plans, SubscriptionResource::row(...)) + [
            'report' => $report->totals($request->monthStart()),
        ])->header('Cache-Control', 'no-store, private');
    }
}

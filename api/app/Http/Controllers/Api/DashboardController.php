<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FinancialReportRequest;
use App\Services\Accounting\ApprovalPosting;
use App\Services\Tax\FederalTaxEstimator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(FinancialReportRequest $request, ApprovalPosting $posting, FederalTaxEstimator $preview): JsonResponse
    {
        $user = $request->user();
        $year = $request->year();
        $pending = $user->transactions()->inReviewQueue()->count();
        $hasApproval = $user->transactions()->where('status', 'approved')->exists();
        $hasTransactions = $pending > 0 || $hasApproval || $user->transactions()->availableForReview()->exists();
        [$balances, $estimateReady] = $request->previewRequested()
            ? DB::transaction(fn () => [
                $posting->dashboard($user, $year),
                $preview->estimate($user, $year)['estimate'] !== null,
            ])
            : [$posting->dashboard($user, $year), false];

        return response()->json([
            'state' => $hasTransactions ? 'active' : 'new',
            'period' => ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"],
            'onboarding' => [
                'first_import' => $user->importBatches()->where('imported_rows', '>', 0)->exists(),
                'first_approval' => $hasApproval,
                'estimate_ready' => $estimateReady,
            ],
            'pending_review_count' => $pending,
            'totals' => $balances['totals'] ?? null,
            'monthly_profit' => $balances['monthly_profit'] ?? [],
            'next_tax_payment' => null,
        ]);
    }
}

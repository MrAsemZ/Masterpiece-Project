<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaxYearRequest;
use App\Services\Accounting\ApprovalPosting;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(TaxYearRequest $request, ApprovalPosting $posting): JsonResponse
    {
        $user = $request->user();
        $year = $request->year();
        $pending = $user->transactions()->availableForReview()->count();
        $hasApproval = $user->transactions()->where('status', 'approved')->exists();
        $hasTransactions = $pending > 0 || $hasApproval;
        $balances = $hasApproval ? $posting->dashboard($user, $year) : null;

        return response()->json([
            'state' => $hasTransactions ? 'active' : 'new',
            'period' => ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"],
            'onboarding' => [
                'first_import' => $user->importBatches()->where('imported_rows', '>', 0)->exists(),
                'first_approval' => $hasApproval,
                'estimate_ready' => false,
            ],
            'pending_review_count' => $pending,
            'totals' => $balances['totals'] ?? null,
            'monthly_profit' => $balances['monthly_profit'] ?? [],
            'next_tax_payment' => null,
        ]);
    }
}

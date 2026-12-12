<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FinancialReportRequest;
use App\Http\Resources\Api\AccountResource;
use App\Models\Account;
use App\Services\Accounting\ApprovalPosting;
use App\Services\Tax\FederalTaxEstimator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ChartOfAccountsController extends Controller
{
    public function __invoke(FinancialReportRequest $request, ApprovalPosting $posting, FederalTaxEstimator $preview): JsonResponse
    {
        $user = $request->user();
        $year = $request->year();
        [$accounts, $figures, $deductions] = DB::transaction(fn () => [
            $user->accounts()->orderBy('code')->get(),
            $posting->chartOfAccounts($user, $year),
            $request->previewRequested() ? ($preview->estimate($user, $year)['estimate']['deductible_expenses_cents'] ?? null) : null,
        ]);
        abort_if($figures === null, 409, 'The ledger is unavailable.');
        $groups = $accounts->groupBy('type')->map(fn ($rows, string $type) => [
            'type' => $type,
            'total_cents' => $figures['group_totals'][$type],
            'accounts' => $rows->map(fn (Account $account) => AccountResource::make($account)->resolve($request)
                + ['balance_cents' => $figures['balances'][$account->id]]),
        ])->values();

        return response()->json([
            'period' => ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"],
            'account_count' => $accounts->count(),
            'revenue_cents' => $figures['revenue_cents'],
            'expenses_cents' => $figures['expenses_cents'],
            'deductible_expenses_cents' => $request->previewRequested() ? $deductions : ($figures['deductible_expenses_cents'] ?? null),
            'groups' => $groups,
        ]);
    }
}

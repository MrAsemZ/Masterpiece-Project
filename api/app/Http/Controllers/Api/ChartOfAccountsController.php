<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaxYearRequest;
use App\Http\Resources\Api\AccountResource;
use App\Models\Account;
use App\Services\Accounting\ApprovalPosting;
use Illuminate\Http\JsonResponse;

class ChartOfAccountsController extends Controller
{
    public function __invoke(TaxYearRequest $request, ApprovalPosting $posting): JsonResponse
    {
        $user = $request->user();
        $year = $request->year();
        $accounts = $user->accounts()->orderBy('code')->get();
        $figures = $posting->chartOfAccounts($user, $year);
        $groups = $accounts->groupBy('type')->map(fn ($rows, string $type) => [
            'type' => $type,
            'total_cents' => $figures['group_totals'][$type] ?? 0,
            'accounts' => $rows->map(fn (Account $account) => AccountResource::make($account)->resolve($request)
                + ['balance_cents' => $figures['balances'][$account->id] ?? 0]),
        ])->values();

        return response()->json([
            'period' => ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"],
            'account_count' => $accounts->count(),
            'revenue_cents' => $figures['revenue_cents'] ?? 0,
            'expenses_cents' => $figures['expenses_cents'] ?? 0,
            'deductible_expenses_cents' => $figures['deductible_expenses_cents'] ?? null,
            'groups' => $groups,
        ]);
    }
}

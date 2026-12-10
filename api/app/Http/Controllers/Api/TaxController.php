<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaxYearRequest;
use App\Http\Resources\Api\TaxPaymentResource;
use App\Services\Tax\TaxEstimator;
use Illuminate\Http\JsonResponse;

class TaxController extends Controller
{
    public function __invoke(TaxYearRequest $request, TaxEstimator $estimator): JsonResponse
    {
        $user = $request->user();
        $year = $request->year();
        $result = $estimator->estimate($user, $year);
        $result['payments'] = TaxPaymentResource::collection($user->taxPayments()
            ->where('tax_year', $year)->orderByDesc('paid_on')->orderByDesc('id')->get());

        if (! $user->transactions()->where('status', 'approved')->whereBetween('transacted_at', ["{$year}-01-01", "{$year}-12-31"])->exists()) {
            $result['estimate'] = null;
        }

        return response()->json($result);
    }
}

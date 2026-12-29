<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingCheckoutRequest;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;

class BillingCheckoutController extends Controller
{
    public function __invoke(BillingCheckoutRequest $request, StripeService $stripe): JsonResponse
    {
        return response()->json(['url' => $stripe->checkout($request->user(), $request->validated('plan'))]);
    }
}

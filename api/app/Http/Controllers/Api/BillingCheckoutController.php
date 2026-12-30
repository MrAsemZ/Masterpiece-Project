<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingCheckoutRequest;
use App\Services\Billing\StripeReconciler;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingCheckoutController extends Controller
{
    public function __invoke(BillingCheckoutRequest $request, StripeService $stripe, StripeReconciler $reconciler): JsonResponse
    {
        return response()->json($stripe->checkout($request->user(), $request->validated('plan'), $reconciler));
    }

    public function confirm(Request $request, StripeReconciler $stripe): JsonResponse
    {
        return response()->json(['active' => $stripe->confirmCheckout($request->user())]);
    }
}

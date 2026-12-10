<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingCheckoutRequest;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BillingCheckoutController extends Controller
{
    public function __construct(
        private StripeService $stripeService
    ) {}

    public function __invoke(BillingCheckoutRequest $request): JsonResponse
    {
        try {
            $this->stripeService->rejectLiveMode();
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $user = $request->user();

        // Check for existing active subscription
        $activeSub = $user->activeStripeSubscription;
        if ($activeSub && $activeSub->isActive()) {
            return response()->json([
                'message' => 'You already have an active subscription.',
            ], Response::HTTP_CONFLICT);
        }

        // Check for pending checkout (incomplete subscription that hasn't expired)
        $pendingSub = $user->stripeSubscriptions()
            ->where('status', 'incomplete')
            ->where('current_period_end', '>', now())
            ->latest()
            ->first();

        if ($pendingSub) {
            return response()->json([
                'message' => 'A checkout session is already in progress. Please complete or cancel it first.',
            ], Response::HTTP_CONFLICT);
        }

        $successUrl = config('app.url') . '/profile?billing=success';
        $cancelUrl = config('app.url') . '/profile?billing=canceled';

        try {
            $result = $this->stripeService->createCheckoutSession($user, $successUrl, $cancelUrl);
            return response()->json(['url' => $result['url']]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }
}
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\StripeReconciler;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeService $stripe, StripeReconciler $reconciler): JsonResponse
    {
        $stripe->requireConfiguration();
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $stripe->signingSecret(),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response()->json(['message' => 'Invalid Stripe delivery.'], 400);
        }

        if ($event->livemode !== false || ! $event->id || ! $event->type) {
            return response()->json(['message' => 'Expected a Sandbox event.'], 400);
        }

        $reconciler->handle($event);

        return response()->json(['received' => true]);
    }
}

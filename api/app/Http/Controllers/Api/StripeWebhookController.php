<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\StripeWebhookEvent;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class StripeWebhookController extends Controller
{
    public function __construct(
        private StripeService $stripeService
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $this->stripeService->rejectLiveMode();
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');

        if (! $signature) {
            Log::warning('Stripe webhook missing signature');
            return response()->json(['message' => 'Missing signature'], Response::HTTP_BAD_REQUEST);
        }

        $event;
        try {
            $event = $this->stripeService->verifyWebhookSignature($payload, $signature);
        } catch (\RuntimeException $e) {
            Log::warning('Stripe webhook verification failed', ['error' => $e->getMessage()]);
            return response()->json(['message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $eventId = $event->id;

        // Idempotency: check if already processed
        if (StripeWebhookEvent::isProcessed($eventId)) {
            Log::info('Stripe webhook already processed', ['event_id' => $eventId]);
            return response()->json(['received' => true]);
        }

        try {
            DB::transaction(function () use ($event, $eventId) {
                // Store or update event record (not yet processed)
                // Uses updateOrCreate to handle retries where event was created but not processed
                StripeWebhookEvent::updateOrCreate(
                    ['stripe_event_id' => $eventId],
                    [
                        'type' => $event->type,
                        'payload' => $event->toArray(),
                        'processed_at' => null,
                    ]
                );

                $this->handleEvent($event);

                // Mark as processed only after successful handling
                StripeWebhookEvent::markProcessed($eventId);
            });

            return response()->json(['received' => true]);
        } catch (\Throwable $e) {
            Log::error('Stripe webhook handling failed', [
                'event_id' => $eventId,
                'type' => $event->type,
                'error' => $e->getMessage(),
            ]);
            // Don't mark as processed - allow retry
            return response()->json(['message' => 'Webhook handling failed'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function handleEvent(object $event): void
    {
        switch ($event->type) {
            case 'checkout.session.completed':
                $this->handleCheckoutCompleted($event);
                break;

            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                $this->handleSubscriptionEvent($event);
                break;

            case 'invoice.created':
            case 'invoice.paid':
            case 'invoice.payment_failed':
            case 'invoice.finalized':
                $this->handleInvoiceEvent($event);
                break;

            default:
                Log::info('Unhandled Stripe event type', ['type' => $event->type]);
        }
    }

    private function handleCheckoutCompleted(object $event): void
    {
        $session = $event->data->object;
        $subscriptionId = $session->subscription;

        if (! $subscriptionId) {
            Log::warning('Checkout session completed without subscription', ['session_id' => $session->id]);
            return;
        }

        // Sync the subscription - this will create or update the StripeSubscription record
        $this->stripeService->syncSubscriptionFromStripe($subscriptionId);

        // Also sync any invoice associated with this checkout
        if (! empty($session->invoice)) {
            $this->stripeService->syncInvoiceFromStripe($session->invoice);
        }
    }

    private function handleSubscriptionEvent(object $event): void
    {
        $subscription = $event->data->object;
        $stripeSubscriptionId = $subscription->id;

        // Use Stripe's current state to reconcile - this handles out-of-order events
        // because we always fetch the latest from Stripe
        $synced = $this->stripeService->syncSubscriptionFromStripe($stripeSubscriptionId);

        if (! $synced) {
            Log::warning('Failed to sync subscription from webhook', ['stripe_subscription_id' => $stripeSubscriptionId]);
            return;
        }

        // If subscription was canceled, also sync the latest invoice if any
        if ($event->type === 'customer.subscription.deleted') {
            if (! empty($subscription->latest_invoice)) {
                $this->stripeService->syncInvoiceFromStripe($subscription->latest_invoice);
            }
        }
    }

    private function handleInvoiceEvent(object $event): void
    {
        $invoice = $event->data->object;
        $stripeInvoiceId = $invoice->id;

        // Sync invoice from Stripe - uses updateOrCreate so it's idempotent
        $this->stripeService->syncInvoiceFromStripe($stripeInvoiceId);
    }
}
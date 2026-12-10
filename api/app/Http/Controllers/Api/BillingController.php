<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingPortalRequest;
use App\Http\Requests\Api\BillingReceiptRequest;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\User;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class BillingController extends Controller
{
    public function __construct(
        private StripeService $stripeService
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->index($request);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $this->stripeService->rejectLiveMode();
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $user = $request->user();

        // Check for impersonation (read-only)
        $impersonating = $request->hasSession() && $request->session()->has('admin_impersonator_id');

        $subscription = $user->activeStripeSubscription;

        $subData = null;
        if ($subscription) {
            $paymentMethod = null;
            // We don't store payment method details locally; in a real app you'd fetch from Stripe
            // For now, return null as per the contract

            $subData = [
                'name' => 'Rasin plan',
                'status' => $this->mapSubscriptionStatus($subscription->status),
                'amount_cents' => 1999,
                'currency' => 'USD',
                'interval' => 'month',
                'next_charge_on' => $subscription->current_period_end?->format('Y-m-d'),
                'payment_method' => $paymentMethod,
            ];
        }

        // Get invoices with pagination
        $page = $request->integer('page', 1);
        $perPage = $request->integer('per_page', 25);

        $invoicesQuery = $user->stripeInvoices()
            ->whereIn('status', ['open', 'paid', 'void', 'uncollectible'])
            ->latest('issued_at');

        $invoices = $invoicesQuery->paginate($perPage, ['*'], 'page', $page);

        $invoiceData = $invoices->getCollection()->map(function (StripeInvoice $inv) {
            return [
                'id' => $inv->stripe_invoice_id,
                'issued_on' => $inv->issued_at?->format('Y-m-d'),
                'amount_cents' => $inv->amount_cents,
                'status' => $inv->status,
                'downloadable' => (bool) $inv->hosted_invoice_url,
            ];
        });

        return response()->json([
            'subscription' => $subData,
            'invoices' => [
                'data' => $invoiceData->values()->all(),
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
                'per_page' => $invoices->perPage(),
                'total' => $invoices->total(),
            ],
        ]);
    }

    public function portal(BillingPortalRequest $request): JsonResponse
    {
        try {
            $this->stripeService->rejectLiveMode();
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $user = $request->user();

        // Block writes during impersonation
        if ($request->hasSession() && $request->session()->has('admin_impersonator_id')) {
            return response()->json([
                'message' => 'Billing changes are not allowed while viewing as a customer.',
            ], Response::HTTP_FORBIDDEN);
        }

        $stripeCustomerId = $user->stripeCustomer?->stripe_customer_id;
        if (! $stripeCustomerId) {
            return response()->json([
                'message' => 'Billing profile not available. Please subscribe first.',
            ], Response::HTTP_CONFLICT);
        }

        $returnUrl = config('app.url') . '/profile';

        try {
            $url = $this->stripeService->createPortalSession($user, $returnUrl);
            return response()->json(['url' => $url], Response::HTTP_CREATED);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    public function receipt(BillingReceiptRequest $request, string $invoice): RedirectResponse
    {
        try {
            $this->stripeService->rejectLiveMode();
        } catch (\RuntimeException $e) {
            abort(Response::HTTP_SERVICE_UNAVAILABLE, $e->getMessage());
        }

        $user = $request->user();

        $stripeInvoice = $user->stripeInvoices()
            ->where('stripe_invoice_id', $invoice)
            ->first();

        if (! $stripeInvoice) {
            abort(Response::HTTP_NOT_FOUND, 'Invoice not found');
        }

        if (! $stripeInvoice->hosted_invoice_url) {
            abort(Response::HTTP_SERVICE_UNAVAILABLE, 'Receipt not available');
        }

        return redirect()->away($stripeInvoice->hosted_invoice_url);
    }

    private function mapSubscriptionStatus(string $stripeStatus): string
    {
        return match ($stripeStatus) {
            'active', 'trialing' => 'active',
            'past_due' => 'past_due',
            'canceled', 'incomplete_expired' => 'cancelled',
            'incomplete' => 'trial',
            'unpaid', 'paused' => 'past_due',
            default => 'cancelled',
        };
    }
}
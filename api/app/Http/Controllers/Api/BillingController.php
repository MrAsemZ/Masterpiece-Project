<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingIndexRequest;
use App\Http\Requests\Api\BillingPortalRequest;
use App\Http\Requests\Api\BillingReceiptRequest;
use App\Http\Resources\Api\BillingResource;
use App\Services\Billing\BillingFailure;
use App\Services\Billing\BillingPlans;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;

class BillingController extends Controller
{
    public function __construct(private StripeService $stripe) {}

    public function __invoke(BillingIndexRequest $request): JsonResponse
    {
        $configured = true;
        try {
            $this->stripe->requireConfiguration();
        } catch (BillingFailure) {
            $configured = false;
        }

        $user = $request->user();
        $subscriptionsAvailable = Schema::hasTable('stripe_subscriptions');
        $invoicesAvailable = Schema::hasTable('stripe_invoices');
        $configured = $configured && $subscriptionsAvailable && $invoicesAvailable
            && Schema::hasColumn('stripe_customers', 'checkout_session_id')
            && Schema::hasColumns('stripe_subscriptions', ['card_brand', 'card_last_four'])
            && Schema::hasTable('stripe_webhook_events');
        $subscription = $subscriptionsAvailable
            ? ($user->activeStripeSubscription ?? $user->stripeSubscriptions()->latest('id')->first())
            : null;
        $invoices = $invoicesAvailable ? $user->stripeInvoices()
            ->whereIn('status', ['open', 'paid', 'void', 'uncollectible'])
            ->latest('issued_at')->latest('id')->paginate($request->integer('per_page', 25))
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25);
        $paymentRecorded = $invoicesAvailable && $subscription !== null && $user->stripeInvoices()
            ->where('stripe_subscription_id', $subscription->stripe_subscription_id)
            ->where('status', 'paid')->where('amount_cents', '>', 0)->whereNotNull('paid_at')->exists();

        return response()->json(BillingResource::make($subscription, $invoices,
            ! $configured || ($request->hasSession() && $request->session()->has('admin_impersonator_id')))
            + [
                'billing_configured' => $configured,
                'checkout_configured' => $configured && BillingPlans::checkoutConfigured(),
                'plans' => BillingPlans::OPTIONS,
                'payment_recorded' => $paymentRecorded,
                'subscriptions_available' => $subscriptionsAvailable,
                'invoices_available' => $invoicesAvailable,
            ]);
    }

    public function portal(BillingPortalRequest $request): JsonResponse
    {
        return response()->json(['url' => $this->stripe->portal($request->user())], 201);
    }

    public function receipt(BillingReceiptRequest $request, string $invoice): RedirectResponse
    {
        $this->stripe->requireConfiguration();
        $record = $request->user()->stripeInvoices()
            ->where('stripe_invoice_id', $invoice)->where('status', 'paid')->firstOrFail();

        return redirect()->away($this->stripe->receipt($record));
    }
}

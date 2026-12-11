<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BillingIndexRequest;
use App\Http\Requests\Api\BillingPortalRequest;
use App\Http\Requests\Api\BillingReceiptRequest;
use App\Http\Resources\Api\BillingResource;
use App\Services\Billing\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class BillingController extends Controller
{
    public function __construct(private StripeService $stripe) {}

    public function __invoke(BillingIndexRequest $request): JsonResponse
    {
        $this->stripe->requireConfiguration();
        $user = $request->user();
        $subscription = $user->activeStripeSubscription ?? $user->stripeSubscriptions()->latest('id')->first();
        $invoices = $user->stripeInvoices()
            ->whereIn('status', ['open', 'paid', 'void', 'uncollectible'])
            ->latest('issued_at')->latest('id')->paginate($request->integer('per_page', 25));

        return response()->json(BillingResource::make($subscription, $invoices,
            $request->hasSession() && $request->session()->has('admin_impersonator_id')));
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

<?php

namespace App\Services\Billing;

use App\Models\StripeCustomer;
use App\Models\StripeInvoice;
use App\Models\StripeSubscription;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;

class StripeReconciler
{
    public function __construct(private StripeService $stripe, private AuditLogger $audit, private PaidAccess $access) {}

    public function confirmCheckout(User $user): bool
    {
        $state = $this->access->status($user->id)['state'];
        if ($state === 'active' || $state === 'unavailable') {
            return $state === 'active';
        }

        try {
            return DB::transaction(function () use ($user): bool {
                $customer = $user->stripeCustomer()->lockForUpdate()->first();
                $sessionId = $customer?->checkout_session_id;
                if (! $sessionId) {
                    return false;
                }
                if ($this->access->allows($user->id)) {
                    return true;
                }

                $session = $this->stripe->client()->checkout->sessions->retrieve($sessionId);
                if ($session->payment_status !== 'paid' || ! is_string($session->invoice)
                    || ! $this->syncCompletedSession($customer, $session)) {
                    return false;
                }

                return $this->access->allows($user->id);
            });
        } catch (ApiErrorException) {
            throw new BillingFailure('Could not verify your payment. Try again.');
        }
    }

    public function syncCompletedSession(StripeCustomer $customer, Session $session): bool
    {
        if ($session->livemode !== false || $session->id !== $customer->checkout_session_id
            || $session->customer !== $customer->stripe_customer_id || $session->mode !== 'subscription'
            || $session->status !== 'complete' || ! is_string($session->subscription)) {
            return false;
        }

        return is_string($session->invoice)
            ? $this->invoice($customer, $session->invoice, $session->subscription)
            : $this->subscription($customer, $session->subscription);
    }

    public function handle(Event $event): void
    {
        $object = $event->data->object ?? null;
        $customerId = $event->type === 'customer.updated' ? ($object->id ?? null) : ($object->customer ?? null);
        if (! is_string($customerId) || ! is_string($object->id ?? null)) {
            return;
        }

        // Lock before fetching current state so deliveries cannot overwrite newer results.
        // A retry can start over if any part of this delivery fails.
        try {
            DB::transaction(function () use ($customerId, $event, $object) {
                $customer = StripeCustomer::where('stripe_customer_id', $customerId)->lockForUpdate()->first();
                if (! $customer) {
                    return;
                }
                if (StripeWebhookEvent::isProcessed($event->id)) {
                    if (in_array($event->type, ['invoice.paid', 'invoice.payment_succeeded'], true)
                        && StripeInvoice::query()->where('stripe_invoice_id', $object->id)
                            ->where('user_id', $customer->user_id)->where('stripe_customer_id', $customerId)
                            ->where('status', 'paid')->where('amount_cents', '>', 0)->whereNull('coverage_end')->exists()) {
                        $this->invoice($customer, $object->id);
                    }

                    return;
                }

                switch ($event->type) {
                    case 'customer.updated':
                        $subscription = $customer->user->activeStripeSubscription;
                        if ($subscription) {
                            $this->subscription($customer, $subscription->stripe_subscription_id);
                        }
                        break;
                    case 'checkout.session.completed':
                        if ($object->id !== $customer->checkout_session_id || $object->mode !== 'subscription') {
                            return;
                        }
                        if ($object->invoice) {
                            $this->invoice($customer, $object->invoice);
                        } elseif ($object->subscription) {
                            $this->subscription($customer, $object->subscription);
                        }
                        break;
                    case 'customer.subscription.created':
                    case 'customer.subscription.updated':
                    case 'customer.subscription.deleted':
                    case 'customer.subscription.paused':
                    case 'customer.subscription.resumed':
                        $this->subscription($customer, $object->id);
                        break;
                    case 'invoice.created':
                    case 'invoice.finalized':
                    case 'invoice.paid':
                    case 'invoice.payment_succeeded':
                    case 'invoice.payment_failed':
                    case 'invoice.marked_uncollectible':
                    case 'invoice.voided':
                        $this->invoice($customer, $object->id);
                        break;
                    default:
                        return;
                }

                StripeWebhookEvent::updateOrCreate(
                    ['stripe_event_id' => $event->id],
                    ['type' => $event->type, 'processed_at' => now()],
                );
            });
        } catch (ApiErrorException) {
            throw new BillingFailure('Stripe synchronization failed. Retry delivery.');
        }
    }

    private function subscription(StripeCustomer $customer, string $id): bool
    {
        $remote = $this->stripe->client()->subscriptions->retrieve($id, [
            'expand' => ['default_payment_method', 'customer.invoice_settings.default_payment_method'],
        ]);
        $owner = $remote->customer->id ?? $remote->customer;
        $item = $remote->items->data[0] ?? null;
        $priceId = $item->price->id ?? null;
        if ($remote->livemode !== false || $remote->id !== $id || $owner !== $customer->stripe_customer_id
            || ($remote->metadata->rasin_user_id ?? null) !== (string) $customer->user_id
            || ! is_string($priceId) || BillingPlans::forPrice($priceId) === null) {
            return false;
        }

        $payment = $remote->default_payment_method ?? $remote->customer->invoice_settings->default_payment_method ?? null;
        $local = StripeSubscription::firstOrNew([
            'stripe_subscription_id' => $id,
            'user_id' => $customer->user_id,
            'stripe_customer_id' => $customer->stripe_customer_id,
        ]);
        $local->fill([
            'stripe_price_id' => $priceId,
            'status' => $remote->status,
            'current_period_start' => $this->date($item->current_period_start ?? $remote->current_period_start ?? null),
            'current_period_end' => $this->date($item->current_period_end ?? $remote->current_period_end ?? null),
            'canceled_at' => $this->date($remote->canceled_at),
            'cancel_at_period_end' => (bool) $remote->cancel_at_period_end,
            'card_brand' => $payment->card->brand ?? null,
            'card_last_four' => $payment->card->last4 ?? null,
        ]);
        $this->save($local, 'billing.subscription_updated', ['status', 'cancel_at_period_end', 'current_period_end']);

        return true;
    }

    private function invoice(StripeCustomer $customer, string $id, ?string $expectedSubscription = null): bool
    {
        $remote = $this->stripe->client()->invoices->retrieve($id);
        $subscriptionId = $remote->parent->subscription_details->subscription ?? $remote->subscription ?? null;
        if ($remote->livemode !== false || $remote->id !== $id || $remote->customer !== $customer->stripe_customer_id
            || $remote->currency !== 'usd' || ! is_string($subscriptionId)
            || ($expectedSubscription !== null && $subscriptionId !== $expectedSubscription)
            || ! $this->subscription($customer, $subscriptionId)) {
            return false;
        }

        $local = StripeInvoice::firstOrNew([
            'stripe_invoice_id' => $id,
            'user_id' => $customer->user_id,
            'stripe_customer_id' => $customer->stripe_customer_id,
        ]);
        $local->fill([
            'stripe_subscription_id' => $subscriptionId,
            'amount_cents' => $remote->status === 'paid' ? $remote->amount_paid : $remote->amount_due,
            'currency' => $remote->currency,
            'status' => $remote->status,
            'issued_at' => $this->date($remote->status_transitions->finalized_at ?? $remote->created),
            'paid_at' => $this->date($remote->status_transitions->paid_at ?? null),
        ]);
        [$start, $end] = $this->coverage($remote, $subscriptionId);
        $local->fill(['coverage_start' => $start, 'coverage_end' => $end]);
        $this->save($local, 'billing.invoice_updated', ['status', 'amount_cents', 'paid_at', 'coverage_end']);

        return true;
    }

    // Use the recurring subscription line's service period instead of the invoice's overall dates.
    // A renewal can advance the subscription dates before its invoice has actually been paid.
    private function coverage(\Stripe\Invoice $invoice, string $subscriptionId): array
    {
        if ($invoice->status !== 'paid' || $invoice->amount_paid <= 0 || ($invoice->paid_out_of_band ?? false)
            || ($invoice->lines->has_more ?? false)) {
            return [null, null];
        }

        $periods = [];
        foreach ($invoice->lines->data ?? [] as $line) {
            $details = $line->parent->subscription_item_details ?? null;
            $priceId = $line->pricing->price_details->price ?? $line->price->id ?? null;
            $lineSubscription = $details->subscription ?? $line->subscription ?? null;
            $start = $line->period->start ?? null;
            $end = $line->period->end ?? null;
            if ($lineSubscription !== $subscriptionId || ($details->proration ?? $line->proration ?? false)
                || ($line->amount ?? 0) <= 0 || ! is_string($priceId) || BillingPlans::forPrice($priceId) === null
                || ! is_int($start) || ! is_int($end) || $start >= $end) {
                continue;
            }
            $periods[] = [$this->date($start), $this->date($end)];
        }

        return count($periods) === 1 ? $periods[0] : [null, null];
    }

    private function save(StripeSubscription|StripeInvoice $record, string $action, array $fields): void
    {
        if ($record->exists && ! $record->isDirty()) {
            return;
        }

        $before = $record->getOriginal();
        $record->save();
        $this->audit->log($action, $record, array_intersect_key($before, array_flip($fields)),
            $record->only($fields), $record->user_id, 'system');
    }

    private function date(?int $timestamp): ?Carbon
    {
        return $timestamp === null ? null : Carbon::createFromTimestampUTC($timestamp);
    }
}

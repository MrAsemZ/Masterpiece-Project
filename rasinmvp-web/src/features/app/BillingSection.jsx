import { useContext, useEffect, useRef, useState } from 'react';
import { CreditCard } from 'lucide-react';
import { Button } from '../../components/ui';
import { api } from '../../lib/api';
import { appRequest } from './client';
import { money, useAppData } from './data';
import { endpointUsesMock, MOCK_ENDPOINTS } from './mockConfig';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useCustomer } from './useCustomer';
import { PaidAccessContext } from './PaidAccessContext';

const labels = {
  active: 'Active', trial: 'Trial', cancelled: 'Cancelled', past_due: 'Past due',
  paused: 'Paused', unpaid: 'Unpaid', incomplete: 'Payment incomplete',
};

export function BillingSection() {
  const { readOnly } = useCustomer();
  const access = useContext(PaidAccessContext);
  const reloadAccess = access?.reload;
  const [openingPlan, setOpeningPlan] = useState(null);
  const opening = useRef(false);
  const [error, setError] = useState('');
  const [confirmationFailed, setConfirmationFailed] = useState(false);
  const [confirmationAttempt, setConfirmationAttempt] = useState(0);
  const [page, setPage] = useState(1);
  const { data, loading, error: loadError, reload } = useAppData('billing', { page });
  const plan = data?.subscription;
  const invoices = data?.invoices;
  const result = new URLSearchParams(window.location.search).get('billing');
  const canSubscribe = !plan || plan.status === 'cancelled';
  const configured = data?.billing_configured === true;
  const confirmingCheckout = result === 'success' && !readOnly && access?.state !== 'active';
  const action = canSubscribe ? 'billingCheckout' : 'billingPortal';
  const busy = openingPlan !== null;

  useEffect(() => {
    if (!confirmingCheckout) return;
    const controller = new AbortController();
    let retry;

    async function confirm(remaining) {
      const payment = await appRequest('billingConfirm', undefined, undefined, controller.signal).catch(() => null);
      if (controller.signal.aborted) return;
      if (payment?.active) {
        void reload();
        void reloadAccess?.();
      } else if (remaining > 0) {
        retry = window.setTimeout(() => void confirm(remaining - 1), 1500);
      } else {
        setConfirmationFailed(true);
      }
    }

    void confirm(2);
    return () => {
      controller.abort();
      window.clearTimeout(retry);
    };
  }, [confirmingCheckout, confirmationAttempt, reload, reloadAccess]);

  useEffect(() => {
    if (window.location.hash === '#billing') document.getElementById('billing')?.scrollIntoView();
  }, [loading]);

  async function openStripe(planKey) {
    if (!configured || readOnly || opening.current || endpointUsesMock(action)
      || (canSubscribe && (!data.checkout_configured || confirmingCheckout))) return;
    opening.current = true;
    setOpeningPlan(planKey ?? 'portal');
    setError('');
    let redirecting = false;
    try {
      const response = await appRequest(action, canSubscribe ? { plan: planKey } : undefined);
      if (canSubscribe && response.subscription_exists === true) {
        await Promise.all([reload(), reloadAccess?.()]);
        return;
      }
      const origin = canSubscribe ? 'https://checkout.stripe.com' : 'https://billing.stripe.com';
      if (!response.url?.startsWith(origin + '/')) throw new Error('The Stripe link is unavailable.');
      window.location.assign(response.url);
      redirecting = true;
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not open Stripe. Please try again.');
    } finally {
      if (!redirecting) {
        opening.current = false;
        setOpeningPlan(null);
      }
    }
  }

  return (
    <section id="billing" className="card support-form" aria-labelledby="billing-title">
      <h2 id="billing-title"><CreditCard size={18} aria-hidden="true" />Billing</h2>
      <SampleNotice endpoint="billing" />
      {loadError ? <div role="alert">
        <p>Billing status is unavailable. If you just checked out, verify your subscription before trying again.</p>
        <Button type="button" onClick={() => reload()}>Retry billing</Button>
      </div> : <CustomerState loading={loading} error={null} retry={reload} />}
      {data && !loadError && <>
        {confirmingCheckout && confirmationFailed && (
          <div className="support-actions">
            <p className="form-error" role="alert">Could not verify your payment.</p>
            <Button type="button" onClick={() => {
              setConfirmationFailed(false);
              setConfirmationAttempt(attempt => attempt + 1);
            }}>Try again</Button>
          </div>
        )}
        {result === 'canceled' && canSubscribe && <p role="status">You left Stripe before paying. Choose a plan when you’re ready.</p>}
        {(!confirmingCheckout || !canSubscribe) && <div className="support-actions billing-plan">
          <div>
            <h3>{plan?.name ?? 'Choose a plan'}</h3>
            <p className="muted" role="status">{plan ? (configured ? '' : 'Last recorded · ') + (labels[plan.status] ?? 'Status unknown') : data.subscriptions_available === false ? 'Subscription status unknown' : 'No subscription on file'}</p>
          </div>
          {plan && <strong className="support-plan-price">{Number.isInteger(plan.amount_cents)
            ? <>{money(plan.amount_cents)}<small> USD / {plan.interval}</small></> : 'Price unavailable'}</strong>}
        </div>}
        {!configured && <p role="status">Billing is temporarily unavailable.</p>}
        {!canSubscribe && (
          <dl className="support-facts">
            <div><dt>{plan.ends_on ? 'Plan ends' : 'Next charge'}</dt><dd>{plan.ends_on ?? plan.next_charge_on ?? 'No charge scheduled'}</dd></div>
            <div><dt>Payment method</dt><dd>{plan.payment_method ? plan.payment_method.brand + ' ending ' + plan.payment_method.last_four : 'Unavailable'}</dd></div>
          </dl>
        )}
        {error && <p className="form-error" role="alert">{error}</p>}
        {canSubscribe ? !confirmingCheckout && <>
          {configured && !data.checkout_configured && <p role="status">Subscription plans are temporarily unavailable.</p>}
          <div className="billing-choices" aria-label="Subscription plans">
            {Object.entries(data.plans ?? {}).map(([key, option]) => <div key={key}>
              <h4>{option.name}</h4>
              <p><strong>{money(option.amount_cents)}</strong> USD / {option.interval}</p>
              <ActionButton type="button" variant="primary" onClick={() => void openStripe(key)}
                disabled={!data.checkout_configured || readOnly || busy || endpointUsesMock(action)}>
                {openingPlan === key ? 'Opening Stripe…' : `Pay ${option.name.toLowerCase()}`}
              </ActionButton>
            </div>)}
          </div>
        </> : <ActionButton type="button" variant="primary" onClick={() => void openStripe()} disabled={!configured || readOnly || busy || endpointUsesMock(action)}>
          {busy ? 'Opening Stripe…' : 'Manage billing'}
        </ActionButton>}
        {endpointUsesMock(action) && <p className="muted">Billing actions are unavailable in sample mode.</p>}
        <h3>Invoices</h3>
        {invoices.data.length === 0 && !confirmingCheckout && <p className="muted">{data.invoices_available === false ? 'Invoice history unavailable' : 'No invoices on file.'}</p>}
        <div className="support-invoice-list">
          {invoices.data.map(invoice => (
            <div className="support-invoice" key={invoice.id}>
              <span>{invoice.issued_on}</span>
              <strong>{money(invoice.amount_cents)}</strong>
              <span>{invoice.status}</span>
              {configured && !readOnly && !endpointUsesMock('billingReceipt') && invoice.downloadable ? (
                <a href={api.getUri({ url: MOCK_ENDPOINTS.billingReceipt.path.replace(':id', encodeURIComponent(invoice.id)) })}>View receipt</a>
              ) : <span className="muted">Receipt unavailable</span>}
            </div>
          ))}
        </div>
        {invoices.last_page > 1 && (
          <nav className="support-actions" aria-label="Invoice pages">
            <Button type="button" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span>Page {page} of {invoices.last_page}</span>
            <Button type="button" disabled={page >= invoices.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </nav>
        )}
      </>}
    </section>
  );
}

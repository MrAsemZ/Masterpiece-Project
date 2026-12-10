import { useState } from 'react';
import { useAuth } from '../auth/useAuth';
import { appRequest } from './client';
import { endpointUsesMock } from './mockConfig';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import { useCustomer } from './useCustomer';
import { NotificationSettings } from './NotificationSettings';
import './support-pages.css';

export default function ProfilePage() {
  const { auth, refresh } = useAuth();
  const { readOnly, reason } = useCustomer();
  const billing = useAppData('billing');
  const tax = useAppData('tax');
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  async function save(event, kind) {
    event.preventDefault();
    if (readOnly || busy) return;
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form).entries());
    if (kind === 'passwordUpdate' && values.password !== values.password_confirmation) {
      setError('The new passwords do not match.');
      return;
    }
    setBusy(kind);
    setError('');
    setNotice('');
    try {
      await appRequest(kind, values);
      if (kind === 'profileUpdate') await refresh();
      else form.reset();
      setNotice(kind === 'profileUpdate' ? 'Account details saved.' : 'Password updated.');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not save your changes. Please try again.');
    } finally {
      setBusy('');
    }
  }

  async function openBilling() {
    if (readOnly || busy) return;
    setBusy('billingPortal');
    setError('');
    try {
      const result = await appRequest('billingPortal');
      const url = new URL(result.url);
      if (url.protocol !== 'https:') throw new Error('The billing portal is not available. Please try again later.');
      window.location.assign(url.href);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not open billing. Please try again.');
    } finally {
      setBusy('');
    }
  }

  async function startCheckout() {
    if (readOnly || busy) return;
    setBusy('checkout');
    setError('');
    try {
      const result = await appRequest('billingCheckout');
      const url = new URL(result.url);
      if (url.protocol !== 'https:') throw new Error('Checkout is not available. Please try again later.');
      window.location.assign(url.href);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not start checkout. Please try again.');
    } finally {
      setBusy('');
    }
  }

  const subscription = billing.data?.subscription;
  const urlParams = new URLSearchParams(window.location.search);
  const billingSuccess = urlParams.get('billing') === 'success';
  const billingCanceled = urlParams.get('billing') === 'canceled';

  return (
    <div className="support-page">
      <header className="page-title">
        <div>
          <h1>Profile</h1>
          <p className="muted">Manage your account details, notifications, and sign-in.</p>
        </div>
      </header>
      <nav className="support-section-links" aria-label="Profile sections">
        <a href="#daily-summary">Daily email</a>
        <a href="#sms-sign-in">SMS sign-in</a>
        <a href="#account-details">Account details</a>
        <a href="#password">Password</a>
        <a href="#billing">Billing</a>
      </nav>
      {error && <p className="form-error" role="alert">{error}</p>}
      {notice && <p className="card" role="status">{notice}</p>}
      <NotificationSettings />
      <div className="support-profile-grid">
        <form id="account-details" className="card support-form" onSubmit={event => save(event, 'profileUpdate')}>
          <h2>Account details</h2>
          <SampleNotice endpoint="profileUpdate" />
          <fieldset disabled={readOnly || !!busy}>
            <label>Full name<input name="name" autoComplete="name" required defaultValue={auth?.user.name ?? ''} /></label>
            <label>Email address<input type="email" autoComplete="email" readOnly value={auth?.user.email ?? ''} /><small>Email changes are not part of this profile form.</small></label>
            <label>Business name<input name="business_name" required maxLength={255} autoComplete="organization" defaultValue={auth?.user.business_name ?? ''} /></label>
          </fieldset>
          <ActionButton type="submit" disabled={!!busy}>{busy === 'profileUpdate' ? 'Saving…' : 'Save changes'}</ActionButton>
        </form>
        <section className="card support-form">
          <h2>Tax profile</h2>
          <SampleNotice endpoint="tax" />
          <CustomerState loading={tax.loading} error={tax.error} retry={tax.reload} />
          {tax.data && (
            <dl className="support-facts">
              <div><dt>Tax year</dt><dd>{tax.data.profile.tax_year}</dd></div>
              <div><dt>Filing status</dt><dd>{tax.data.profile.filing_status === 'single' ? 'Single filer' : tax.data.profile.filing_status}</dd></div>
              <div><dt>Taxes estimated</dt><dd>{tax.data.profile.jurisdiction}</dd></div>
            </dl>
          )}
          <p className="muted">Rasin currently estimates federal tax for single filers. State income tax isn't included yet.</p>
        </section>
        <form id="password" className="card support-form" onSubmit={event => save(event, 'passwordUpdate')}>
          <h2>Change password</h2>
          <SampleNotice endpoint="passwordUpdate" />
          <fieldset disabled={readOnly || !!busy}>
            <label>Current password<input name="current_password" type="password" autoComplete="current-password" required /></label>
            <label>New password<input name="password" type="password" autoComplete="new-password" required minLength={8} /></label>
            <label>Confirm new password<input name="password_confirmation" type="password" autoComplete="new-password" required minLength={8} /></label>
          </fieldset>
          <ActionButton type="submit" disabled={!!busy}>{busy === 'passwordUpdate' ? 'Updating…' : 'Update password'}</ActionButton>
        </form>
      </div>
      <section id="billing" className="card support-form">
        <h2>Billing</h2>
        <SampleNotice endpoint="billing" />
        <CustomerState loading={billing.loading} error={billing.error} retry={billing.reload} />
        {billing.data && (
          <>
            {subscription ? (
              <>
                <div className="support-actions">
                  <div>
                    <h3>{subscription.name}</h3>
                    <p className="muted">Status: {subscription.status}</p>
                    {billingSuccess && !subscription.current_period_end && (
                      <p className="form-notice" role="status">Subscription confirmed. Your plan is now active.</p>
                    )}
                    {billingCanceled && (
                      <p className="form-error" role="alert">Checkout was canceled. No subscription was created.</p>
                    )}
                  </div>
                  <strong className="support-plan-price">{money(subscription.amount_cents)}<small> / {subscription.interval}</small></strong>
                </div>
                <dl className="support-facts">
                  <div><dt>Next charge</dt><dd>{subscription.next_charge_on ?? 'No charge scheduled'}</dd></div>
                  <div><dt>Payment method</dt><dd>{subscription.payment_method ? `${subscription.payment_method.brand} ending ${subscription.payment_method.last_four}` : 'No payment method'}</dd></div>
                </dl>
                <ActionButton
                  type="button"
                  onClick={openBilling}
                  disabled={!!busy || endpointUsesMock('billingPortal')}
                  title={endpointUsesMock('billingPortal') ? 'Billing portal is unavailable in sample mode.' : undefined}
                >
                  {busy === 'billingPortal' ? 'Opening…' : 'Manage billing'}
                </ActionButton>
                {endpointUsesMock('billingPortal') && <p className="muted">The billing portal is unavailable in sample mode.</p>}
              </>
            ) : (
              <>
                <div className="support-empty">
                  <h3>No subscription yet</h3>
                  <p>Subscribe to Rasin for $19.99/month to unlock all features.</p>
                  {billingCanceled && <p className="form-error" role="alert">Checkout was canceled. You can try again when ready.</p>}
                </div>
                <ActionButton
                  type="button"
                  onClick={startCheckout}
                  disabled={!!busy || endpointUsesMock('billingCheckout')}
                  title={endpointUsesMock('billingCheckout') ? 'Checkout is unavailable in sample mode.' : undefined}
                >
                  {busy === 'checkout' ? 'Redirecting…' : 'Subscribe'}
                </ActionButton>
                {endpointUsesMock('billingCheckout') && <p className="muted">Checkout is unavailable in sample mode.</p>}
              </>
            )}
            <h3>Invoices</h3>
            {billing.data.invoices.data.length === 0 ? (
              <p className="muted">No invoices yet.</p>
            ) : (
              <div className="support-invoice-list">
                {billing.data.invoices.data.map(invoice => (
                  <div className="support-invoice" key={invoice.id}>
                    <span>{invoice.issued_on}</span>
                    <strong>{money(invoice.amount_cents)}</strong>
                    <span>Status: {invoice.status}</span>
                    {readOnly || endpointUsesMock('billingReceipt') || !invoice.downloadable ? (
                      <button
                        type="button"
                        disabled
                        title={readOnly ? reason : 'Receipt unavailable in sample mode or for this invoice.'}
                      >
                        Download receipt
                      </button>
                    ) : (
                      <a href={`http://localhost:8000/api/billing/invoices/${encodeURIComponent(invoice.id)}/receipt`}>
                        Download receipt
                      </a>
                    )}
                  </div>
                ))}
              </div>
            )}
            {endpointUsesMock('billingReceipt') && <p className="muted">Sample receipts cannot be downloaded.</p>}
          </>
        )}
      </section>
    </div>
  );
}
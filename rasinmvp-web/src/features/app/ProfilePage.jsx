import { useState } from 'react';
import { useAuth } from '../auth/useAuth';
import { appRequest } from './client';
import { BillingSection } from './BillingSection';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useAppData } from './data';
import { useCustomer } from './useCustomer';
import { NotificationSettings } from './NotificationSettings';
import './support-pages.css';

export default function ProfilePage() {
  const { auth, refresh } = useAuth();
  const { readOnly } = useCustomer();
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
      <BillingSection />
    </div>
  );
}

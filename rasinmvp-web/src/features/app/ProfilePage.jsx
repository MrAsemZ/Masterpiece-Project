import { useState } from 'react';
import { CreditCard, KeyRound, Mail, Smartphone, UserRound } from 'lucide-react';
import { useAuth } from '../auth/useAuth';
import { appRequest } from './client';
import { BillingSection } from './BillingSection';
import { Link, useSearchParams } from 'react-router-dom';
import { ActionButton, SampleNotice } from './shared';
import { useCustomer } from './useCustomer';
import { NotificationSettings } from './NotificationSettings';
import './support-pages.css';
import './guides.css';

export default function ProfilePage() {
  const { auth, refresh } = useAuth();
  const { readOnly } = useCustomer();
  const [params] = useSearchParams();
  const [busy, setBusy] = useState('');
  const [feedback, setFeedback] = useState(null);
  const emailVerified = auth?.user.email_verified;
  const verificationAvailable = auth?.user.email_verification_available;

  function feedbackFor(kind) {
    if (feedback?.kind !== kind) return null;
    return feedback.error ? <p className="form-error" role="alert">{feedback.error}</p>
      : <p className="profile-feedback" role="status">{feedback.notice}</p>;
  }

  async function sendVerification() {
    if (busy || readOnly || emailVerified || !verificationAvailable) return;
    setBusy('emailVerification');
    setFeedback(null);
    try {
      const response = await appRequest('sendAccountEmailVerification');
      if (response?.verified) await refresh();
      setFeedback({ kind: 'emailVerification', notice: response?.verified
        ? 'Your email address is verified.' : 'Check your inbox for the verification link.' });
    } catch (cause) {
      setFeedback({ kind: 'emailVerification', error: cause instanceof Error ? cause.message : 'Could not send the verification link.' });
    } finally {
      setBusy('');
    }
  }

  async function save(event, kind) {
    event.preventDefault();
    if (readOnly || busy) return;
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form).entries());
    if (kind === 'passwordUpdate' && values.password !== values.password_confirmation) {
      setFeedback({ kind, error: 'The new passwords do not match.' });
      return;
    }
    setBusy(kind);
    setFeedback(null);
    try {
      await appRequest(kind, values);
      if (kind === 'profileUpdate') await refresh();
      else form.reset();
      setFeedback({ kind, notice: kind === 'profileUpdate' ? 'Account details saved.' : 'Password updated.' });
    } catch (cause) {
      setFeedback({ kind, error: cause instanceof Error ? cause.message : 'Could not save your changes. Please try again.' });
    } finally {
      setBusy('');
    }
  }

  return (
    <div className="support-page profile-page">
      <header className="page-title">
        <div>
          <h1>Profile</h1>
          <p className="muted">Manage your notifications, sign-in, account details and billing.</p>
        </div>
      </header>
      <nav className="support-section-links" aria-label="Profile sections">
        <a href="#daily-summary"><Mail size={16} aria-hidden="true" />Daily email</a>
        <a href="#sms-sign-in"><Smartphone size={16} aria-hidden="true" />SMS sign-in</a>
        <a href="#account-details"><UserRound size={16} aria-hidden="true" />Account details</a>
        <a href="#password"><KeyRound size={16} aria-hidden="true" />Password</a>
        <a href="#billing"><CreditCard size={16} aria-hidden="true" />Billing</a>
      </nav>
      <NotificationSettings />
      <div className="support-profile-grid">
        <form id="account-details" className="card support-form" onSubmit={event => save(event, 'profileUpdate')}>
          <h2><UserRound size={18} aria-hidden="true" />Account details</h2>
          <SampleNotice endpoint="profileUpdate" />
          <fieldset disabled={readOnly || !!busy}>
            <label>Full name<input name="name" autoComplete="name" required defaultValue={auth?.user.name ?? ''} /></label>
            <label>Email address<input type="email" autoComplete="email" readOnly value={auth?.user.email ?? ''} />
              {!readOnly && <small>{emailVerified ? 'Verified' : 'Unverified'}</small>}
            </label>
            <label>Business name<input name="business_name" required maxLength={255} autoComplete="organization" defaultValue={auth?.user.business_name ?? ''} /></label>
          </fieldset>
          {!readOnly && !emailVerified && <div className="support-actions">
            {verificationAvailable ? <ActionButton type="button" disabled={!!busy} onClick={sendVerification}>
              {busy === 'emailVerification' ? 'Sending…' : 'Send verification email'}
            </ActionButton> : <small className="muted">Verification email is unavailable right now.</small>}
          </div>}
          {!readOnly && params.get('email_verification') === 'invalid' && !emailVerified && !feedback &&
            <p className="form-error" role="alert">This link expired or belongs to another account. Request a new link.</p>}
          {!readOnly && params.get('email_verification') === 'complete' && emailVerified && !feedback &&
            <p className="profile-feedback" role="status">Your email address is verified.</p>}
          {feedbackFor('emailVerification')}
          {feedbackFor('profileUpdate')}
          <ActionButton type="submit" disabled={!!busy}>{busy === 'profileUpdate' ? 'Saving…' : 'Save changes'}</ActionButton>
        </form>
        <form id="password" className="card support-form" onSubmit={event => save(event, 'passwordUpdate')}>
          <h2><KeyRound size={18} aria-hidden="true" />Change password</h2>
          <SampleNotice endpoint="passwordUpdate" />
          <fieldset disabled={readOnly || !!busy}>
            <label>Current password<input name="current_password" type="password" autoComplete="current-password" required /></label>
            <label>New password<input name="password" type="password" autoComplete="new-password" required minLength={8} /></label>
            <label>Confirm new password<input name="password_confirmation" type="password" autoComplete="new-password" required minLength={8} /></label>
          </fieldset>
          {feedbackFor('passwordUpdate')}
          <ActionButton type="submit" disabled={!!busy}>{busy === 'passwordUpdate' ? 'Updating…' : 'Update password'}</ActionButton>
        </form>
      </div>
      <BillingSection />
      <section className="card support-form">
        <h2>Account support</h2>
        <p>Lost access to your phone or want to close your account? Prepare a support request. Never include passwords or verification codes.</p>
        <div className="support-actions">
          <Link to="/contact?topic=phone">Get sign-in help</Link>
          <Link to="/contact?topic=closure">Ask about closing my account</Link>
        </div>
      </section>
      <section className="card profile-preview">
        <div>
          <h2>Federal tax preview</h2>
          <p className="muted">The optional 2026 preview assumes a single filer with one service business. State taxes are excluded.</p>
        </div>
        <Link to="/app/tax-estimate">Review assumptions and preview</Link>
      </section>
    </div>
  );
}

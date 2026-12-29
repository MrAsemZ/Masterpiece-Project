import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Info, Mail, Smartphone } from 'lucide-react';
import { Button } from '../../components/ui';
import { appRequest } from './client';
import { useAppData } from './data';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';

const supportedTimezones = typeof Intl.supportedValuesOf === 'function'
  ? Intl.supportedValuesOf('timeZone') : [];

function PreferenceState({ query, label }) {
  if (query.loading) return <p role="status">Loading {label}…</p>;
  if (query.error) return <><p role="alert">Could not load {label}.</p><Button type="button" onClick={() => void query.reload()}>Try again</Button></>;
  return null;
}

function DailyDigestForm({ preferences, queryKey }) {
  const { readOnly } = useCustomer();
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const detectedTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  const zones = [...new Set(['UTC', preferences.timezone, detectedTimezone, ...supportedTimezones].filter(Boolean))];

  async function save(event) {
    event.preventDefault();
    if (busy || readOnly) return;
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError('');
    setNotice('');
    try {
      const updated = await appRequest('dailyDigestUpdate', { enabled: form.has('enabled'), timezone: form.get('timezone') });
      queryClient.setQueryData(queryKey, updated);
      setNotice('Email preferences saved.');
    } catch {
      setError('Could not save email preferences. Try again.');
    } finally {
      setBusy(false);
    }
  }

  return <form className="support-form" onSubmit={save}>
    <p>The email counts new transactions, category suggestions, and approvals that kept or changed the suggested category. Days without activity are skipped.</p>
    <p className="delivery-note"><Info size={16} aria-hidden="true" />{preferences.delivery_available
      ? 'Email delivery is configured.'
      : 'Email delivery is not configured yet. You can save your preference now.'}</p>
    <fieldset disabled={busy || readOnly}>
      <label className="support-check"><input type="checkbox" name="enabled" defaultChecked={preferences.enabled} />Email me a daily summary</label>
      <label>Summary time zone<select name="timezone" defaultValue={preferences.timezone}>{zones.map(zone => <option key={zone} value={zone}>{zone.replaceAll('_', ' ')}</option>)}</select></label>
    </fieldset>
    {notice && <p role="status" className="profile-feedback">{notice}</p>}
    {error && <p className="form-error" role="alert">{error}</p>}
    <ActionButton type="submit" disabled={busy}>{busy ? 'Saving…' : 'Save email preferences'}</ActionButton>
  </form>;
}

function SmsForm({ security, queryKey }) {
  const { readOnly } = useCustomer();
  const queryClient = useQueryClient();
  const [codeSent, setCodeSent] = useState(false);
  const [phone, setPhone] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const codeInput = useRef(null);
  const phoneInput = useRef(null);
  const focusPhone = useRef(false);

  useEffect(() => {
    if (busy || readOnly) return;
    if (codeSent) codeInput.current?.focus();
    else if (focusPhone.current) {
      phoneInput.current?.focus();
      focusPhone.current = false;
    }
  }, [codeSent, busy, readOnly]);

  function restartVerification() {
    focusPhone.current = true;
    setCodeSent(false);
    setError('');
  }

  async function submit(event) {
    event.preventDefault();
    if (busy || readOnly || !security.available) return;
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    setBusy(true);
    setError('');
    try {
      if (codeSent) {
        const updated = await appRequest('smsSecurityConfirm', fields);
        queryClient.setQueryData(queryKey, updated);
        setCodeSent(false);
        setPhone('');
      } else {
        await appRequest('smsSecurityStart', fields);
        setPhone(fields.phone);
        setCodeSent(true);
      }
    } catch (cause) {
      if (codeSent && cause.status === 409) {
        restartVerification();
        void queryClient.invalidateQueries({ queryKey, exact: true });
      }
      setError(cause instanceof Error ? cause.message : 'Could not verify your phone. Try again.');
    } finally {
      setBusy(false);
    }
  }

  return <>
    {security.enrolled ? <p role="status">SMS sign-in is on for {security.masked_phone}.</p>
      : <p>Add a phone number to receive a one-time code after you enter your password.</p>}
    {!security.available && <p className="delivery-note"><Info size={16} aria-hidden="true" />{security.enrolled
      ? 'SMS delivery is unavailable right now.' : 'SMS delivery is not configured yet.'}</p>}
    {security.available && !security.enrolled && <form className="support-form" onSubmit={submit} key={String(codeSent)}>
      <fieldset disabled={busy || readOnly}>
        {codeSent ? <><p role="status">Check your phone for a verification code.</p>
          <label>Verification code<input ref={codeInput} name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required /></label></>
          : <><label>Mobile number<input ref={phoneInput} name="phone" type="tel" autoComplete="tel" placeholder="+15551234567" defaultValue={phone} maxLength={16} required /><small>Include the + and country code.</small></label>
            <label>Current password<input name="current_password" type="password" autoComplete="current-password" required /></label></>}
      </fieldset>
      {error && <p className="form-error" role="alert">{error}</p>}
      <div className="support-actions">
        <ActionButton type="submit" disabled={busy}>{busy ? 'Please wait…' : codeSent ? 'Verify phone' : 'Send code'}</ActionButton>
        {codeSent && <ActionButton type="button" disabled={busy} onClick={restartVerification}>Start again</ActionButton>}
      </div>
    </form>}
  </>;
}

export function NotificationSettings() {
  const digest = useAppData('dailyDigest');
  const sms = useAppData('smsSecurity');

  return <div className="support-profile-grid" aria-label="Notifications and sign-in">
    <section id="daily-summary" className="card support-form" aria-labelledby="daily-summary-title">
      <h2 id="daily-summary-title"><Mail size={18} aria-hidden="true" />Daily email summary</h2>
      <PreferenceState query={digest} label="email preferences" />
      {digest.data && <DailyDigestForm preferences={digest.data} queryKey={digest.queryKey} />}
    </section>
    <section id="sms-sign-in" className="card support-form" aria-labelledby="sms-sign-in-title">
      <h2 id="sms-sign-in-title"><Smartphone size={18} aria-hidden="true" />SMS sign-in verification</h2>
      <PreferenceState query={sms} label="SMS settings" />
      {sms.data && <SmsForm security={sms.data} queryKey={sms.queryKey} />}
    </section>
  </div>;
}

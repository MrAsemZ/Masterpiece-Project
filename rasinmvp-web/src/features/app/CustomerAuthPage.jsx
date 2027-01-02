import LedgerMark from '../../components/ui/LedgerMark';
import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import Appearance from '../theme/Appearance';
import { appRequest } from './client';
import './dashboard-auth.css';
import './entry.css';

function Field({ label, errors, ...props }) {
  const message = errors[props.name]?.[0];
  return <label>{label}
    <input {...props} required aria-invalid={message ? true : undefined} aria-describedby={message ? props.name + '-error' : undefined} />
    {message && <span id={props.name + '-error'} className="form-error">{message}</span>}
  </label>;
}

const headings = { login: 'Welcome back', register: 'Create an account', forgot: 'Reset your password', reset: 'Choose a new password' };
const labels = { login: 'Log in', register: 'Create account', forgot: 'Send reset link', reset: 'Reset password' };
const endpoints = { login: 'login', register: 'register', forgot: 'forgotPassword', reset: 'resetPassword' };

export function CustomerAuthFrame({ children }) {
  return <main className="customer-auth-page">
    <div className="customer-auth-brand"><Link className="brand" to="/"><LedgerMark size={32}/>Rasin</Link><p>Your books,<br/>ready for <em>review.</em></p></div>
    <section className="card customer-auth-card" aria-labelledby="customer-auth-heading">{children}</section>
    <Appearance />
  </main>;
}

export default function CustomerAuthPage({ mode }) {
  const [params] = useSearchParams();
  const { refresh } = useAuth();
  const navigate = useNavigate();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [challenge, setChallenge] = useState(null);
  const [loginEmail, setLoginEmail] = useState('');
  const [fields, setFields] = useState({});
  const form = useRef(null);
  useEffect(() => {
    if (Object.keys(fields).length) form.current?.querySelector('[aria-invalid="true"]')?.focus();
  }, [fields]);
  const codeInput = useRef(null);
  const passwordInput = useRef(null);
  const focusPassword = useRef(false);
  const needsCode = mode === 'login' && challenge !== null;
  useEffect(() => {
    if (needsCode) codeInput.current?.focus();
    else if (focusPassword.current) {
      passwordInput.current?.focus();
      focusPassword.current = false;
    }
  }, [needsCode]);

  function restartSignIn() {
    focusPassword.current = true;
    setChallenge(null);
    setError('');
    setFields({});
  }

  async function submit(event) {
    event.preventDefault();
    if (busy) return;
    setError('');
    setMessage('');
    setFields({});
    const values = Object.fromEntries(new FormData(event.currentTarget));
    if ((mode === 'register' || mode === 'reset') && values.password !== values.password_confirmation) { setFields({ password_confirmation: ['Passwords do not match.'] }); return; }
    if (mode === 'reset' && !params.get('token')) { setError('This reset link is missing its token. Request a new reset link.'); return; }
    setBusy(true);
    try {
      const response = await appRequest(needsCode ? 'loginSmsOtp' : endpoints[mode], mode === 'reset' ? { ...values, token: params.get('token') } : values);
      if (mode === 'login' && !needsCode && response?.otp_required) {
        setLoginEmail(values.email);
        setChallenge(response);
        return;
      }
      if (mode === 'login' || mode === 'register') { await refresh(); navigate('/workspace', { replace: true }); }
      else setMessage(mode === 'forgot' ? "If that email has an account, we'll send a reset link." : 'Your password has been reset. You can log in now.');
    } catch (cause) {
      if (needsCode && cause.status === 409) {
        restartSignIn();
        setError(cause.message);
      } else if (cause.fieldErrors && Object.keys(cause.fieldErrors).some(key => form.current?.elements.namedItem(key))) {
        setFields(cause.fieldErrors);
      } else setError(cause instanceof Error ? cause.message : 'Unable to continue. Please try again.');
    } finally { setBusy(false); }
  }
  return <CustomerAuthFrame><h1 id="customer-auth-heading">{needsCode ? 'Verify your sign-in' : headings[mode]}</h1><p className="muted">{needsCode ? `Enter the code sent to ${challenge.masked_phone}.` : mode === 'login' ? 'Your books, ready when you are.' : mode === 'register' ? 'Start with your business details.' : 'Use the email address on your account.'}</p>
    {mode === 'login' && params.get('email_verification') === 'signin' && <p className="customer-auth-notice">Sign in, then reopen the verification link in this browser.</p>}
    {needsCode ? <form ref={form} onSubmit={submit} className="customer-auth-form" key="sms-code">
      <Field errors={fields} label="Verification code" ref={codeInput} name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} />
      {error && <p className="form-error" role="alert">{error}</p>}
      <button className="customer-ledger-button" disabled={busy}>{busy ? 'Verifying…' : 'Verify and sign in'}</button>
      <button className="button button-secondary" type="button" disabled={busy} onClick={restartSignIn}>Back to password</button>
      <Link to="/contact?topic=phone">Lost access to your phone?</Link>
    </form> : <>
    <form ref={form} onSubmit={submit} className="customer-auth-form" key={mode}>
      {mode === 'register' && <><Field errors={fields} label="Name" name="name" autoComplete="name" /><Field errors={fields} label="Business name" name="business_name" autoComplete="organization" /></>}
      <Field errors={fields} label="Email" name="email" type="email" autoComplete="email" defaultValue={loginEmail || params.get('email') || ''} />
      {mode !== 'forgot' && <Field errors={fields} label={mode === 'reset' ? 'New password' : 'Password'} ref={passwordInput} name="password" type="password" autoComplete={mode === 'login' ? 'current-password' : 'new-password'} />}
      {(mode === 'register' || mode === 'reset') && <Field errors={fields} label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" />}
      {mode === 'register' && <p className="customer-auth-notice">The optional federal preview covers 2026 for a single filer with one service business.</p>}
      {error && <p className="form-error" role="alert">{error}</p>}{message && <p className="customer-auth-notice" role="status">{message}</p>}
      <button className="customer-ledger-button" disabled={busy}>{busy ? 'Please wait…' : labels[mode]}</button>
    </form>
    <div className="customer-auth-links">{mode === 'login' ? <><Link to="/app/forgot-password">Forgot password?</Link><Link to="/contact?topic=phone">Need sign-in help?</Link><p>New to Rasin? <Link to="/app/sign-up">Create an account</Link></p></> : <Link to="/login">Back to log in</Link>}{mode === 'reset' && <Link to="/app/forgot-password">Request a new reset link</Link>}</div></>}
  </CustomerAuthFrame>;
}

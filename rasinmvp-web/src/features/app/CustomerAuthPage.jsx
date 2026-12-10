import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import ThemePicker from '../theme/ThemePicker';
import { appRequest } from './client';
import { endpointUsesMock } from './mockConfig';
import { SampleNotice } from './shared';
import './dashboard-auth.css';

const headings = { login: 'Welcome back', register: 'Create an account', forgot: 'Reset your password', reset: 'Choose a new password' };
const labels = { login: 'Log in', register: 'Create account', forgot: 'Send reset link', reset: 'Reset password' };
const endpoints = { login: 'login', register: 'register', forgot: 'forgotPassword', reset: 'resetPassword' };

export default function CustomerAuthPage({ mode }) {
  const [params] = useSearchParams();
  const { refresh } = useAuth();
  const navigate = useNavigate();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [challenge, setChallenge] = useState(null);
  const codeInput = useRef(null);
  const needsCode = mode === 'login' && challenge !== null;
  useEffect(() => {
    if (needsCode) codeInput.current?.focus();
  }, [needsCode]);

  async function submit(event) {
    event.preventDefault();
    if (busy) return;
    const values = Object.fromEntries(new FormData(event.currentTarget));
    if ((mode === 'register' || mode === 'reset') && values.password !== values.password_confirmation) { setError('Passwords do not match.'); return; }
    if (mode === 'reset' && !params.get('token')) { setError('This reset link is missing its token. Request a new reset link.'); return; }
    setBusy(true); setError(''); setMessage('');
    try {
      const response = await appRequest(needsCode ? 'loginSmsOtp' : endpoints[mode], mode === 'reset' ? { ...values, token: params.get('token') } : values);
      if (mode === 'login' && !needsCode && response?.otp_required) {
        setChallenge(response);
        return;
      }
      if (mode === 'login' || mode === 'register') { await refresh(); navigate('/', { replace: true }); }
      else setMessage(endpointUsesMock(endpoints[mode]) ? mode === 'forgot' ? 'Sample request accepted. No email was sent.' : 'Sample reset complete. No real password was changed.' : mode === 'forgot' ? "If that email has an account, we'll send a reset link." : 'Your password has been reset. You can log in now.');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Unable to continue. Please try again.');
    } finally { setBusy(false); }
  }
  return <main className="customer-auth-page"><div className="customer-auth-brand"><Link className="brand" to="/login"><span className="customer-auth-mark" aria-hidden="true">≡</span>Rasin</Link><p>AI suggests. You approve.</p></div><section className="card customer-auth-card" aria-labelledby="customer-auth-heading"><h1 id="customer-auth-heading">{needsCode ? 'Verify your sign-in' : headings[mode]}</h1><p className="muted">{needsCode ? `Enter the code sent to ${challenge.masked_phone}.` : mode === 'login' ? 'Your books, ready when you are.' : mode === 'register' ? 'Start with your business details.' : 'Use the email address on your account.'}</p><SampleNotice endpoint={endpoints[mode]} />
    {needsCode ? <form onSubmit={submit} className="customer-auth-form" key="sms-code">
      <label>Verification code<input ref={codeInput} name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required /></label>
      {error && <p className="form-error" role="alert">{error}</p>}
      <button className="customer-ledger-button" disabled={busy}>{busy ? 'Verifying…' : 'Verify and sign in'}</button>
      <button className="button button-secondary" type="button" disabled={busy} onClick={() => { setChallenge(null); setError(''); }}>Back to password</button>
    </form> : <>
    <form onSubmit={submit} className="customer-auth-form" key={mode}>
      {mode === 'register' && <><label>Name<input name="name" autoComplete="name" required /></label><label>Business name<input name="business_name" autoComplete="organization" required /></label></>}
      <label>Email<input name="email" type="email" autoComplete="email" defaultValue={params.get('email') ?? ''} required /></label>
      {mode !== 'forgot' && <label>{mode === 'reset' ? 'New password' : 'Password'}<input name="password" type="password" autoComplete={mode === 'login' ? 'current-password' : 'new-password'} required /></label>}
      {(mode === 'register' || mode === 'reset') && <label>Confirm password<input name="password_confirmation" type="password" autoComplete="new-password" required /></label>}
      {mode === 'register' && <p className="customer-auth-notice">Rasin currently estimates federal tax for single filers. State income tax isn't included yet.</p>}
      {error && <p className="form-error" role="alert">{error}</p>}{message && <p className="customer-auth-notice" role="status">{message}</p>}
      <button className="customer-ledger-button" disabled={busy}>{busy ? 'Please wait…' : labels[mode]}</button>
    </form>
    <div className="customer-auth-links">{mode === 'login' ? <><Link to="/app/forgot-password">Forgot password?</Link><p>New to Rasin? <Link to="/app/sign-up">Create an account</Link></p></> : <Link to="/login">Back to log in</Link>}{mode === 'reset' && <Link to="/app/forgot-password">Request a new reset link</Link>}</div></>}
  </section><ThemePicker /></main>;
}

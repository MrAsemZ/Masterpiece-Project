import { useState, type FormEvent } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import axios from 'axios';
import { api } from '../../lib/api';
import { Button, Card } from '../../components/ui';
import { useAuth } from './useAuth';
import { useToast } from '../../components/ui/useToast';

export default function LoginPage() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const { refresh } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const location = useLocation();
  async function submit(event: FormEvent) {
    event.preventDefault(); setError(''); setBusy(true);
    try {
      await api.get('/sanctum/csrf-cookie');
      await api.post('/login', { email, password });
      await refresh();
      navigate(location.state?.from ?? '/', { replace: true });
    } catch (cause) {
      const message = axios.isAxiosError(cause) ? cause.response?.data?.message ?? 'Check your email and password.' : 'Sign-in failed. Please try again.';
      setError(message); toast({ title: 'Could not sign in', detail: message, tone: 'error' });
    } finally { setBusy(false); }
  }
  return <main className="login-page"><Card className="login-card"><div className="brand">Rasin <span>ADMIN</span></div><h1>Sign in</h1><p className="muted">Use your admin account to continue.</p>
    <form onSubmit={submit} className="form-stack"><label>Email<input autoComplete="username" type="email" required value={email} onChange={e => setEmail(e.target.value)} /></label>
      <label>Password<input autoComplete="current-password" type="password" required value={password} onChange={e => setPassword(e.target.value)} /></label>
      {error && <p className="form-error" role="alert">{error}</p>}<Button variant="primary" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</Button>
    </form></Card></main>;
}

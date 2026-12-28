import { useState } from 'react';
import { Link, Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from './useAuth';
import { Button, StatePanel } from '../../components/ui';
import { CustomerAuthFrame } from '../app/CustomerAuthPage';

function SuspendedSession() {
  const { signOut } = useAuth();
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);

  async function logout() {
    setBusy(true);
    setFailed(false);
    try {
      await signOut();
    } catch {
      setFailed(true);
      setBusy(false);
    }
  }

  return <CustomerAuthFrame>
    <h1 id="customer-auth-heading">This account is suspended</h1>
    <div className="customer-auth-form">
      <Button variant="primary" disabled={busy} onClick={logout}>{busy ? 'Logging out…' : 'Log out'}</Button>
      {failed && <p role="alert">Could not log out. Try again.</p>}
    </div>
    <div className="customer-auth-links"><Link to="/contact">Contact support</Link></div>
  </CustomerAuthFrame>;
}

export function RequireAuth() {
  const { auth, loading, error, retry } = useAuth();
  const location = useLocation();
  if (loading) return <StatePanel title="Checking your session…" />;
  if (error?.response?.data?.code === 'account_suspended') return <SuspendedSession />;
  if (error && !auth) return <StatePanel title="Could not check your session" action={<Button onClick={() => void retry()}>Try again</Button>} />;
  return auth ? <Outlet /> : <Navigate to="/login" replace state={{ from: location.pathname }} />;
}
export function RequireAdmin() {
  const { auth } = useAuth();
  if (!auth?.user.is_admin || auth.impersonating) return <Navigate to="/app" replace />;
  return <Outlet />;
}

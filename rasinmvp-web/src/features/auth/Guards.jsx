import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from './useAuth';
import { Button, StatePanel } from '../../components/ui';

export function RequireAuth() {
  const { auth, loading, error, retry } = useAuth();
  const location = useLocation();
  if (loading) return <StatePanel title="Checking your session…" />;
  if (error && !auth) return <StatePanel title="Could not check your session" action={<Button onClick={() => void retry()}>Try again</Button>} />;
  return auth ? <Outlet /> : <Navigate to="/login" replace state={{ from: location.pathname }} />;
}
export function RequireAdmin() {
  const { auth } = useAuth();
  if (!auth?.user.is_admin || auth.impersonating) return <Navigate to="/app" replace />;
  return <Outlet />;
}

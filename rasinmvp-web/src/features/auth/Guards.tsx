import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from './useAuth';
import { StatePanel } from '../../components/ui';

export function RequireAuth() {
  const { auth, loading } = useAuth();
  const location = useLocation();
  if (loading) return <StatePanel title="Checking your session…" />;
  return auth ? <Outlet /> : <Navigate to="/login" replace state={{ from: location.pathname }} />;
}
export function RequireAdmin() {
  const { auth } = useAuth();
  if (!auth?.user.is_admin && !auth?.impersonating) return <Navigate to="/login" replace />;
  return <Outlet />;
}

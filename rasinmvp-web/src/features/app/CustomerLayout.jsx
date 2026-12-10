import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { BookOpen } from 'lucide-react';
import { NavLink, Navigate, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { adminApi } from '../admin/api';
import { ActionButton } from './shared';
import { useAppData } from './data';
import { Button } from '../../components/ui';
import ThemePicker from '../theme/ThemePicker';
import './customer-shell.css';

const links = [['', 'Dashboard'], ['bank-connections', 'Bank connections'], ['review', 'Review Queue'], ['transactions', 'Transactions'], ['tax', 'Tax Estimate'], ['assistant', 'AI Assistant']];

export default function CustomerLayout() {
  const { auth, loading, refresh, signOut } = useAuth();
  const navigate = useNavigate();
  const queue = useAppData('review');
  const queryClient = useQueryClient();
  useEffect(() => {
    const refreshData = () => { void queryClient.invalidateQueries({ queryKey: ['customer'] }); };
    window.addEventListener('customer-data-changed', refreshData);
    return () => window.removeEventListener('customer-data-changed', refreshData);
  }, [queryClient]);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  if (loading) return <p role="status">Checking your session…</p>;
  if (!auth) return <Navigate to="/login" replace />;
  if (auth.user.is_admin && !auth.impersonating) return <Navigate to="/admin" replace />;
  async function exit() {
    setBusy(true); setError('');
    try { await adminApi.stopImpersonation(); await refresh(); navigate('/admin/users'); }
    catch { setError('Could not exit this session. Try again.'); }
    finally { setBusy(false); }
  }
  async function logout() {
    try { await signOut(); navigate('/login'); }
    catch { setError('Could not log out. Try again.'); }
  }
  return <div className="customer-shell">
    <a className="customer-skip" href="#customer-main">Skip to content</a>
    <aside className="customer-sidebar">
      <NavLink to="/app" className="brand"><BookOpen size={23} aria-hidden="true" />Rasin</NavLink>
      <p className="customer-business">{auth.user.business_name || auth.user.name}</p>
      <nav aria-label="Customer navigation" className="customer-nav">{links.map(([path, label]) => <NavLink key={path} to={`/app${path ? `/${path}` : ''}`} end={!path}>{label}{path === 'review' && queue.data && <span className="customer-count" aria-label={`${queue.data.counts.pending} waiting`}>{queue.data.counts.pending}</span>}</NavLink>)}
        <span className="customer-advanced">Advanced</span><NavLink to="/app/accounts">Chart of Accounts</NavLink>
      </nav>
      <div className="customer-sidebar-footer">
        <ThemePicker />
        <nav className="customer-quiet" aria-label="Account and help"><NavLink to="/app/profile">Profile</NavLink><NavLink to="/app/help">Help</NavLink><ActionButton variant="ghost" onClick={() => void logout()}>Log out</ActionButton></nav>
      </div>
    </aside>
    <main className="customer-main" id="customer-main">
      {auth.impersonating && <div className="impersonation-banner" role="status" id="customer-readonly"><strong>Viewing as {auth.user.name}, read-only.</strong><span>Read-only: nothing you do here can change this user's data.</span><Button disabled={busy} onClick={() => void exit()}>Exit</Button></div>}
      {error && <p role="alert" className="form-error">{error}</p>}<Outlet />
    </main>
  </div>;
}

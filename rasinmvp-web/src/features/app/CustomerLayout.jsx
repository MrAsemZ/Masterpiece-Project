import LedgerMark from '../../components/ui/LedgerMark';
import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { House, Landmark, ListChecks, Rows3, NotebookTabs, Calendar, MessagesSquare, Menu, PanelTop, Upload, UserRound, CircleHelp, LogOut, ListFilter } from 'lucide-react';
import { NavLink, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { adminApi } from '../admin/api';
import { ActionButton } from './shared';
import { useAppData } from './data';
import { Button, StatePanel } from '../../components/ui';
import Appearance from '../theme/Appearance';
import ReportProblem from '../support/ReportProblem';
import PaidWorkspace from './PaidWorkspace';
import * as Popover from '@radix-ui/react-popover';
import './customer-shell.css';

const links = [
  ['', 'Dashboard', House], ['bank-connections', 'Bank connections', Landmark], ['import', 'Import', Upload],
  ['review', 'Review Queue', ListChecks], ['transactions', 'Transactions', Rows3], ['rules', 'Rules', ListFilter],
  ['accounts', 'Chart of Accounts', NotebookTabs], ['tax', 'Tax Estimate', Calendar], ['assistant', 'AI Assistant', MessagesSquare],
];

export default function CustomerLayout() {
  const { auth, loading, refresh, signOut } = useAuth();
  const navigate = useNavigate();
  const queue = useAppData('review', undefined, { enabled: !!auth && !auth.user.is_admin && !auth.impersonating });
  const queryClient = useQueryClient();
  const { pathname, hash, search } = useLocation();
  useEffect(() => {
    if (!hash) window.scrollTo(0, 0);
  }, [pathname, hash]);
  useEffect(() => {
    const refreshData = event => {
      const refreshed = event.detail?.refreshedPage;
      void queryClient.invalidateQueries({
        queryKey: ['customer'],
        predicate: ({ queryKey: [, key, params] }) => key !== 'review' || !!params?.bulk_eligible || !!params?.from || (params?.page ?? 1) !== refreshed,
      });
    };
    window.addEventListener('customer-data-changed', refreshData);
    return () => window.removeEventListener('customer-data-changed', refreshData);
  }, [queryClient]);
  const [menuOpen, setMenuOpen] = useState(false);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  if (loading) return <p role="status">Checking your session…</p>;
  if (!auth) return <Navigate to="/login" replace />;
  if (auth.user.is_admin && !auth.impersonating) return <Navigate to="/admin" replace />;
  async function exit() {
    setBusy(true); setError('');
    try { await adminApi.stopImpersonation(); await refresh(); }
    catch { setError('Could not exit this session. Try again.'); }
    finally { setBusy(false); }
  }
  if (auth.impersonating) return <main className="customer-main customer-preview-paused">
    <StatePanel title="Customer preview is paused" detail="Return to administration to continue."
      action={<Button variant="primary" disabled={busy} onClick={() => void exit()}>{busy ? 'Returning…' : 'Return to administration'}</Button>} />
    {error && <p role="alert" className="form-error">{error}</p>}
  </main>;
  async function logout() {
    try { await signOut(); navigate('/login'); }
    catch { setError('Could not log out. Try again.'); }
  }
  const nav = <nav aria-label="Customer navigation" className="customer-nav">{links.map(([path, label, Icon]) =>
    <NavLink key={path} to={path ? '/app/' + path : '/app'} end={!path} onClick={() => setMenuOpen(false)}>
      <Icon size={18} aria-hidden="true"/>{label}{path === 'review' && queue.data && <span className="customer-count">{queue.data.counts.pending}</span>}
    </NavLink>)}</nav>;
  const account = <nav className="customer-quiet" aria-label="Account and help">
    <NavLink to="/app/profile" onClick={() => setMenuOpen(false)}><UserRound size={16} aria-hidden="true"/>Profile</NavLink>
    <NavLink to="/app/help" onClick={() => setMenuOpen(false)}><CircleHelp size={16} aria-hidden="true"/>Help</NavLink>
    <ActionButton variant="ghost" onClick={logout}><LogOut size={16} aria-hidden="true"/>Log out</ActionButton>
  </nav>;
  const brand = <NavLink to="/app" className="brand"><LedgerMark size={27}/>Rasin</NavLink>;
  const business = auth.user.business_name || auth.user.name;
  return <div className="customer-shell currency-workspace">
    <a className="customer-skip" href="#customer-main">Skip to content</a>
    <aside className="customer-sidebar">{brand}{nav}<div className="customer-sidebar-footer">{account}</div></aside>
    <main className="customer-main" id="customer-main">
      <header className="workspace-bar">
        <span className="workspace-name"><PanelTop size={16} aria-hidden="true"/><span title={business}>{business}</span></span>
        <div className="workspace-tools">
          <Appearance />
          <NavLink to="/app/profile" className="workspace-avatar" aria-label="Open profile" title="Open profile">
            <span aria-hidden="true">{auth.user.name.trim().slice(0, 1).toUpperCase()}</span>
          </NavLink>
          <div className="workspace-mobile">
            <Popover.Root open={menuOpen} onOpenChange={setMenuOpen}>
              <Popover.Trigger aria-label="Open customer navigation"><Menu size={23} aria-hidden="true"/></Popover.Trigger>
              <Popover.Portal><Popover.Content aria-label="Workspace menu" className="customer-menu-panel" align="end" collisionPadding={12} sideOffset={12}>
                {nav}{account}
              </Popover.Content></Popover.Portal>
            </Popover.Root>
          </div>
        </div>
      </header>
      {error && <p role="alert" className="form-error">{error}</p>}
      <PaidWorkspace pathname={pathname} search={search}><Outlet /></PaidWorkspace>
      <footer className="workspace-footer" aria-label="Workspace support">
        <ReportProblem pathname={pathname} customer={auth.user} />
      </footer>
    </main>
  </div>;
}

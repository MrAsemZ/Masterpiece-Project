import { useEffect, useRef, useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { ArrowLeft, Bot, CreditCard, FileClock, LayoutDashboard, LogOut, Menu, Users } from 'lucide-react';
import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import { useAuth } from '../auth/useAuth';
import { adminApi } from './api';
import { Button } from '../../components/ui';
import { useToast } from '../../components/ui/useToast';
import { SettingsPanel } from './SettingsPanel';
import { createAdminShortcuts, type ShortcutContext } from './shortcuts';

const nav = [
  { to: '/admin', label: 'Overview', icon: LayoutDashboard, end: true },
  { to: '/admin/users', label: 'Users', icon: Users },
  { to: '/admin/audit-log', label: 'Audit log', icon: FileClock },
  { to: '/admin/ai-accuracy', label: 'AI accuracy', icon: Bot },
  { to: '/admin/subscriptions', label: 'Subscriptions', icon: CreditCard },
];
const shortcutRegistry = createAdminShortcuts();

export default function AdminLayout() {
  const { auth, refresh, signOut } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [settingsOpen, setSettingsOpen] = useState(false);
  const [focusSection, setFocusSection] = useState<'density' | 'shortcuts' | null>(null);
  const [compact, setCompact] = useState(() => window.localStorage.getItem('rasin.table-density') === 'compact');
  const sequence = useRef('');
  const sequenceTimer = useRef<number | undefined>(undefined);
  useEffect(() => {
    document.documentElement.dataset.tableDensity = compact ? 'compact' : 'comfortable';
    window.localStorage.setItem('rasin.table-density', compact ? 'compact' : 'comfortable');
  }, [compact]);
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement;
      if (target.closest('input, textarea, select, [contenteditable="true"]')) return;
      const context: ShortcutContext = {
        navigate,
        focusUserSearch: () => {
          const search = document.querySelector<HTMLInputElement>('[data-admin-search]');
          if (search) search.focus();
          else { window.sessionStorage.setItem('rasin.focus-user-search', '1'); navigate('/admin/users'); }
        },
        openSettings: section => { setFocusSection(section ?? null); setSettingsOpen(true); },
        closeSettings: () => {
          setSettingsOpen(false);
          document.querySelectorAll<HTMLDetailsElement>('.mobile-menu[open]').forEach(menu => { menu.open = false; });
        },
      };
      const normalized = event.key === 'Escape' ? 'Esc' : event.key.toLowerCase();
      if (sequence.current) {
        const sequenceKey = `${sequence.current} then ${normalized}`;
        const match = shortcutRegistry.find(item => item.key.toLowerCase() === sequenceKey);
        sequence.current = '';
        window.clearTimeout(sequenceTimer.current);
        if (match) { event.preventDefault(); match.handler(context); return; }
      }
      if (normalized === 'g') {
        sequence.current = 'g';
        sequenceTimer.current = window.setTimeout(() => { sequence.current = ''; }, 1000);
        return;
      }
      const shortcut = shortcutRegistry.find(item => item.key.toLowerCase() === normalized);
      if (shortcut) { event.preventDefault(); shortcut.handler(context); }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [navigate]);
  async function exitImpersonation() {
    try { await adminApi.stopImpersonation(); await refresh(); toast({ title: 'Exited read-only session', tone: 'success' }); navigate('/admin/users'); }
    catch { toast({ title: 'Could not exit read-only session', tone: 'error' }); }
  }
  async function logout() { try { await signOut(); navigate('/login'); } catch { toast({ title: 'Could not log out', tone: 'error' }); } }
  const sidebar = <>
    <div className="sidebar-brand"><a href="/admin" className="brand">Rasin <span>ADMIN</span></a></div>
    <nav className="side-nav" aria-label="Admin navigation">{nav.map(({ to, label, icon: Icon, end }) =>
      <NavLink key={to} to={to} end={end}><Icon size={18} aria-hidden="true" />{label}</NavLink>)}</nav>
    <div className="sidebar-bottom"><DropdownMenu.Root><DropdownMenu.Trigger asChild><button className="admin-identity account-menu-trigger" aria-label="Open account menu"><span className="avatar">{auth?.user.name.slice(0, 1).toUpperCase()}</span><span><strong>{auth?.user.name}</strong><small>{auth?.user.email}</small></span></button></DropdownMenu.Trigger>
      <DropdownMenu.Portal><DropdownMenu.Content className="account-menu" side="top" align="start" sideOffset={8}>
        <DropdownMenu.Item asChild><a href={import.meta.env.VITE_APP_URL || '/'}><ArrowLeft size={16} aria-hidden="true" />Back to app</a></DropdownMenu.Item>
        <DropdownMenu.Item onSelect={() => void logout()}><LogOut size={16} aria-hidden="true" />Log out</DropdownMenu.Item>
      </DropdownMenu.Content></DropdownMenu.Portal>
    </DropdownMenu.Root>
    </div>
  </>;
  return <div className="admin-shell">
    <aside className="sidebar desktop-sidebar">{sidebar}</aside>
    <div className="mobile-bar"><a href="/admin" className="brand">Rasin <span>ADMIN</span></a><details className="mobile-menu"><summary aria-label="Open navigation menu"><Menu /></summary><div className="mobile-panel">{sidebar}</div></details></div>
    <main className="main-content">
      <div className="admin-tools"><SettingsPanel open={settingsOpen} onOpenChange={open => { setSettingsOpen(open); if (open) setFocusSection(null); }} focusSection={focusSection} compact={compact} onDensityChange={setCompact} shortcuts={shortcutRegistry} /></div>
      {auth?.impersonating && <div className="impersonation-banner" role="status"><strong>Viewing as {auth.user.name}, read-only.</strong><span>Activity is logged.</span><Button variant="secondary" size="sm" onClick={() => void exitImpersonation()}>Exit</Button></div>}
      <Outlet />
    </main>
  </div>;
}

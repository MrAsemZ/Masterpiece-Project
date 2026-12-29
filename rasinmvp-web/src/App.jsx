import { lazy, Suspense, useEffect } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { RequireAdmin, RequireAuth } from './features/auth/Guards';
import LoginPage from './features/auth/LoginPage';
import AdminLayout from './features/admin/AdminLayout';
import { useAuth } from './features/auth/useAuth';
import { LoadingTable, StatePanel } from './components/ui';
import CustomerLayout from './features/app/CustomerLayout';
import CustomerAuthPage from './features/app/CustomerAuthPage';

const DashboardPage = lazy(() => import('./features/app/DashboardPage'));
const ImportPage = lazy(() => import('./features/app/ImportPage'));
const BankConnectionsPage = lazy(() => import('./features/app/BankConnectionsPage'));
const ReviewPage = lazy(() => import('./features/app/ReviewPage'));
const TransactionsPage = lazy(() => import('./features/app/TransactionsPage'));
const PurchaseRulesPage = lazy(() => import('./features/app/PurchaseRulesPage'));
const TaxPage = lazy(() => import('./features/app/TaxPage'));
const AssistantPage = lazy(() => import('./features/app/AssistantPage'));
const ProfilePage = lazy(() => import('./features/app/ProfilePage'));
const HelpPage = lazy(() => import('./features/app/HelpPage'));
const AccountsPage = lazy(() => import('./features/app/AccountsPage'));

const OverviewPage = lazy(() => import('./features/admin/OverviewPage').then(module => ({ default: module.OverviewPage })));
const UsersPage = lazy(() => import('./features/admin/UsersPage').then(module => ({ default: module.UsersPage })));
const UserDetailPage = lazy(() => import('./features/admin/UserDetailPage').then(module => ({ default: module.UserDetailPage })));
const AuditLogPage = lazy(() => import('./features/admin/AuditLogPage').then(module => ({ default: module.AuditLogPage })));
const AccuracyPage = lazy(() => import('./features/admin/AccuracyPage').then(module => ({ default: module.AccuracyPage })));
const SubscriptionsPage = lazy(() => import('./features/admin/SubscriptionsPage').then(module => ({ default: module.SubscriptionsPage })));
const SupportReportsPage = lazy(() => import('./features/admin/SupportReportsPage'));
const SupportReportPage = lazy(() => import('./features/admin/SupportReportsPage').then(module => ({ default: module.SupportReportPage })));

const PublicSite = lazy(() => import('./features/public/PublicSite'));

function SiteTitle() {
  const { pathname } = useLocation();
  useEffect(() => {
    const segment = pathname.split('/').filter(Boolean).at(-1) || '';
    const names = { '': 'Bookkeeping for freelancers', app: 'Your books', admin: 'Admin overview', login: 'Sign in', terms: 'Terms of Service', privacy: 'Privacy Policy', 'ai-accuracy': 'AI accuracy' };
    const label = names[segment] || segment.replaceAll('-', ' ').replace(/^./, c => c.toUpperCase());
    document.title = label + ' · Rasin';
  }, [pathname]);
  return null;
}

function HomeRedirect() {
  const { auth, loading } = useAuth();
  if (loading) return <StatePanel title="Checking your session…" />;
  return <Navigate to={auth ? auth.user.is_admin && !auth.impersonating ? '/admin' : '/app' : '/login'} replace />;
}

function CustomerPageAlias({ pathname }) {
  const { search, hash } = useLocation();
  return <Navigate to={{ pathname, search, hash }} replace />;
}

export default function App() {
  return <><SiteTitle /><Suspense fallback={<LoadingTable />}><Routes>
    <Route path="/login" element={<LoginPage />} />
    <Route path="/app/login" element={<Navigate to="/login" replace />} />
    <Route path="/app/sign-up" element={<CustomerAuthPage mode="register" />} />
    <Route path="/app/forgot-password" element={<CustomerAuthPage mode="forgot" />} />
    <Route path="/app/reset-password" element={<CustomerAuthPage mode="reset" />} />
    <Route element={<RequireAuth />}>
      <Route path="/app" element={<CustomerLayout />}>
        <Route index element={<DashboardPage />} />
        <Route path="import" element={<ImportPage />} />
        <Route path="bank-connections" element={<BankConnectionsPage />} />
        <Route path="review" element={<ReviewPage />} />
        <Route path="transactions" element={<TransactionsPage />} />
        <Route path="rules" element={<PurchaseRulesPage />} />
        <Route path="purchase-rules" element={<Navigate to="/app/rules" replace />} />
        <Route path="tax" element={<TaxPage />} />
        <Route path="tax-estimate" element={<CustomerPageAlias pathname="/app/tax" />} />
        <Route path="assistant" element={<AssistantPage />} />
        <Route path="profile" element={<ProfilePage />} />
        <Route path="help" element={<HelpPage />} />
        <Route path="accounts" element={<AccountsPage />} />
        <Route path="chart-of-accounts" element={<CustomerPageAlias pathname="/app/accounts" />} />
      </Route>
      <Route element={<RequireAdmin />}>
        <Route path="/admin" element={<AdminLayout />}>
          <Route index element={<OverviewPage />} />
          <Route path="users" element={<UsersPage />} />
          <Route path="users/:id" element={<UserDetailPage />} />
          <Route path="audit-log" element={<AuditLogPage />} />
          <Route path="support-reports" element={<SupportReportsPage />} />
          <Route path="support-reports/:id" element={<SupportReportPage />} />
          <Route path="ai-accuracy" element={<AccuracyPage />} />
          <Route path="subscriptions" element={<SubscriptionsPage />} />
        </Route>
      </Route>
    </Route>
    <Route path="/workspace" element={<HomeRedirect />} />
    {['/', '/about', '/contact', '/legal', '/terms', '/privacy'].map(path => <Route key={path} path={path} element={<PublicSite />} />)}
    <Route path="*" element={<Navigate to="/" replace />} />
  </Routes></Suspense></>;
}

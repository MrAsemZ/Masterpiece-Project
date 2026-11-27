import { Navigate, Route, Routes } from 'react-router-dom';
import { RequireAdmin, RequireAuth } from './features/auth/Guards';
import LoginPage from './features/auth/LoginPage';
import AdminLayout from './features/admin/AdminLayout';
import { AccuracyPage, AuditLogPage, OverviewPage, SubscriptionsPage, UserDetailPage, UsersPage } from './features/admin/AdminPages';
import { useAuth } from './features/auth/useAuth';
import { StatePanel } from './components/ui';

function HomeRedirect() {
  const { auth, loading } = useAuth();
  if (loading) return <StatePanel title="Checking your session…" />;
  return <Navigate to={auth ? '/admin' : '/login'} replace />;
}

export default function App() {
  return <Routes>
    <Route path="/login" element={<LoginPage />} />
    <Route element={<RequireAuth />}>
      <Route element={<RequireAdmin />}>
        <Route path="/admin" element={<AdminLayout />}>
          <Route index element={<OverviewPage />} />
          <Route path="users" element={<UsersPage />} />
          <Route path="users/:id" element={<UserDetailPage />} />
          <Route path="audit-log" element={<AuditLogPage />} />
          <Route path="ai-accuracy" element={<AccuracyPage />} />
          <Route path="subscriptions" element={<SubscriptionsPage />} />
        </Route>
      </Route>
    </Route>
    <Route path="/" element={<HomeRedirect />} />
    <Route path="*" element={<Navigate to="/" replace />} />
  </Routes>;
}

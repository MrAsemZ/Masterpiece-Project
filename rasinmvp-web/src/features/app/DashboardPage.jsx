import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { CustomerState, SampleNotice } from './shared';
import BooksOverview from './BooksOverview';
import { useAppData } from './data';
import './dashboard-auth.css';

function BankOnboardingStep({ imported }) {
  const { data, loading } = useAppData('bankConnections');
  const connections = data?.data ?? [];
  const hasWorkingConnection = connections.some(connection => connection.status === 'connected' || connection.status === 'pending');
  const linked = hasWorkingConnection || connections.length > 0;
  let status = 'Connect a bank or upload a CSV to start.';
  if (imported) status = 'Your first transactions were imported.';
  else if (loading) status = 'Checking your bank connections…';
  else if (hasWorkingConnection) status = 'Bank linked. Transactions will appear after syncing.';
  else if (linked) status = 'Your bank connection needs attention.';

  return <li>
    <span className="customer-step">1</span>
    <div><h3>Bring in your bank transactions</h3><p className="muted">{status}</p></div>
    <div className="customer-onboarding-actions">
      <Link to="/app/bank-connections">{linked ? 'Manage bank connections' : 'Connect bank'}</Link>
      <Link to="/app/import">Upload a CSV</Link>
    </div>
  </li>;
}

export default function DashboardPage() {
  const { auth } = useAuth();
  const { data, loading, error, reload } = useAppData('dashboard');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const through = data?.period.to < today ? data.period.to : today;
  return <div className="customer-ledger-page">
    <header className="page-title"><div><h1>{data?.state === 'active' ? 'Your books' : `Welcome to Rasin${auth?.user.name ? `, ${auth.user.name}` : ''}`}</h1><p className="muted">{data?.state === 'active' ? `Approved activity · ${data.period.from} through ${through} (UTC)` : "Let's get your books started."}</p></div><Link className="customer-ledger-link" to="/app/bank-connections">Bank connections</Link></header>
    <SampleNotice endpoint="dashboard" />
    <CustomerState loading={loading} error={error} retry={reload} />
    {data && <>{data.state === 'new' ? <section className="card customer-onboarding"><h2>Getting started</h2><ol>
      <BankOnboardingStep imported={data.onboarding.first_import} />
      <li><span className="customer-step">2</span><div><h3>Review category suggestions</h3><p className="muted">Available after your first sync or CSV upload.</p><p>{data.onboarding.first_approval ? '✓ Complete' : 'Waiting for your first approval'}</p></div><Link to="/app/review">Review Queue</Link></li>
      <li><span className="customer-step">3</span><div><h3>Explore the 2026 federal preview</h3><p className="muted">Check the assumptions and finish reviewing the period’s transactions before you preview an estimate.</p></div><Link to="/app/tax-estimate?year=2026">Tax Estimate</Link></li>
    </ol><Link to="/app/help">How Rasin works</Link></section> : <BooksOverview data={data}/>}</>}
  </div>;
}

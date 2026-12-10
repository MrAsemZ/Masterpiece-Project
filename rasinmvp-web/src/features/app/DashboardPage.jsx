import { Link } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import './dashboard-auth.css';

function BankOnboardingStep({ imported }) {
  const { data, loading } = useAppData('bankConnections');
  const connections = data?.data ?? [];
  const hasWorkingConnection = connections.some(connection => connection.status === 'connected' || connection.status === 'pending');
  const linked = hasWorkingConnection || connections.length > 0;
  let status = 'Connect a bank or upload a CSV to start.';
  if (imported) status = 'Your first CSV was imported.';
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
  return <div className="customer-ledger-page">
    <header className="page-title"><div><p className="customer-eyebrow">YOUR BOOKS, AT A GLANCE</p><h1>{data?.state === 'active' ? 'Dashboard' : `Welcome to Rasin${auth?.user.name ? `, ${auth.user.name}` : ''}`}</h1><p className="muted">{data?.state === 'active' ? `Approved transactions only · ${data.period.from} to ${data.period.to}` : "Let's get your books started."}</p></div><Link className="customer-ledger-link" to="/app/bank-connections">Bank connections</Link></header>
    <SampleNotice endpoint="dashboard" />
    <CustomerState loading={loading} error={error} retry={reload} />
    {data && <>{data.state === 'new' ? <section className="card customer-onboarding"><h2>Getting started</h2><ol>
      <BankOnboardingStep imported={data.onboarding.first_import} />
      <li><span className="customer-step">2</span><div><h3>Review category suggestions</h3><p className="muted">Available after your first sync or CSV upload.</p><p>{data.onboarding.first_approval ? '✓ Complete' : 'Waiting for your first approval'}</p></div><Link to="/app/review">Review Queue</Link></li>
      <li><span className="customer-step">3</span><div><h3>See your tax estimate</h3><p className="muted">Available after you approve transactions.</p><p>{data.onboarding.estimate_ready ? '✓ Ready' : 'Not ready yet'}</p></div><Link to="/app/tax-estimate">Tax Estimate</Link></li>
    </ol><Link to="/app/help">How Rasin works</Link></section> : <>
      {data.totals ? <section className="customer-kpis" aria-label="Approved totals">{[
        ['Revenue', data.totals.revenue_cents, 'Money your business earned'],
        ['Expenses', data.totals.expenses_cents, 'Money your business spent'],
        ['Net profit', data.totals.net_profit_cents, 'What remains after expenses'],
        ['Tax set aside', data.totals.tax_set_aside_cents, 'Estimated tax amount'],
      ].map(([label, value, hint]) => <article className="card customer-kpi" key={String(label)}><h2>{label}</h2><strong>{typeof value === 'number' ? money(value) : 'Not available'}</strong><p className="muted">{hint}</p></article>)}</section> : <section className="card"><h2>Totals are not available yet</h2><p>Your transactions are saved. Accounting totals are not available from the API yet.</p></section>}
      <section className="customer-review-callout"><div><h2>{data.pending_review_count ? `${data.pending_review_count} transactions need your review` : 'Your review queue is clear'}</h2><p>AI suggests. You approve.</p></div><Link className="customer-ledger-link" to="/app/review">Review Queue</Link></section>
      <div className="customer-summary-grid"><section className="card"><h2>Monthly net profit</h2><p className="muted">Profit returned with your approved books.</p>{data.monthly_profit.length ? <dl className="customer-ledger-rows">{data.monthly_profit.map(month => <div key={month.month}><dt>{month.month}</dt><dd>{money(month.net_profit_cents)}</dd></div>)}</dl> : <p className="customer-empty-note">No monthly figures yet.</p>}</section><section className="card customer-tax-summary"><h2>Next tax payment</h2>{data.next_tax_payment ? <><strong>{money(data.next_tax_payment.amount_cents)}</strong><p className="muted">Due {data.next_tax_payment.due_on}</p></> : <p className="customer-empty-note">No payment estimate available yet.</p>}<Link to="/app/tax-estimate">See estimate →</Link><small className="muted">Estimate only. Not tax advice.</small></section></div>
    </>}</>}
  </div>;
}

import { Users, CreditCard, UserX, Rows3, ListChecks, FileClock, ChartColumn, UserPlus, CheckCheck, ArrowRight } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Card, CopyButton, ErrorPanel, LoadingTable, SampleData, Skeleton, StatePanel, StatusBadge } from '../../components/ui';
import { useOverview, useOverviewSupplement } from './hooks';
import { endpointUsesMock } from './mockConfig';
import './styles/shell-overview.css';

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });
const currencyFormat = new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' });

function DateText({ value }) {
  return <time dateTime={value}>{dateFormat.format(new Date(value))}</time>;
}

function TrendLine({ trend }) {
  const min = Math.min(...trend.values);
  const range = Math.max(...trend.values) - min;
  const points = trend.values.map((value, index) => {
    const x = 3 + index * 74 / Math.max(trend.values.length - 1, 1);
    const y = range ? 24 - (value - min) * 20 / range : 14;
    return `${x},${y}`;
  });
  return <div className="overview-trend">
    <span className="overview-trend-chip">{trend.label}</span>
    <svg viewBox="0 0 80 28" aria-hidden="true">
      <polyline points={points.join(' ')} />
    </svg>
  </div>;
}

/**
 * @typedef {Object} MetricProps
 * @property {import("react").ElementType} icon
 * @property {string} label
 * @property {string} value
 * @property {string} [detail]
 * @property {boolean} [sample]
 * @property {boolean} [featured]
 * @property {{label: string, values: number[]}} [trend]
 */
function Metric({ icon: Icon, label, value, detail, sample = false, featured = false, trend }) {
  return <Card className={featured ? 'overview-metric overview-metric-featured' : 'overview-metric'}>
    <span className="overview-metric-label"><Icon size={17} aria-hidden="true"/>{label}</span>
    <div className="overview-metric-value">
      <strong>{value}</strong>
      {sample && <SampleData />}
    </div>
    {detail && <small>{detail}</small>}
    {sample && trend && <TrendLine trend={trend} />}
  </Card>;
}

function OverviewSkeleton() {
  return <>
    <div className="overview-metric-grid">
      {Array.from({ length: 6 }, (_, index) => <Card className="overview-metric" key={index}>
        <Skeleton className="skeleton-short" />
        <Skeleton />
      </Card>)}
    </div>
    <div className="section-block"><LoadingTable rows={5} columns={4} /></div>
  </>;
}

export function OverviewPage() {
  const overview = useOverview();
  const extra = useOverviewSupplement();
  const heading = <header className="page-title dashboard-masthead">
    <div><h1>Overview</h1><p className="muted">Customers, subscriptions, and review activity</p></div>
    <Link className="button button-secondary dashboard-link" to="/admin/subscriptions">
      View subscriptions <ArrowRight size={16} aria-hidden="true" />
    </Link>
  </header>;
  if (overview.isLoading) return <>{heading}<OverviewSkeleton /></>;
  if (overview.isError || !overview.data) {
    return <>{heading}<ErrorPanel error={overview.error} retry={() => void overview.refetch()} /></>;
  }

  const data = overview.data;
  const importIssues = data.recent_import_errors.filter(item =>
    item.status === 'failed' || (Array.isArray(item.errors) ? item.errors.length > 0 : Boolean(item.errors)));
  const metrics = extra.data;
  const sample = endpointUsesMock('overviewSupplement');

  return <>
    {heading}
    <h2 className="admin-statement-title">Account activity</h2>
    <section className="overview-metric-grid" aria-label="Account and activity totals">
      <Metric icon={Users} label="Users" value={data.users.toLocaleString()} />
      <Metric icon={CreditCard} label="Paying users" value={data.paying_users.toLocaleString()} featured />
      <Metric icon={UserX} label="Suspended users" value={data.suspended_users.toLocaleString()} />
      <Metric icon={Rows3} label="Transactions" value={data.transactions.toLocaleString()} />
      <Metric icon={ListChecks} label="Pending suggestions" value={data.suggestions_pending.toLocaleString()} />
      <Metric icon={FileClock} label="Audit events" value={data.audit_events.toLocaleString()} />
    </section>
    <section className="section-block" aria-labelledby="additional-metrics">
      <div className="section-heading overview-section-heading">
        <h2 id="additional-metrics">Revenue, signups and AI quality</h2>
        <Link to="/admin/ai-accuracy">View AI accuracy</Link>
      </div>
      {extra.isLoading ? <StatePanel kind="loading" title="Loading additional metrics…" />
        : extra.isError ? <ErrorPanel error={extra.error} retry={() => void extra.refetch()} />
        : metrics ? <div className="overview-metric-grid overview-supplement-grid">
          <Metric icon={ChartColumn} label="Monthly recurring revenue" value={currencyFormat.format(metrics.mrr_cents / 100)} trend={metrics.trends?.mrr} sample={sample} featured />
          <Metric icon={UserPlus} label="Signups this week" value={metrics.signups_this_week.toLocaleString()} trend={metrics.trends?.signups} sample={sample} />
          <Metric icon={CheckCheck} label="Approved without edits" value={`${metrics.ai_accuracy_percentage}%`} detail={`${metrics.accuracy_approved.toLocaleString()} of ${metrics.accuracy_total.toLocaleString()} approvals`} sample={sample} />
        </div> : <StatePanel title="Waiting for the overview metrics API" />}
    </section>
    <h2 className="admin-statement-title">Operations</h2>
    <div className="overview-ledger-lists section-block">
      <Card>
        <div className="card-heading overview-section-heading"><h2>Latest signups</h2><Link to="/admin/users">View users</Link></div>
        {data.latest_signups.length ? <ul className="overview-ledger-rows">
          {data.latest_signups.map(user => <li className="overview-ledger-row" key={user.id}>
            <div>
              <Link className="overview-row-title" to={`/admin/users/${user.id}`}>{user.name}</Link>
              <div className="overview-row-meta">
                <span className="overview-copy"><span>{user.email}</span><CopyButton value={user.email} label={`email for ${user.name}`} /></span>
                <span className="overview-copy">ID #{user.id}<CopyButton value={user.id} label={`user ID ${user.id}`} /></span>
              </div>
            </div>
            <DateText value={user.created_at} />
          </li>)}
        </ul> : <StatePanel title="No signups yet" detail="New accounts will appear here." />}
      </Card>
      <Card className={importIssues.length ? "attention-list" : ""}>
        <div className="card-heading overview-section-heading"><h2>Recent import errors</h2><span className="muted">{importIssues.length} logged</span></div>
        {importIssues.length ? <ul className="overview-ledger-rows">
          {importIssues.map(item => <li className="overview-ledger-row" key={item.id}>
            <div>
              <strong className="overview-row-title">{item.original_filename ?? `Import #${item.id}`}</strong>
              <div className="overview-row-meta"><span className="overview-copy">User #{item.user_id}<CopyButton value={item.user_id} label={`user ID ${item.user_id}`} /></span></div>
            </div>
            <div className="row-end"><StatusBadge status={item.status} tone="red" /><DateText value={item.created_at} /></div>
          </li>)}
        </ul> : <StatePanel title="No recent import errors" />}
      </Card>
    </div>
  </>;
}

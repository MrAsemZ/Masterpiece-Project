import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Button, Card, CopyButton, ErrorPanel, LoadingTable, PageTitle, SampleData, StatePanel, StatusBadge } from '../../components/ui';
import { endpointUsesMock } from './mockConfig';
import { useSubscriptions } from './hooks';
import './styles/audit.css';

function money(cents) { return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(cents / 100); }
function DateText({ value }) { return value ? <time dateTime={value} title={new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })}>{new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}</time> : <>—</>; }

function SubscriptionReport({ month, currentMonth, onMonthChange, query }) {
  const report = query.data?.report;
  const hasTotals = !endpointUsesMock('subscriptions') && report?.month === month && report.currency === 'USD'
    && ['sandbox', 'live'].includes(report.mode)
    && [report.payments_received_cents, report.active_monthly, report.active_yearly]
      .every(value => Number.isSafeInteger(value) && value >= 0);

  return <section className="subscription-report" aria-labelledby="subscription-report-title" aria-busy={query.isLoading}>
    <div className="subscription-report-heading">
      <div>
        <h2 id="subscription-report-title">Subscription payments</h2>
        {hasTotals && report.mode === 'sandbox' && <StatusBadge status="Sandbox" tone="neutral" />}
      </div>
      <label>
        Payment month (UTC)
        <input type="month" value={month} min="1000-01" max={currentMonth} onChange={event => {
          const value = event.target.value;
          if (event.target.validity.valid && /^\d{4}-\d{2}$/.test(value)) onMonthChange(value);
        }} />
      </label>
    </div>
    {query.isLoading ? <p role="status">Loading subscription payments…</p>
      : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} />
        : hasTotals ? <dl className="metric-grid metric-grid-3">
          {[
            ['Payments received', money(report.payments_received_cents)],
            ['Active monthly subscribers', report.active_monthly.toLocaleString()],
            ['Active yearly subscribers', report.active_yearly.toLocaleString()],
          ].map(([label, value]) => <div className="card metric" key={label}>
            <dt className="metric-label">{label}</dt>
            <dd className="ledger-total">{value}</dd>
          </div>)}
        </dl> : <StatePanel title="Subscription totals unavailable" />}
  </section>;
}

export function SubscriptionsPage() {
  const [currentMonth] = useState(() => new Date().toISOString().slice(0, 7));
  const [month, setMonth] = useState(currentMonth);
  const [page, setPage] = useState(1);
  const query = useSubscriptions(month, page);
  return <><PageTitle title="Subscriptions" description="Plans and billing state" />
    <SubscriptionReport month={month} currentMonth={currentMonth} onMonthChange={value => { setMonth(value); setPage(1); }} query={query} />
    {query.isLoading ? <LoadingTable rows={6} columns={5} /> : !query.data ? null : query.data.total === 0 ? <StatePanel title="No subscription records" detail="There are no plans to review yet." action={<Link className="button button-secondary empty-action" to="/admin/users">Browse users</Link>} /> : <>
      <div className="section-block"><Card className="table-card subscription-ledger"><h2>Plans and billing</h2>{endpointUsesMock('subscriptions') && <SampleData />}<div className="table-scroll"><table className="subscription-ledger-table"><thead><tr>{['Customer', 'Plan', 'Billing state', 'Amount', 'Period ends'].map(label => <th key={label} scope="col">{label}</th>)}</tr></thead><tbody>{query.data.data.map(row => <tr key={row.id}>
        <td data-label="Customer">
          <span className="subscription-customer">
            <strong>{row.user_name}</strong>
            <small className="customer-meta">
              <span className="copy-value"><span>{row.email}</span><CopyButton value={row.email} label={`email for ${row.user_name}`} /></span>
              <span className="copy-value"><span>ID #{row.user_id}</span><CopyButton value={row.user_id} label={`user ID ${row.user_id}`} /></span>
            </small>
          </span>
        </td>
        <td data-label="Plan">{row.plan}</td>
        <td data-label="Billing state"><StatusBadge status={row.status.replace('_', ' ')} tone={row.status === 'active' ? 'green' : row.status === 'past_due' ? 'red' : 'neutral'} /></td>
        <td data-label="Amount">{row.amount_cents === null ? '—' : money(row.amount_cents)}</td>
        <td data-label="Period ends"><DateText value={row.current_period_end} /></td>
      </tr>)}</tbody></table></div></Card>
      </div>
      {query.data.last_page > 1 && <nav className="pagination" aria-label="Subscription pages">
        <span>Page {query.data.current_page} of {query.data.last_page}</span>
        <div>
          <Button type="button" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</Button>
          <Button type="button" disabled={page >= query.data.last_page} onClick={() => setPage(page + 1)}>Next</Button>
        </div>
      </nav>}
    </>}
  </>;
}

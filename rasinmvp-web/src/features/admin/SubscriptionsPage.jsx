import { Link } from 'react-router-dom';
import { Card, CopyButton, ErrorPanel, LoadingTable, PageTitle, SampleData, StatePanel, StatusBadge } from '../../components/ui';
import { endpointUsesMock } from './mockConfig';
import { useSubscriptions } from './hooks';
import './styles/audit.css';

function money(cents) { return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(cents / 100); }
function DateText({ value }) { return value ? <time dateTime={value} title={new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })}>{new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}</time> : <>—</>; }

export function SubscriptionsPage() {
  const query = useSubscriptions();
  return <><PageTitle title="Subscriptions" description="Plans and billing state" />
    {query.isLoading ? <LoadingTable rows={6} columns={5} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : !query.data ? <StatePanel title="Waiting for subscription API" detail="Subscription plans and billing details will appear when that API is available." action={<Link className="button button-secondary empty-action" to="/admin">Back to overview</Link>} /> : query.data.data.length === 0 ? <StatePanel title="No subscription records" detail="There are no plans to review yet." action={<Link className="button button-secondary empty-action" to="/admin/users">Browse users</Link>} /> : <>
      <Card className="metric">
        <span className="metric-label">Subscription records</span>
        <div className="audit-metric-value">
          <strong className="ledger-total">{query.data.total.toLocaleString()}</strong>
          {endpointUsesMock('subscriptions') && <SampleData />}
        </div>
      </Card>
      <div className="section-block"><Card className="table-card subscription-ledger"><h2>Plans and billing</h2><div className="table-scroll"><table className="subscription-ledger-table"><thead><tr>{['Customer', 'Plan', 'Billing state', 'Amount', 'Period ends'].map(label => <th key={label} scope="col"><button className="sort-header" type="button" disabled title={`${label} sorting: waiting for API`}>{label}</button></th>)}</tr></thead><tbody>{query.data.data.map(row => <tr key={row.id}>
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
        <td data-label="Amount">{money(row.amount_cents)}</td>
        <td data-label="Period ends"><DateText value={row.current_period_end} /></td>
      </tr>)}</tbody></table></div></Card>
      </div>
    </>}
  </>;
}
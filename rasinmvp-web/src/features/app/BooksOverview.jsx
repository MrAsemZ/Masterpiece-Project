import { Link } from 'react-router-dom';
import { ArrowRight, Check, Clock3 } from 'lucide-react';
import { money, useAppData } from './data';
import { CustomerState, SampleNotice } from './shared';

const monthFormat = new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric', timeZone: 'UTC' });
const monthName = month => monthFormat.format(new Date(month + '-01T00:00:00Z'));

export function ProfitChart({ months }) {
  const values = months.map(row => row.net_profit_cents).filter(Number.isFinite);
  if (!values.length) return <section className="profit-panel"><h2>Monthly net profit</h2><p className="empty-line">Monthly figures will appear when available in your approved books.</p></section>;
  const high = Math.max(0, ...values);
  const low = Math.min(0, ...values);
  const range = high - low || 1;
  const baseline = high || low ? 100 * high / range : 100;
  const columnWidth = Math.max(10, ...values.map(value => money(value).length + 2));
  return <section className="profit-panel"><h2>Monthly net profit</h2>
    <div className="profit-scroll" tabIndex={0} role="region" aria-label="Monthly profit chart">
      <div className="profit-bars" style={{minWidth: `calc(25px + ${months.length * columnWidth}ch)`, '--zero': baseline + '%'}}>
        <div className="profit-axis" aria-hidden="true"><span style={{top: baseline+'%'}}>$0</span></div>
        {months.map(({month,net_profit_cents:value}) => {
          const hasValue = Number.isFinite(value);
          const height = hasValue ? Math.abs(value) / range * 100 : 0;
          return <div className="profit-column" key={month}><div className="profit-track">
            <div className={'profit-bar' + (value < 0 ? ' loss' : '')} style={{height: height+'%', top: (baseline - (value > 0 ? height : 0))+'%'}}>
              <span>{hasValue ? money(value) : '—'}</span></div></div><small>{monthName(month)}</small></div>;
        })}
      </div>
    </div><details className="chart-values"><summary>View monthly figures</summary><table aria-label="Monthly net profit values"><thead><tr><th scope="col">Month</th><th scope="col">Net profit</th></tr></thead>
      <tbody>{months.map(row=><tr key={row.month}><td data-label="Month">{monthName(row.month)}</td><td data-label="Net profit">{Number.isFinite(row.net_profit_cents) ? money(row.net_profit_cents) : 'Unavailable'}</td></tr>)}</tbody></table></details>
  </section>;
}

function ReviewPreview({ count }) {
  const queue = useAppData('review');
  const row = queue.data?.data[0];
  return <section className="dash-review"><h2>Review queue{count > 0 && <span className="pending-count">{count} pending</span>}</h2>
    <SampleNotice endpoint="review"/><div className={count ? 'pending-preview' : 'clear-preview'}>
      {count && row ? <><div><strong>{row.transaction.merchant || row.transaction.description}</strong><b>{money(row.transaction.amount_cents)}</b></div>
        <small>Suggested category</small><p>{row.suggestion?.category?.name || 'Choose a category'}</p></> :
        <p>{count ? count + ' pending transactions' : 'Your review queue is clear.'}</p>}
    </div><Link className="customer-ledger-link" to="/app/review">Open review queue <ArrowRight size={16}/></Link>
  </section>;
}

function RecentTransactions() {
  const recent = useAppData('transactions', { per_page: 3, sort: 'transacted_at', direction: 'desc' });
  return <section className="dash-recent"><div className="statement-heading"><h2>Recent transactions</h2><Link to="/app/transactions">View all <ArrowRight size={15}/></Link></div>
    <SampleNotice endpoint="transactions"/><CustomerState loading={recent.loading} error={recent.error} retry={recent.reload}/>
    {recent.data && (recent.data.data.length ? <table><thead><tr><th>Date</th><th>Merchant</th><th className="number">Amount</th><th>Status</th></tr></thead><tbody>
      {recent.data.data.slice(0,3).map(row=><tr key={row.id}><td data-label="Date">{row.transacted_at}</td><td data-label="Merchant">{row.merchant || row.description}</td><td className="number" data-label="Amount">{money(row.amount_cents)}</td><td data-label="Status"><span className="statement-status">{row.status==='approved'?<Check size={14}/>:<Clock3 size={14}/>} {row.status}</span></td></tr>)}
    </tbody></table> : <p className="empty-line">Your next import will appear here.</p>)}</section>;
}

export default function BooksOverview({ data }) {
  return <div className="books-overview">
    <section aria-label="Approved totals" className="book-totals">{[['Revenue','revenue_cents'],['Expenses','expenses_cents'],['Net profit','net_profit_cents']].map(([label,key])=><div key={key}><span>{label}</span><strong>{Number.isFinite(data.totals?.[key]) ? money(data.totals[key]) : 'Unavailable'}</strong></div>)}</section>
    <div className="books-work"><ProfitChart months={data.monthly_profit ?? []}/><ReviewPreview count={data.pending_review_count}/></div>
    <RecentTransactions/>
    <section className="books-tax">
      <h2>2026 federal preview</h2>
      <p>Book profit includes full expenses. The optional tax preview uses eligible costs and payments you record separately.</p>
      <Link to="/app/tax-estimate?year=2026">Check assumptions <ArrowRight size={15} aria-hidden="true" /></Link>
    </section>
  </div>;
}

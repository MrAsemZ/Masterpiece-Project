import { Link } from 'react-router-dom';
import { ArrowDownLeft, ArrowRight, ArrowUpRight, Check, CheckCircle2, Clock3, Equal, Sparkles } from 'lucide-react';
import { Button } from '../../components/ui';
import { money, useAppData } from './data';
import { SampleNotice } from './shared';
import ProfitChart from './ProfitChart';

function PreviewState({ label, query }) {
  if (query.loading) return <p role="status">Loading {label}…</p>;
  if (!query.error) return null;
  return <div className="books-refresh">
    <p role="alert">Couldn’t refresh {label}.{query.data && ' The last result may be out of date.'}</p>
    <Button type="button" onClick={() => void query.reload()}>Refresh books</Button>
  </div>;
}

function ReviewPreview({ count }) {
  const queue = useAppData('review', undefined, { enabled: count == null || count > 0 });
  count = queue.data?.counts.pending ?? count;
  if (count == null) return <section className="books-queue"><h2>Review queue</h2>
    <PreviewState label="the review queue" query={queue} /><Link to="/app/review">Open review queue</Link>
  </section>;
  const row = queue.data?.data[0];
  return <section className="books-queue">
    <h2>Review queue</h2>
    <p className="books-queue-count">
      {count > 0 ? <Clock3 size={15} aria-hidden="true"/> : <CheckCircle2 size={15} aria-hidden="true"/>}
      {count} pending across all dates
    </p>
    {count > 0 ? <>
      <SampleNotice endpoint="review"/>
      <PreviewState label="the review queue" query={queue} />
      {row && <div className="books-purchase">
        <div><strong>{row.transaction.merchant || row.transaction.description}</strong>
          <b>{money(row.transaction.amount_cents)}</b></div>
        <small><Sparkles size={14} aria-hidden="true"/> Suggested category</small>
        <p>{row.suggestion?.category?.name || 'Choose a category'}</p>
      </div>}
    </> : <p>Your review queue is clear.</p>}
    <Link className="customer-ledger-link" to="/app/review">Open review queue <ArrowRight size={16} aria-hidden="true"/></Link>
  </section>;
}

function RecentTransactions() {
  const recent = useAppData('transactions', { per_page: 3, sort: 'transacted_at', direction: 'desc' });
  return <section className="dash-recent"><div className="statement-heading"><h2>Recent transactions</h2><Link to="/app/transactions">View all <ArrowRight size={15}/></Link></div>
    <SampleNotice endpoint="transactions"/><PreviewState label="recent transactions" query={recent}/>
    {recent.data && (recent.data.data.length ? <table><thead><tr><th>Date</th><th>Merchant</th><th className="number">Amount</th><th>Status</th></tr></thead><tbody>
      {recent.data.data.slice(0,3).map(row=><tr key={row.id}><td data-label="Date">{row.transacted_at}</td><td data-label="Merchant">{row.merchant || row.description}</td><td className="number" data-label="Amount">{money(row.amount_cents)}</td><td data-label="Status"><span className={"statement-status " + row.status}>{row.status==='approved'?<Check size={14}/>:<Clock3 size={14}/>} {row.status}</span></td></tr>)}
    </tbody></table> : <p className="empty-line">Your next import will appear here.</p>)}</section>;
}

const statements = [
  ['Revenue', 'revenue_cents', ArrowDownLeft],
  ['Expenses', 'expenses_cents', ArrowUpRight],
  ['Net profit', 'net_profit_cents', Equal],
];

function Totals({ totals }) {
  const figures = statements.map(([, key]) => Number.isFinite(totals?.[key]) ? money(totals[key]) : 'Unavailable');
  const length = Math.max(...figures.map(value => value.length));
  return <section aria-label="Approved totals" className="books-figures" data-size={length > 13 ? 'wide' : length > 8 ? 'medium' : 'small'}>
    {statements.map(([label, key, Mark], index) => <div key={key}>
      <span><Mark aria-hidden="true" size={17}/>{label}</span>
      <strong>{figures[index]}</strong>
    </div>)}
  </section>;
}

export default function BooksOverview({ data, through }) {
  return <div className="books-overview">
    {data && <Totals totals={data.totals}/>}
    <div className="books-detail">
      <ReviewPreview count={data?.pending_review_count}/>
      {data ? <ProfitChart months={data.monthly_profit ?? []} from={data.period.from} through={through}/> : <section className="books-queue"><h2>Account directory</h2><p>Find accounts and review their posted activity while balances are unavailable.</p><Link to="/app/accounts">Browse accounts</Link></section>}
    </div>
    <RecentTransactions/>
    <section className="books-tax">
      <h2>2026 federal preview</h2>
      <p>Book profit includes full expenses. The optional tax preview uses eligible costs and payments you record separately.</p>
      <Link to="/app/tax?year=2026">Check assumptions <ArrowRight size={15} aria-hidden="true" /></Link>
    </section>
  </div>;
}

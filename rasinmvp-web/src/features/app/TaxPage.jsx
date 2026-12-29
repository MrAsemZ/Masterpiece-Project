import { useState } from 'react';
import { CircleCheck, CircleMinus, UserRound } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { Button } from '../../components/ui';
import { appRequest } from './client';
import { money, useAppData } from './data';
import { SampleNotice } from './shared';
import TaxPayments from './TaxPayments';
import './support-pages.css';
import './dashboard-auth.css';
import './tax-preview.css';
import './guides.css';

const previewYear = 2026;
const previewParams = { year: previewYear, scenario: 'single_business_2026' };
const taxRows = [
  ['Self-employment tax', 'self_employment_tax_cents'],
  ['Federal income tax', 'federal_income_tax_cents'],
  ['Estimated federal tax', 'total_tax_cents'],
  ['Recorded payments counted', 'recorded_payments_cents'],
  ['Estimated remainder', 'remaining_tax_cents'],
];
const incomeRows = [
  ['Deductible expenses', 'deductible_expenses_cents'],
  ['Business profit for tax', 'net_business_profit_cents'],
  ['Self-employment tax deduction', 'self_employment_tax_deduction_cents'],
  ['Standard deduction', 'standard_deduction_cents'],
  ['Taxable income', 'taxable_income_cents'],
];

async function fetchPreview() {
  const result = await appRequest('tax', undefined, previewParams);
  if (result?.is_placeholder === true) {
    throw new Error('Rasin returned a placeholder. No estimate is available. You can still view payment history below.');
  }
  const validEstimate = result?.estimate === null || (
    Number.isSafeInteger(result?.estimate?.approved_transaction_count) &&
    [...taxRows, ...incomeRows].every(([, field]) => Number.isSafeInteger(result?.estimate?.[field]))
  );
  if (result?.is_placeholder !== false || result.profile?.tax_year !== previewYear ||
      !Array.isArray(result.payments) || !validEstimate) {
    throw new Error('Rasin did not return a complete 2026 preview. Your payment history is still available below.');
  }
  return result;
}

function EstimateRows({ rows, estimate }) {
  return <dl className="customer-ledger-rows">
    {rows.map(([label, field]) => <div key={field} className={field === 'total_tax_cents' || field === 'remaining_tax_cents' ? 'customer-total-row' : ''}>
      <dt>{label}</dt><dd>{money(estimate[field])}</dd>
    </div>)}
  </dl>;
}

function Estimate({ estimate }) {
  if (!estimate) return <section className="card support-prose">
    <h2>No approved business income or expenses in this period</h2>
    <p>The preview needs operating activity. Owner withdrawals and personal tax payments alone won’t produce an estimate.</p>
    <div className="support-actions"><Link to="/app/import">Import transactions</Link><Link to="/app/review">Review transactions</Link></div>
  </section>;
  return <div className="tax-breakdown">
    <section className="card">
      <h2>2026 federal estimate</h2>
      <p role="status" className="muted">Based on {estimate.approved_transaction_count} approved {estimate.approved_transaction_count === 1 ? 'transaction' : 'transactions'}.</p>
      <EstimateRows rows={taxRows} estimate={estimate} />
      <p>The remainder is the estimate after recorded payments. It does not tell you what to pay or whether you qualify for a refund.</p>
    </section>
    <section className="card">
      <h2>How income is counted</h2>
      <p className="muted">Your books record the full cost of each business expense.</p>
      <EstimateRows rows={incomeRows} estimate={estimate} />
      <p>Tax profit uses today’s reviewed category percentages. Unreviewed categories contribute no deductions. Qualifying meals are capped at 50% in this preview.</p>
      <Link to="/app/help">Understand the terms</Link>
    </section>
  </div>;
}

function TaxYear({ year, today }) {
  const [requested, setRequested] = useState(false);
  const supported = year === previewYear;
  const preview = useQuery({
    queryKey: ['customer', 'tax', previewParams],
    enabled: supported && requested,
    queryFn: fetchPreview,
    retry: false,
    gcTime: 0,
  });
  const through = today < '2026-12-31' ? today : '2026-12-31';
  const period = { from: '2026-01-01', to: through };
  const pending = useAppData('review', { ...period, per_page: 1 }, { enabled: supported, staleTime: 0 });
  const count = pending.data?.counts.pending;
  const reviewLink = '/app/review?' + new URLSearchParams(period);
  const blocked = supported && count > 0;
  const result = !blocked && supported && requested && preview.fetchStatus === 'idle' && !preview.error ? preview.data : null;
  return <>
    {supported ? <section className="card tax-scope">
      <h2>2026 federal preview</h2>
      <p>Approved activity from January 1, 2026 through <time dateTime={through}>{through}</time> (UTC). This uses annual rules without forecasting future income.</p>
      <div className="tax-readiness" role="status">
        {pending.loading ? 'Checking the review queue…' : pending.error ? 'Could not check pending activity.' :
          blocked ? <><strong>{count} pending in this period</strong><p>Review these transactions before requesting a preview.</p>
            <Link to={reviewLink}>Review these {count} transactions</Link></> :
            'No pending transactions in this period.'}
        <Button type="button" disabled={pending.isFetching} onClick={() => pending.reload()}>Check again</Button>
      </div>
      <div className="tax-assumptions">
        <p><strong className="scope-label"><UserRound size={18} aria-hidden="true" />Who this fits</strong>One full-year US resident under 65 filing single, with one cash-basis service business, the standard deduction and no dependents.</p>
        <p><strong className="scope-label"><CircleCheck size={18} aria-hidden="true" />What it counts</strong>Regular self-employment tax and federal income tax before the qualified business income (QBI) deduction and credits. It assumes no wages, other income or withholding.</p>
        <p><strong className="scope-label"><CircleMinus size={18} aria-hidden="true" />What it leaves out</strong>State and local taxes, alternative minimum tax, Additional Medicare Tax, special self-employment rules, itemized or other deductions and installment calculations.</p>
      </div>
      <p className="tax-limit">Expenses are assumed to meet business-use and documentation rules. A category suggestion cannot verify eligibility. This is an illustration only. It is not tax advice or a filing calculation.</p>
      <div className="support-actions">
        <Button type="button" variant="primary" disabled={preview.isFetching || blocked || pending.loading}
          onClick={() => requested ? preview.refetch() : setRequested(true)}>
          {preview.isFetching ? 'Preparing preview…' : requested ? 'Refresh preview' : 'Preview 2026 estimate'}
        </Button>
        <a href="#tax-payments">View payment history</a>
      </div>
    </section> : <section className="card support-prose">
      <h2>No estimate for {year}</h2>
      <p>The federal preview supports 2026 only. You can still view and record payments for {year}.</p>
      <Link to="?year=2026">View the 2026 scenario</Link>
    </section>}
    {supported && requested && <SampleNotice endpoint="tax" />}
    {supported && requested && preview.isPaused && <p role="status">Waiting for a connection to update the estimate.</p>}
    {supported && requested && preview.isFetching && <p role="status">Checking approved activity and recorded payments…</p>}
    {supported && requested && preview.fetchStatus === 'idle' && preview.error && <section className="card support-prose">
      <h2>Preview unavailable</h2>
      <p role="alert">{preview.error.message}</p>
      <div className="support-actions">
        <Link to={reviewLink}>Review pending transactions</Link>
        {preview.error.status === 409 && <Link to="/app/accounts">Check journal coverage</Link>}
        <Link to="/app/transactions">Check your transactions</Link>
      </div>
    </section>}
    {result && <Estimate estimate={result.estimate} />}
    <TaxPayments year={year} today={today} snapshot={result?.payments} />
  </>;
}

export default function TaxPage() {
  const [params, setParams] = useSearchParams();
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const currentYear = Number(today.slice(0, 4));
  const value = params.get('year') ?? String(currentYear);
  const year = /^[1-9]\d{3}$/.test(value) ? Number(value) : null;
  const years = [...new Set([currentYear, currentYear - 1, previewYear, year])].filter(Boolean).sort((a, b) => b - a);
  return <div className="customer-ledger-page tax-page">
    <header className="page-title">
      <div><p className="customer-eyebrow">US FEDERAL</p><h1>Tax Estimate</h1></div>
      <div className="support-form">
        <label>Tax year
          <select value={year ?? ''} onChange={event => setParams({ year: event.target.value })}>
            {!year && <option value="" disabled>Choose a year</option>}
            {years.map(option => <option key={option}>{option}</option>)}
          </select>
        </label>
      </div>
    </header>
    {year ? <TaxYear key={year} year={year} today={today} /> : <p role="alert">Choose a valid tax year.</p>}
  </div>;
}

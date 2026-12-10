import TaxPayments from './TaxPayments';
import './support-pages.css';
import { Link } from 'react-router-dom';
import { CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import './dashboard-auth.css';

export default function TaxPage() {
  const { data, loading, error, reload } = useAppData('tax');
  const estimate = data?.estimate;
  return <div className="customer-ledger-page">
    <header className="page-title"><div><p className="customer-eyebrow">FEDERAL ESTIMATE</p><h1>Tax Estimate{data ? ` ${data.profile.tax_year}` : ''}</h1><p className="muted">Single filer · US federal only. State income tax isn't included yet.</p></div></header>
    {data?.is_placeholder && <section className="card customer-tax-disclaimer" role="status"><h2>Placeholder estimate</h2><p>Tax calculations are not available yet. The amounts below are placeholders, not an amount to pay.</p></section>}<p className="customer-tax-disclaimer">Estimate only. Not tax advice.</p>
    <SampleNotice endpoint="tax" /><CustomerState loading={loading} error={error} retry={reload} />
    {data && (!estimate ? <section className="card customer-tax-empty"><div className="customer-ledger-mark" aria-hidden="true">≡</div><h2>Your estimate starts after your first approved transactions</h2><p className="muted">Rasin will show your self-employment tax, income tax and next payment, step by step.</p><Link className="customer-ledger-link" to="/app/import">Import transactions</Link><Link to="/app/review">Review transactions</Link></section> : <>
      <section className="card customer-tax-next"><div><h2>Suggested next payment</h2><strong>{estimate.next_payment ? money(estimate.next_payment.amount_cents) : 'Not available'}</strong><p className="muted">{estimate.next_payment ? `Due ${estimate.next_payment.due_on}` : 'No next payment estimate returned.'}</p></div><p>{data.is_placeholder ? 'Calculation fields are placeholders.' : `Based on ${estimate.approved_transaction_count} approved transactions.`}</p></section>
      <div className="customer-summary-grid"><section className="card"><h2>Your estimate breakdown</h2><dl className="customer-ledger-rows">{[
        ['Net business profit', 'Business profit used in this estimate', estimate.net_business_profit_cents],
        ['Deductible expenses', 'Expenses included as deductions', estimate.deductible_expenses_cents],
        ['Self-employment tax', 'Tax on self-employment income', estimate.self_employment_tax_cents],
        ['Self-employment tax deduction', 'The income deduction returned in your estimate', estimate.self_employment_tax_deduction_cents],
        ['Standard deduction', 'The deduction for your filing status', estimate.standard_deduction_cents],
        ['Taxable income', 'Income used to estimate federal income tax', estimate.taxable_income_cents],
        ['Federal income tax', 'Estimated federal tax on taxable income', estimate.federal_income_tax_cents],
        ['Total tax', 'Your estimated federal tax', estimate.total_tax_cents],
        ['Payments recorded', 'Payments already recorded in Rasin', estimate.recorded_payments_cents],
        ['Still to pay', 'Remaining estimated tax', estimate.remaining_tax_cents],
      ].map(([label, hint, value]) => <div className={label === 'Total tax' || label === 'Still to pay' ? 'customer-total-row' : ''} key={String(label)}><dt>{label}<small>{hint}</small></dt><dd>{money(Number(value))}</dd></div>)}</dl></section>
      <section className="card"><h2>About this estimate</h2><p>Unreviewed categories do not count as deductions.</p><Link to="/app/help">Understand the terms</Link></section></div>
    </>)}
    {data && <TaxPayments year={data.profile.tax_year} />}
  </div>;
}
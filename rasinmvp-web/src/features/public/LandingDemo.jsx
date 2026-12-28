import { useState } from 'react';
import { Check, FileSpreadsheet, Landmark, ListChecks, RotateCcw, Sparkles } from 'lucide-react';
import { sampleCategories as categories, samplePurchase as sample } from './landingSample';
const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const formatMoney = cents => money.format(cents / 100);

function EntryTable({ category }) {
  const amount = Math.abs(sample.amountCents);
  const lines = [
    { name: category, debit: amount, credit: 0 },
    { name: 'Business Checking', debit: 0, credit: amount },
  ];
  const debitTotal = lines.reduce((total, line) => total + line.debit, 0);
  const creditTotal = lines.reduce((total, line) => total + line.credit, 0);

  return <table className="sample-journal">
    <caption>Balanced sample entry</caption>
    <thead><tr><th scope="col">Account</th><th scope="col">Debit</th><th scope="col">Credit</th></tr></thead>
    <tbody>{lines.map(line => <tr key={line.name}>
      <th scope="row">{line.name}</th>
      <td>{line.debit ? formatMoney(line.debit) : '—'}</td>
      <td>{line.credit ? formatMoney(line.credit) : '—'}</td>
    </tr>)}</tbody>
    <tfoot><tr><th scope="row">Total</th><td>{formatMoney(debitTotal)}</td><td>{formatMoney(creditTotal)}</td></tr></tfoot>
  </table>;
}

function SamplePurchase() {
  return <div className="sample-purchase">
    <span className="sample-purchase-icon"><Landmark size={17} aria-hidden="true" /></span>
    <div><strong>{sample.merchant}</strong><span>{sample.date} · Business Checking</span></div>
    <strong className="sample-money">{formatMoney(sample.amountCents)}</strong>
  </div>;
}

export function LandingDemo({ category, approved, changeCategory, onToggleApproval, picker, approvalButton }) {
  return <section className="review-slip" id="review-demo" tabIndex={-1} aria-labelledby="demo-heading">
    <div className="slip-heading">
      <h2 id="demo-heading"><ListChecks size={17} aria-hidden="true" /> Transaction review</h2>
      <span>Sample data</span>
    </div>
    <SamplePurchase />
    <div className="sample-suggestion">
      <div><span><Sparkles size={15} aria-hidden="true" /> AI suggestion</span><span>{sample.confidence}% confidence</span></div>
      <strong>{categories[0]}</strong>
      <p>{sample.reason}</p>
    </div>
    {approved
      ? <EntryTable category={category} />
      : <label className="demo-choice" htmlFor="sample-category">Category to record
        <select id="sample-category" ref={picker} value={category} onChange={event => changeCategory(event.target.value)}>
          {categories.map(option => <option key={option}>{option}</option>)}
        </select>
      </label>}
    <div className="slip-action">
      <button ref={approvalButton} type="button" className={approved ? 'sample-reset' : 'press-button'} onClick={onToggleApproval}>
        {approved ? <><RotateCcw size={16} aria-hidden="true" /> Reset sample</> : <><Check size={16} aria-hidden="true" /> Approve sample</>}
      </button>
      <span role="status">{approved ? `Sample approved as ${category}.` : 'Awaiting approval'}</span>
    </div>
  </section>;
}

const months = [
  { name: 'August', short: 'Aug', cents: 236000 },
  { name: 'September', short: 'Sep', cents: 312000 },
  { name: 'October', short: 'Oct', cents: 286000 },
];
const maxProfit = Math.max(...months.map(month => month.cents));

function SampleReport() {
  const [selected, select] = useState(months[2]);
  return <div className="sample-report">
    <p className="sample-report-total" aria-live="polite">
      <span>{selected.name} · Net profit</span>
      <strong>{formatMoney(selected.cents)}</strong>
    </p>
    <div className="sample-bars" role="group" aria-label="Sample monthly net profit">
      {months.map(month => <button type="button" key={month.name}
        aria-label={`${month.name}, ${formatMoney(month.cents)}`}
        aria-pressed={selected.name === month.name} onClick={() => select(month)}>
        <span className="sample-bar-track" aria-hidden="true">
          <span style={{ height: `${month.cents / maxProfit * 100}%` }} />
        </span>
        <strong>{month.short}</strong>
      </button>)}
    </div>
    <p>See monthly profit in Dashboard and follow expenses into Chart of Accounts.</p>
  </div>;
}

export function TourPreview({ step, category, approved, onTryDemo }) {
  if (step === 'reports') return <SampleReport />;
  if (step === 'books') return <>
    {approved ? <EntryTable category={category} /> : <p className="tour-empty">Approve the sample purchase to see its debit and credit.</p>}
    <button className="text-action" type="button" onClick={onTryDemo}>{approved ? 'Revisit the sample' : 'Try sample approval'}</button>
  </>;
  if (step === 'review') return <>
    <SamplePurchase />
    <div className="sample-suggestion">
      <div><span><Sparkles size={15} aria-hidden="true" /> AI suggestion</span><span>{sample.confidence}% confidence</span></div>
      <strong>{categories[0]}</strong><p>{sample.reason}</p>
    </div>
    <p className="tour-selection">{approved ? 'Approved category' : 'Selected category'} <strong>{category}</strong></p>
  </>;
  return <div className="sample-import">
    <div><Landmark size={20} aria-hidden="true" /><span><strong>Business Checking</strong><small>Bank connection</small></span></div>
    <div><FileSpreadsheet size={20} aria-hidden="true" /><span><strong>october-statement.csv</strong><small>CSV import</small></span></div>
    <SamplePurchase />
  </div>;
}

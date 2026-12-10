import { Link } from 'react-router-dom';
import './support-pages.css';

const glossary = [
  ['Confidence', 'how sure the AI is about a category, from 0 to 100%. Low is below 50%, medium is 50–79%, and high is 80–100%. Check the suggestion before approving.'],
  ['Approve', 'you agree with the category. Only approved transactions count in your totals and tax.'],
  ['Uncategorized', 'the AI could not tell what this is. Pick a category yourself.'],
  ['Net profit', 'revenue minus deductible expenses.'],
  ['Self-employment tax', 'Social Security and Medicare tax that freelancers pay on their own profit (15.3% of 92.35% of net profit).'],
  ['Standard deduction', 'a fixed amount ($16,100 for a single filer in 2026) that lowers your taxable income.'],
  ['Estimated payments', 'tax you pay during the year (Apr 15, Jun 15, Sep 15, Jan 15) instead of all at once.'],
  ['QBI deduction', 'a deduction that can lower tax for some business owners. Rasin does not include it yet, so your estimate can run slightly high.'],
  ['Chart of accounts', 'the list of buckets your money moves between, like Business Checking, Service income and Software. Rasin creates it for you.'],
  ['Double-entry bookkeeping', 'every transaction is recorded twice, where the money came from and where it went, so the books always balance.'],
  ["Owner's draw", 'money you take out of the business for yourself. It is not a business expense.'],
];

export default function HelpPage() {
  return <div className="support-page"><header className="page-title"><div><h1>Help</h1><p className="muted">A short guide to your books.</p></div></header><section className="card support-prose"><h2>How Rasin works</h2><ol><li>Upload a bank CSV.</li><li>AI suggests a category for each transaction.</li><li>You approve, and your tax estimate updates.</li></ol><Link to="/app/import">Import transactions</Link></section><section className="card support-prose"><h2>Words we use</h2><dl className="support-glossary">{glossary.map(([term, definition]) => <div key={term}><dt>{term}</dt><dd>{definition}</dd></div>)}</dl></section><section className="card support-prose"><h2>CSV help</h2><p>Use date, description and amount columns. A balance column is ignored.</p><p>Check rejected rows for a missing date or amount, correct the CSV, and import again.</p><Link to="/app/import">Go to Import</Link></section></div>;
}
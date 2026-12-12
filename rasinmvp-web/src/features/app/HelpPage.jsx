import { Link } from 'react-router-dom';
import './support-pages.css';

const glossary = [
  ['Confidence', 'How closely a transaction matches a suggested category. Even a 100% match waits for your approval.'],
  ['Approve', 'Confirm the final category and post the transaction to your books. Pending transactions stay out of book totals.'],
  ['Uncategorized', 'A transaction with no category selected yet. Choose one before approval.'],
  ['Net profit', 'Book revenue minus the full cost of business expenses.'],
  ['Profit for tax', 'The preview subtracts only eligible expenses from income. Unreviewed categories contribute no deductions. Confirming a category can change the preview for earlier activity without changing your books.'],
  ['Self-employment tax', 'The preview includes regular Social Security and Medicare taxes on qualifying self-employment earnings.'],
  ['Standard deduction', 'An amount the single-filer preview subtracts when figuring taxable income.'],
  ['QBI deduction', 'The qualified business income deduction is outside the scope of this preview.'],
  ['Recorded payments', 'Federal payments you enter for a tax year. Recording one does not send money. Categorizing a bank transaction does not add it to payment history.'],
  ['Estimated remainder', 'The preview after counted payments. A zero remainder does not confirm a refund. Rasin does not calculate installments.'],
  ['Chart of accounts', 'A directory of the accounts used to record activity. A checking account shows recorded movements and may differ from your bank balance.'],
  ['Double-entry bookkeeping', 'An approved transaction has matching debit and credit entries. They describe both sides of the same movement.'],
  ["Owner’s draw", 'A withdrawal for personal use reduces owner equity and stays out of business expenses.'],
];

export default function HelpPage() {
  return <div className="support-page">
    <header className="page-title"><div><h1>Help</h1><p className="muted">A short guide to your books.</p></div></header>
    <section className="card support-prose">
      <h2>How Rasin works</h2>
      <ol>
        <li><Link to="/app/bank-connections">Connect a bank</Link> or <Link to="/app/import">upload a CSV</Link>.</li>
        <li><Link to="/app/review">Review suggestions</Link>, correct categories and approve transactions to update your books.</li>
        <li>Check the assumptions in the optional <Link to="/app/tax-estimate?year=2026">2026 federal preview</Link>. Pending activity in the period can block the estimate.</li>
      </ol>
    </section>
    <section className="card support-prose">
      <h2>Words we use</h2>
      <dl className="support-glossary">
        {glossary.map(([term, definition]) => <div key={term}><dt>{term}</dt><dd>{definition}</dd></div>)}
      </dl>
    </section>
    <section className="card support-prose">
      <h2>CSV help</h2>
      <p>Use date, description and amount columns. A balance column is ignored.</p>
      <p>Check rejected rows for a missing date or amount, correct the CSV, and import again.</p>
      <Link to="/app/import">Go to Import</Link>
    </section>
  </div>;
}

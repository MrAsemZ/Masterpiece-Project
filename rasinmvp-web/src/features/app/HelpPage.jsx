import { useEffect, useState } from 'react';
import { ArrowUpRight, Search } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import './support-pages.css';
import './guides.css';

const glossary = [
  ['Confidence', 'How closely a transaction matches a suggested category. Purchases stay in Review unless they match an auto-approval rule you enabled.'],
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

const guides = [
  {
    id: 'dashboard', title: 'Dashboard', path: '/app',
    summary: 'See what’s waiting for review, recent activity, and the totals available from your books.',
    steps: ['Use the setup checklist to connect or import your first bank statement.', 'Open Review to work through pending items. If figures are unavailable, follow the explanation on the dashboard to find what needs attention.'],
  },
  {
    id: 'bank-connections', title: 'Bank connections', path: '/app/bank-connections',
    summary: 'Connect a bank and see when Rasin last checked for transactions.',
    steps: ['Choose Connect a bank and select the accounts you want to link.', 'Use Sync transactions to check for updates. Use View transactions to see what Rasin received from that connection.', 'If a connection says Reconnect needed, choose Reconnect on that connection.'],
  },
  {
    id: 'import', title: 'Import a CSV', path: '/app/import',
    summary: 'Bring in a bank or card statement you downloaded as a CSV.',
    steps: ['Match the statement to a checking, savings, or credit card account. Use Add bank or card to create an account with a name you’ll recognize.', 'Include date, description, and amount columns. A merchant column is optional and a balance column is ignored.', 'After uploading, check the imported and skipped counts. Correct any rows listed under Rows to check before re-importing.'],
  },
  {
    id: 'review', title: 'Review Queue', path: '/app/review',
    summary: 'Check the suggested categories before adding transactions to your books.',
    steps: ['Open a transaction and check its suggested category, source, and confidence. Use Bookkeeping category to change the choice.', 'Choose Approve transaction to post it. Use Create a category in the picker if you need a new one.', 'Approve high confidence opens a confirmation for eligible high-confidence suggestions across your current Review filters.'],
  },
  {
    id: 'transactions', title: 'Transactions', path: '/app/transactions',
    summary: 'Find pending and approved transactions across accounts.',
    steps: ['Search by description or merchant, or narrow the list by status, category, and dates.', 'Open a suggestion to read why Rasin chose that category. Use Create rule on a categorized transaction to carry its details into Rules.'],
  },
  {
    id: 'rules', title: 'Rules', path: '/app/rules',
    summary: 'Choose when Rasin suggests a category or can approve a future purchase.',
    steps: ['Create a category suggestion for a merchant when you want to keep approving each match yourself.', 'To approve automatically, choose an exact merchant and amount or a category and minimum AI confidence. Save the rule, then enable it separately.', 'Check the effective date. Use Pause rule to stop future matches from being approved automatically.'],
  },
  {
    id: 'chart-of-accounts', title: 'Chart of Accounts', path: '/app/accounts',
    summary: 'Browse Assets, Liabilities, Equity, Income, and Expenses and see the posted activity for each account.',
    steps: ['Use the type filters and search by account name or code, then open an account to see its activity.', 'Use Add account to choose a type and, if needed, a parent of that type. Income and expense accounts also appear as categories in Review.', 'Use Parent to move an account and any subaccounts. Choose No parent to move it back to the top level. Use Manage to rename or archive a manual account.'],
  },
  {
    id: 'tax-estimate', title: 'Tax Estimate', path: '/app/tax?year=2026',
    summary: 'See the supported federal preview and the information it uses.',
    steps: ['Check the selected year, the preview assumptions, and any pending items in that period before requesting an estimate.', 'Approved business expenses appear at their full cost in your books. The preview uses the eligible portion and excludes deductions for unreviewed categories.', 'Use the payments section to record a payment you’ve already made.'],
  },
  {
    id: 'ai-assistant', title: 'AI Assistant', path: '/app/assistant',
    summary: 'Ask general bookkeeping questions or use an example prompt to get started.',
    steps: ['Type your question without personal or financial details.', 'The assistant can explain concepts. Use Review, Rules, or Transactions to make changes to your books.'],
  },
  {
    id: 'profile', title: 'Profile and billing', path: '/app/profile',
    summary: 'Manage your profile, sign-in preferences, notifications, and subscription.',
    steps: ['Open Profile from the avatar at the top of the page. Use the section links to find account details, password, notifications, or billing.', 'Use Appearance beside the avatar to change theme, contrast, motion, or row density.'],
  },
];

export default function HelpPage() {
  const [search, setSearch] = useState('');
  const { hash } = useLocation();
  const terms = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
  const matches = parts => terms.every(term => parts.join(' ').toLowerCase().includes(term));
  const topics = guides.filter(({ title, summary, steps }) => matches([title, summary, ...steps]));
  const definitions = glossary.filter(matches);

  useEffect(() => {
    if (hash) document.getElementById(hash.slice(1))?.scrollIntoView();
  }, [hash]);

  return <div className="support-page guide-page">
    <header className="page-title"><div><h1>Help</h1><p className="muted">Find out what each part of Rasin does and how to use it.</p></div></header>
    <label className="support-form guide-search">
      <Search size={17} aria-hidden="true" />
      <input type="search" aria-label="Search help" placeholder="Search guides and glossary" value={search} onChange={event => setSearch(event.target.value)} />
    </label>
    {terms.length > 0 && <p className="muted" role="status">
      {!topics.length && !definitions.length ? 'No guides or terms match. Try a different search.' : `${topics.length} guides and ${definitions.length} glossary terms match.`}
    </p>}
    {(topics.length > 0 || definitions.length > 0) && <div className="guide-manual">
      <nav className="guide-contents" aria-label="Help topics">
        <h2>On this page</h2>
        <ul>
          {topics.map(({ id, title }) => <li key={id}><a href={'#' + id}>{title}</a></li>)}
          {definitions.length > 0 && <li><a href="#glossary">Glossary</a></li>}
        </ul>
      </nav>
      <div className="guide-articles">
        {topics.map(({ id, title, path, summary, steps }) => <section key={id} id={id} aria-labelledby={id + '-title'} className="card guide-article">
          <h2 id={id + '-title'}>{title}</h2>
          <p>{summary}</p>
          <ol>{steps.map(step => <li key={step}>{step}</li>)}</ol>
          <Link to={path}>Open {title} <ArrowUpRight size={15} aria-hidden="true" /></Link>
        </section>)}
        {definitions.length > 0 && <section id="glossary" className="card support-prose" aria-labelledby="glossary-title">
          <h2 id="glossary-title">Words we use</h2>
          <dl className="support-glossary">
            {definitions.map(([term, definition]) => <div key={term}><dt>{term}</dt><dd>{definition}</dd></div>)}
          </dl>
        </section>}
      </div>
    </div>}
  </div>;
}

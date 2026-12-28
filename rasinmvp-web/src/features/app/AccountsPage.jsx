import { useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronDown, CircleDollarSign, CreditCard, Layers, Receipt, Scale, Wallet } from 'lucide-react';
import AccountEditor from './AccountEditor';
import AccountParentDialog from './AccountParentDialog';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import './support-pages.css';
import './accounts.css';

const groupNames = { asset: 'Assets', liability: 'Liabilities', equity: 'Equity', income: 'Income', expense: 'Expenses' };
const groupHints = { asset: 'Money and things the business owns.', liability: 'Money the business owes.', equity: "The owner's share of the business.", income: 'Money earned by the business.', expense: 'Costs of running the business.' };

const marks = { asset: Wallet, liability: CreditCard, equity: Scale, income: CircleDollarSign, expense: Receipt };
const balance = value => Number.isFinite(value) ? money(value) : 'Unavailable';

function TypeChart({ chart, type, select }) {
  const [preview, setPreview] = useState('');
  const highlighted = preview || type;
  const group = chart.groups.find(item => item.type === highlighted);
  const total = chart.account_count;

  return <aside className="account-breakdown">
    <h2>Accounts by type</h2>
    <div className="type-chart">
      <div className="type-wheel" aria-hidden="true">
        <svg viewBox="0 0 120 120">
          <circle cx="60" cy="60" r="48" stroke="var(--ledger-rule)" />
          {total > 0 && chart.groups.map((item, index) => {
            const offset = chart.groups.slice(0, index).reduce((count, entry) => count + entry.accounts.length, 0);
            return <circle key={item.type} cx="60" cy="60" r="48" data-group={item.type}
              data-highlighted={item.type === highlighted} pathLength={total}
              stroke="var(--group-ink)" strokeDashoffset={-offset}
              strokeDasharray={item.accounts.length + ' ' + total} />;
          })}
        </svg>
        <div><strong>{group ? group.accounts.length : total}</strong>
          <span>{group ? groupNames[group.type] : 'Accounts'}</span>
        </div>
      </div>
      <div className="type-key" role="group" aria-label="Filter accounts by type">
        <button type="button" aria-pressed={!type} onClick={() => select('')}>
          <Layers aria-hidden="true" size={17}/>All accounts <strong>{total}</strong>
        </button>
        {chart.groups.map(item => {
          const Mark = marks[item.type];
          return <button key={item.type} data-group={item.type} type="button" aria-pressed={type === item.type}
            onFocus={() => setPreview(item.type)} onBlur={() => setPreview('')}
            onMouseEnter={() => setPreview(item.type)} onMouseLeave={() => setPreview('')}
            onClick={() => select(item.type)}>
            <Mark aria-hidden="true" size={17}/>{groupNames[item.type]} <strong>{item.accounts.length}</strong>
          </button>;
        })}
      </div>
    </div>
  </aside>;
}

const origins = { starter: 'Starter account', bank: 'Connected bank', category: 'Category account', manual: 'Manual account' };

function matchesAccount(account, needle) {
  return (account.code + ' ' + account.name).toLowerCase().includes(needle);
}

function makeAccountTree(accounts, needle) {
  const ids = new Set(accounts.map(account => account.id));
  const byParent = new Map();
  for (const account of accounts) {
    const parent = ids.has(account.parent_account_id) ? account.parent_account_id : null;
    if (!byParent.has(parent)) byParent.set(parent, []);
    byParent.get(parent).push(account);
  }

  function branches(parent, includeChildren) {
    return (byParent.get(parent) ?? []).flatMap(account => {
      const matches = includeChildren || matchesAccount(account, needle);
      const children = branches(account.id, matches);
      return matches || children.length ? [{ account, children }] : [];
    });
  }

  return branches(null, !needle);
}

function AccountBranch({ branch, activity, move, depth = 0 }) {
  const { account, children } = branch;
  const [expanded, setExpanded] = useState(true);
  const childList = `account-children-${account.id}`;

  return <li>
    <div className="support-account-row" style={{ '--account-depth': Math.min(depth, 5) }}>
      <span className="muted">{account.code}</span>
      <div>
        <div className="account-tree-identity">
          {children.length > 0 && <button type="button" className="account-branch-toggle" aria-expanded={expanded} aria-controls={childList}
            aria-label={`${expanded ? 'Collapse' : 'Expand'} ${account.name}`} onClick={() => setExpanded(!expanded)}>
            <ChevronDown size={16} aria-hidden="true" />
          </button>}
          <Link className="account-activity" to={activity(account)}>{account.name}</Link>
        </div>
        <small className="muted">{origins[account.origin] ?? 'Account'} · {account.is_active ? 'Active' : 'Archived'}</small>
      </div>
      <div className="account-amount">
        <span>{balance(account.balance_cents)}</span>
        {account.can_manage && <AccountEditor account={account} />}
        <ActionButton type="button" size="sm" id={`account-parent-action-${account.id}`}
          aria-label={`Change parent for ${account.name}`} onClick={() => move(account.id)}>Parent</ActionButton>
      </div>
    </div>
    {children.length > 0 && <ul className="account-tree" role="list" id={childList} hidden={!expanded}>
      {children.map(child => <AccountBranch key={child.account.id} branch={child} depth={depth + 1} activity={activity} move={move} />)}
    </ul>}
  </li>;
}

function AccountDirectory({ chart, through }) {
  const [params, setParams] = useSearchParams();
  const [movingId, setMovingId] = useState(null);
  const searchField = useRef(null);
  const search = params.get('q') ?? '';
  const type = Object.hasOwn(groupNames, params.get('type')) ? params.get('type') : '';
  function filter(key, value) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    setParams(next, { replace: true });
  }
  function activity(account) {
    const query = new URLSearchParams({ ledger_account_id: account.id, to: through });
    if (['income', 'expense'].includes(account.type)) query.set('from', chart.period.from);
    return '/app/transactions?' + query;
  }
  const needle = search.trim().toLowerCase();
  const allAccounts = chart.groups.flatMap(group => group.accounts);
  const moving = allAccounts.find(account => account.id === movingId);
  const groups = chart.groups.filter(group => !type || group.type === type)
    .map(group => ({ ...group, branches: makeAccountTree(group.accounts, needle),
      matches: needle ? group.accounts.filter(account => matchesAccount(account, needle)).length : 0 }))
    .filter(group => !needle || group.branches.length);

  function restoreMoveFocus(id) {
    const button = document.getElementById(`account-parent-action-${id}`);
    if (button?.getClientRects().length && !button.disabled) button.focus();
    else searchField.current?.focus();
  }

  if (!chart.account_count || !chart.groups.length) return <section className="card support-empty"><h2>No accounts yet</h2><p>Your bookkeeping accounts will appear here.</p></section>;
  return <div className="account-directory">
    <TypeChart chart={chart} type={type} select={value => filter('type', value)}/>
    <section className="account-register" aria-label="Account directory">
      <label className="account-search">Find an account<input ref={searchField} type="search" value={search} placeholder="Account name or code" onChange={e=>filter('q', e.target.value)}/></label>
      {!groups.length && <div className="account-reset">
        <p role="status">No {type ? groupNames[type].toLowerCase() : 'accounts'} match “{search}”.</p>
        <button type="button" onClick={() => { setParams({}, { replace: true }); }}>Show all accounts</button>
      </div>}
      {groups.map(group=><details key={`${group.type}:${type}:${needle}`} open className="card support-account-group">
        <summary className="account-summary" data-group={group.type}>
          <ChevronDown size={18} aria-hidden="true"/><div><h2>{groupNames[group.type]}</h2><p className="muted">{groupHints[group.type]}</p></div>
          <strong>{needle ? group.matches + ' matching' : balance(group.total_cents)}</strong></summary>
        {group.branches.length > 0 ? <ul className="support-account-list account-tree" role="list">
          {group.branches.map(branch => <AccountBranch key={branch.account.id} branch={branch} activity={activity} move={setMovingId} />)}
        </ul> : <p>No accounts in this group.</p>}
      </details>)}
    </section>
    {moving && <AccountParentDialog key={moving.id} account={moving} accounts={allAccounts} close={() => setMovingId(null)} restoreFocus={restoreMoveFocus} />}
  </div>;
}

export default function AccountsPage() {
  const chart = useAppData('chart');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const directory = useAppData('accounts', undefined, { enabled: !!chart.error });
  const through = !chart.error && chart.data?.period.to < today ? chart.data.period.to : today;
  const accounts = directory.data?.data;
  const chartAccounts = chart.error ? accounts : chart.data?.groups?.flatMap(group => group.accounts);
  const fallback = accounts && {
    period: { from: today.slice(0, 4) + '-01-01' },
    account_count: accounts.length,
    groups: Object.keys(groupNames).map(type => ({ type, accounts: accounts.filter(item => item.type === type) })),
  };
  return <div className="support-page account-books">
    <header className="page-title">
      <div><h1>Chart of Accounts</h1>
        <p className="muted">Browse Assets, Liabilities, Equity, Income and Expenses. Open an account to see its posted activity.</p>
      </div>
      <AccountEditor chartAccounts={chartAccounts ?? []} disabled={!chartAccounts} />
    </header>
    <SampleNotice endpoint="chart" /><CustomerState loading={chart.loading} error={null} />
    {chart.error && <>
      <CustomerState loading={false} error={chart.error} retry={chart.reload} />
      <CustomerState loading={directory.loading} error={directory.error} retry={directory.reload} />
      {fallback && <AccountDirectory chart={fallback} through={through}/>}
    </>}
    {!chart.error && chart.data && <>
      <section className="accounts-period" aria-label="Account reporting period">
        <div>
          <p>Income and expenses · {chart.data.period.from} through {through} (UTC)</p>
          <p className="muted">Assets, liabilities and equity include earlier activity. Opening bank balances are unknown.</p>
        </div>
        <dl>
          <div><dt>Revenue</dt><dd>{balance(chart.data.revenue_cents)}</dd></div>
          <div><dt>Expenses</dt><dd>{balance(chart.data.expenses_cents)}</dd></div>
        </dl>
      </section>
      <AccountDirectory chart={chart.data} through={through} />
      <p>Book expenses include the full cost. <Link to="/app/tax?year=2026">See how deductions work in the 2026 federal preview</Link>.</p>
    </>}
  </div>;
}

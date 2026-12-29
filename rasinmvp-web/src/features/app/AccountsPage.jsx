import { useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import { ChevronDown, CircleDollarSign, CreditCard, Ellipsis, Receipt, Scale, Wallet } from 'lucide-react';
import AccountEditor from './AccountEditor';
import AccountParentDialog from './AccountParentDialog';
import AccountStatusDialog from './AccountStatusDialog';
import BookWarning from './BookWarning';
import { accountPath, accountPathLabel, accountTypes } from './accountPaths';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import './support-pages.css';
import './accounts.css';

const typeHints = {
  asset: 'Money and things the business owns.',
  liability: 'Money the business owes.',
  equity: 'The owner’s share of the business.',
  income: 'Money earned by the business.',
  expense: 'Costs of running the business.',
};
const marks = { asset: Wallet, liability: CreditCard, equity: Scale, income: CircleDollarSign, expense: Receipt };
const origins = { starter: 'Starter account', bank: 'Connected bank', category: 'Category account', manual: 'Manual account' };
const balance = value => Number.isFinite(value) ? money(value) : 'Unavailable';
const actionId = id => `account-actions-${id}`;

function toggleId(id, setIds) {
  setIds(previous => {
    const next = new Set(previous);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    return next;
  });
}

function makeAccountTree(accounts, needle, byId) {
  const ids = new Set(accounts.map(account => account.id));
  const byParent = new Map();
  for (const account of accounts) {
    const parent = ids.has(account.parent_account_id) ? account.parent_account_id
      : accountPath(byId.get(account.parent_account_id), byId).findLast(item => ids.has(item.id))?.id ?? null;
    if (!byParent.has(parent)) byParent.set(parent, []);
    byParent.get(parent).push(account);
  }

  function branches(parent, includeChildren) {
    return (byParent.get(parent) ?? []).flatMap(account => {
      const matches = includeChildren || `${account.code} ${account.name}`.toLowerCase().includes(needle);
      const children = branches(account.id, matches);
      return matches || children.length ? [{ account, children }] : [];
    });
  }

  return branches(null, !needle);
}

function AccountActions({ account, onAction }) {
  const opensDialog = useRef(false);
  function choose(kind) {
    opensDialog.current = true;
    onAction(kind, account);
  }

  return <DropdownMenu.Root modal={false}>
    <DropdownMenu.Trigger asChild>
      <ActionButton type="button" variant="ghost" size="sm" id={actionId(account.id)} className="account-actions-trigger"
        aria-label={`Actions for ${account.name}`} title={`Actions for ${account.name}`}>
        <Ellipsis size={19} aria-hidden="true" />
      </ActionButton>
    </DropdownMenu.Trigger>
    <DropdownMenu.Portal>
      <DropdownMenu.Content className="account-actions-menu" align="end" sideOffset={6} collisionPadding={12}
        onCloseAutoFocus={event => {
          if (!opensDialog.current) return;
          event.preventDefault();
          opensDialog.current = false;
        }}>
        {account.is_active && <DropdownMenu.Item onSelect={() => choose('add')}>Add subaccount</DropdownMenu.Item>}
        <DropdownMenu.Item onSelect={() => choose('move')}>Move account</DropdownMenu.Item>
        {account.can_manage && <DropdownMenu.Item onSelect={() => choose('manage')}>Manage account</DropdownMenu.Item>}
        {account.can_manage && <DropdownMenu.Item onSelect={() => choose('status')}>
          {account.is_active ? 'Archive account' : 'Restore account'}
        </DropdownMenu.Item>}
      </DropdownMenu.Content>
    </DropdownMenu.Portal>
  </DropdownMenu.Root>;
}

function AccountBranch({ branch, tree, depth = 0 }) {
  const { account, children } = branch;
  const hasChildren = children.length > 0;
  const expanded = tree.searching || tree.expanded.has(account.id);
  const childList = `account-children-${account.id}`;
  const path = account.parent_account_id != null ? accountPathLabel(account, tree.byId) : '';

  return <li className="account-branch" data-nested={depth > 0}>
    <div className="account-tree-row" style={{ '--account-depth': depth }}>
      <div className="account-tree-identity">
        {hasChildren && !tree.searching ? <button type="button" className="account-branch-toggle"
          aria-expanded={expanded} aria-controls={childList} aria-label={`${expanded ? 'Collapse' : 'Expand'} ${account.name}`}
          onClick={() => tree.toggleBranch(account.id)}>
          <ChevronDown size={17} aria-hidden="true" />
        </button> : <span className="account-branch-spacer" aria-hidden="true">
          {hasChildren && <ChevronDown size={17} />}
        </span>}
        <div className="account-tree-label">
          <Link className="account-activity" to={tree.activity(account)}>{account.name}</Link>
          <small className="muted">{account.code} · {origins[account.origin] ?? 'Account'}{account.is_active ? '' : ' · Archived'}</small>
        </div>
      </div>
      <span className="account-amount"><span className="sr-only">Posted directly </span>{balance(account.balance_cents)}</span>
      <AccountActions account={account} onAction={tree.openAction} />
      {path && <small className="account-path muted">{path}</small>}
    </div>
    {hasChildren && <ul className="account-tree" role="list" id={childList} hidden={!expanded}>
      {children.map(child => <AccountBranch key={child.account.id} branch={child} depth={depth + 1} tree={tree} />)}
    </ul>}
  </li>;
}

function AccountTypeGroup({ type, group, branches, expanded, toggle, tree }) {
  const Mark = marks[type];
  const listId = `account-group-${type}`;
  const heading = <><Mark size={20} aria-hidden="true" />
    <span>{accountTypes[type]}<small>{typeHints[type]}</small></span></>;

  return <section className="account-type-group">
    <div className="account-type-heading">
      <h2>{tree.searching ? <span className="account-type-label">{heading}</span>
        : <button type="button" className="account-type-label" aria-expanded={expanded}
          aria-controls={listId} onClick={toggle}>
          <ChevronDown size={17} aria-hidden="true" />{heading}
        </button>}</h2>
      {group && !tree.searching && <span className="account-type-total">
        <small>Type total</small>{balance(group.total_cents)}
      </span>}
    </div>
    <div id={listId} hidden={!expanded}>
      {branches.length ? <ul className="account-tree" role="list">
        {branches.map(branch => <AccountBranch key={branch.account.id} branch={branch} tree={tree} />)}
      </ul> : <p className="account-group-empty muted">No accounts in this type.</p>}
    </div>
  </section>;
}

function AccountDirectory({ chart, through }) {
  const [params, setParams] = useSearchParams();
  const [expanded, setExpanded] = useState(() => new Set());
  const [collapsedTypes, setCollapsedTypes] = useState(() => new Set());
  const [action, setAction] = useState(null);
  const [notice, setNotice] = useState('');
  const searchField = useRef(null);
  const archivedField = useRef(null);
  const search = params.get('q') ?? '';
  const needle = search.trim().toLowerCase();
  const type = Object.hasOwn(accountTypes, params.get('type')) ? params.get('type') : '';
  const showArchived = params.get('archived') === '1';
  const accounts = chart.groups.flatMap(group => group.accounts);
  const archivedCount = accounts.filter(account => !account.is_active).length;
  const byId = new Map(accounts.map(account => [account.id, account]));
  const byType = new Map(chart.groups.map(group => [group.type, group]));
  const types = (type ? [type] : Object.keys(accountTypes)).map(key => {
    const group = byType.get(key);
    const visible = group?.accounts.filter(account => showArchived || account.is_active) ?? [];
    return { key, group, branches: makeAccountTree(visible, needle, byId) };
  }).filter(item => !needle || item.branches.length > 0);

  function filter(key, value) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    setParams(next, { replace: true });
  }

  function revealBranch(account, parentId) {
    const parent = byId.get(parentId);
    if (parent) {
      const ids = accountPath(parent, byId).map(item => item.id);
      setExpanded(previous => new Set([...previous, ...ids]));
    }
    setCollapsedTypes(previous => {
      if (!previous.has(account.type)) return previous;
      const next = new Set(previous);
      next.delete(account.type);
      return next;
    });
    if (needle) filter('q', '');
  }

  function restoreRowFocus(id) {
    requestAnimationFrame(() => {
      const trigger = document.getElementById(actionId(id));
      if (trigger?.getClientRects().length && !trigger.disabled) {
        trigger.focus({ preventScroll: true });
        trigger.scrollIntoView({ block: 'nearest', behavior: 'instant' });
      } else (archivedField.current ?? searchField.current)?.focus();
    });
  }

  const tree = {
    byId, expanded, searching: !!needle,
    toggleBranch: id => toggleId(id, setExpanded),
    openAction(kind, account) {
      setNotice('');
      setAction({ kind, account });
    },
    activity(account) {
      const query = new URLSearchParams({ ledger_account_id: account.id, to: through });
      if (['income', 'expense'].includes(account.type)) query.set('from', chart.period.from);
      return '/app/transactions?' + query;
    },
  };
  const close = () => setAction(null);

  if (!chart.account_count) return <section className="card support-empty"><h2>No accounts yet</h2><p>Your bookkeeping accounts will appear here.</p></section>;
  return <section className="account-directory" aria-label="Account directory">
    <div className="account-directory-tools">
      <label className="account-search">Find an account
        <input ref={searchField} type="search" value={search} placeholder="Account name or code" onChange={e => filter('q', e.target.value)} />
      </label>
      <label className="account-type-filter">Account type
        <select value={type} onChange={e => filter('type', e.target.value)}>
          <option value="">All account types</option>
          {Object.entries(accountTypes).map(([key, name]) => <option key={key} value={key}>{name}</option>)}
        </select>
      </label>
    </div>
    <div className="account-archive-filter">
      <label><input ref={archivedField} type="checkbox" checked={showArchived}
        onChange={event => filter('archived', event.target.checked ? '1' : '')} /> Show archived{archivedCount > 0 && ` (${archivedCount})`}</label>
      {archivedCount > 0 && <p className="muted">Archived accounts are included in reported totals and past activity.</p>}
    </div>
    <p className="account-change-notice" role="status">{notice}</p>
    {types.length ? <div className="account-register">
      <div className="account-columns" aria-hidden="true"><span>Account</span><span>Posted directly</span><span /></div>
      {types.map(({ key, group, branches }) => <AccountTypeGroup key={key} type={key} group={group} branches={branches}
        expanded={tree.searching || !collapsedTypes.has(key)} toggle={() => toggleId(key, setCollapsedTypes)} tree={tree} />)}
    </div> : <div className="account-reset">
      <p role="status">No accounts match “{search}”.</p>
      <button type="button" onClick={() => setParams({}, { replace: true })}>Clear filters</button>
    </div>}
    {action?.kind === 'move' && <AccountParentDialog account={action.account} accounts={accounts} close={close}
      onMoved={parentId => {
        revealBranch(action.account, parentId);
        setNotice(`Moved ${action.account.name}.`);
      }}
      restoreFocus={restoreRowFocus} />}
    {action?.kind === 'status' && <AccountStatusDialog account={action.account}
      through={through} close={close} restoreFocus={() => restoreRowFocus(action.account.id)}
      activeChildren={accounts.filter(account => account.parent_account_id === action.account.id && account.is_active)}
      onShowChildren={() => { revealBranch(action.account, action.account.id); close(); }}
      onChanged={() => setNotice(`${action.account.name} ${action.account.is_active ? 'archived' : 'restored'}.`)} />}
    {(action?.kind === 'manage' || action?.kind === 'add') && <AccountEditor
      account={action.kind === 'manage' ? action.account : undefined}
      parentAccount={action.kind === 'add' ? action.account : undefined}
      chartAccounts={accounts} close={close} restoreFocus={() => restoreRowFocus(action.account.id)}
      onSaved={() => {
        if (action.kind === 'add') {
          revealBranch(action.account, action.account.id);
          setNotice(`Subaccount added under ${action.account.name}.`);
        } else {
          setNotice('Account details saved.');
        }
      }} />}
  </section>;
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
    groups: Object.keys(accountTypes).map(type => ({ type, accounts: accounts.filter(item => item.type === type) })),
  };
  return <div className="support-page account-books">
    <header className="page-title">
      <div><h1>Chart of Accounts</h1>
        <p className="muted">Organize your accounts and open any account to see its posted activity.</p>
      </div>
      <AccountEditor chartAccounts={chartAccounts ?? []} disabled={!chartAccounts} />
    </header>
    <SampleNotice endpoint="chart" /><CustomerState loading={chart.loading} error={null} />
    {chart.error && <>
      <BookWarning scope="all" error={chart.error} retry={chart.reload} />
      <CustomerState loading={directory.loading} error={directory.error} retry={directory.reload} />
      {fallback && <AccountDirectory chart={fallback} through={through} />}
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

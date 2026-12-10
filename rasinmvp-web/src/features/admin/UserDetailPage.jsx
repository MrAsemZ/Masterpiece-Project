import { Fragment, useCallback, useMemo, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Button, Card, ConfirmDialog, CopyButton, ErrorPanel, LoadingTable, PageTitle, StatePanel, StatusBadge, Tabs, TabsContent, TabsList, TabsTrigger } from '../../components/ui';
import { useToast } from '../../components/ui/useToast';
import { adminApi } from './api';
import { useAdminUser, useUserActivityData, useUserChatData, useUserOverviewData, useUserSuggestionsData, useUserTaxPaymentsData, useUserTransactionsData } from './hooks';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import './styles/users.css';

function fullDate(value) { return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }); }
function formatDate(value) {
  if (!value) return '—';
  const then = new Date(value).getTime(); const delta = then - Date.now(); const absolute = Math.abs(delta);
  const unit = absolute < 60_000 ? 'second' : absolute < 3_600_000 ? 'minute' : absolute < 86_400_000 ? 'hour' : absolute < 2_592_000_000 ? 'day' : absolute < 31_536_000_000 ? 'month' : 'year';
  const divisor = unit === 'second' ? 1000 : unit === 'minute' ? 60_000 : unit === 'hour' ? 3_600_000 : unit === 'day' ? 86_400_000 : unit === 'month' ? 2_592_000_000 : 31_536_000_000;
  return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(Math.round(delta / divisor), unit);
}
function DateText({ value }) { return value ? <time dateTime={value} title={fullDate(value)}>{formatDate(value)}</time> : <>—</>; }
function money(cents) { return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(cents / 100); }
function planFor(user) { return user.stripe_id ? 'Paid' : 'Trial'; }
function AccountStatusBadge({ status }) {
  return <StatusBadge status={status} tone={status === 'suspended' ? 'red' : status === 'closed' ? 'neutral' : 'green'} />;
}
function SortHeader({ label, waiting = true, active, direction, onSort }) {
  return <th><button className="sort-header" type="button" disabled={waiting} title={waiting ? `${label} sorting: waiting for API` : `Sort by ${label}`} aria-label={waiting ? `${label}; sorting: waiting for API` : `Sort by ${label}${active ? `, ${direction}ending` : ''}`} onClick={onSort}>
    <span>{label}{active && (direction === 'asc' ? ' ▲' : ' ▼')}</span>
  </button></th>;
}
function Pagination({ page, lastPage, from, to, total, onPage }) {
  return <div className="pagination"><span>Showing {from ?? 0}–{to ?? 0} of {total}</span><div><Button size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button><span aria-live="polite">Page {page} of {lastPage}</span><Button size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Next</Button></div></div>;
}

function UserOverviewTab({ id, user }) {
  const data = useUserOverviewData(id);
  const client = useQueryClient();
  const toast = useToast();
  const mutation = useMutation({
    mutationFn: ({ id, suspend }) => suspend ? adminApi.suspend(id) : adminApi.unsuspend(id),
    onSuccess: async (_result, variables) => {
      await client.invalidateQueries({ queryKey: ['admin', 'user', id] });
      const title = variables.suspend ? 'Account suspended' : 'Account unsuspended';
      toast({ title, detail: 'You can undo this change.', tone: 'success', action: { label: 'Undo', run: async () => {
        try { if (variables.suspend) await adminApi.unsuspend(variables.id); else await adminApi.suspend(variables.id); await client.invalidateQueries({ queryKey: ['admin', 'user', id] }); toast({ title: 'Change undone', tone: 'success' }); }
        catch { toast({ title: 'Could not undo the change', tone: 'error' }); }
      } } });
    },
    onError: () => toast({ title: 'Could not update account status', tone: 'error' }),
  });

  const statusText = user.status === 'active'
    ? 'This customer can log in and use Rasin.'
    : user.status === 'suspended'
    ? 'This customer is blocked from logging in.'
    : 'Closed account';

  const canSuspend = user.status === 'active';
  const canUnsuspend = user.status === 'suspended';

  if (!data) return <StatePanel title="No account summary available" />;
  return <>
    <Card className="account-status-card">
      <div className="account-status-header">
        <div>
          <h2>Account status</h2>
          <p className="account-status-text">{statusText}</p>
        </div>
        {user.status !== 'closed' && <AccountStatusBadge status={user.status} />}
      </div>
      {(canSuspend || canUnsuspend) && (
        <ConfirmDialog
          trigger={<Button variant={canSuspend ? 'danger' : 'primary'} disabled={mutation.isPending}>
            {canSuspend ? 'Suspend account' : 'Unsuspend account'}
          </Button>}
          title={`${canSuspend ? 'Suspend' : 'Unsuspend'} ${user.name}?`}
          description={canSuspend ? 'This account will no longer be able to use the service.' : 'This account will be able to sign in again.'}
          confirmText={canSuspend ? 'Suspend account' : 'Unsuspend account'}
          variant={canSuspend ? 'danger' : 'primary'}
          onConfirm={() => mutation.mutate({ id, suspend: canSuspend })}
        />
      )}
    </Card>
    <div className="two-column section-block">
      <Card><h2>Accounts</h2>{data.accounts.length ? <SimpleList items={data.accounts.map(account => `${account.name} · ${account.type}`)} /> : <StatePanel title="No accounts" detail="This user has not added an account yet." action={<Link className="button button-secondary empty-action" to="/admin/users">Back to users</Link>} />}</Card>
      <Card><h2>Recent journal entries</h2>{data.journal_entries.length ? <SimpleList items={data.journal_entries.slice(0, 8).map(item => <Fragment key={item.id}>{item.description ?? `Entry #${item.id}`} · <DateText value={item.posted_at} /></Fragment>)} /> : <StatePanel title="No journal entries" detail="No ledger activity is available yet." />}</Card>
    </div>
  </>;
}
function UserTransactionsTab({ id, page }) {
  const data = useUserTransactionsData(id, page); const [params, setParams] = useSearchParams();
  if (!data) return <StatePanel title="No transactions" detail="There are no transactions to display." action={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} />;
  return <><DataTable title="Transactions" columns={[
    { label: 'Date', sortValue: item => item.transacted_at }, { label: 'Description', sortValue: item => item.description }, { label: 'Amount', sortValue: item => item.amount_cents },
  ]} rows={data.data.map(item => ({ item, cells: [<DateText key="date" value={item.transacted_at} />, item.description, money(item.amount_cents)] }))} sortable={false} />
    <Pagination page={data.current_page} lastPage={data.last_page} from={data.from} to={data.to} total={data.total} onPage={n => { const next = new URLSearchParams(params); next.set('tab', 'transactions'); next.set('page', String(n)); setParams(next); }} />
  </>;
}
function UserSuggestionsTab({ id }) {
  const data = useUserSuggestionsData(id); if (!data) return <StatePanel title="No AI suggestions" />;
  return <DataTable title="AI suggestions" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Created', sortValue: item => item.created_at }, { label: 'Model', sortValue: item => item.ai_model ?? '' }, { label: 'Confidence', sortValue: item => item.confidence }, { label: 'Status', sortValue: item => item.status }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, item.ai_model ?? 'Unknown', `${item.confidence}%`, <StatusBadge key="status" status={item.status} tone={item.status === 'approved' ? 'green' : 'neutral'} />] }))} />;
}
function UserTaxTab({ id }) {
  const data = useUserTaxPaymentsData(id); if (!data) return <StatePanel title="No tax payments" />;
  return <DataTable title="Tax payments" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Paid on', sortValue: item => item.paid_on }, { label: 'Amount', sortValue: item => item.amount_cents }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.paid_on} />, money(item.amount_cents)] }))} />;
}
function UserChatTab({ id }) {
  const data = useUserChatData(id); if (!data) return <StatePanel title="No chat history" />;
  return <DataTable title="Chat" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Date', sortValue: item => item.created_at }, { label: 'Role', sortValue: item => item.role }, { label: 'Message', sortValue: item => item.content }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, item.role, item.content] }))} />;
}
function UserActivityTab({ id }) {
  const data = useUserActivityData(id); if (!data) return <StatePanel title="No activity" />;
  return <DataTable title="Activity" emptyAction={<Link className="button button-secondary empty-action" to="/admin/audit-log">Open audit log</Link>} columns={[{ label: 'Date', sortValue: item => item.created_at }, { label: 'Actor', sortValue: item => item.actor }, { label: 'Action', sortValue: item => item.action }, { label: 'Changes', sortValue: item => item.id }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, <StatusBadge key="actor" status={item.actor} tone={item.actor === 'admin' ? 'green' : 'neutral'} />, item.action, <ActivityDiff key="diff" event={item} />] }))} />;
}
function SimpleList({ items }) { return <ul className="simple-list">{items.map((item, index) => <li key={index}>{item}</li>)}</ul>; }

/**
 * @typedef {Object} TableRecord
 * @property {string|number} [id]
 * @property {unknown} [key: string]
 */

/**
 * @template T
 * @typedef {Object} DataTableProps
 * @property {string} title
 * @property {{label: string, sortValue: (item: T) => string|number}[]} columns
 * @property {{item: T, cells: React.ReactNode[]}[]} rows
 * @property {boolean} [sortable]
 * @property {string} [empty]
 * @property {React.ReactNode} [emptyAction]
 * @property {string} [className]
 */

/**
 * @template T
 * @param {DataTableProps<T>} param0
 */
function DataTable({ title, columns, rows, sortable = true, empty = 'Nothing to show yet.', emptyAction, className }) {
  const [sorting, setSorting] = useState(null);
  const sorted = useMemo(() => {
    if (!sortable || !sorting) return rows;
    return [...rows].sort((a, b) => {
      const left = columns[sorting.index].sortValue(a.item); const right = columns[sorting.index].sortValue(b.item);
      const result = typeof left === 'number' && typeof right === 'number' ? left - right : String(left).localeCompare(String(right), undefined, { numeric: true, sensitivity: 'base' });
      return sorting.direction === 'asc' ? result : -result;
    });
  }, [columns, rows, sortable, sorting]);
  return <Card className="table-card"><h2>{title}</h2>{!sortable && rows.length > 0 && <p className="table-note">Sorting: waiting for API for this paginated list.</p>}{rows.length ? <div className="table-scroll"><table className={className}><thead><tr>{columns.map((column, index) => <SortHeader key={column.label} label={column.label} waiting={!sortable} active={sorting?.index === index} direction={sorting?.direction} onSort={() => setSorting(old => ({ index, direction: old?.index === index && old.direction === 'asc' ? 'desc' : 'asc' }))} />)}</tr></thead><tbody>{sorted.map(({ item, cells }, rowIndex) => <tr key={String(item.id ?? rowIndex)}>{cells.map((cell, columnIndex) => <td data-label={columns[columnIndex].label} key={columns[columnIndex].label}>{cell}</td>)}</tr>)}</tbody></table></div> : <StatePanel title={empty} detail="There is no activity in this section yet." action={emptyAction} />}</Card>;
}

const secretKey = /password|passphrase|token|two.?factor|secret|recovery.?code|api.?key|private.?key|credential/i;
function redactSecrets(value) {
  if (Array.isArray(value)) return value.map(redactSecrets);
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).filter(([key]) => !secretKey.test(key)).map(([key, entry]) => [key, redactSecrets(entry)]));
  return value;
}
function displayValue(value) { return value === undefined ? '—' : typeof value === 'string' ? value : JSON.stringify(value); }
function ActivityDiff({ event }) {
  const before = (redactSecrets(event.before_values ?? {}) ?? {});
  const after = (redactSecrets(event.after_values ?? {}) ?? {});
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])].filter(key => JSON.stringify(before[key]) !== JSON.stringify(after[key]));
  return <details className="diff-details"><summary>{keys.length ? `View ${keys.length} change${keys.length === 1 ? '' : 's'}` : 'No changed values'}</summary>{keys.length ? <div className="diff-list">{keys.map(key => <div className="diff-row" key={key}><strong>{key}</strong><span><span className="diff-label">Before</span><code className="diff-before">{displayValue(before[key])}</code></span><span><span className="diff-label">After</span><code className="diff-after">{displayValue(after[key])}</code></span></div>)}</div> : <p className="diff-empty">This event has no before/after values.</p>}</details>;
}

export function UserDetailPage() {
  const id = Number(useParams().id); const [searchParams, setSearchParams] = useSearchParams();
  const validTabs = ['overview', 'transactions', 'suggestions', 'tax', 'chat', 'activity'];
  const requestedTab = searchParams.get('tab') ?? 'overview'; const activeTab = validTabs.includes(requestedTab) ? requestedTab : 'overview';
  const transactionPage = activeTab === 'transactions' ? Math.max(1, Number(searchParams.get('page')) || 1) : 1;
  const query = useAdminUser(id, transactionPage); const client = useQueryClient(); const navigate = useNavigate(); const toast = useToast();
  const viewAs = useCallback(async () => {
    try { await adminApi.startImpersonation(id); toast({ title: 'Read-only session started', detail: 'Read-only: nothing you do here can change this user\'s data.', tone: 'success' }); void client.invalidateQueries(); navigate('/admin'); }
    catch { toast({ title: 'Could not start read-only session', tone: 'error' }); }
  }, [id, client, navigate, toast]);
  if (query.isLoading) return <><PageTitle title="User detail" /><LoadingTable rows={5} columns={4} /></>;
  if (query.isError || !query.data) return <><PageTitle title="User detail" /><ErrorPanel error={query.error} retry={() => void query.refetch()} /></>;
  const user = query.data.user;
  return <section className="user-detail" aria-labelledby="user-detail-name">
  <header className="page-title user-detail-header">
    <div className="user-detail-identity">
      <div className="user-detail-heading">
        <h1 id="user-detail-name">{user.name}</h1>
        <AccountStatusBadge status={user.status} />
      </div>
      <div className="user-detail-contact muted">
        <span className="copy-value"><span>{user.email}</span><CopyButton value={user.email} label={`email for ${user.name}`} /></span>
        <span className="copy-value">ID #{user.id}<CopyButton value={user.id} label={`user ID ${user.id}`} /></span>
      </div>
    </div>
    <div className="actions">
      <Link className="button button-secondary" to="/admin/users">Back to users</Link>
      <ConfirmDialog trigger={<Button variant="primary">View as user</Button>} title={`View as ${user.name}?`} description="Read-only: nothing you do here can change this user's data. You can exit from the banner." confirmText="Start read-only session" onConfirm={viewAs} />
    </div>
  </header>
  <dl className="user-detail-facts" aria-label="Account facts">
    <div><dt>Business</dt><dd>{user.business_name || '—'}</dd></div>
    <div><dt>Plan</dt><dd>{planFor(user)}</dd></div>
    <div><dt>Billing</dt><dd><StatusBadge status={user.payment_type ?? (user.stripe_id ? 'Active' : 'Trial')} tone={user.stripe_id ? 'green' : 'neutral'} /></dd></div>
    <div><dt>Joined</dt><dd><DateText value={user.created_at} /></dd></div>
    <div><dt>Transactions</dt><dd>{(user.transactions_count ?? query.data.transactions.total).toLocaleString()}</dd></div>
    <div><dt>Accounts</dt><dd>{(user.accounts_count ?? query.data.accounts.length).toLocaleString()}</dd></div>
  </dl>
  <Tabs value={activeTab} onValueChange={tab => { const next = new URLSearchParams(searchParams); next.set('tab', tab); if (tab !== 'transactions') next.delete('page'); setSearchParams(next); }} className="user-tabs"><TabsList aria-label="User details"><TabsTrigger value="overview">Overview</TabsTrigger><TabsTrigger value="transactions">Transactions</TabsTrigger><TabsTrigger value="suggestions">AI suggestions</TabsTrigger><TabsTrigger value="tax">Tax payments</TabsTrigger><TabsTrigger value="chat">Chat</TabsTrigger><TabsTrigger value="activity">Activity</TabsTrigger></TabsList>
    <TabsContent value="overview"><UserOverviewTab id={id} user={user} /></TabsContent><TabsContent value="transactions"><UserTransactionsTab id={id} page={transactionPage} /></TabsContent><TabsContent value="suggestions"><UserSuggestionsTab id={id} /></TabsContent><TabsContent value="tax"><UserTaxTab id={id} /></TabsContent><TabsContent value="chat"><UserChatTab id={id} /></TabsContent><TabsContent value="activity"><UserActivityTab id={id} /></TabsContent>
  </Tabs></section>;
}
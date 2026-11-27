import { Fragment, useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, Search } from 'lucide-react';
import { Button, Badge, Card, ConfirmDialog, CopyButton, ErrorPanel, LoadingTable, PageTitle, SampleData, Skeleton, StatePanel, StatusBadge, Tabs, TabsContent, TabsList, TabsTrigger } from '../../components/ui';
import { useToast } from '../../components/ui/useToast';
import { adminApi } from './api';
import { endpointUsesMock } from './mockConfig';
import { useAdminUser, useAiAccuracy, useAuditLog, useOverview, useOverviewSupplement, useSubscriptions, useUserLookup, useUsers, useUserActivityData, useUserChatData, useUserOverviewData, useUserSuggestionsData, useUserTaxPaymentsData, useUserTransactionsData } from './hooks';
import type { AdminUser, AuditEvent } from './types';

function fullDate(value: string) { return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }); }
function formatDate(value?: string | null) {
  if (!value) return '—';
  const then = new Date(value).getTime(); const delta = then - Date.now(); const absolute = Math.abs(delta);
  const unit: Intl.RelativeTimeFormatUnit = absolute < 60_000 ? 'second' : absolute < 3_600_000 ? 'minute' : absolute < 86_400_000 ? 'hour' : absolute < 2_592_000_000 ? 'day' : absolute < 31_536_000_000 ? 'month' : 'year';
  const divisor = unit === 'second' ? 1000 : unit === 'minute' ? 60_000 : unit === 'hour' ? 3_600_000 : unit === 'day' ? 86_400_000 : unit === 'month' ? 2_592_000_000 : 31_536_000_000;
  return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(Math.round(delta / divisor), unit);
}
function DateText({ value }: { value?: string | null }) { return value ? <time dateTime={value} title={fullDate(value)}>{formatDate(value)}</time> : <>—</>; }
function money(cents: number) { return new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(cents / 100); }
function planFor(user: AdminUser) { return user.stripe_id ? 'Paid' : 'Trial'; }
function SortHeader({ label, waiting = true, active, direction, onSort }: { label: string; waiting?: boolean; active?: boolean; direction?: 'asc' | 'desc'; onSort?: () => void }) {
  return <th><button className="sort-header" type="button" disabled={waiting} title={waiting ? `${label} sorting: waiting for API` : `Sort by ${label}`} aria-label={waiting ? `${label}; sorting: waiting for API` : `Sort by ${label}${active ? `, ${direction}ending` : ''}`} onClick={onSort}>
    <span>{label}{active && (direction === 'asc' ? <ArrowUp size={13} /> : <ArrowDown size={13} />)}</span>
  </button></th>;
}
export function OverviewPage() {
  const overview = useOverview(); const extra = useOverviewSupplement();
  if (overview.isLoading) return <><PageTitle title="Overview" /><OverviewSkeleton /></>;
  if (overview.isError) return <><PageTitle title="Overview" /><ErrorPanel error={overview.error} retry={() => void overview.refetch()} /></>;
  const data = overview.data!; const sample = extra.data;
  return <>
    <PageTitle title="Overview" description="Your admin snapshot" />
    <section className="metric-grid" aria-label="Account metrics">
      <Metric label="Users" value={data.users.toLocaleString()} detail={`${data.paying_users} paying`} trend={sample?.trends.users} sample={!!sample} />
      <Metric label="Paying users" value={data.paying_users.toLocaleString()} detail={`${data.suspended_users} suspended`} trend={sample?.trends.paying_users} sample={!!sample} />
      <Metric label="Monthly recurring revenue" value={sample ? money(sample.mrr_cents) : 'Waiting for API'} trend={sample?.trends.mrr} sample={!!sample} detail="Based on active subscriptions" />
      <Metric label="Signups this week" value={sample ? sample.signups_this_week.toString() : 'Waiting for API'} trend={sample?.trends.signups} sample={!!sample} />
    </section>
    <section className="section-block"><div className="section-heading"><h2>AI quality</h2>{sample && <SampleData />}</div>
      {sample ? <div className="metric-grid metric-grid-3"><Metric label="Approved without edits" value={`${sample.ai_accuracy_percentage}%`} detail={`${sample.accuracy_approved.toLocaleString()} of ${sample.accuracy_total.toLocaleString()} approvals`} sample /><Metric label="Transactions" value={data.transactions.toLocaleString()} /><Metric label="Pending suggestions" value={data.suggestions_pending.toLocaleString()} /></div> : <StatePanel title="AI quality is waiting for the overview API" detail="The existing AI accuracy screen remains available." action={<Link className="button button-secondary empty-action" to="/admin/ai-accuracy">View AI accuracy</Link>} />}
    </section>
    <div className="overview-lists section-block"><Card><div className="card-heading"><h2>Latest signups</h2><Link to="/admin/users">View users</Link></div>{data.latest_signups.length ? <div className="list-rows">{data.latest_signups.map(user => <div className="list-row" key={user.id}><span><strong>{user.name}</strong><small className="copy-value">{user.email}<CopyButton value={user.email} label={`email for ${user.name}`} /><span className="copy-id">ID #{user.id}</span><CopyButton value={user.id} label={`user ID ${user.id}`} /></small></span><span className="row-end"><Badge tone="neutral">Plan unavailable</Badge><small><DateText value={user.created_at} /></small></span></div>)}</div> : <StatePanel title="No signups yet" detail="New accounts will appear here." action={<Link className="button button-secondary empty-action" to="/admin/users">Browse users</Link>} />}</Card>
      <Card><div className="card-heading"><h2>Recent import errors</h2><span className="muted">{data.recent_import_errors.length} logged</span></div>{data.recent_import_errors.length ? <div className="list-rows">{data.recent_import_errors.map(item => <div className="list-row" key={item.id}><span><strong>{item.original_filename ?? `Import #${item.id}`}</strong><small className="copy-value">User #{item.user_id}<CopyButton value={item.user_id} label={`user ID ${item.user_id}`} /></small></span><span className="row-end"><StatusBadge status={item.status} tone="red" /><small><DateText value={item.created_at} /></small></span></div>)}</div> : <StatePanel title="No recent import errors" detail="Imports are processing normally." action={<Link className="button button-secondary empty-action" to="/admin/audit-log">Review audit log</Link>} />}</Card></div>
    <p className="muted small-note">Audit events: {data.audit_events.toLocaleString()}</p>
  </>;
}
function Metric({ label, value, detail, sample = false, trend }: { label: string; value: string; detail?: string; sample?: boolean; trend?: { label: string; values: number[] } }) {
  const points = trend?.values.map((point, index, values) => {
    const min = Math.min(...values); const max = Math.max(...values); const y = max === min ? 14 : 26 - ((point - min) / (max - min)) * 22;
    return `${(index / Math.max(values.length - 1, 1)) * 76},${y}`;
  }).join(' ');
  return <Card className="metric"><span className="metric-label">{label}{sample && <SampleData />}</span><strong>{value}</strong>{detail && <small>{detail}</small>}{trend && <div className="trend-row"><span className="trend-copy"><span aria-hidden="true">↗</span>{trend.label}</span><svg className="sparkline" viewBox="0 0 76 28" role="img" aria-label={`${label} trend: ${trend.label}`}><polyline points={points} /><circle cx="76" cy={points?.split(' ').at(-1)?.split(',')[1] ?? '14'} r="2.4" /></svg></div>}</Card>;
}
function OverviewSkeleton() { return <><div className="metric-grid">{[0, 1, 2, 3].map(item => <Card className="metric" key={item}><Skeleton className="skeleton-short" /><Skeleton className="skeleton-title" /><Skeleton /></Card>)}</div><div className="section-block"><LoadingTable rows={5} columns={4} /></div></>; }

export function UsersPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [search, setSearch] = useState(searchParams.get('q') ?? '');
  const querySearch = searchParams.get('q') ?? '';
  const plan = searchParams.get('plan') ?? '';
  const status = searchParams.get('status') ?? '';
  const page = Number(searchParams.get('page') ?? 1);
  const query = useUsers({ q: querySearch || undefined, plan: plan || undefined, page });
  const users = query.data?.data ?? [];
  const pageUsers = status ? users.filter(user => {
    const suspended = user.status ? user.status === 'suspended' : !!user.suspended_at;
    return status === 'suspended' ? suspended : !suspended;
  }) : users;
  const setParam = useCallback((key: string, value: string) => { const next = new URLSearchParams(searchParams); if (value) next.set(key, value); else next.delete(key); if (key !== 'page') next.delete('page'); setSearchParams(next); }, [searchParams, setSearchParams]);
  // Keep the draft aligned with browser Back/Forward navigation.
  // oxlint-disable-next-line react/set-state-in-effect
  useEffect(() => { setSearch(searchParams.get('q') ?? ''); }, [searchParams]);
  useEffect(() => {
    if (search === (searchParams.get('q') ?? '')) return;
    const timer = window.setTimeout(() => setParam('q', search.trim()), 350);
    return () => window.clearTimeout(timer);
  }, [search, searchParams, setParam]);
  useEffect(() => {
    if (window.sessionStorage.getItem('rasin.focus-user-search') === '1') {
      window.sessionStorage.removeItem('rasin.focus-user-search');
      document.querySelector<HTMLInputElement>('[data-admin-search]')?.focus();
    }
  }, []);
  return <><PageTitle title="Users" description="Search and manage accounts" />
    <Card className="toolbar"><label className="search-box"><Search size={18} aria-hidden="true" /><span className="sr-only">Search users</span><input type="search" data-admin-search value={search} onChange={event => setSearch(event.target.value)} placeholder="Search by name, email, or business…" /></label>
      <label>Status<select value={status} onChange={event => setParam('status', event.target.value)}><option value="">All statuses</option><option value="active">Active</option><option value="suspended">Suspended</option></select></label>
    </Card>
    <div className="filter-tabs" role="group" aria-label="Filter users by plan">
      {[['', 'All'], ['paid', 'Paid'], ['trial', 'Trial']].map(([value, label]) => <button key={value || 'all'} type="button" aria-pressed={plan === value} className={plan === value ? 'filter-tab active' : 'filter-tab'} onClick={() => setParam('plan', value)}>{label}{plan === value && query.data && <span>{query.data.total}</span>}</button>)}
    </div>
    <p className="muted filter-note">Status filtering applies to this page. Sorting and server-side status filtering: waiting for API.</p>
    <UserTable query={query} users={pageUsers} empty="No users match these filters." onClear={() => { setSearch(''); setSearchParams({}); }} />
    {query.data && <Pagination page={query.data.current_page} lastPage={query.data.last_page} from={query.data.from} to={query.data.to} total={query.data.total} onPage={n => setParam('page', String(n))} />}
  </>;
}
function UserTable({ query, users, empty, onClear }: { query: ReturnType<typeof useUsers>; users: AdminUser[]; empty: string; onClear: () => void }) {
  const client = useQueryClient();
  const toast = useToast();
  const mutation = useMutation({
    mutationFn: ({ id, suspend }: { id: number; suspend: boolean }) => suspend ? adminApi.suspend(id) : adminApi.unsuspend(id),
    onSuccess: async (_result, variables) => {
      await client.invalidateQueries({ queryKey: ['admin', 'users'] });
      toast({ title: variables.suspend ? 'Account suspended' : 'Account unsuspended', detail: 'You can undo this change.', tone: 'success', action: { label: 'Undo', run: async () => {
        try { if (variables.suspend) await adminApi.unsuspend(variables.id); else await adminApi.suspend(variables.id); await client.invalidateQueries({ queryKey: ['admin', 'users'] }); toast({ title: 'Change undone', tone: 'success' }); }
        catch { toast({ title: 'Could not undo the change', tone: 'error' }); }
      } } });
    },
    onError: () => toast({ title: 'Could not update account status', tone: 'error' }),
  });
  if (query.isLoading) return <LoadingTable rows={6} columns={8} />;
  if (query.isError) return <ErrorPanel error={query.error} retry={() => void query.refetch()} />;
  if (users.length === 0) return <StatePanel title={empty} detail="Try clearing the search or filters." action={<Button className="empty-action" onClick={onClear}>Clear filters</Button>} />;
  return <Card className="table-card"><div className="table-scroll"><table className="user-list-table"><thead><tr>{['User', 'Plan', 'Joined', 'Transactions', 'Status', 'Last active', 'Actions'].map(label => <SortHeader key={label} label={label} />)}</tr></thead><tbody>{users.map(user => { const suspended = user.status === 'suspended' || !!user.suspended_at; const userSummary = [user.name, user.email, user.business_name].filter(Boolean).join(' · '); return <tr key={user.id}>
    <td data-label="User"><div className="user-name"><Link className="user-summary" title={userSummary} to={`/admin/users/${user.id}`}><strong>{user.name}</strong></Link><small className="user-secondary user-email" title={user.email}><span>{user.email}</span><CopyButton value={user.email} label={`email for ${user.name}`} /></small><small className="user-secondary" title={user.business_name || 'No business name'}>{user.business_name || 'No business name'}</small><small className="copy-value user-id">ID #{user.id}<CopyButton value={user.id} label={`user ID ${user.id}`} /></small></div></td><td data-label="Plan"><StatusBadge tone={user.stripe_id ? 'green' : 'neutral'} status={planFor(user)} /></td><td className="user-secondary-col" data-label="Joined"><DateText value={user.created_at} /></td><td className="user-secondary-col" data-label="Transactions">{user.transactions_count?.toLocaleString() ?? '—'}</td>
    <td data-label="Status"><StatusBadge status={suspended ? 'Suspended' : 'Active'} tone={suspended ? 'red' : 'green'} /></td><td className="user-secondary-col user-last-active" data-label="Last active">{user.last_active_at ? <DateText value={user.last_active_at} /> : <span title="Not provided by the API">Waiting for API</span>}</td><td data-label="Actions"><div className="actions"><Link className="button button-secondary button-sm" to={`/admin/users/${user.id}`}>View</Link>
      <ConfirmDialog trigger={<Button size="sm" disabled={mutation.isPending} variant={suspended ? 'secondary' : 'danger'}>{suspended ? 'Unsuspend' : 'Suspend'}</Button>} title={`${suspended ? 'Unsuspend' : 'Suspend'} ${user.name}?`} description={suspended ? 'This account will be able to sign in again.' : 'This account will no longer be able to use the service.'} confirmText={suspended ? 'Unsuspend' : 'Suspend'} variant={suspended ? 'primary' : 'danger'} onConfirm={() => mutation.mutate({ id: user.id, suspend: !suspended })} />
      <AnonymizeAction user={user} /></div></td>
  </tr>;})}</tbody></table></div></Card>;
}
function AnonymizeAction({ user }: { user: AdminUser }) {
  const [typed, setTyped] = useState(''); const client = useQueryClient(); const toast = useToast();
  const mutation = useMutation({ mutationFn: () => adminApi.anonymize(user.id), onSuccess: async () => { await client.invalidateQueries({ queryKey: ['admin', 'users'] }); toast({ title: 'Account anonymized', detail: 'This action cannot be undone.', tone: 'success' }); }, onError: () => toast({ title: 'Could not anonymize account', tone: 'error' }) });
  return <ConfirmDialog trigger={<Button size="sm" variant="ghost">Delete</Button>} title="Anonymize account?" description={<>This removes identifying account details and cannot be undone. Type <strong>{user.email}</strong> to continue.</>} confirmText="Anonymize" variant="danger" disabled={typed !== user.email} onConfirm={() => mutation.mutate()} onOpenChange={open => { if (!open) setTyped(''); }}>
    <label className="confirm-input">User email<input autoFocus type="email" autoComplete="off" value={typed} onChange={event => setTyped(event.target.value)} /></label>
  </ConfirmDialog>;
}
function Pagination({ page, lastPage, from, to, total, onPage }: { page: number; lastPage: number; from: number | null; to: number | null; total: number; onPage: (page: number) => void }) {
  return <div className="pagination"><span>Showing {from ?? 0}–{to ?? 0} of {total}</span><div><Button size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button><span aria-live="polite">Page {page} of {lastPage}</span><Button size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Next</Button></div></div>;
}

export function UserDetailPage() {
  const id = Number(useParams().id); const [searchParams, setSearchParams] = useSearchParams();
  const validTabs = ['overview', 'transactions', 'suggestions', 'tax', 'chat', 'activity'];
  const requestedTab = searchParams.get('tab') ?? 'overview'; const activeTab = validTabs.includes(requestedTab) ? requestedTab : 'overview';
  const transactionPage = activeTab === 'transactions' ? Math.max(1, Number(searchParams.get('page')) || 1) : 1;
  const query = useAdminUser(id, transactionPage); const client = useQueryClient(); const navigate = useNavigate(); const toast = useToast();
  const viewAs = useMutation({ mutationFn: () => adminApi.startImpersonation(id), onSuccess: () => { toast({ title: 'Read-only session started', detail: 'This action was logged.', tone: 'success' }); void client.invalidateQueries(); navigate('/admin'); }, onError: () => toast({ title: 'Could not start read-only session', tone: 'error' }) });
  if (query.isLoading) return <><PageTitle title="User detail" /><LoadingTable rows={5} columns={4} /></>;
  if (query.isError || !query.data) return <><PageTitle title="User detail" /><ErrorPanel error={query.error} retry={() => void query.refetch()} /></>;
  const user = query.data.user;
  return <><PageTitle title={user.name} description={<span className="copy-value">{user.email}<CopyButton value={user.email} label={`email for ${user.name}`} /> · ID #{user.id}<CopyButton value={user.id} label={`user ID ${user.id}`} /></span>} actions={<div className="actions"><Link className="button button-secondary" to="/admin/users">Back to users</Link>
    <ConfirmDialog trigger={<Button variant="primary">View as user</Button>} title={`View as ${user.name}?`} description="You will enter a read-only session. This action is logged, and you can exit from the banner." confirmText="Start read-only session" onConfirm={() => viewAs.mutate()} />
  </div>} />
  <div className="profile-strip"><span><small>Business</small><strong>{user.business_name || '—'}</strong></span><span><small>Plan</small><strong>{planFor(user)}</strong></span><span><small>Billing</small><StatusBadge status={user.payment_type ?? (user.stripe_id ? 'Active' : 'Trial')} tone={user.stripe_id ? 'green' : 'neutral'} /></span><span><small>Joined</small><strong><DateText value={user.created_at} /></strong></span><span><small>Transactions</small><strong>{user.transactions_count?.toLocaleString() ?? query.data.transactions.total}</strong></span><span><small>Accounts</small><strong>{user.accounts_count?.toLocaleString() ?? query.data.accounts.length}</strong></span></div>
  <Tabs value={activeTab} onValueChange={tab => { const next = new URLSearchParams(searchParams); next.set('tab', tab); if (tab !== 'transactions') next.delete('page'); setSearchParams(next); }} className="user-tabs"><TabsList aria-label="User details"><TabsTrigger value="overview">Overview</TabsTrigger><TabsTrigger value="transactions">Transactions</TabsTrigger><TabsTrigger value="suggestions">AI suggestions</TabsTrigger><TabsTrigger value="tax">Tax payments</TabsTrigger><TabsTrigger value="chat">Chat</TabsTrigger><TabsTrigger value="activity">Activity</TabsTrigger></TabsList>
    <TabsContent value="overview"><UserOverviewTab id={id} /></TabsContent><TabsContent value="transactions"><UserTransactionsTab id={id} page={transactionPage} /></TabsContent><TabsContent value="suggestions"><UserSuggestionsTab id={id} /></TabsContent><TabsContent value="tax"><UserTaxTab id={id} /></TabsContent><TabsContent value="chat"><UserChatTab id={id} /></TabsContent><TabsContent value="activity"><UserActivityTab id={id} /></TabsContent>
  </Tabs></>;
}
function UserOverviewTab({ id }: { id: number }) {
  const data = useUserOverviewData(id); if (!data) return <StatePanel title="No account summary available" />;
  return <div className="two-column section-block"><Card><h2>Accounts</h2>{data.accounts.length ? <SimpleList items={data.accounts.map(account => `${account.name} · ${account.type}`)} /> : <StatePanel title="No accounts" detail="This user has not added an account yet." action={<Link className="button button-secondary empty-action" to="/admin/users">Back to users</Link>} />}</Card><Card><h2>Recent journal entries</h2>{data.journal_entries.length ? <SimpleList items={data.journal_entries.slice(0, 8).map(item => <Fragment key={item.id}>{item.description ?? `Entry #${item.id}`} · <DateText value={item.posted_at} /></Fragment>)} /> : <StatePanel title="No journal entries" detail="No ledger activity is available yet." />}</Card></div>;
}
function UserTransactionsTab({ id, page }: { id: number; page: number }) {
  const data = useUserTransactionsData(id, page); const [params, setParams] = useSearchParams();
  if (!data) return <StatePanel title="No transactions" detail="There are no transactions to display." action={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} />;
  return <><DataTable title="Transactions" columns={[
    { label: 'Date', sortValue: item => item.transacted_at }, { label: 'Description', sortValue: item => item.description }, { label: 'Amount', sortValue: item => item.amount },
  ]} rows={data.data.map(item => ({ item, cells: [<DateText key="date" value={item.transacted_at} />, item.description, money(item.amount)] }))} sortable={false} />
    <Pagination page={data.current_page} lastPage={data.last_page} from={data.from} to={data.to} total={data.total} onPage={n => { const next = new URLSearchParams(params); next.set('tab', 'transactions'); next.set('page', String(n)); setParams(next); }} />
  </>;
}
function UserSuggestionsTab({ id }: { id: number }) {
  const data = useUserSuggestionsData(id); if (!data) return <StatePanel title="No AI suggestions" />;
  return <DataTable title="AI suggestions" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Created', sortValue: item => item.created_at }, { label: 'Model', sortValue: item => item.ai_model ?? '' }, { label: 'Confidence', sortValue: item => item.confidence }, { label: 'Status', sortValue: item => item.status }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, item.ai_model ?? 'Unknown', `${item.confidence}%`, <StatusBadge key="status" status={item.status} tone={item.status === 'approved' ? 'green' : 'neutral'} />] }))} />;
}
function UserTaxTab({ id }: { id: number }) {
  const data = useUserTaxPaymentsData(id); if (!data) return <StatePanel title="No tax payments" />;
  return <DataTable title="Tax payments" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Paid on', sortValue: item => item.paid_on }, { label: 'Amount', sortValue: item => item.amount }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.paid_on} />, money(item.amount)] }))} />;
}
function UserChatTab({ id }: { id: number }) {
  const data = useUserChatData(id); if (!data) return <StatePanel title="No chat history" />;
  return <DataTable title="Chat" emptyAction={<Link className="button button-secondary empty-action" to={`/admin/users/${id}?tab=overview`}>Back to overview</Link>} columns={[{ label: 'Date', sortValue: item => item.created_at }, { label: 'Role', sortValue: item => item.role }, { label: 'Message', sortValue: item => item.content }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, item.role, item.content] }))} />;
}
function UserActivityTab({ id }: { id: number }) {
  const data = useUserActivityData(id); if (!data) return <StatePanel title="No activity" />;
  return <DataTable title="Activity" emptyAction={<Link className="button button-secondary empty-action" to="/admin/audit-log">Open audit log</Link>} columns={[{ label: 'Date', sortValue: item => item.created_at }, { label: 'Actor', sortValue: item => item.actor }, { label: 'Action', sortValue: item => item.action }, { label: 'Changes', sortValue: item => item.id }]} rows={data.map(item => ({ item, cells: [<DateText key="date" value={item.created_at} />, <StatusBadge key="actor" status={item.actor} tone={item.actor === 'admin' ? 'green' : 'neutral'} />, item.action, <ActivityDiff key="diff" event={item} />] }))} />;
}
function SimpleList({ items }: { items: ReactNode[] }) { return <ul className="simple-list">{items.map((item, index) => <li key={index}>{item}</li>)}</ul>; }
type TableRecord = { [key: string]: unknown };
function DataTable<T extends TableRecord>({ title, columns, rows, sortable = true, empty = 'Nothing to show yet.', emptyAction, className }: {
  title: string;
  columns: { label: string; sortValue: (item: T) => string | number }[];
  rows: { item: T; cells: ReactNode[] }[];
  sortable?: boolean;
  empty?: string;
  emptyAction?: ReactNode;
  className?: string;
}) {
  const [sorting, setSorting] = useState<{ index: number; direction: 'asc' | 'desc' } | null>(null);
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

export function AuditLogPage() {
  const [params, setParams] = useSearchParams();
  const user = params.get('user_id') ?? ''; const action = params.get('action') ?? ''; const page = Math.max(1, Number(params.get('page')) || 1);
  const query = useAuditLog({ user_id: user ? Number(user) : undefined, action: action || undefined, page });
  const update = (field: string, value: string) => { const next = new URLSearchParams(params); if (value) next.set(field, value); else next.delete(field); next.delete('page'); setParams(next); };
  return <><PageTitle title="Audit log" description="Review administrative and account activity" />
    <Card className="toolbar audit-filters"><AuditUserPicker value={user} onChange={id => update('user_id', id)} /><label>Action<input value={action} onChange={e => update('action', e.target.value)} placeholder="Any action" /></label><label>Actor · waiting for API<input disabled placeholder="Not available yet" /></label><label>Date · waiting for API<input disabled type="date" /></label></Card>
    {query.isLoading ? <LoadingTable rows={7} columns={6} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : query.data?.data.length ? <DataTable title="Events" className="audit-event-table" sortable={false} columns={[{ label: 'Event ID', sortValue: event => event.id }, { label: 'User ID', sortValue: event => event.user_id ?? 0 }, { label: 'Actor', sortValue: event => event.actor }, { label: 'Action', sortValue: event => event.action }, { label: 'Date', sortValue: event => event.created_at }, { label: 'Changes', sortValue: event => event.id }]} rows={query.data.data.map(event => ({ item: event, cells: [<span key="event-id" className="copy-value">#{event.id}<CopyButton value={event.id} label={`event ID ${event.id}`} /></span>, event.user_id ? <span key="user-id" className="copy-value">#{event.user_id}<CopyButton value={event.user_id} label={`user ID ${event.user_id}`} /></span> : 'System', <StatusBadge key="actor" status={event.actor} tone={event.actor === 'admin' ? 'green' : 'neutral'} />, event.action, <DateText key="date" value={event.created_at} />, <ActivityDiff key="diff" event={event} />] }))} /> : <StatePanel title="No matching audit events" detail="Try another user ID or action." action={<Button onClick={() => setParams({})}>Clear filters</Button>} />}
    {query.data && <Pagination page={query.data.current_page} lastPage={query.data.last_page} from={query.data.from} to={query.data.to} total={query.data.total} onPage={pageNumber => { const next = new URLSearchParams(params); next.set('page', String(pageNumber)); setParams(next); }} />}
  </>;
}

function AuditUserPicker({ value, onChange }: { value: string; onChange: (id: string) => void }) {
  const [text, setText] = useState(''); const [debounced, setDebounced] = useState(''); const [selected, setSelected] = useState<AdminUser | null>(null); const [activeIndex, setActiveIndex] = useState(0);
  const lookup = useUserLookup(debounced);
  useEffect(() => {
    if (text.trim().length < 2 || /^\d+$/.test(text.trim())) return;
    const timer = window.setTimeout(() => setDebounced(text.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [text]);
  const selectedUser = selected && String(selected.id) === value ? selected : null;
  const numeric = /^\d+$/.test(text.trim());
  const matches = lookup.data?.data.slice(0, 6) ?? [];
  const selectUser = (candidate: AdminUser) => { setSelected(candidate); setText(''); setDebounced(''); setActiveIndex(0); onChange(String(candidate.id)); };
  return <div className="audit-user-picker">
    <label htmlFor="audit-user-search">User</label>
    {value && !text && <span className="selected-user-chip"><span>{selectedUser ? `${selectedUser.name} · ${selectedUser.email}` : `User ID #${value}`}</span><button type="button" aria-label="Remove user filter" onClick={() => { setSelected(null); onChange(''); }}>×</button></span>}
    <input id="audit-user-search" role="combobox" aria-autocomplete="list" aria-expanded={!!text && !numeric && !!matches.length} aria-controls="audit-user-results" aria-activedescendant={matches[activeIndex] ? `audit-user-option-${matches[activeIndex].id}` : undefined} autoComplete="off" inputMode="search" value={text} onChange={event => {
      const nextText = event.target.value; setText(nextText); setSelected(null); setActiveIndex(0);
      if (/^\d+$/.test(nextText.trim())) onChange(nextText.trim());
      else if (value) onChange('');
    }} onBlur={() => { if (numeric) setText(''); }} onKeyDown={event => {
      if (event.key === 'Enter' && numeric) { event.preventDefault(); setText(''); }
      else if (event.key === 'ArrowDown' && matches.length) { event.preventDefault(); setActiveIndex(index => (index + 1) % matches.length); }
      else if (event.key === 'ArrowUp' && matches.length) { event.preventDefault(); setActiveIndex(index => (index + matches.length - 1) % matches.length); }
      else if (event.key === 'Enter' && matches[activeIndex]) { event.preventDefault(); selectUser(matches[activeIndex]); }
      if (event.key === 'Escape') { setText(''); setDebounced(''); }
    }} placeholder="Search name/email or enter ID" />
    {text && !numeric && text.trim().length >= 2 && <div className="user-picker-results" id="audit-user-results" role="listbox" aria-label="Matching users">
      {lookup.isFetching ? <p role="status">Searching users…</p> : matches.length ? matches.map((candidate, index) => <button type="button" role="option" id={`audit-user-option-${candidate.id}`} aria-selected={index === activeIndex} key={candidate.id} onMouseEnter={() => setActiveIndex(index)} onClick={() => selectUser(candidate)}><strong>{candidate.name}</strong><span>{candidate.email}{candidate.business_name ? ` · ${candidate.business_name}` : ''}</span></button>) : debounced ? <p>No matching users</p> : null}
    </div>}
    {text && numeric && <span className="picker-hint">Press Enter or leave the field to filter by ID #{text}</span>}
  </div>;
}

const secretKey = /password|passphrase|token|two.?factor|secret|recovery.?code|api.?key|private.?key|credential/i;
function redactSecrets(value: unknown): unknown {
  if (Array.isArray(value)) return value.map(redactSecrets);
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).filter(([key]) => !secretKey.test(key)).map(([key, entry]) => [key, redactSecrets(entry)]));
  return value;
}
function displayValue(value: unknown) { return value === undefined ? '—' : typeof value === 'string' ? value : JSON.stringify(value); }
function ActivityDiff({ event }: { event: AuditEvent }) {
  const before = (redactSecrets(event.before_values ?? {}) ?? {}) as Record<string, unknown>;
  const after = (redactSecrets(event.after_values ?? {}) ?? {}) as Record<string, unknown>;
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])].filter(key => JSON.stringify(before[key]) !== JSON.stringify(after[key]));
  return <details className="diff-details"><summary>{keys.length ? `View ${keys.length} change${keys.length === 1 ? '' : 's'}` : 'No changed values'}</summary>{keys.length ? <div className="diff-list">{keys.map(key => <div className="diff-row" key={key}><strong>{key}</strong><span><span className="diff-label">Before</span><code className="diff-before">{displayValue(before[key])}</code></span><span><span className="diff-label">After</span><code className="diff-after">{displayValue(after[key])}</code></span></div>)}</div> : <p className="diff-empty">This event has no before/after values.</p>}</details>;
}

export function AccuracyPage() {
  const query = useAiAccuracy();
  return <><PageTitle title="AI accuracy" description="Approved suggestions by model and confidence" />
    {query.isLoading ? <LoadingTable rows={5} columns={4} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : <>
      <section className="metric-grid metric-grid-3"><Metric label="Approved without changes" value={`${query.data!.overall.accuracy_percentage}%`} detail={`${query.data!.overall.approved_without_category_change} of ${query.data!.overall.approved} approved`} /><Metric label="Approved suggestions" value={query.data!.overall.approved.toLocaleString()} /><Metric label="Changed by users" value={(query.data!.overall.approved - query.data!.overall.approved_without_category_change).toLocaleString()} /></section>
      <div className="two-column section-block"><AccuracyChart title="By confidence" values={Object.entries(query.data!.by_confidence_bucket).map(([label, item]) => ({ label, value: item.accuracy_percentage, count: item.approved }))} /><AccuracyChart title="By model" values={Object.entries(query.data!.by_ai_model).map(([label, item]) => ({ label, value: item.accuracy_percentage, count: item.approved }))} /></div>
    </>}
  </>;
}
function AccuracyChart({ title, values }: { title: string; values: { label: string; value: number; count: number }[] }) {
  return <Card className="chart-card"><h2>{title}</h2>{values.length && values.some(row => row.count > 0) ? <div className="chart-bars">{values.map(row => <div className="chart-row" key={row.label}><span>{row.label}</span><div className="bar-track" role="img" aria-label={`${row.label}: ${row.value}% accuracy`}><div className="bar-fill" style={{ width: `${Math.max(0, Math.min(100, row.value))}%` }} /></div><strong>{row.value}%</strong><small>{row.count} approved</small></div>)}</div> : <StatePanel title="No accuracy data yet" detail="Accuracy appears when suggestions have been approved." action={<Link className="button button-secondary empty-action" to="/admin/users">Review users</Link>} />}</Card>;
}

export function SubscriptionsPage() {
  const query = useSubscriptions();
  return <><PageTitle title="Subscriptions" description="Plans and billing state" actions={endpointUsesMock('subscriptions') && <SampleData />} />
    {query.isLoading ? <LoadingTable rows={6} columns={5} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : !query.data ? <StatePanel title="Waiting for subscription API" detail="Subscription plans and billing details will appear when that API is available." action={<Link className="button button-secondary empty-action" to="/admin/overview">Back to overview</Link>} /> : query.data.data.length === 0 ? <StatePanel title="No subscription records" detail="There are no plans to review yet." action={<Link className="button button-secondary empty-action" to="/admin/users">Browse users</Link>} /> : <>
      <Metric label="Subscription records" value={query.data.total.toString()} sample={endpointUsesMock('subscriptions')} />
      <div className="section-block"><DataTable title="Plans and billing" columns={[{ label: 'Customer', sortValue: item => item.user_name }, { label: 'Plan', sortValue: item => item.plan }, { label: 'Billing state', sortValue: item => item.status }, { label: 'Amount', sortValue: item => item.amount_cents }, { label: 'Period ends', sortValue: item => item.current_period_end ?? '' }]} rows={query.data.data.map(row => ({ item: row, cells: [<span key="customer" className="subscription-customer"><strong>{row.user_name}</strong><small className="customer-meta"><span>{row.email}</span><CopyButton value={row.email} label={`email for ${row.user_name}`} /><span className="copy-id">ID #{row.user_id}</span><CopyButton value={row.user_id} label={`user ID ${row.user_id}`} /></small></span>, row.plan, <StatusBadge key="status" status={row.status.replace('_', ' ')} tone={row.status === 'active' ? 'green' : row.status === 'past_due' ? 'red' : 'neutral'} />, money(row.amount_cents), <DateText key="end-date" value={row.current_period_end} />] }))} />
      </div>
    </>}
  </>;
}

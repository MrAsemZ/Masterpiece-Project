import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useSearchParams } from 'react-router-dom';
import { Search } from 'lucide-react';
import { Button, Card, CopyButton, ErrorPanel, LoadingTable, PageTitle, StatePanel, StatusBadge } from '../../components/ui';
import { useUsers } from './hooks';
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
function planFor(user) { return user.stripe_id ? 'Paid' : 'Trial'; }
function SortHeader({ label, waiting = true, active, direction, onSort }) {
  return <th><button className="sort-header" type="button" disabled={waiting} title={waiting ? `${label} sorting: waiting for API` : `Sort by ${label}`} aria-label={waiting ? `${label}; sorting: waiting for API` : `Sort by ${label}${active ? `, ${direction}ending` : ''}`} onClick={onSort}>
    <span>{label}{active && (direction === 'asc' ? ' ▲' : ' ▼')}</span>
  </button></th>;
}
function Pagination({ page, lastPage, from, to, total, onPage }) {
  return <div className="pagination"><span>Showing {from ?? 0}–{to ?? 0} of {total}</span><div><Button size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button><span aria-live="polite">Page {page} of {lastPage}</span><Button size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Next</Button></div></div>;
}

function UserTable({ query, users, empty, onClear }) {
  if (query.isLoading) return <LoadingTable rows={6} columns={7} />;
  if (query.isError) return <ErrorPanel error={query.error} retry={() => void query.refetch()} />;
  if (users.length === 0) return <StatePanel title={empty} detail="Try clearing the search or filters." action={<Button className="empty-action" onClick={onClear}>Clear filters</Button>} />;
  return <Card className="table-card users-ledger"><p className="table-note">Sorting: waiting for API</p><div className="table-scroll"><table className="user-list-table"><thead><tr>{['User', 'Plan', 'Joined', 'Transactions', 'Status', 'Last active', 'Actions'].map(label => <SortHeader key={label} label={label} />)}</tr></thead><tbody>{users.map(user => <tr key={user.id}>
    <td data-label="User"><div className="user-name"><strong className="user-summary" title={user.name}>{user.name}</strong><small className="user-secondary user-email" title={user.email}><span>{user.email}</span><CopyButton value={user.email} label={`email for ${user.name}`} /></small><small className="user-secondary" title={user.business_name || 'No business name'}>{user.business_name || 'No business name'}</small><small className="copy-value user-id">ID #{user.id}<CopyButton value={user.id} label={`user ID ${user.id}`} /></small></div></td><td data-label="Plan"><StatusBadge tone={user.stripe_id ? 'green' : 'neutral'} status={planFor(user)} /></td><td className="user-secondary-col" data-label="Joined"><DateText value={user.created_at} /></td><td className="user-secondary-col" data-label="Transactions">{user.transactions_count?.toLocaleString() ?? '—'}</td>
    <td data-label="Status"><StatusBadge status={user.status} tone={user.status === 'suspended' ? 'red' : user.status === 'closed' ? 'neutral' : 'green'} /></td><td className="user-secondary-col user-last-active" data-label="Last active">{user.last_active_at ? <DateText value={user.last_active_at} /> : <span title="Not provided by the API">Waiting for API</span>}</td><td data-label="Actions"><Link className="button button-secondary button-sm" to={`/admin/users/${user.id}`}>View</Link></td>
  </tr>)}</tbody></table></div></Card>;
}

export function UsersPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const locationKey = useLocation().key;
  const querySearch = searchParams.get('q') ?? '';
  const [draft, setDraft] = useState({ locationKey, text: querySearch });
  const search = draft.locationKey === locationKey ? draft.text : querySearch;
  if (draft.locationKey !== locationKey) setDraft({ locationKey, text: querySearch });
  const plan = searchParams.get('plan') ?? '';
  const status = searchParams.get('status') ?? '';
  const page = Math.max(1, Number.parseInt(searchParams.get('page') ?? '1', 10) || 1);
  const query = useUsers({ q: querySearch || undefined, plan: plan || undefined, status: status || undefined, page });
  const users = query.data?.data ?? [];
  const setParam = useCallback((key, value) => { const next = new URLSearchParams(searchParams); if (value) next.set(key, value); else next.delete(key); if (key !== 'page') next.delete('page'); setSearchParams(next); }, [searchParams, setSearchParams]);
  useEffect(() => {
    const term = search.trim();
    if (term === querySearch) return;
    const timer = window.setTimeout(() => setParam('q', term), 350);
    return () => window.clearTimeout(timer);
  }, [search, querySearch, setParam]);
  useEffect(() => {
    if (window.sessionStorage.getItem('rasin.focus-user-search') === '1') {
      window.sessionStorage.removeItem('rasin.focus-user-search');
      document.querySelector('[data-admin-search]')?.focus();
    }
  }, []);
  return <><PageTitle title="Users" description="Search and manage accounts" />
    <Card className="toolbar users-toolbar"><label className="search-box"><Search size={18} aria-hidden="true" /><span className="sr-only">Search users</span><input type="search" data-admin-search value={search} onChange={event => setDraft({ locationKey, text: event.target.value })} placeholder="Search by name, email, or business…" /></label>
      <label>Status<select value={status} onChange={event => setParam('status', event.target.value)}><option value="">All statuses</option><option value="active">Active</option><option value="suspended">Suspended</option><option value="closed">Closed</option></select></label>
    </Card>
    <div className="filter-tabs" role="group" aria-label="Filter users by plan">
      {[['', 'All'], ['paid', 'Paid'], ['trial', 'Trial']].map(([value, label]) => <button key={value || 'all'} type="button" aria-pressed={plan === value} className={plan === value ? 'filter-tab active' : 'filter-tab'} onClick={() => setParam('plan', value)}>{label}{plan === value && query.data && <span>{query.data.total}</span>}</button>)}
    </div>
    <UserTable query={query} users={users} empty="No users match these filters." onClear={() => setSearchParams({})} />
    {query.data && <Pagination page={query.data.current_page} lastPage={query.data.last_page} from={query.data.from} to={query.data.to} total={query.data.total} onPage={n => setParam('page', String(n))} />}
  </>;
}
import { useCallback } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Button, Card, CopyButton, ErrorPanel, LoadingTable, PageTitle, StatePanel, StatusBadge } from '../../components/ui';
import { useAuditLog } from './hooks';
import { AuditUserPicker } from './AuditUserPicker';
import { ChangesDialog } from './ChangesDialog';
import { getActionLabel } from './actionLabels';
import './styles/audit.css';

function fullDate(value) { return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }); }
function formatDate(value) {
  if (!value) return '—';
  const then = new Date(value).getTime(); const delta = then - Date.now(); const absolute = Math.abs(delta);
  const unit = absolute < 60_000 ? 'second' : absolute < 3_600_000 ? 'minute' : absolute < 86_400_000 ? 'hour' : absolute < 2_592_000_000 ? 'day' : absolute < 31_536_000_000 ? 'month' : 'year';
  const divisor = unit === 'second' ? 1000 : unit === 'minute' ? 60_000 : unit === 'hour' ? 3_600_000 : unit === 'day' ? 86_400_000 : unit === 'month' ? 2_592_000_000 : 31_536_000_000;
  return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(Math.round(delta / divisor), unit);
}
function DateText({ value }) { return value ? <time dateTime={value} title={fullDate(value)}>{formatDate(value)}</time> : <>—</>; }
function Pagination({ page, lastPage, from, to, total, onPage }) {
  return <div className="pagination"><span>Showing {from ?? 0}–{to ?? 0} of {total}</span><div><Button size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>Previous</Button><span aria-live="polite">Page {page} of {lastPage}</span><Button size="sm" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Next</Button></div></div>;
}

export function AuditLogPage() {
  const [params, setParams] = useSearchParams();
  const user = params.get('user_id') ?? ''; const action = params.get('action') ?? ''; const actor = params.get('actor') ?? ''; const from = params.get('from') ?? ''; const to = params.get('to') ?? ''; const page = Math.max(1, Number(params.get('page')) || 1);
  const query = useAuditLog({ user_id: user ? Number(user) : undefined, q: undefined, action: action || undefined, actor: actor || undefined, from: from || undefined, to: to || undefined, page });
  const update = useCallback((field, value) => { const next = new URLSearchParams(params); if (value) next.set(field, value); else next.delete(field); next.delete('page'); setParams(next); }, [params, setParams]);
  const actionOptions = [
    { value: '', label: 'All actions' },
    { value: 'auth.registered', label: getActionLabel('auth.registered') },
    { value: 'auth.login', label: getActionLabel('auth.login') },
    { value: 'auth.login_failed', label: getActionLabel('auth.login_failed') },
    { value: 'auth.logout', label: getActionLabel('auth.logout') },
    { value: 'auth.password_reset', label: getActionLabel('auth.password_reset') },
    { value: 'auth.password_reset_requested', label: getActionLabel('auth.password_reset_requested') },
    { value: 'model.created', label: getActionLabel('model.created') },
    { value: 'model.updated', label: getActionLabel('model.updated') },
    { value: 'model.deleted', label: getActionLabel('model.deleted') },
    { value: 'admin.user.suspended', label: getActionLabel('admin.user.suspended') },
    { value: 'admin.user.unsuspended', label: getActionLabel('admin.user.unsuspended') },
  ];
  return <><PageTitle title="Audit log" description="Review administrative and account activity" />
    <Card className="toolbar audit-filters">
      <AuditUserPicker value={user} onChange={id => update('user_id', id)} />
      <label>Action<select value={action} onChange={e => update('action', e.target.value)}>{actionOptions.map(opt => <option key={opt.value} value={opt.value}>{opt.label}</option>)}</select></label>
      <label>Actor<select value={actor} onChange={e => update('actor', e.target.value)}><option value="">All actors</option><option value="user">User</option><option value="ai">AI</option><option value="system">System</option><option value="admin">Admin</option></select></label>
      <label>From<input type="date" value={from} onChange={e => update('from', e.target.value)} /></label>
      <label>To<input type="date" value={to} onChange={e => update('to', e.target.value)} /></label>
    </Card>
    {query.isLoading ? <LoadingTable rows={7} columns={6} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : query.data?.data.length ? (
      <Card className="table-card audit-ledger">
        <p className="audit-sort-note">Sorting: waiting for API</p>
        <div className="table-scroll">
          <table className="audit-ledger-table" aria-label="Audit events">
            <thead>
              <tr>
                {['Event ID', 'User', 'Actor', 'Action', 'Date', 'Changes'].map(label => (
                  <th key={label} scope="col"><button className="sort-header" type="button" disabled title={`${label} sorting: waiting for API`}>{label}</button></th>
                ))}
              </tr>
            </thead>
            <tbody>
              {query.data.data.map(event => (
                <tr key={event.id}>
                  <td data-label="Event ID"><span className="copy-value">#{event.id}<CopyButton value={event.id} label={`event ID ${event.id}`} /></span></td>
                  <td data-label="User">
                    <div className="audit-user-cell">
                      {event.user_id == null ? 'System' : (
                        <>
                          {event.user && <><strong>{event.user.name}</strong><span className="audit-user-email">{event.user.email}</span></>}
                          <small className="copy-value user-id">#{event.user_id}<CopyButton value={event.user_id} label={`user ID ${event.user_id}`} /></small>
                        </>
                      )}
                    </div>
                  </td>
                  <td data-label="Actor"><StatusBadge status={event.actor} tone={event.actor === 'admin' ? 'green' : 'neutral'} /></td>
                  <td data-label="Action">{getActionLabel(event.action)}</td>
                  <td data-label="Date"><DateText value={event.created_at} /></td>
                  <td data-label="Changes"><ChangesDialog event={event} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Card>
    ) : <StatePanel title="No matching audit events" detail="Try adjusting the filters." action={<Button onClick={() => setParams({})}>Clear filters</Button>} />}
    {query.data && <Pagination page={query.data.current_page} lastPage={query.data.last_page} from={query.data.from} to={query.data.to} total={query.data.total} onPage={pageNumber => { const next = new URLSearchParams(params); next.set('page', String(pageNumber)); setParams(next); }} />}
  </>;
}
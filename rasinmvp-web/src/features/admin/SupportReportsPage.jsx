import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { Button, Card, ErrorPanel, LoadingTable, PageTitle, StatePanel, StatusBadge } from '../../components/ui';
import ReportDetails from '../support/ReportDetails';
import { adminApi } from './api';

const listKey = ['admin', 'supportReports'];

function ReportStatus({ status }) {
  return <StatusBadge status={status === 'resolved' ? 'Resolved' : 'New'} tone={status === 'resolved' ? 'neutral' : 'amber'} />;
}

export default function SupportReportsPage() {
  const [params, setParams] = useSearchParams();
  const status = ['new', 'resolved'].includes(params.get('status')) ? params.get('status') : '';
  const pageParam = Number(params.get('page'));
  const page = Number.isSafeInteger(pageParam) && pageParam > 0 ? pageParam : 1;
  const query = useQuery({ queryKey: [...listKey, status, page], queryFn: ({ signal }) => adminApi.supportReports({ status: status || undefined, page }, signal), retry: false });
  const result = query.data;

  function choosePage(nextPage) {
    const next = new URLSearchParams(params);
    if (nextPage > 1) next.set('page', String(nextPage));
    else next.delete('page');
    setParams(next);
  }

  return <section aria-label="Support reports">
    <PageTitle title="Support reports" description="Review issues sent from the customer workspace." />
    <label className="support-report-filter">Status
      <select value={status} onChange={event => setParams(event.target.value ? { status: event.target.value } : {})}>
        <option value="">All reports</option><option value="new">New</option><option value="resolved">Resolved</option>
      </select>
    </label>
    {query.isLoading && <LoadingTable rows={4} columns={5} />}
    {query.isError && <ErrorPanel error={query.error} retry={() => void query.refetch()} />}
    {result && (result.data.length ? <Card className="table-card">
      <div className="table-scroll" role="region" aria-label="Support reports table" tabIndex={0}>
        <table className="support-report-table">
          <thead><tr><th scope="col">Report</th><th scope="col">Issue</th><th scope="col">Page</th><th scope="col">Reply email</th><th scope="col">Status</th></tr></thead>
          <tbody>{result.data.map(report => <tr key={report.id}>
            <td data-label="Report"><div><Link to={`/admin/support-reports/${report.id}`}>#{report.id}</Link><small>
              <time dateTime={report.created_at}>{new Date(report.created_at).toLocaleDateString()}</time>
            </small></div></td>
            <td data-label="Issue"><span className="support-report-excerpt">{report.description}</span></td>
            <td data-label="Page">{report.page_title}</td><td data-label="Reply email">{report.reply_email}</td>
            <td data-label="Status"><ReportStatus status={report.status} /></td>
          </tr>)}</tbody>
        </table>
      </div>
      {result.meta.last_page > 1 && <nav className="support-report-pages" aria-label="Support report pages">
        <Button type="button" disabled={page <= 1 || query.isFetching} onClick={() => choosePage(page - 1)}>Previous</Button>
        <span>Page {result.meta.current_page} of {result.meta.last_page}</span>
        <Button type="button" disabled={page >= result.meta.last_page || query.isFetching} onClick={() => choosePage(page + 1)}>Next</Button>
      </nav>}
    </Card> : <StatePanel title={page > 1 ? 'No reports on this page' : 'No reports to show'}
      detail={page > 1 ? 'Return to the first page to see the current list.' : 'Matching reports will appear here.'}
      action={page > 1 ? <Button type="button" onClick={() => choosePage(1)}>First page</Button> : undefined} />)}
  </section>;
}

export function SupportReportPage() {
  const { id } = useParams();
  const client = useQueryClient();
  const key = ['admin', 'supportReport', id];
  const query = useQuery({ queryKey: key, queryFn: ({ signal }) => adminApi.supportReport(id, signal), retry: false });
  const report = query.data?.data;
  const update = useMutation({
    mutationFn: status => adminApi.updateSupportReport(id, status),
    onSuccess: data => { client.setQueryData(key, data); void client.invalidateQueries({ queryKey: listKey }); },
  });

  return <section aria-label="Support report details">
    <PageTitle title={report ? `Support report #${report.id}` : 'Support report'}
      actions={<Link className="button button-secondary" to="/admin/support-reports">Back to support reports</Link>} />
    {query.isLoading && <LoadingTable rows={4} columns={2} />}
    {query.isError && <ErrorPanel error={query.error} retry={() => void query.refetch()} />}
    {report && <Card className="support-report-card">
      <div className="support-actions">
        <ReportStatus status={report.status} />
        <Button type="button" disabled={update.isPending} onClick={() => update.mutate(report.status === 'new' ? 'resolved' : 'new')}>
          {update.isPending ? 'Saving…' : report.status === 'new' ? 'Mark resolved' : 'Reopen report'}
        </Button>
      </div>
      {update.isError && <p role="alert" className="form-error">Could not update the status. Try again.</p>}
      <ReportDetails report={report} reporterName={report.reporter?.name ?? 'Account unavailable'} />
    </Card>}
  </section>;
}

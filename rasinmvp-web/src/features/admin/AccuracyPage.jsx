import { Link } from 'react-router-dom';
import { Card, ErrorPanel, LoadingTable, PageTitle, StatePanel } from '../../components/ui';
import { useAiAccuracy } from './hooks';
import './styles/audit.css';

function AccuracyChart({ title, values }) {
  return (
    <Card className="chart-card accuracy-chart">
      <h2>{title}</h2>
      {values.some(row => row.count > 0) ? (
        <div className="chart-bars">
          {values.map(row => (
            <div className="chart-row accuracy-row" key={row.label}>
              <span>{row.label}</span>
              <div className="bar-track" aria-hidden="true">
                <div className="bar-fill" style={{ width: `${Math.max(0, Math.min(100, row.value))}%` }} />
              </div>
              <strong>{row.value}%</strong>
              <small>{row.count.toLocaleString()} {row.count === 1 ? "approval" : "approvals"}</small>
            </div>
          ))}
        </div>
      ) : <StatePanel title="No accuracy data yet" detail="Accuracy appears when suggestions have been approved." action={<Link className="button button-secondary empty-action" to="/admin/users">Review users</Link>} />}
    </Card>
  );
}

export function AccuracyPage() {
  const query = useAiAccuracy();
  return <><PageTitle title="AI accuracy" description="Approved suggestions by model and confidence" />
    {query.isLoading ? <LoadingTable rows={5} columns={4} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : <>
      <section className="metric-grid metric-grid-3"><Metric label="Approved without changes" value={`${query.data.overall.accuracy_percentage}%`} detail={`${query.data.overall.approved_without_category_change} of ${query.data.overall.approved} approved`} /><Metric label="Approved suggestions" value={query.data.overall.approved.toLocaleString()} /><Metric label="Changed by users" value={(query.data.overall.approved - query.data.overall.approved_without_category_change).toLocaleString()} /></section>
      <div className="two-column section-block"><AccuracyChart title="By confidence" values={Object.entries(query.data.by_confidence_bucket).map(([label, item]) => ({ label, value: item.accuracy_percentage, count: item.approved }))} /><AccuracyChart title="By model" values={Object.entries(query.data.by_ai_model).map(([label, item]) => ({ label, value: item.accuracy_percentage, count: item.approved }))} /></div>
    </>}
  </>;
}
function Metric({ label, value, detail }) {
  return <Card className="metric"><span className="metric-label">{label}</span><strong className="ledger-total">{value}</strong>{detail && <small>{detail}</small>}</Card>;
}

import { Link } from 'react-router-dom';
import { Card, ErrorPanel, LoadingTable, PageTitle, StatePanel } from '../../components/ui';
import { useAiAccuracy } from './hooks';
import './styles/audit.css';

import './styles/accuracy.css';

function AccuracyChart({ title, values, color }) {
  const rows = Object.entries(values);
  return <Card className={'chart-card accuracy-chart ' + color}>
    <h2>{title}</h2>
    {rows.some(([, item]) => item.approved > 0) ? <>
      <p className="muted">Select a row to see how many kept the suggested category.</p>
      <div className="chart-bars">
        {rows.map(([label, item]) => <details key={label}>
          <summary className="chart-row accuracy-row">
            <span>{label}</span>
            <div className="bar-track" aria-hidden="true">
              <div className="bar-fill" style={{ width: item.approved ? item.accuracy_percentage + '%' : 0 }}/>
            </div>
            <strong>{item.approved ? item.accuracy_percentage + '%' : '—'}</strong>
            <small>{item.approved.toLocaleString()} {item.approved === 1 ? 'approval' : 'approvals'}</small>
          </summary>
          <p>{item.approved ? item.approved_without_category_change.toLocaleString() + ' of ' + item.approved.toLocaleString() + ' approved without category changes.' : 'No approvals in this group.'}</p>
        </details>)}
      </div>
    </> : <StatePanel title="No accuracy data yet" detail="Accuracy appears when suggestions have been approved." action={<Link className="button button-secondary empty-action" to="/admin/users">Review users</Link>} />}
  </Card>;
}

function ApprovalBreakdown({ overall }) {
  const { approved, approved_without_category_change: kept, accuracy_percentage: percentage } = overall;
  return <Card className="approval-breakdown">
    <div className="approval-score">
      <svg viewBox="0 0 100 100" fill="none" aria-hidden="true">
        <circle cx="50" cy="50" r="43" strokeWidth="10" stroke={approved ? 'var(--viz-violet)' : 'var(--ledger-rule)'}/>
        {approved > 0 && <circle cx="50" cy="50" r="43" strokeWidth="10" pathLength="100" strokeDasharray={percentage + ' 100'} stroke="var(--viz-teal)" transform="rotate(-90 50 50)"/>}
      </svg>
      <strong>{approved ? percentage + '%' : '—'}</strong>
    </div>
    <div>
      <h2>Approved without changes</h2>
      <p className="muted">{approved ? 'How often customers kept the suggested category.' : 'No approvals yet.'}</p>
    </div>
    <dl>
      <div><dt>Kept suggestion</dt><dd>{kept.toLocaleString()}</dd></div>
      <div><dt>Changed by users</dt><dd>{(approved - kept).toLocaleString()}</dd></div>
      <div><dt>Approved suggestions</dt><dd className="ledger-total">{approved.toLocaleString()}</dd></div>
    </dl>
  </Card>;
}

export function AccuracyPage() {
  const query = useAiAccuracy();
  return <><PageTitle title="AI accuracy" description="Agreement across all approvals, including rules and manual choices. Rows without a proposal count as changed." />
    {query.isLoading ? <LoadingTable rows={5} columns={4} /> : query.isError ? <ErrorPanel error={query.error} retry={() => void query.refetch()} /> : <>
      <div className="accuracy-summary"><ApprovalBreakdown overall={query.data.overall}/></div>
      <div className="two-column section-block">
        <AccuracyChart title="By confidence" color="confidence" values={query.data.by_confidence_bucket}/>
        {query.data.by_source && <AccuracyChart title="By source" color="models" values={query.data.by_source}/>}
        <AccuracyChart title="By model" color="models" values={query.data.by_ai_model}/>
      </div>
    </>}
  </>;
}

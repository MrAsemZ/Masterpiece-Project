import { supportActions, supportPages } from './reportContext';
import './report.css';

function Detail({ label, children }) {
  return <div><dt>{label}</dt><dd>{children}</dd></div>;
}

export default function ReportDetails({ report, reporterName }) {
  const { page, description, reply_email, attempted_action, context } = report;
  const recent = context.recent_error;
  return <dl className="report-details">
    <Detail label="Issue">{description}</Detail>
    {attempted_action && <Detail label="Attempted action">{attempted_action}</Detail>}
    <Detail label="Reply email">{reply_email}</Detail>
    <Detail label="Account">{reporterName}</Detail>
    <Detail label="Page">{report.page_title ?? supportPages[page]} <small>{page}</small></Detail>
    <Detail label="Captured at"><time dateTime={context.captured_at}>{new Date(context.captured_at).toLocaleString()}</time></Detail>
    <Detail label="Browser and screen">{context.browser} · {context.width} × {context.height} px</Detail>
    <Detail label="App version">{context.version}</Detail>
    {recent && <Detail label="Recent error">{supportActions[recent.action]} · {recent.status ? `HTTP ${recent.status}` : 'Connection error'}
      {recent.request_id && <small>Request reference {recent.request_id}</small>}
    </Detail>}
  </dl>;
}

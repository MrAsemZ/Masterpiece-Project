import { useEffect, useRef, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { Flag, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { appRequest } from '../app/client';
import ReportDetails from './ReportDetails';
import { readReportContext, supportPage, supportPages } from './reportContext';
import '../app/support-pages.css';

export default function ReportProblem({ pathname, customer }) {
  const [draft, setDraft] = useState(null);
  const [preview, setPreview] = useState(null);
  const [stage, setStage] = useState('edit');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [reference, setReference] = useState(null);
  const heading = useRef(null);
  const replyInput = useRef(null);
  const inFlight = useRef(false);

  useEffect(() => {
    if (stage === 'edit') replyInput.current?.focus();
    else heading.current?.focus();
  }, [stage]);

  function changeOpen(open) {
    if (inFlight.current) return;
    if (open) {
      const page = supportPage(pathname);
      setDraft({ reply_email: customer.email, attempted_action: '', description: '', page,
        includeError: true, context: readReportContext(page) });
    } else {
      setDraft(null);
      setPreview(null);
      setStage('edit');
      setError('');
      setReference(null);
    }
  }

  function change(event) {
    const { name, value, checked, type } = event.target;
    setDraft(valueBefore => ({ ...valueBefore, [name]: type === 'checkbox' ? checked : value }));
  }

  function prepare(event) {
    event.preventDefault();
    const description = draft.description.trim();
    if (!description) { setError('Describe what went wrong.'); return; }
    const { recent_error, ...context } = draft.context;
    const fields = { reply_email: draft.reply_email.trim(), attempted_action: draft.attempted_action.trim() || null,
      description, page: draft.page, context: draft.includeError && recent_error ? { ...context, recent_error } : context };
    const { request_key, ...previous } = preview ?? {};
    setPreview({ ...fields, request_key: JSON.stringify(previous) === JSON.stringify(fields) ? request_key : crypto.randomUUID() });
    setError('');
    setStage('preview');
  }

  async function send() {
    if (inFlight.current || !preview) return;
    inFlight.current = true;
    setBusy(true);
    setError('');
    try {
      const result = await appRequest('supportReportCreate', preview);
      if (!Number.isInteger(result?.report?.id)) throw new Error('Could not confirm your report. Try again.');
      setReference(result.report.id);
      setStage('sent');
    } catch (cause) {
      setError(cause.status === 429 ? 'Too many reports were submitted. Wait a minute and try again.'
        : cause.message || 'Could not send your report. Try again.');
    } finally {
      inFlight.current = false;
      setBusy(false);
    }
  }

  return <Dialog.Root open={!!draft} onOpenChange={changeOpen}>
    <Dialog.Trigger asChild><Button type="button" variant="ghost" className="report-problem-trigger"
      title="Report a problem" aria-label="Report a problem"><Flag size={17} aria-hidden="true" />
      <span>Report a problem</span>
    </Button></Dialog.Trigger>
    {draft && <Dialog.Portal>
      <Dialog.Overlay className="support-dialog-overlay" />
      <Dialog.Content className="support-dialog report-dialog" onEscapeKeyDown={event => { if (inFlight.current) event.preventDefault(); }}>
        <Dialog.Close asChild><Button type="button" variant="ghost" className="report-close" aria-label="Close report" disabled={busy}>
          <X size={18} aria-hidden="true" />
        </Button></Dialog.Close>
        <Dialog.Title ref={heading} tabIndex={-1}>{stage === 'edit' ? 'Report a problem' : stage === 'preview' ? 'What will be sent' : 'Report sent'}</Dialog.Title>
        <Dialog.Description>{stage === 'edit' ? `Reporting from ${supportPages[draft.page]}. Review the details before sending.`
          : stage === 'preview' ? 'These details will be saved for Rasin support.' : `Your report reference is #${reference}.`}</Dialog.Description>
        {stage === 'edit' && <form className="support-form" onSubmit={prepare}>
          <label>Reply email<input ref={replyInput} type="email" name="reply_email" value={draft.reply_email} onChange={change} maxLength={254} required /></label>
          <label>What were you trying to do? (optional)<input name="attempted_action" value={draft.attempted_action} onChange={change} maxLength={200} /></label>
          <label>What went wrong?<textarea name="description" value={draft.description} onChange={change} rows={4} maxLength={4000} required
            aria-describedby="report-private-details" /></label>
          <small id="report-private-details" className="muted">Keep passwords, verification codes, and bank or card numbers out of your report.</small>
          {draft.context.recent_error && <label className="support-check"><input name="includeError" type="checkbox"
            checked={draft.includeError} onChange={change} />Include the recent error from this page</label>}
          {error && <p role="alert" className="form-error">{error}</p>}
          <div className="support-actions">
            <Dialog.Close asChild><Button type="button">Cancel</Button></Dialog.Close>
            <Button type="submit" variant="primary">Preview report</Button>
          </div>
        </form>}
        {stage === 'preview' && <>
          <ReportDetails report={preview} reporterName={customer.name} />
          {error && <p role="alert" className="form-error">{error}</p>}
          <div className="support-actions">
            <Button type="button" disabled={busy} onClick={() => { setError(''); setStage('edit'); }}>Edit report</Button>
            <Button type="button" variant="primary" disabled={busy} onClick={() => void send()}>{busy ? 'Sending…' : 'Send report'}</Button>
          </div>
        </>}
        {stage === 'sent' && <Dialog.Close asChild><Button type="button">Done</Button></Dialog.Close>}
      </Dialog.Content>
    </Dialog.Portal>}
  </Dialog.Root>;
}

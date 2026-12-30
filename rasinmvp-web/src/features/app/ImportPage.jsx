import { useEffect, useState } from 'react';
import { ArrowDownToLine, CheckCircle2, FileSpreadsheet, FileUp, ListChecks } from 'lucide-react';
import { Link } from 'react-router-dom';
import AccountEditor from './AccountEditor';
import { appRequest } from './client';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useAppData } from './data';
import { useCustomer } from './useCustomer';
import './import-review.css';
import './funding.css';

const accountGroups = [
  ['asset', 'Bank accounts · checking and savings'],
  ['liability', 'Credit cards'],
];

function verifiedImport(response, expectedId) {
  const batch = response?.batch;
  if (!batch?.id || (expectedId && batch.id !== expectedId) || !['queued', 'processing', 'completed', 'failed'].includes(batch.status) || !Array.isArray(batch.row_issues)) {
    throw new Error('Could not confirm this import. Check Transactions before uploading again.');
  }
  if (batch.status === 'completed' && [batch.imported_rows, batch.pending_review_count, batch.skipped_rows].some(value => !Number.isInteger(value) || value < 0)) {
    throw new Error('The import counts are unavailable. Check Transactions before uploading again.');
  }
  return response;
}

export default function ImportPage() {
  const accounts = useAppData('accounts', { importable: 'true' });
  const importableAccounts = accounts.data?.data.filter(item => item.can_import && item.is_active) ?? [];
  const { readOnly, reason, reasonId } = useCustomer();
  const [account, setAccount] = useState('');
  const [file, setFile] = useState(null);
  const [result, setResult] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [checks, setChecks] = useState(0);
  const batch = result?.batch;
  const selected = importableAccounts.find(item => String(item.id) === account);
  const processing = ['queued', 'processing'].includes(batch?.status);
  const unsupportedFile = file && !file.name.toLowerCase().endsWith('.csv');
  useEffect(() => {
    if (!batch || !['queued', 'processing'].includes(batch.status)) return;
    if (checks >= 30) return;
    const timer = window.setTimeout(() => {
      appRequest('importStatus', undefined, { id: batch.id }).then(value => verifiedImport(value, batch.id)).then(value => {
        setChecks(count => count + 1);
        setResult(value);
        if (value.batch.status === 'completed') window.dispatchEvent(new Event('customer-data-changed'));
      }).catch(cause => setError(cause instanceof Error ? cause.message : 'Could not check the import. Try again.'));
    }, 1200);
    return () => window.clearTimeout(timer);
  }, [batch, checks]);
  async function upload(event) {
    event.preventDefault();
    if (readOnly || busy || accounts.error || !file || !selected) return;
    setError('');
    if (unsupportedFile) { setError('Choose a CSV file with date, description, and amount columns.'); return; }
    setBusy(true);
    const body = new FormData();
    body.append('file', file);
    body.append('account_id', String(selected.id));
    try {
      const response = verifiedImport(await appRequest('importCreate', body));
      setChecks(0);
      setResult(response);
      if (response.batch.status === 'completed') window.dispatchEvent(new Event('customer-data-changed'));
    }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'We could not confirm this upload.'); }
    finally { setBusy(false); }
  }
  return <section className="ir-page funding-import">
    <header>
      <h1>Import transactions</h1>
      <p>Upload a bank statement or <Link to="/app/bank-connections">connect your bank</Link> for automatic updates.</p>
    </header>
    <SampleNotice endpoint="importCreate" />
    <CustomerState loading={accounts.loading} error={accounts.error} retry={accounts.reload} />
    {busy && <p role="status" className="ir-notice">Uploading and checking rows for duplicates. Large files may take a while. Keep this page open.</p>}
    {(error || (checks >= 30 && processing)) && <div className="ir-error" role="alert">
      <strong>Import needs attention</strong>
      <p>{error || 'This import is still running. Check again without uploading another copy.'}</p>
      {!unsupportedFile && <p>Before uploading again, <Link to={batch ? '/app/transactions?import_batch_id=' + batch.id : '/app/transactions'}>check transaction history</Link>.</p>}
      {batch && <ActionButton onClick={() => {
        setChecks(0);
        setError('');
        setResult({ ...result, batch: { ...batch } });
      }}>Check again</ActionButton>}
    </div>}

    {batch ? <div className="ir-card funding-result" aria-live="polite">
      <h2>{batch.status === 'completed' ? 'Import complete' : batch.status === 'failed' ? 'File rejected' : 'Categorizing your transactions…'}</h2>
      <p className="funding-filename"><FileSpreadsheet size={19} aria-hidden="true" />{batch.original_filename || file?.name}</p>
      {selected && <p>{selected.name} ({selected.code})</p>}
      {processing ? <>
        <p>We're reading your file and preparing suggestions. You'll review them before they enter your books.</p>
        <p>{batch.categorized_rows} categorized · {batch.total_rows} rows</p>
      </> : batch.status === 'completed' ? <>
        <div className="ir-stats">
          <p><strong>{batch.imported_rows}</strong> Imported</p>
          <p><strong>{batch.pending_review_count}</strong> Ready to review</p>
          <p><strong>{batch.skipped_rows}</strong> Skipped</p>
        </div>
        <div className="ir-actions">
          <Link className="ir-primary-link" to="/app/review">Review transactions</Link>
          <Link to={'/app/transactions?import_batch_id=' + batch.id}>View transactions</Link>
        </div>
      </> : <p role="alert">{batch.failure_message || 'Check the date, description, and amount columns and try again.'}</p>}
      {batch.row_issues.length > 0 && <>
        <h3>Rows to check</h3>
        {batch.row_issues.length > 50 && <p>Showing the first 50 of {batch.row_issues.length} issues.</p>}
        <ul>{batch.row_issues.slice(0, 50).map(issue => <li key={issue.line + '-' + issue.reason}>
          <strong>Line {issue.line}</strong> {issue.description && issue.description + ' — '}{issue.reason}
        </li>)}</ul>
      </>}
      {!processing && <ActionButton className="ir-secondary" onClick={() => { setResult(null); setFile(null); }}>Import another file</ActionButton>}
    </div> : accounts.data && <div className="ir-import-grid">
      <div className="ir-card funding-import-form">
        <div className="funding-source-heading">
          <h2>Statement upload</h2>
          <AccountEditor disabled={busy || !!accounts.error} triggerLabel="Add bank or card" onCreated={saved => setAccount(String(saved.id))} />
        </div>
        <form className="ir-form" onSubmit={upload}>
          {importableAccounts.length === 0 ? <p>Add a bank account or credit card to choose where this statement belongs.</p> : <>
            <div className="funding-account-picker">
              <label htmlFor="import-statement-account">Statement account</label>
              <select id="import-statement-account" disabled={readOnly || busy || !!accounts.error} title={readOnly ? reason : undefined} aria-describedby={readOnly ? `import-account-hint ${reasonId}` : 'import-account-hint'}
                required value={selected ? account : ''} onChange={event => { setAccount(event.target.value); setError(''); }}>
                <option value="">Choose the account on your statement</option>
                {accountGroups.map(([type, label]) => {
                  const choices = importableAccounts.filter(item => item.type === type);
                  return choices.length > 0 && <optgroup key={type} label={label}>
                    {choices.map(item => <option value={item.id} key={item.id}>{item.name} ({item.code})</option>)}
                  </optgroup>;
                })}
              </select>
            </div>
            <p className="muted" id="import-account-hint">{selected?.type === 'liability'
              ? 'Use this account for purchases and payments listed on your credit card statement.'
              : selected ? 'Use this account for money in and out shown on your bank statement.'
                : 'Choose a bank account for checking or savings, or a credit card for a card statement.'}</p>
          </>}
          <label className="ir-upload">
            {file ? <FileSpreadsheet size={28} aria-hidden="true" /> : <FileUp size={28} aria-hidden="true" />}
            <strong>{readOnly ? 'CSV uploads are locked' : file ? file.name : 'Choose your bank CSV'}</strong>
            <span>{file ? 'Choose a different file' : 'Statement file · Up to 5 MiB and 10,000 rows'}</span>
            <input type="file" aria-label="Statement file" accept=".csv,text/csv" required disabled={readOnly || busy}
              title={readOnly ? reason : undefined} aria-describedby={readOnly ? reasonId : undefined}
              onChange={event => { setFile(event.target.files?.[0] ?? null); setError(''); }} />
          </label>
          <p className="funding-approval"><ListChecks size={18} aria-hidden="true" />Imported purchases go to Review unless they match an auto-approval rule you enabled.</p>
          <ActionButton className="ir-primary" type="submit" disabled={busy || !!accounts.error || !file || !selected}>
            {busy ? 'Uploading…' : 'Upload and categorize'}
          </ActionButton>
        </form>
      </div>
      <aside className="ir-card ir-help">
        <h2>CSV checklist</h2>
        <p className="funding-approval"><CheckCircle2 size={17} aria-hidden="true" />Include date, description and amount columns.</p>
        <p className="funding-approval"><CheckCircle2 size={17} aria-hidden="true" />Merchant is optional. Balance is ignored.</p>
        <a className="funding-template" download="rasin-template.csv" href="data:text/csv;charset=utf-8,date%2Cdescription%2Camount%0A">
          <ArrowDownToLine size={16} aria-hidden="true" />Download CSV headers
        </a>
        <details><summary>Where do I get a CSV from my bank?</summary><p>Sign in to your bank's website or app. Find Statements or Transactions. Choose a date range. Download or export it as CSV.</p></details>
        <details open={!!error}><summary>What if my file is rejected?</summary><ul><li>Check each row has a date.</li><li>Use numbers with up to two decimal places for amounts.</li><li>Include date, description and amount columns.</li></ul></details>
      </aside>
    </div>}
  </section>;
}

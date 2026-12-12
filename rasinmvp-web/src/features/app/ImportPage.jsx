import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { appRequest } from './client';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { useAppData } from './data';
import { useCustomer } from './useCustomer';
import './import-review.css';

function verifiedImport(response) {
  const batch = response?.batch;
  if (!batch?.id || !['queued', 'processing', 'completed', 'failed'].includes(batch.status) || !Array.isArray(batch.row_issues)) {
    throw new Error('Could not confirm this import. Check Transactions before uploading again.');
  }
  return response;
}

export default function ImportPage() {
  const accounts = useAppData('accounts', { importable: 'true' });
  const importableAccounts = accounts.data?.data.filter(item => item.can_import && item.is_active) ?? [];
  const { readOnly, reason } = useCustomer();
  const [account, setAccount] = useState('');
  const [file, setFile] = useState(null);
  const [result, setResult] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [checks, setChecks] = useState(0);
  const batch = result?.batch;
  useEffect(() => {
    if (!batch || !['queued', 'processing'].includes(batch.status)) return;
    if (checks >= 30) return;
    const timer = window.setTimeout(() => {
      appRequest('importStatus', undefined, { id: batch.id }).then(verifiedImport).then(value => {
        setChecks(count => count + 1);
        setResult(value);
        if (value.batch.status === 'completed') window.dispatchEvent(new Event('customer-data-changed'));
      }).catch(cause => setError(cause instanceof Error ? cause.message : 'Could not check the import. Try again.'));
    }, 1200);
    return () => window.clearTimeout(timer);
  }, [batch, checks]);
  async function upload(event) {
    event.preventDefault();
    if (readOnly || busy || !file) return;
    setError('');
    if (!file.name.toLowerCase().endsWith('.csv')) { setError('Choose a CSV file with date, description, and amount columns.'); return; }
    setBusy(true);
    const body = new FormData();
    body.append('file', file); body.append('account_id', account || String(importableAccounts[0]?.id ?? ''));
    try {
      const response = verifiedImport(await appRequest('importCreate', body));
      setChecks(0);
      setResult(response);
      if (response.batch.status === 'completed') window.dispatchEvent(new Event('customer-data-changed'));
    }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'The file could not be imported. Check the columns and try again.'); }
    finally { setBusy(false); }
  }
  return <section className="ir-page"><header><p className="ir-eyebrow">YOUR BOOKS, ONE STEP AT A TIME</p><h1>Import transactions</h1><p>Pick the bank account, then upload a CSV from your bank. For automatic updates, <Link to="/app/bank-connections">connect your bank</Link>.</p></header><SampleNotice endpoint="importCreate" />
    <CustomerState loading={accounts.loading} error={accounts.error} retry={accounts.reload} />
    {busy && <p role="status" className="ir-notice">Uploading and checking rows for duplicates. Large files may take a while. Keep this page open.</p>}
    {(error || (checks >= 30 && ['queued', 'processing'].includes(batch?.status))) && <div className="ir-error" role="alert"><strong>Import needs attention</strong><p>{error || 'This import is still running. Check again without uploading another copy.'}</p>{batch && <ActionButton onClick={() => { setChecks(0); setError(''); setResult({ ...result, batch: { ...batch } }); }}>Check again</ActionButton>}</div>}
    {batch ? <div className="ir-card" aria-live="polite"><h2>{batch.status === 'completed' ? 'Import complete' : batch.status === 'failed' ? 'File rejected' : 'Categorizing your transactions…'}</h2><p>{batch.original_filename}</p>
      {batch.status === 'queued' || batch.status === 'processing' ? <><p>We're reading your file and preparing suggestions. You'll review them before they enter your books.</p><p>{batch.categorized_rows} categorized · {batch.total_rows} rows</p></> : batch.status === 'completed' ? <><div className="ir-stats"><p><strong>{batch.imported_rows}</strong> Imported</p><p><strong>{batch.pending_review_count}</strong> Ready to review</p><p><strong>{batch.skipped_rows}</strong> Skipped</p></div><div className="ir-actions"><Link className="ir-primary-link" to="/app/review">Review transactions</Link><Link to={`/app/transactions?import_batch_id=${batch.id}`}>View transactions</Link></div></> : <p role="alert">{batch.failure_message || 'Check the date, description, and amount columns and try again.'}</p>}
      {batch.row_issues.length > 0 && <><h3>Rows to check</h3>{batch.row_issues.length > 50 && <p>Showing the first 50 of {batch.row_issues.length} issues.</p>}<ul>{batch.row_issues.slice(0, 50).map(issue => <li key={`${issue.line}-${issue.reason}`}>Line {issue.line}: {issue.description && `${issue.description} — `}{issue.reason}</li>)}</ul></>}
      {['completed', 'failed'].includes(batch.status) && <ActionButton className="ir-secondary" onClick={() => { setResult(null); setFile(null); }}>Import another file</ActionButton>}
    </div> : accounts.data && <div className="ir-import-grid"><form className="ir-card ir-form" onSubmit={upload}><h2>Bank statement</h2>
      {importableAccounts.length === 0 ? <p>No accounts available for imports. Check your accounts in <Link to="/app/chart-of-accounts">Chart of Accounts</Link>.</p> : <><label>Bank account<select disabled={readOnly || busy} title={readOnly ? reason : undefined} value={account || importableAccounts[0]?.id} onChange={e => setAccount(e.target.value)}>{importableAccounts.map(item => <option value={item.id} key={item.id}>{item.name} ({item.code})</option>)}</select></label><p className="ir-muted">Imported rows are linked to this account.</p><label className="ir-upload">Statement file<input type="file" accept=".csv,text/csv" required disabled={readOnly || busy} title={readOnly ? reason : undefined} onChange={e => setFile(e.target.files?.[0] ?? null)} /><strong>Choose your bank CSV</strong><span>Columns needed: date, description, amount.</span></label><p className="ir-notice">Nothing is saved to your books until you approve it.</p><ActionButton className="ir-primary" type="submit" disabled={busy || !file}>{busy ? 'Uploading…' : 'Upload and categorize'}</ActionButton></>}
    </form><aside className="ir-card ir-help"><h2>A little help with CSVs</h2><details><summary>Where do I get a CSV from my bank?</summary><p>Sign in to your bank's website or app. Find Statements or Transactions. Choose a date range. Download or export it as CSV.</p></details><details open={!!error}><summary>What if my file is rejected?</summary><ul><li>Check each row has a date.</li><li>Check amounts are numbers.</li><li>Include date, description, and amount columns.</li></ul></details><h3>CSV template</h3><p>A balance column is optional and ignored.</p><a download="rasin-template.csv" href="data:text/csv;charset=utf-8,date%2Cdescription%2Camount%0A">Download CSV headers</a></aside></div>}
  </section>;
}

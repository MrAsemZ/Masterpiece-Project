import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { FileUp, Landmark, ListChecks, ListFilter, RefreshCw } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Button, ConfirmDialog, PageTitle, StatePanel, StatusBadge } from '../../components/ui';
import { appRequest } from './client';
import { useAppData } from './data';
import { loadPlaidLink } from './plaidLink';
import { bankConnectionLabel } from './bankConnectionLabel';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';
import './bank-connections.css';
import './funding.css';

const statusLabels = {
  pending: ['Waiting for first sync', 'neutral'],
  connected: ['Connected', 'green'],
  disconnected: ['Disconnected', 'neutral'],
  reconnect_required: ['Reconnect needed', 'amber'],
};
const affectedQueries = new Set(['review', 'dashboard', 'transactions', 'accounts', 'chart']);
const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const pollInterval = 2000;
const pollLimit = 15;

function LastSync({ timestamp }) {
  const date = timestamp ? new Date(timestamp) : null;
  return date && Number.isFinite(date.getTime())
    ? <time dateTime={timestamp}>{dateFormat.format(date)}</time>
    : <span>No sync yet</span>;
}

function ConnectionRow({ item, busy, impersonating, watching, feedback, onSync, onRepair, onDisconnect }) {
  const [label, tone] = statusLabels[item.status] ?? ['Status unavailable', 'neutral'];
  const name = bankConnectionLabel(item);
  const count = item.needs_attention_count ?? 0;
  const [checkedAt] = useState(() => Date.now());
  const stale = item.status === 'connected' && item.last_synced_at &&
    Date.parse(item.last_synced_at) < checkedAt - 86400000;
  return <li className="bank-connection-row">
    <div className="bank-connection-info">
      <h3>{name}</h3>
      <StatusBadge status={label} tone={tone} />
      <div role="status">
        {watching && <p className="bank-connection-guidance">Checking for new transactions…</p>}
        {!watching && feedback && !feedback.error && <p className="bank-connection-guidance">{feedback.text}</p>}
      </div>
      {feedback?.error && <p className="bank-connection-error" role="alert">{feedback.text}</p>}
      {item.status === 'reconnect_required' && !feedback && <p className="bank-connection-guidance">Reconnect to resume updates for this bank.</p>}
      {stale && !watching && !feedback && <p className="bank-connection-guidance">Last sync was over a day ago. Sync again to check for updates.</p>}
      {count > 0 && <div className="bank-connection-guidance bank-connection-attention">
        <p>{count} {count === 1 ? 'bank update needs' : 'bank updates need'} attention. Approved transactions are unchanged.</p>
        <Link to={`/app/transactions?bank_attention=${item.id}`}>View affected transactions</Link>
      </div>}
    </div>
    <dl className="bank-connection-sync"><div><dt>Last successful sync</dt><dd><LastSync timestamp={item.last_synced_at} /></dd></div></dl>
    <div className="bank-actions">
      <Link className="bank-history-link" to={`/app/transactions?bank_connection_id=${item.id}`} aria-label={`View transactions for ${name}`}>View transactions</Link>
      {item.status === 'reconnect_required' && <ActionButton type="button" disabled={busy} onClick={() => void onRepair(item)}>Reconnect</ActionButton>}
      {['pending', 'connected'].includes(item.status) && <ActionButton type="button" disabled={busy} aria-label={`Sync transactions for ${name}`} onClick={() => void onSync(item)}>
        <RefreshCw size={16} aria-hidden="true" />Sync transactions
      </ActionButton>}
      {item.status !== 'disconnected' && <ConfirmDialog
        trigger={<Button type="button" disabled={busy || impersonating}>Disconnect</Button>}
        title={'Disconnect ' + name + '?'} description="This stops future syncs. Your past transactions, accounts and books stay available."
        variant="danger" confirmText="Disconnect bank" onConfirm={() => void onDisconnect(item)} />}
    </div>
  </li>;
}

export default function BankConnectionsPage() {
  const { readOnly, impersonating } = useCustomer();
  return <BankConnections key={String(readOnly)} readOnly={readOnly} impersonating={impersonating} />;
}

function BankConnections({ readOnly, impersonating }) {
  const { data, loading, error, reload } = useAppData('bankConnections');
  const queryClient = useQueryClient();
  const [phase, setPhase] = useState('idle');
  const [notice, setNotice] = useState('');
  const [actionError, setActionError] = useState('');
  const [request, setRequest] = useState(null);
  const [watch, setWatch] = useState(null);
  const [syncFeedback, setSyncFeedback] = useState(null);
  const activeLink = useRef(null);
  const activeSync = useRef(null);
  const connectButton = useRef(null);
  const heading = useRef(null);
  const restoreFocus = useRef(false);
  const lastSyncs = useRef(new Map());
  const connections = data?.data ?? [];
  const pendingKey = connections.filter(item => item.status === 'pending').map(item => item.id).join(',');
  const busy = phase !== 'idle' || request !== null || watch !== null;

  useEffect(() => () => {
    const session = activeLink.current;
    activeLink.current = null;
    activeSync.current = null;
    session?.handler?.destroy();
  }, []);

  useEffect(() => {
    if (phase === 'idle' && restoreFocus.current) {
      restoreFocus.current = false;
      const button = connectButton.current;
      if (button?.disabled) heading.current?.focus();
      else button?.focus();
    }
  }, [phase]);

  useEffect(() => {
    if (!data) return;
    const before = lastSyncs.current;
    const next = new Map(data.data.map(item => [item.id, item.last_synced_at]));
    lastSyncs.current = next;
    const changed = [...next].some(([id, timestamp]) => timestamp && before.get(id) !== timestamp);
    if (changed) {
      void queryClient.invalidateQueries({
        predicate: query => query.queryKey[0] === 'customer' && affectedQueries.has(query.queryKey[1]),
      });
    }
  }, [data, queryClient]);

  useEffect(() => {
    if (readOnly || (!pendingKey && !watch)) return undefined;
    let canceled = false;
    let lastCheckFailed = false;
    let timer = window.setTimeout(check, pollInterval);
    const deadline = window.setTimeout(() => {
      canceled = true;
      window.clearTimeout(timer);
      if (watch) {
        finish(lastCheckFailed
          ? 'Could not check the latest bank status. Refresh this page and check the last successful sync.'
          : 'Still waiting for a bank update. Check the last successful sync in a moment.');
      }
    }, pollInterval * pollLimit);

    function finish(message) {
      setSyncFeedback({ id: watch.id, text: message });
      setWatch(null);
    }

    async function check() {
      const result = await reload({ cancelRefetch: false });
      if (canceled) return;
      lastCheckFailed = result.isError;
      const item = !lastCheckFailed && result.data?.data.find(connection => connection.id === watch?.id);
      if (watch && item?.status === 'connected' && item.last_synced_at && item.last_synced_at !== watch.lastSync) {
        finish('Bank checked. View transactions for the latest activity.');
        return;
      }
      if (watch && item?.status === 'reconnect_required' && !watch.repairing) {
        finish('Reconnect this bank to resume updates.');
        return;
      }
      if (watch && item?.status === 'disconnected') {
        finish('This bank is disconnected. Past transactions are still available.');
        return;
      }
      timer = window.setTimeout(check, pollInterval);
    }

    return () => {
      canceled = true;
      window.clearTimeout(timer);
      window.clearTimeout(deadline);
    };
  }, [pendingKey, readOnly, reload, watch]);

  async function connect(repair) {
    if (readOnly || busy || activeLink.current) return;
    setNotice('');
    setActionError('');
    setSyncFeedback(null);
    setPhase('opening');
    const attempt = { completing: false, handler: null };
    activeLink.current = attempt;
    const isCurrent = () => activeLink.current === attempt;

    function finish() {
      if (!isCurrent()) return;
      activeLink.current = null;
      attempt.handler?.destroy();
      restoreFocus.current = true;
      setPhase('idle');
    }

    async function linked(publicToken) {
      if (!isCurrent() || attempt.completing) return;
      attempt.completing = true;
      if (!repair && !publicToken) {
        setActionError('Plaid did not finish connecting the bank. Try again.');
        finish();
        return;
      }
      setPhase('saving');
      try {
        let connection;
        if (repair) {
          await appRequest('bankSync', undefined, { id: repair.id });
          connection = repair;
        } else {
          ({ connection } = await appRequest('plaidConnect', { public_token: publicToken }));
        }
        if (!isCurrent()) return;
        setWatch({ id: connection.id, lastSync: connection.last_synced_at, repairing: Boolean(repair) });
        void reload();
      } catch {
        if (isCurrent()) setActionError('Could not save the bank connection. Try again or upload a CSV.');
      } finally {
        finish();
      }
    }

    try {
      const { link_token: linkToken } = repair
        ? await appRequest('bankRepair', undefined, { id: repair.id })
        : await appRequest('plaidLinkToken');
      if (!isCurrent()) return;
      const plaid = await loadPlaidLink();
      if (!isCurrent()) return;

      const handler = plaid.create({
        token: linkToken,
        onSuccess: publicToken => { void linked(publicToken); },
        onExit: failure => {
          if (!isCurrent() || attempt.completing) return;
          if (failure) setActionError('Plaid could not open the bank connection. Try again or upload a CSV.');
          else setNotice('Bank connection canceled.');
          finish();
        },
      });
      if (!isCurrent()) {
        handler.destroy();
        return;
      }
      attempt.handler = handler;
      handler.open();
    } catch {
      if (isCurrent()) {
        setActionError('Plaid is unavailable right now. Try again or upload a CSV.');
        finish();
      }
    }
  }

  async function disconnect(item) {
    if (impersonating || busy) return;
    setRequest({ id: item.id, action: 'disconnect' });
    setActionError('');
    setNotice('');
    setSyncFeedback(null);
    try {
      await appRequest('bankDisconnect', undefined, { id: item.id });
      await reload();
      setNotice('Bank disconnected. Past activity is still available.');
    } catch {
      setActionError('Could not confirm disconnection. Check the connection and try again.');
    } finally {
      setRequest(null);
    }
  }

  async function sync(item) {
    if (readOnly || busy || activeSync.current) return;
    const attempt = {};
    activeSync.current = attempt;
    setRequest({ id: item.id, action: 'sync' });
    setActionError('');
    setNotice('');
    setSyncFeedback(null);
    try {
      await appRequest('bankSync', undefined, { id: item.id });
      if (activeSync.current !== attempt) return;
      setWatch({ id: item.id, lastSync: item.last_synced_at });
    } catch {
      if (activeSync.current === attempt) setSyncFeedback({ id: item.id, text: 'Could not start the bank check. Try again.', error: true });
    } finally {
      if (activeSync.current === attempt) {
        activeSync.current = null;
        setRequest(null);
      }
    }
  }

  return <div className="bank-connections funding-banks">
    <PageTitle title="Bank connections" description="Connect with Plaid to bring posted transactions into your review queue." />
    <div className="bank-connection-layout">
      <section className="card bank-connection-card" aria-labelledby="bank-connection-heading">
        <div className="bank-connection-header">
          <div><h2 id="bank-connection-heading" tabIndex={-1} ref={heading}>Your banks</h2><p className="muted">Plaid Sandbox · Bank updates can take time.</p></div>
          <ActionButton ref={connectButton} type="button" variant="primary" disabled={busy || loading || !!error} onClick={() => void connect()}>
            <Landmark size={17} aria-hidden="true" />
            {phase === 'opening' ? 'Opening Plaid…' : phase === 'saving' ? 'Connecting bank…' : 'Connect bank'}
          </ActionButton>
        </div>
        {notice && <p className="bank-connection-message" role="status">{notice}</p>}
        {actionError && <p className="bank-connection-error" role="alert">{actionError}</p>}
        {loading && <StatePanel kind="loading" title="Loading bank connections…" />}
        {error && <StatePanel title="Could not load bank connections" detail="Try again, or upload a CSV to continue." action={<Button type="button" onClick={() => void reload()}>Try again</Button>} />}
        {!loading && !error && connections.length === 0 && <div className="funding-empty">
          <div className="funding-path" aria-hidden="true">
            <span><Landmark /></span><span><ListFilter /></span><span><ListChecks /></span>
          </div>
          <h3>No banks connected</h3>
          <p className="muted">Connect a bank to bring in transactions. Review each suggestion before it enters your books.</p>
        </div>}
        {connections.some(item => ['connected', 'pending'].includes(item.status)
          && item.catch_up_configured === false && item.webhook_configured === false) &&
          <p className="bank-connection-message">Automatic bank updates are off. Use Sync transactions to check for new purchases. Category suggestions run after import.</p>}
        {connections.length > 0 && <ul className="bank-connection-list">
          {connections.map(item => <ConnectionRow key={item.id} item={item} busy={busy} impersonating={impersonating}
            watching={watch?.id === item.id || (request?.id === item.id && request.action === 'sync')}
            feedback={syncFeedback?.id === item.id ? syncFeedback : null}
            onSync={sync} onRepair={connect} onDisconnect={disconnect} />)}
        </ul>}
        {connections.length > 0 && <p className="bank-connection-note muted">Only approved transactions enter your books.</p>}
      </section>
      <aside className="card bank-connection-alternatives" aria-labelledby="bank-connection-options">
        <h2 id="bank-connection-options">More options</h2>
        <div><Link to="/app/import"><FileUp size={17} aria-hidden="true" />Upload a CSV</Link><p className="muted">Use a bank statement for a manual account.</p></div>
        <div><Link to="/app/review"><ListChecks size={17} aria-hidden="true" />Review transactions</Link><p className="muted">Approve categories before transactions enter your books.</p></div>
      </aside>
    </div>
  </div>;
}

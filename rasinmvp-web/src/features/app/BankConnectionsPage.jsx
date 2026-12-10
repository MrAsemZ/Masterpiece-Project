import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { FileUp, Landmark, ListChecks } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Button, PageTitle, StatePanel, StatusBadge } from '../../components/ui';
import { appRequest } from './client';
import { useAppData } from './data';
import { loadPlaidLink } from './plaidLink';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';
import './bank-connections.css';

const statusLabels = {
  pending: ['Waiting for first sync', 'neutral'],
  connected: ['Connected', 'green'],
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

function ConnectionRow({ item, busy, watching, onSync }) {
  const [label, tone] = statusLabels[item.status] ?? ['Status unavailable', 'neutral'];
  const name = `Bank connection ${item.id}`;
  const count = item.needs_attention_count ?? 0;
  return <li className="bank-connection-row">
    <div>
      <h3>{name}</h3>
      <StatusBadge status={label} tone={tone} />
      {item.status === 'reconnect_required' && <p className="bank-connection-guidance">This bank needs authorization again. You can upload a CSV while reconnect is unavailable.</p>}
      {count > 0 && <p className="bank-connection-guidance bank-connection-attention">{count} {count === 1 ? 'bank update needs' : 'bank updates need'} attention. Approved transactions are unchanged.</p>}
    </div>
    <dl className="bank-connection-sync"><div><dt>Last successful sync</dt><dd><LastSync timestamp={item.last_synced_at} /></dd></div></dl>
    {['pending', 'connected'].includes(item.status) && <ActionButton type="button" disabled={busy} aria-label={`${watching ? 'Sync requested' : 'Sync transactions'} for ${name}`} onClick={() => void onSync(item)}>
      {watching ? 'Sync requested…' : 'Sync transactions'}
    </ActionButton>}
  </li>;
}

export default function BankConnectionsPage() {
  const { readOnly } = useCustomer();
  return <BankConnections key={String(readOnly)} readOnly={readOnly} />;
}

function BankConnections({ readOnly }) {
  const { data, loading, error, reload } = useAppData('bankConnections');
  const queryClient = useQueryClient();
  const [phase, setPhase] = useState('idle');
  const [notice, setNotice] = useState('');
  const [actionError, setActionError] = useState('');
  const [requestId, setRequestId] = useState(null);
  const [watch, setWatch] = useState(null);
  const activeLink = useRef(null);
  const activeSync = useRef(null);
  const connectButton = useRef(null);
  const heading = useRef(null);
  const restoreFocus = useRef(false);
  const lastSyncs = useRef(new Map());
  const connections = data?.data ?? [];
  const pendingKey = connections.filter(item => item.status === 'pending').map(item => item.id).join(',');
  const busy = phase !== 'idle' || requestId !== null || watch !== null;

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
    let timer = window.setTimeout(check, pollInterval);
    const deadline = window.setTimeout(() => {
      canceled = true;
      window.clearTimeout(timer);
      if (watch) {
        setNotice('The sync has not reported completion yet. Check again in a moment.');
        setWatch(null);
      }
    }, pollInterval * pollLimit);

    async function check() {
      const result = await reload();
      if (canceled) return;
      const item = result.data?.data.find(connection => connection.id === watch?.id);
      if (watch && item?.status === 'connected' && item.last_synced_at && item.last_synced_at !== watch.lastSync) {
        setNotice('Transactions synced.');
        setWatch(null);
        return;
      }
      if (watch && item?.status === 'reconnect_required') {
        setNotice('This bank requires authorization again.');
        setWatch(null);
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

  async function connect() {
    if (readOnly || busy || activeLink.current) return;
    setNotice('');
    setActionError('');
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
      if (!publicToken) {
        setActionError('Plaid did not finish connecting the bank. Try again.');
        finish();
        return;
      }
      setPhase('saving');
      try {
        const { connection } = await appRequest('plaidConnect', { public_token: publicToken });
        if (!isCurrent()) return;
        setNotice(connection.status === 'pending'
          ? 'Bank connected. Waiting for the first sync.'
          : 'Bank connected. Checking for new transactions.');
        setWatch({ id: connection.id, lastSync: connection.last_synced_at });
        void reload();
      } catch {
        if (isCurrent()) setActionError('Could not save the bank connection. Try again or upload a CSV.');
      } finally {
        finish();
      }
    }

    try {
      const { link_token: linkToken } = await appRequest('plaidLinkToken');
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

  async function sync(item) {
    if (readOnly || busy || activeSync.current) return;
    const attempt = {};
    activeSync.current = attempt;
    setRequestId(item.id);
    setActionError('');
    setNotice('');
    try {
      await appRequest('bankSync', undefined, { id: item.id });
      if (activeSync.current !== attempt) return;
      setNotice('Sync requested.');
      setWatch({ id: item.id, lastSync: item.last_synced_at });
      void reload();
    } catch {
      if (activeSync.current === attempt) setActionError('Could not request a sync. Try again.');
    } finally {
      if (activeSync.current === attempt) {
        activeSync.current = null;
        setRequestId(null);
      }
    }
  }

  return <div className="bank-connections">
    <PageTitle title="Bank connections" description="Bring posted transactions into Rasin automatically with Plaid." />
    <div className="bank-connection-layout">
      <section className="card bank-connection-card" aria-labelledby="bank-connection-heading">
        <div className="bank-connection-header">
          <div><h2 id="bank-connection-heading" tabIndex={-1} ref={heading}>Your banks</h2><p className="muted">New transactions go to your review queue.</p></div>
          <ActionButton ref={connectButton} type="button" variant="primary" disabled={busy || loading || !!error} onClick={() => void connect()}>
            <Landmark size={17} aria-hidden="true" />
            {phase === 'opening' ? 'Opening Plaid…' : phase === 'saving' ? 'Connecting bank…' : 'Connect bank'}
          </ActionButton>
        </div>
        {notice && <p className="bank-connection-message" role="status">{notice}</p>}
        {actionError && <p className="bank-connection-error" role="alert">{actionError}</p>}
        {loading && <StatePanel kind="loading" title="Loading bank connections…" />}
        {error && <StatePanel title="Could not load bank connections" detail="Try again, or upload a CSV to continue." action={<Button type="button" onClick={() => void reload()}>Try again</Button>} />}
        {!loading && !error && connections.length === 0 && <StatePanel title="No banks connected" detail="Connect a bank to start bringing transactions into your review queue." />}
        {connections.length > 0 && <ul className="bank-connection-list">
          {connections.map(item => <ConnectionRow key={item.id} item={item} busy={busy} watching={watch?.id === item.id || requestId === item.id} onSync={sync} />)}
        </ul>}
        <p className="bank-connection-note muted">Plaid Sandbox · Bank updates can take time.</p>
      </section>
      <aside className="card bank-connection-alternatives" aria-labelledby="bank-connection-options">
        <h2 id="bank-connection-options">Other ways to continue</h2>
        <div><Link to="/app/import"><FileUp size={17} aria-hidden="true" />Upload a CSV</Link><p className="muted">Use a bank statement for a manual account.</p></div>
        <div><Link to="/app/review"><ListChecks size={17} aria-hidden="true" />Review transactions</Link><p className="muted">Approve categories before transactions enter your books.</p></div>
      </aside>
    </div>
  </div>;
}

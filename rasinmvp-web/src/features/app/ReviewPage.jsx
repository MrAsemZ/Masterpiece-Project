import { useEffect, useRef, useState } from 'react';
import { ArrowDownLeft, ArrowUpRight, Check, ChevronDown, CircleCheck, Inbox, ListChecks, ReceiptText, RefreshCw, Sparkles, Tag } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { appRequest } from './client';
import { ActionButton, SampleNotice } from './shared';
import { inProgress, pollSuggestions, suggestionLabel, suggestionOriginLabel } from './suggestions';
import { money, useAppData, usePagedData } from './data';
import { useCustomer } from './useCustomer';
import { ReviewDialog, ReviewPostingPaths } from './ReviewDialogs';
import { categoryAccountLabel } from './accountPaths';
import { useAccountPaths } from './useAccountPaths';
import './import-review.css';
import './review-ledger.css';

function chosen(item, selected) {
  return selected[item.transaction.id] ?? item.transaction.category_id ?? item.suggestion?.category?.id ?? 0;
}

function bulkBlocker(item, selected, availableCategories) {
  const { transaction, suggestion, possible_overlap, revision } = item;
  const categoryId = suggestion?.category?.id;
  if (possible_overlap) return 'Possible duplicates need individual review.';
  if (transaction.needs_attention || transaction.removed) return 'Resolve the bank change before approving.';
  if (transaction.amount_cents === 0) return 'Transactions with a zero amount need individual review.';
  if (!categoryId || suggestion.confidence_band !== 'high') return 'There is no high-confidence category suggestion.';
  if (chosen(item, selected) !== categoryId || (transaction.category_id ?? categoryId) !== categoryId) {
    return 'Approve category changes individually.';
  }
  if (!availableCategories.has(categoryId)) return 'The suggested category is unavailable.';
  if (revision?.length !== 64) return 'Refresh the review queue to confirm this suggestion.';
  return null;
}

function sameBulkSelection(current, confirmed, pathsFor) {
  return current.length === confirmed.length && current.every((item, index) => {
    const previous = confirmed[index];
    const paths = pathsFor(item);
    return item.transaction.id === previous.transaction.id && item.revision === previous.revision &&
      item.suggestion.category.id === previous.suggestion.category.id &&
      paths.source === previous.paths.source && paths.destination === previous.paths.destination;
  });
}

function bulkMatches(response, ids) {
  const approved = response?.approved_transaction_ids;
  const skipped = response?.skipped_transaction_ids;
  if (!Array.isArray(approved) || !Array.isArray(skipped)) return false;
  const reported = new Set([...approved, ...skipped]);
  return approved.length + skipped.length === ids.length && ids.every(id => reported.has(id));
}

function PendingList({ items, currentId, busy, selectItem }) {
  return <ul className="review-list">
    {items.map(({ transaction, suggestion, suggestion_state, possible_overlap }) => {
      const active = transaction.id === currentId;
      return <li key={transaction.id}>
        <button type="button" className="review-row" data-id={transaction.id} aria-current={active ? 'true' : undefined}
          disabled={busy} onClick={() => selectItem(transaction.id)}>
          <span className="review-row-identity"><strong>{transaction.merchant || transaction.description}</strong>
            <small>{transaction.transacted_at}{active && ' · In review'}</small>
            <small>{suggestion?.category ? `${suggestionOriginLabel(suggestion)} · ${suggestion.category.name} · ${suggestion.confidence}%` : suggestionLabel(suggestion_state)}{possible_overlap ? ' · Possible duplicate' : ''}</small>
          </span>
          <span className="review-row-money">{money(transaction.amount_cents)}</span>
        </button>
      </li>;
    })}
  </ul>;
}

function Suggestion({ suggestion, state, canRefresh, canRequest, working, retry, request }) {
  const ai = suggestion?.source === 'ai';
  const label = suggestionOriginLabel(suggestion);
  const Icon = ai ? Sparkles : Tag;
  return <section className="review-suggestion" data-source={suggestion?.category ? suggestion.source : 'none'}
    data-band={suggestion?.confidence_band} aria-label="Category suggestion">
    <div className="review-suggestion-meta">
      <span><Icon size={16} aria-hidden="true" />{suggestion?.category ? label : 'Suggested category'}</span>
      {suggestion?.category && <span className="review-confidence">{suggestion.confidence}% · {suggestion.confidence_band} confidence</span>}
    </div>
    <h3 aria-live="polite">{suggestion?.category?.name || (state === 'assigned' ? 'Category selected' : suggestionLabel(state))}</h3>
    {suggestion?.reason && !inProgress(state) && <p>{suggestion.reason}</p>}
    {state === 'delayed' && <p>You can continue reviewing other purchases. This page checks for updates automatically.</p>}
    {canRequest && <button type="button" className="review-refresh" onClick={request}>
      <Sparkles size={15} aria-hidden="true" />Ask Rasin AI for this transaction
    </button>}
    {canRefresh && <button type="button" className="review-refresh" disabled={!!working} onClick={retry}>
      <RefreshCw size={15} aria-hidden="true" />{working === 'suggestions' ? 'Refreshing…' : 'Check for updates'}
    </button>}
  </section>;
}

const sources = { all: 'All pending', ai: 'AI suggestions', rule: 'Saved and built-in', none: 'No suggestion' };

function SourceFilters({ value, data, onSelect, disabled }) {
  return <section className="review-sources" aria-label="Suggestion sources">
    <div role="group" aria-label="Filter by suggestion source">
      {Object.entries(sources).map(([key, label]) =>
        <button key={key} type="button" aria-pressed={value === key} disabled={disabled}
          onClick={() => onSelect(key)}>
          {key === 'ai' && <Sparkles size={15} aria-hidden="true" />}
          {label} <strong>{key === 'all' ? data.counts.pending : data.source_counts[key]}</strong>
        </button>)}
    </div>
    <p>{data.ai_suggestions_enabled
      ? 'Suggestions can come from a saved merchant, a built-in match, or Rasin AI. You can change the category before approving.'
      : 'Automatic AI suggestions are off. Saved merchant and built-in matches are still available.'}</p>
  </section>;
}

function ReviewLoading() {
  return <div className="review-workspace" role="status">
    <div className="review-inbox review-loading" aria-hidden="true" />
    <div className="review-detail review-loading">Loading review queue…</div>
  </div>;
}

export default function ReviewPage() {
  const { readOnly, reason } = useCustomer();
  const [params, setParams] = useSearchParams();
  const page = /^[1-9]\d*$/.test(params.get('page')) ? Number(params.get('page')) : 1;
  const from = params.get('from');
  const to = params.get('to');
  const filters = from && to ? { from, to } : {};
  const source = ['ai', 'rule', 'none'].includes(params.get('source')) ? params.get('source') : 'all';
  if (source !== 'all') filters.source = source;
  function changeFilter(update) {
    if (busy || changing) return;
    const next = new URLSearchParams(params);
    next.delete('page');
    update(next);
    setActiveId(null);
    setError('');
    setReceipt(null);
    setParams(next);
  }

  function changeSource(key) {
    if (source === key) return;
    changeFilter(next => {
      if (key === 'all') next.delete('source');
      else next.set('source', key);
    });
  }

  function setPage(number) {
    const next = new URLSearchParams(params);
    if (number > 1) next.set('page', String(number));
    else next.delete('page');
    setParams(next);
  }
  const [selected, setSelected] = useState({});
  const [activeId, setActiveId] = useState(null);
  const [working, setWorking] = useState('');
  const [error, setError] = useState('');
  const [receipt, setReceipt] = useState(null);
  const [dialog, setDialog] = useState(null);
  const inFlight = useRef(false);
  const categorySelect = useRef(null);
  const detailHeading = useRef(null);
  const pendingFocus = useRef(false);
  const busy = !!working;
  const paused = busy || (!!dialog && dialog.type !== 'list');
  const categories = useAppData('categories', undefined, { refetchOnWindowFocus: !paused });
  const accounts = useAccountPaths({ refetchOnWindowFocus: !paused });
  const queue = usePagedData('review', page === 1 && !Object.keys(filters).length ? undefined : { ...filters, page }, {
    refetchOnWindowFocus: !paused,
    refetchOnReconnect: !paused,
    refetchInterval: query => paused ? false : pollSuggestions(query),
  });
  const changing = queue.changing;
  const visiblePage = queue.data?.current_page ?? page;

  const items = queue.data?.data ?? [];
  const checkBulk = (queue.data?.total ?? 0) > 0 && source !== 'none';
  const bulk = useAppData('review', { ...filters, bulk_eligible: 1, per_page: 100 }, {
    enabled: checkBulk,
    refetchOnWindowFocus: !paused,
    refetchOnReconnect: !paused,
    refetchInterval: () => paused || !items.some(item => inProgress(item.suggestion_state)) ? false : 5000,
  });
  const current = items.find(item => item.transaction.id === activeId) ?? items[0];
  const transaction = current?.transaction;
  const suggestion = current?.suggestion;
  const chosenId = current ? chosen(current, selected) : 0;
  const categoryById = new Map(categories.data?.data.map(entry => [entry.id, entry]));
  const category = categoryById.get(chosenId);
  const availableCategories = new Set(categoryById.keys());
  const high = checkBulk ? (bulk.data?.data ?? []).filter(item => !bulkBlocker(item, selected, availableCategories)) : [];
  const bulkLoading = checkBulk && bulk.loading;
  const stale = !!(queue.error || categories.error);
  const changed = dialog?.type === 'bulk' && (changing || stale || bulk.error || !sameBulkSelection(high, dialog.purchases, bulkPaths));
  const loading = queue.loading || categories.loading;
  const locked = busy || changing || stale || readOnly;

  function postingPaths(row, choice) {
    const inbound = row.amount_cents > 0;
    const unavailable = accounts.loading ? 'Loading accounts…' : 'Account unavailable';
    return {
      sourceLabel: inbound ? 'Received in' : 'Paid from',
      source: accounts.pathFor(row.account_id) ?? unavailable,
      destination: choice ? accounts.pathFor(choice.record_account_id) ?? unavailable : 'Choose a category',
    };
  }

  function bulkPaths(item) {
    return postingPaths(item.transaction, categoryById.get(item.suggestion.category.id));
  }

  // Pin the first visible ID before a background response can change the order.
  // A late suggestion should leave the same purchase open.
  if (transaction && transaction.id !== activeId) setActiveId(transaction.id);

  useEffect(() => {
    if (pendingFocus.current === 'clear' && transaction) return;
    if (!busy && !loading && !dialog && pendingFocus.current && detailHeading.current) {
      detailHeading.current.focus();
      pendingFocus.current = false;
    }
  }, [transaction, loading, busy, dialog]);

  function selectItem(id) {
    setError('');
    setActiveId(id);
    if (id === activeId && !dialog) detailHeading.current?.focus();
    else pendingFocus.current = true;
    setDialog(null);
  }

  function changePage(target) {
    if (busy || changing || target < 1 || target > queue.data.last_page) return;
    setError('');
    setReceipt(null);
    setPage(target);
  }

  function openDialog(type, trigger) {
    setError('');
    const purchases = type === 'bulk' ? high.map(item => ({ ...item, paths: bulkPaths(item) })) : null;
    setDialog({ type, trigger, category: type === 'confirm' ? category : null, purchases });
  }

  function restoreFocus({ trigger }) {
    if (document.activeElement === detailHeading.current || pendingFocus.current) return;
    if (trigger.getClientRects().length && !trigger.disabled) trigger.focus();
    else if (categorySelect.current && !categorySelect.current.disabled) categorySelect.current.focus();
    else detailHeading.current?.focus();
  }

  async function refresh() {
    setWorking('refresh');
    const result = await queue.reload();
    if (!result.error && result.data?.counts.pending === 0) pendingFocus.current = 'clear';
    if (!result.error && result.data && page > result.data.last_page) setPage(result.data.last_page);
    window.dispatchEvent(new CustomEvent('customer-data-changed', { detail: { refreshedPage: page } }));
  }

  async function retryRead(suggestionsOnly = false) {
    if (inFlight.current) return;
    inFlight.current = true;
    setWorking(suggestionsOnly ? 'suggestions' : 'refresh');
    setError('');
    try {
      if (suggestionsOnly) await queue.reload();
      else {
        pendingFocus.current = true;
        await Promise.all([refresh(), categories.reload(), accounts.reload()]);
      }
    } finally {
      setWorking('');
      inFlight.current = false;
    }
  }

  async function submit(action, run) {
    if (locked || inFlight.current) return;
    inFlight.current = true;
    setWorking(action);
    setError('');
    setReceipt(null);
    try { await run(); }
    catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not confirm this change. Refresh your books before trying again.');
    } finally {
      inFlight.current = false;
      setWorking('');
    }
  }

  async function askGemini() {
    if (!current?.can_request_suggestion || !transaction || locked) return;
    await submit('request', async () => {
      const result = await appRequest('suggest', { revision: current.revision }, { id: transaction.id });
      if (!result?.queued) throw new Error('Could not confirm the suggestion request.');
      await queue.reload();
      window.dispatchEvent(new Event('customer-data-changed'));
    });
  }

  function decide(action) {
    const rejecting = action === 'reject';
    if (!current || (rejecting ? !suggestion : !category)) return;
    const { id, merchant, description, amount_cents } = transaction;
    const approving = action === 'approve';
    const body = rejecting ? { suggestion_id: suggestion.id } : { category_id: chosenId };

    if (approving) body.revision = current.revision;

    return submit(action, async () => {
      const response = await appRequest(action, body, { id });
      const confirmed = response?.transaction;
      if (confirmed?.id !== id || confirmed.status !== (approving ? 'approved' : 'pending') ||
          confirmed.category_id !== (rejecting ? null : chosenId)) {
        throw new Error('Could not confirm the change. Refresh your books before trying again.');
      }
      if (approving) {
        pendingFocus.current = true;
        setReceipt({ text: (merchant || description) + ' approved. ' + money(amount_cents) + ' · ' + category.name, approved: true });
      } else if (rejecting) {
        setReceipt({ text: 'Suggestion rejected. Choose a category to continue.' });
      } else {
        setReceipt({ text: 'Category saved. This transaction is still waiting for approval.' });
      }
      await refresh();
      setSelected(value => {
        const next = { ...value };
        delete next[id];
        return next;
      });
    });
  }

  function approveBulk() {
    if (dialog?.type !== 'bulk' || changed || !dialog.purchases.length) return;
    const ids = dialog.purchases.map(item => item.transaction.id);
    return submit('bulk', async () => {
      const expected = Object.fromEntries(dialog.purchases.map(item => [
        item.transaction.id, { revision: item.revision, category_id: item.suggestion.category.id },
      ]));
      const response = await appRequest('bulkApprove', { transaction_ids: ids, expected });
      if (!bulkMatches(response, ids)) throw new Error('Could not confirm the approvals. Refresh your books before trying again.');
      pendingFocus.current = true;
      const count = response.approved_transaction_ids.length;
      const skipped = dialog.purchases.filter(item => response.skipped_transaction_ids.includes(item.transaction.id));
      const detail = skipped.length ? ' Review again: ' + skipped.map(({ transaction }) =>
        (transaction.merchant || transaction.description) + ' (' + money(transaction.amount_cents) + ')').join(', ') : '';
      setReceipt({ text: count + ' approved. ' + skipped.length + ' skipped.' + detail, approved: count > 0 });
      setDialog(null);
      await refresh();
    });
  }

  function saveSettings(body) {
    const target = dialog.category;
    return submit('category', async () => {
      const response = target
        ? await appRequest('categoryUpdate', body, { id: target.id })
        : await appRequest('categoryCreate', body);
      const saved = response?.category;
      if (!saved?.id || (target && (saved.id !== target.id || !saved.is_reviewed))) {
        throw new Error('Could not confirm the category. Refresh your books before trying again.');
      }
      if (!target) setSelected(value => ({ ...value, [transaction.id]: saved.id }));
      setReceipt({ text: target ? 'Category confirmed. The transaction is still pending.' : 'Category created. Check it before approving.' });
      await categories.reload();
      if (!target) await accounts.reload();
      setDialog(null);
      if (target) window.dispatchEvent(new Event('customer-data-changed'));
    });
  }

  function keyboard(event) {
    if (!current || busy || changing || dialog || event.repeat || event.altKey || event.ctrlKey || event.metaKey) return;
    const row = event.target.closest('.review-row');
    if (!row && event.target !== detailHeading.current) return;
    const focused = row ? items.find(item => String(item.transaction.id) === row.dataset.id) : current;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const next = items[items.indexOf(focused) + (event.key === 'ArrowDown' ? 1 : -1)];
      if (next) selectItem(next.transaction.id);
    }
    if (locked || focused !== current) return;
    if (event.key.toLowerCase() === 'a') { event.preventDefault(); decide('approve'); }
    if (event.key.toLowerCase() === 'e') { event.preventDefault(); categorySelect.current?.focus(); }
  }

  const list = <PendingList items={items} currentId={activeId} busy={busy || changing} selectItem={selectItem} />;
  const pagination = queue.data?.last_page > 1 || page > 1 ? <nav className="ir-pagination" aria-label="Review pages">
    <button aria-disabled={visiblePage <= 1 || busy || changing} onClick={() => changePage(visiblePage - 1)}>Previous</button>
    <span role="status">{changing ? 'Loading page ' + page + '…' : 'Page ' + visiblePage + ' of ' + (queue.data?.last_page ?? page)}</span>
    <button aria-disabled={visiblePage >= (queue.data?.last_page ?? page) || busy || changing} onClick={() => changePage(visiblePage + 1)}>Next</button>
  </nav> : null;

  const pending = queue.data?.counts.pending;
  const matching = queue.data?.total;
  const blocker = current ? bulkBlocker(current, selected, availableCategories) : null;
  const Direction = transaction?.amount_cents > 0 ? ArrowDownLeft : transaction?.amount_cents < 0 ? ArrowUpRight : ReceiptText;
  const changedCategory = current && chosenId !== (transaction.category_id ?? suggestion?.category?.id ?? 0);

  return <section className="ir-page review-ledger" aria-busy={changing} onKeyDown={keyboard}>
    <header className="review-header">
      <div><h1>Review queue</h1><p>Check the category before adding each transaction to your books.</p></div>
      {current && <button type="button" className="review-list-trigger" aria-haspopup="dialog" disabled={busy}
        onClick={event => openDialog('list', event.currentTarget)}>
        <Inbox size={18} aria-hidden="true" />Pending review <strong>{matching}</strong><ChevronDown size={16} aria-hidden="true" />
      </button>}
    </header>
    {from && to && <p>Reviewing {from} through {to} · <Link to="/app/review">Show all dates</Link></p>}
    <SampleNotice endpoint="review" />
    {queue.data?.source_counts && (pending > 0 || source !== 'all') && <SourceFilters
      value={source} data={queue.data} disabled={busy || changing} onSelect={changeSource} />}
    {!loading && !queue.error && pending > 0 && !current && <section className="review-clear">
      <h2 ref={detailHeading} tabIndex={-1}>{page > 1 ? 'No transactions on this page' : 'No matching suggestions'}</h2>
      <p>{pending} pending across all sources for these dates.</p>
      {page > 1 ? <button onClick={() => setPage(1)}>First page</button>
        : <button onClick={() => changeSource('all')}>Show all pending</button>}
    </section>}
    <div role="status" className="review-receipt">{receipt && <div key={receipt.text}>
      <CircleCheck size={18} aria-hidden="true" /><span>{receipt.text}</span>
      {receipt.approved && <Link to="/app/transactions">View transactions</Link>}
    </div>}</div>
    {stale && <div className="review-stale">
      <p role="alert">{queue.error && categories.error ? 'Review queue and categories' : queue.error ? 'Review queue' : 'Categories'} unavailable.
        {(queue.data || categories.data) && ' Displayed information may be out of date.'}</p>
      <button type="button" disabled={busy} onClick={() => retryRead()}>{working === 'refresh' ? 'Refreshing…' : 'Refresh books'}</button>
    </div>}
    {loading && <ReviewLoading />}
    {!loading && current && <>
      <div className="review-workspace">
        <section className="review-inbox" aria-labelledby="review-inbox-title">
          <div className="review-inbox-title"><Inbox size={19} aria-hidden="true" />
            <h2 id="review-inbox-title">Pending review</h2><span>{matching}</span>
          </div>
          {!dialog || dialog.type !== 'list' ? <>{list}{pagination}</> : null}
        </section>
        <article className="review-detail" aria-labelledby="review-merchant">
          <div className="review-dateline">
            <ReceiptText size={16} aria-hidden="true" /><time dateTime={transaction.transacted_at}>{transaction.transacted_at}</time>
          </div>
          <div className="review-identity">
            <h2 id="review-merchant" ref={detailHeading} tabIndex={-1}>{transaction.merchant || transaction.description}</h2>
            <strong className="review-amount" data-credit={transaction.amount_cents > 0}>
              <Direction aria-hidden="true" size={19} />{money(transaction.amount_cents)}
            </strong>
          </div>
          {transaction.merchant && transaction.description !== transaction.merchant && <p className="review-description">{transaction.description}</p>}
          {transaction.needs_attention && <p className="review-attention" role="status">Resolve the bank change before approving.</p>}
            <Suggestion suggestion={suggestion} state={current.suggestion_state} working={working}
            canRequest={queue.data.ai_suggestions_enabled && current.can_request_suggestion && !locked && !changedCategory}
            request={askGemini}
            canRefresh={!changing && queue.data.ai_suggestions_enabled && current.suggestion_state !== 'manual' && suggestion && !suggestion.category && !transaction.category_id}
            retry={() => retryRead(true)} />
          <div className="review-picker">
            <label htmlFor="review-category">Bookkeeping category</label>
            {changedCategory ? <span>Unsaved</span> : transaction.category_id && <span>Saved</span>}
          </div>
          <select id="review-category" ref={categorySelect} value={chosenId} disabled={locked || !categories.data}
            aria-describedby={category && !category.is_reviewed ? 'review-deduction-note' : undefined}
            title={readOnly ? reason : undefined} onChange={event => {
              if (event.target.value === 'create') openDialog('create', event.currentTarget);
              else {
                setError('');
                const id = Number(event.target.value);
                setSelected(value => ({ ...value, [transaction.id]: id }));
              }
            }}>
            <option value={0}>Choose a category</option>
            {categories.data?.data.map(entry => <option key={entry.id} value={entry.id}>
              {categoryAccountLabel(entry, accounts.pathFor)}{!entry.is_reviewed ? ' — unreviewed' : ''}
            </option>)}
            <option value="create">Create a category…</option>
          </select>
          <ReviewPostingPaths paths={postingPaths(transaction, category)} />
          {accounts.error && <button type="button" className="review-refresh" disabled={busy}
            onClick={() => void accounts.reload()}>Retry account names</button>}
          {category && !accounts.loading && !accounts.error && !accounts.pathFor(category.record_account_id) &&
            <p className="review-path-hint">Choose a category linked to an active account to record this transaction.</p>}
          {category && !category.is_reviewed && <div className="review-attention" id="review-deduction-note">
            <p>This category stays out of deductions until you confirm its settings.</p>
            {category.created_by !== 'system' && <ActionButton disabled={locked}
              onClick={event => openDialog('confirm', event.currentTarget)}>Confirm category settings</ActionButton>}
          </div>}
          {error && !dialog && <div className="review-failure">
            <p role="alert" className="ir-error">{error}</p>
            {!stale && <button type="button" disabled={busy} onClick={() => retryRead()}>Refresh books</button>}
          </div>}
          <div className="review-actions">
            <ActionButton className="ir-primary" disabled={locked || !category}
              onClick={event => { if (event.detail < 2) decide('approve'); }}>
              {working === 'approve' ? 'Approving…' : working === 'refresh' ? 'Refreshing…' :
                <><Check size={17} aria-hidden="true" />Approve transaction</>}
            </ActionButton>
            <ActionButton disabled={locked || !category || transaction.category_id === chosenId}
              onClick={() => decide('reviewCategory')}>{working === 'reviewCategory' ? 'Saving…' : 'Save category'}</ActionButton>
            {suggestion?.category && <ActionButton className="review-text-action" disabled={locked}
              onClick={() => decide('reject')}>{working === 'reject' ? 'Rejecting…' : 'Reject suggestion'}</ActionButton>}
          </div>
        </article>
      </div>
      <aside className="review-batch" aria-label="Bulk approval">
        <span><ListChecks size={20} aria-hidden="true" /><span>
          {bulkLoading ? 'Checking high-confidence suggestions…' : bulk.error ? 'Could not check high-confidence suggestions. Reload Review to try again.' :
            high.length ? 'Confirm eligible high-confidence suggestions from these results.' : 'No high-confidence suggestions qualify for bulk approval.'}
          {bulk.data?.total > 100 && <small>Approve up to 100 transactions at a time.</small>}
          {blocker && <small>Selected transaction · {blocker}</small>}
        </span></span>
        <ActionButton disabled={locked || bulkLoading || !!bulk.error || !high.length} onClick={event => openDialog('bulk', event.currentTarget)}>
          {bulkLoading ? 'Approve high confidence' : `Approve high confidence (${high.length})`}
        </ActionButton>
      </aside>
      <p className="review-keys">With the transaction focused, use <kbd>↑</kbd> <kbd>↓</kbd> to move{!readOnly &&
        <> · <kbd>E</kbd> edit category · <kbd>A</kbd> approve</>}</p>
    </>}
    {!loading && pending === 0 && !queue.error && <section className="review-clear">
      <CircleCheck size={32} aria-hidden="true" /><h2 ref={detailHeading} tabIndex={-1}>{from && to ? 'No pending transactions in this period' : 'Your queue is clear'}</h2>
      <p>New transactions will appear here after a bank sync or CSV import.</p>
      <Link to="/app">Back to dashboard</Link>
      {!receipt?.approved && <Link to="/app/transactions">View transactions</Link>}
    </section>}
    {dialog && <ReviewDialog dialog={dialog} busy={busy} error={error} changed={changed} accounts={accounts}
      onRestore={restoreFocus} onClose={() => { setError(''); setDialog(null); }}
      onSave={saveSettings} onConfirm={approveBulk}>{list}{pagination}</ReviewDialog>}
  </section>;
}

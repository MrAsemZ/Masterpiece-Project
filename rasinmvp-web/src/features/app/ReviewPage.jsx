import { useEffect, useRef, useState } from 'react';
import { ArrowDownLeft, ArrowUpRight, Check, CircleCheck, Inbox, ReceiptText, RefreshCw, Sparkles } from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { appRequest } from './client';
import { ActionButton, SampleNotice } from './shared';
import { inProgress, pollSuggestions, suggestionLabel, suggestionOriginLabel } from './suggestions';
import { money, useAppData, usePagedData } from './data';
import { useCustomer } from './useCustomer';
import { ReviewDialog, ReviewPostingPaths } from './ReviewDialogs';
import { ReviewResolutionActions, VendorRefundReview } from './ReviewResolutionActions';
import { ReviewToolbar } from './ReviewToolbar';
import { useAccountPaths } from './useAccountPaths';
import './import-review.css';
import './review-ledger.css';

function chosen(item, selected) {
  return selected[item.transaction.id] ?? item.transaction.category_id ?? item.suggestion?.category?.id ?? 0;
}

function bulkBlocker(item, selected, availableCategories) {
  const { transaction, suggestion, possible_overlap, revision } = item;
  const categoryId = transaction.category_id ?? suggestion?.category?.id;
  if (possible_overlap) return 'Possible duplicates need individual review.';
  if (transaction.needs_attention || transaction.removed) return 'Resolve the bank change before approving.';
  if (transaction.amount_cents === 0) return 'Transactions with a zero amount need individual review.';
  if (inProgress(item.suggestion_state)) return 'Rasin AI is still checking this purchase.';
  if (!categoryId || suggestion?.confidence_band !== 'high') return 'There is no high-confidence category suggestion.';
  if (chosen(item, selected) !== categoryId) {
    return 'Save the category change before batch approval.';
  }
  if (!availableCategories.has(categoryId)) return 'The category is unavailable.';
  if (revision?.length !== 64) return 'Refresh the review queue to confirm this suggestion.';
  return item.approval_blocker ?? null;
}

function sameBulkSelection(current, confirmed, pathsFor) {
  return current.length === confirmed.length && current.every((item, index) => {
    const previous = confirmed[index];
    const paths = pathsFor(item);
    return item.transaction.id === previous.transaction.id && item.revision === previous.revision &&
      (item.transaction.category_id ?? item.suggestion?.category?.id) === previous.categoryId &&
      paths.source === previous.paths.source && paths.destination === previous.paths.destination;
  });
}

function bulkMatches(response, ids) {
  const approved = response?.approved_transaction_ids;
  return Array.isArray(approved) && approved.length === ids.length && ids.every(id => approved.includes(id));
}

const reviewViews = { pending: 'To review', reconciliation: 'Needs attention', excluded: 'Excluded & matched' };
const categoryGroups = [['expense', 'Expenses'], ['income', 'Income'], ['excluded', 'Owner’s equity']];

function merchantKey(name) { return (name ?? '').trim().replace(/\s+/gu, ' ').toLowerCase(); }

function PendingList({ items, currentId, busy, selectItem }) {
  return <ul className="review-list">
    {items.map(({ transaction, suggestion, suggestion_state, possible_overlap }) => {
      const active = transaction.id === currentId;
      const category = transaction.category?.name ?? suggestion?.category?.name;
      const issue = transaction.needs_attention ? 'Bank change'
        : possible_overlap ? 'Possible duplicate'
          : transaction.amount_cents === 0 ? 'Zero amount' : null;
      return <li key={transaction.id}>
        <button type="button" className="review-row" data-id={transaction.id} aria-current={active ? 'true' : undefined}
          disabled={busy} onClick={() => selectItem(transaction.id)}>
          <span className="review-row-identity"><strong>{transaction.merchant || transaction.description}</strong>
            <small>{transaction.transacted_at} · {category ?? suggestionLabel(suggestion_state)}</small>
            {issue && <small className="review-row-issue">{issue}</small>}
          </span>
          <span className="review-row-money">{money(transaction.amount_cents)}</span>
        </button>
      </li>;
    })}
  </ul>;
}

function Suggestion({ suggestion, state, chosenId, canRefresh, canRequest, working, retry, request }) {
  if (suggestion?.category) return <div className="review-suggestion-inline">
    <span>{suggestion.category.id !== chosenId ? `Previous suggestion · ${suggestion.category.name}`
      : <>{suggestionOriginLabel(suggestion)} · {suggestion.origin === 'saved_merchant'
        ? 'High confidence' : `${suggestion.confidence}% · ${suggestion.confidence_band} confidence`}</>}</span>
    {suggestion.reason && <details>
      <summary>Why this category?</summary>
      <p><strong>{suggestion.category.name}.</strong> {suggestion.reason}</p>
    </details>}
  </div>;
  if (state === 'assigned' && !canRefresh && !canRequest) return null;
  return <div className="review-suggestion-inline">
    <span role="status">{suggestionLabel(state)}</span>
    {canRequest && <button type="button" className="review-refresh" onClick={request}>
      <Sparkles size={15} aria-hidden="true" />Ask Rasin AI for this transaction
    </button>}
    {canRefresh && <button type="button" className="review-refresh" disabled={!!working} onClick={retry}>
      <RefreshCw size={15} aria-hidden="true" />{working === 'suggestions' ? 'Refreshing…' : 'Check for updates'}
    </button>}
  </div>;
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
  const view = ['reconciliation', 'excluded'].includes(params.get('resolution')) ? params.get('resolution') : 'pending';
  const isPending = view === 'pending';
  const canResolve = view !== 'excluded';
  const accountFilter = /^[1-9]\d*$/.test(params.get('account_id')) ? params.get('account_id') : '';
  if (accountFilter) filters.account_id = accountFilter;
  if (!isPending) filters.resolution = view;
  else if (source !== 'all') filters.source = source;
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
  const reconciliationLink = useRef(null);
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
  const checkBulk = isPending && (queue.data?.total ?? 0) > 0 && source !== 'none';
  const bulk = useAppData('review', { ...filters, bulk_eligible: 1, per_page: 100 }, {
    enabled: checkBulk,
    refetchOnWindowFocus: !paused,
    refetchOnReconnect: !paused,
    refetchInterval: () => paused || !items.some(item => inProgress(item.suggestion_state)) ? false : 5000,
  });
  const group = useAppData('review', { ...filters, merchant: dialog?.merchant, per_page: 100 }, {
    enabled: dialog?.type === 'merchant',
    refetchOnMount: 'always',
    refetchOnWindowFocus: false,
  });
  const firstReady = isPending ? items.find(item =>
    (item.transaction.category_id || item.suggestion?.category?.id) && !item.approval_blocker
    && !item.possible_overlap && !item.transaction.needs_attention && item.transaction.amount_cents !== 0) : null;
  const current = items.find(item => item.transaction.id === activeId) ?? firstReady ?? items[0];
  const transaction = current?.transaction;
  const suggestion = current?.suggestion;
  const refundReview = canResolve ? current?.refund_review : null;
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
  const savedCategoryId = transaction?.category_id ?? suggestion?.category?.id;
  const accountList = accounts.data?.data ?? [];
  const sourceAccount = accountList.find(account => account.id === transaction?.account_id);
  const destination = accountList.find(account => account.id === category?.record_account_id);
  const fixSource = sourceAccount?.type === 'liability' && destination?.type === 'equity';
  const categoryBlocker = canResolve && transaction ? approvalBlocker() : null;
  const canCategorizeTogether = isPending && merchantKey(transaction?.merchant)
    && transaction.amount_cents < 0 && !transaction.needs_attention && !current.possible_overlap;

  function approvalBlocker() {
    if (transaction.needs_attention) return 'The bank changed this transaction. Check it against the current statement before posting.';
    if (transaction.amount_cents === 0) return 'A zero amount can be excluded from review.';
    if (!category) return null;
    if (fixSource) {
      return current.can_change_source ? 'Owner withdrawals need a bank account. If this came from checking, correct the statement account below.'
        : 'This owner withdrawal came from a credit card and needs separate accounting review.';
    }
    return chosenId === savedCategoryId ? current.approval_blocker?.replace(' Keep it pending for reconciliation.', '') : null;
  }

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
    return postingPaths(item.transaction, categoryById.get(item.transaction.category_id ?? item.suggestion?.category?.id));
  }

  // Pin the first visible ID before a background response can change the order.
  // A late suggestion should leave the same purchase open.
  if (transaction && transaction.id !== activeId) setActiveId(transaction.id);

  useEffect(() => {
    if (pendingFocus.current === 'clear' && transaction) return;
    if (pendingFocus.current === 'receipt') {
      if (!busy && !loading && !dialog && reconciliationLink.current) {
        reconciliationLink.current.focus({ preventScroll: true });
        pendingFocus.current = false;
      }
      return;
    }
    if (!busy && !loading && !dialog && pendingFocus.current && detailHeading.current) {
      detailHeading.current.focus();
      pendingFocus.current = false;
    }
  }, [transaction, loading, busy, dialog, receipt]);

  function selectItem(id) {
    setError('');
    setReceipt(null);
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
    const purchases = type === 'bulk' ? high.map(item => ({
      ...item, paths: bulkPaths(item), categoryId: item.transaction.category_id ?? item.suggestion?.category?.id,
    }))
      : type === 'reconcile' ? items : null;
    if (type === 'merchant') {
      setDialog({ type, trigger, category, merchant: transaction.merchant });
      return;
    }
    setDialog({ type, trigger, title: reviewViews[view], category: type === 'confirm' ? category : null, purchases });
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
    if (!result.error && result.data?.total === 0) pendingFocus.current = 'clear';
    if (!result.error && result.data && page > result.data.last_page) setPage(result.data.last_page);
    window.dispatchEvent(new Event('customer-data-changed'));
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
    if (!current || !category || !canResolve || refundReview) return;
    const { id, merchant, description, amount_cents } = transaction;
    const approving = action === 'approve';
    if (approving && categoryBlocker) return;
    const body = { category_id: chosenId, revision: current.revision };

    return submit(action, async () => {
      const response = await appRequest(action, body, { id });
      const confirmed = response?.transaction;
      if (confirmed?.id !== id || confirmed.status !== (approving ? 'approved' : 'pending') ||
          confirmed.category_id !== chosenId) {
        throw new Error('Could not confirm the change. Refresh your books before trying again.');
      }
      if (approving) {
        pendingFocus.current = true;
        setReceipt({ text: (merchant || description) + ' approved. ' + money(amount_cents) + ' · ' + category.name, approved: true });
      } else {
        setReceipt({ text: 'Category saved. This transaction is still waiting for approval.' });
      }
      await Promise.all([refresh(), checkBulk && bulk.reload()]);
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
        item.transaction.id, { revision: item.revision, category_id: item.categoryId },
      ]));
      let response;
      try {
        response = await appRequest('bulkApprove', { transaction_ids: ids, expected });
      } catch (cause) {
        if ([409, 422].includes(cause.status)) {
          setDialog(null);
          await Promise.all([refresh(), bulk.reload()]);
        }
        throw cause;
      }
      if (!bulkMatches(response, ids)) throw new Error('Could not confirm the approvals. Refresh your books before trying again.');
      pendingFocus.current = true;
      setReceipt({ text: `${ids.length} transactions approved.`, approved: true });
      setDialog(null);
      await Promise.all([refresh(), bulk.reload()]);
    });
  }

  function resolve(action, data = {}) {
    return submit('resolve', async () => {
      const response = await appRequest('reviewResolution', { action, revision: current.revision, ...data }, { id: transaction.id });
      const saved = response?.transaction;
      const state = action === 'change_source' ? transaction.review_resolution ?? null
        : action === 'restore' ? null : action === 'match_existing' ? 'matched' : action;
      if (saved?.id !== transaction.id || saved.review_resolution !== state
        || (action === 'change_source' && saved.account_id !== data.account_id)) {
        throw new Error('Could not confirm the change. Refresh the review queue.');
      }
      const receipts = {
        duplicate: 'Duplicate excluded. The matching transaction was kept.',
        match_existing: 'Matched to the existing entry.',
        reconciliation: 'Moved to Needs attention.',
        zero_amount: 'Zero amount excluded.',
        restore: 'Returned to the review queue.',
        change_source: 'Statement account updated. Check the category before approving.',
      };
      pendingFocus.current = true;
      await refresh();
      if (action === 'reconciliation') pendingFocus.current = 'receipt';
      setReceipt({ text: receipts[action], reconciliation: action === 'reconciliation' });
    });
  }

  function recordRefund(purchaseId) {
    return submit('refund', async () => {
      const { transaction: saved } = await appRequest('reviewResolution', {
        action: 'record_refund', revision: current.revision, original_purchase_id: purchaseId,
      }, { id: transaction.id });
      if (saved?.id !== transaction.id || saved.status !== 'approved' || saved.refund_of_transaction_id !== purchaseId) {
        throw new Error('Could not confirm the refund. Refresh your books before trying again.');
      }
      pendingFocus.current = true;
      setReceipt({ text: `Refund recorded in ${saved.category.name}.`, approved: true });
      await Promise.all([refresh(), checkBulk && bulk.reload()]);
    });
  }

  function moveToReconciliation(ids) {
    return submit('reconcile', async () => {
      const expected = Object.fromEntries(dialog.purchases.filter(({ transaction }) => ids.includes(transaction.id))
        .map(item => [item.transaction.id, item.revision]));
      let response;
      try {
        response = await appRequest('reviewReconcileMany', { transaction_ids: ids, expected });
      } catch (cause) {
        if (cause.status === 409 || cause.status === 404) {
          setDialog(null);
          await refresh();
        }
        throw cause;
      }
      const moved = response?.moved_transaction_ids;
      if (!Array.isArray(moved) || moved.length !== ids.length || !ids.every(id => moved.includes(id))) {
        throw new Error('Could not confirm the move. Refresh the review queue.');
      }
      setDialog(null);
      await refresh();
      pendingFocus.current = 'receipt';
      setReceipt({ text: `Moved ${ids.length} ${ids.length === 1 ? 'transaction' : 'transactions'} to Needs attention.`, reconciliation: true });
    });
  }

  function categorizePurchases(ids, categoryId, remember) {
    return submit('categorize', async () => {
      const { merchant: name } = dialog;
      const purchases = group.data?.data ?? [];
      const expected = Object.fromEntries(purchases.filter(item => ids.includes(item.transaction.id))
        .map(item => [item.transaction.id, item.revision]));
      let result;
      try {
        result = await appRequest('reviewCategories', { transaction_ids: ids, category_id: categoryId, expected, approve: true });
      } catch (cause) {
        if ([404, 409].includes(cause.status)) {
          setDialog(null);
          await refresh();
        }
        throw cause;
      }
      if (!bulkMatches(result, ids)) throw new Error('Could not confirm the approvals. Refresh your books before trying again.');
      let text = `${ids.length} purchases approved.`;
      if (remember) {
        try {
          const rules = await appRequest('merchantRules');
          const existing = rules.data.find(rule => merchantKey(rule.merchant) === merchantKey(name));
          if (existing) await appRequest('merchantRuleUpdate', { category_id: categoryId, enabled: true }, { id: existing.id });
          else await appRequest('ruleCreate', { category_id: categoryId, merchant: name });
          text += ' Category saved as a suggestion for future purchases.';
        } catch {
          text += ' Could not save the rule for future purchases.';
        }
      }
      setSelected(previous => Object.fromEntries(Object.entries(previous).filter(([id]) => !ids.includes(Number(id)))));
      pendingFocus.current = true;
      setReceipt({ text, approved: true });
      setDialog(null);
      await Promise.all([refresh(), checkBulk && bulk.reload()]);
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
    if (locked || focused !== current || !canResolve) return;
    if (event.key.toLowerCase() === 'a') { event.preventDefault(); decide('approve'); }
    if (event.key.toLowerCase() === 'e') { event.preventDefault(); categorySelect.current?.focus(); }
  }

  const list = <PendingList items={items} currentId={activeId} busy={busy || changing} selectItem={selectItem} />;
  const pagination = queue.data?.last_page > 1 || page > 1 ? <nav className="ir-pagination" aria-label="Review pages">
    <button aria-disabled={visiblePage <= 1 || busy || changing} onClick={() => changePage(visiblePage - 1)}>Previous</button>
    <span role="status">{changing ? 'Loading page ' + page + '…' : 'Page ' + visiblePage + ' of ' + (queue.data?.last_page ?? page)}</span>
    <button aria-disabled={visiblePage >= (queue.data?.last_page ?? page) || busy || changing} onClick={() => changePage(visiblePage + 1)}>Next</button>
  </nav> : null;

  const pending = queue.data?.counts[view];
  const matching = queue.data?.total;
  const Direction = transaction?.amount_cents > 0 ? ArrowDownLeft : transaction?.amount_cents < 0 ? ArrowUpRight : ReceiptText;
  const changedCategory = current && chosenId !== (transaction.category_id ?? suggestion?.category?.id ?? 0);
  const approval = canResolve && !refundReview && !categoryBlocker && <ActionButton
    className={current?.duplicate_match ? undefined : 'ir-primary'} disabled={locked || !category}
    onClick={event => { if (event.detail < 2) decide('approve'); }}>
    {working === 'approve' ? 'Approving…' : <><Check size={17} aria-hidden="true" />
      {current?.duplicate_match ? 'Keep both and approve' : 'Approve transaction'}</>}
  </ActionButton>;
  const secondary = [
    !refundReview && category && transaction.category_id !== chosenId && (!categoryBlocker || changedCategory) && <ActionButton key="save" disabled={locked}
      onClick={() => decide('reviewCategory')}>{working === 'reviewCategory' ? 'Saving…' : 'Save category for later'}</ActionButton>,
  ].filter(Boolean);
  const resolutionFirst = canResolve && !refundReview && Boolean(categoryBlocker || current?.duplicate_match);
  const resolutionActions = current && <ReviewResolutionActions key={current.revision} item={current}
    accounts={accounts} blocker={refundReview ? null : categoryBlocker} fixSource={fixSource} locked={locked} onResolve={resolve}
    approval={approval} secondary={secondary} />;

  function changeView(key) {
    if (key === view) return;
    changeFilter(next => {
      next.delete('source');
      if (key === 'pending') next.delete('resolution');
      else next.set('resolution', key);
    });
  }

  return <section className="ir-page review-ledger" aria-busy={changing} onKeyDown={keyboard}>
    <header className="review-header">
      <div><h1>Review transactions</h1><p>{isPending ? 'Approve ready transactions together or open one to check its category.'
        : canResolve ? 'Fix a statement account, match a posting, or choose a category.' : 'Find transactions you matched or excluded.'}</p></div>
    </header>
    {from && to && <div className="review-date-filter"><span>{from} through {to}</span>
      <button type="button" className="button button-ghost" disabled={busy || changing} onClick={() => changeFilter(next => {
        next.delete('from');
        next.delete('to');
      })}>Clear dates</button>
    </div>}
    <SampleNotice endpoint="review" />
    <ReviewToolbar view={view} views={reviewViews} data={queue.data} changing={busy || changing} onView={changeView}
      account={accountFilter} source={isPending ? source : 'all'} accountOptions={accountList}
      accountUnavailable={accounts.loading || !!accounts.error}
      onAccount={id => changeFilter(next => { if (id) next.set('account_id', id); else next.delete('account_id'); })}
      onSource={changeSource} onClear={() => changeFilter(next => { next.delete('account_id'); next.delete('source'); })}
      onList={current ? event => openDialog('list', event.currentTarget) : undefined}
      batch={isPending && items.length ? { ready: high.length, loading: bulkLoading, error: bulk.error, locked } : null}
      onBatch={openDialog} />
    {!loading && !queue.error && pending > 0 && !current && <section className="review-clear">
      <h2 ref={detailHeading} tabIndex={-1}>{page > 1 ? 'No transactions on this page' : 'No matching suggestions'}</h2>
      <p>{pending} transactions in this view.</p>
      {page > 1 ? <button onClick={() => setPage(1)}>First page</button>
        : <button onClick={() => changeSource('all')}>Show all pending</button>}
    </section>}
    <div role="status" className="review-receipt">{receipt && <div key={receipt.text}>
      <CircleCheck size={18} aria-hidden="true" /><span>{receipt.text}</span>
      {receipt.approved && <Link to="/app/transactions">View transactions</Link>}
      {receipt.reconciliation && <Link ref={reconciliationLink} to="/app/review?resolution=reconciliation">View Needs attention</Link>}
    </div>}</div>
    {stale && <div className="review-stale">
      <p role="alert">{queue.error && categories.error ? 'Review queue and categories' : queue.error ? 'Review queue' : 'Categories'} unavailable.
        {(queue.data || categories.data) && ' Displayed information may be out of date.'}</p>
      <button type="button" disabled={busy} onClick={() => retryRead()}>{working === 'refresh' ? 'Refreshing…' : 'Refresh books'}</button>
    </div>}
    {loading && <ReviewLoading />}
    {error && !dialog && <div className="review-failure">
      <p role="alert" className="ir-error">{error}</p>
      {!stale && <button type="button" disabled={busy} onClick={() => retryRead()}>Refresh queue</button>}
    </div>}
    {!loading && current && <>
      <div className="review-workspace">
        <section className="review-inbox" aria-labelledby="review-inbox-title">
          <div className="review-inbox-title"><Inbox size={19} aria-hidden="true" />
            <h2 id="review-inbox-title">Transactions</h2><span>{matching}</span>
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
          {canCategorizeTogether && <ActionButton disabled={locked} onClick={event => openDialog('merchant', event.currentTarget)}>
            Review matching purchases
          </ActionButton>}
          {resolutionFirst && <>
            <p className="review-history-source">Statement account · {sourceAccount?.name ?? 'Account unavailable'}</p>
            {resolutionActions}
          </>}
          {refundReview ? <VendorRefundReview key={current.revision} purchases={refundReview.purchases}
            locked={locked} busy={working === 'refund'} onRecord={recordRefund} /> : canResolve ? <>
          <div className="review-picker">
            <label htmlFor="review-category">Category</label>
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
            {categoryGroups.map(([kind, label]) => {
              const entries = categories.data?.data.filter(entry => entry.kind === kind
                && (kind !== 'excluded' || entry.record_account_id || entry.id === chosenId));
              return entries?.length > 0 && <optgroup key={kind} label={label}>
                {entries.map(entry => <option key={entry.id} value={entry.id} disabled={kind === 'excluded' && !entry.record_account_id}>
                  {entry.name}{!entry.is_reviewed ? ' — unreviewed' : ''}
                </option>)}
              </optgroup>;
            })}
            <option value="create">Create a category…</option>
          </select>
          <Suggestion suggestion={suggestion} state={current.suggestion_state} working={working} chosenId={chosenId}
            canRequest={queue.data.ai_suggestions_enabled && current.can_request_suggestion && !locked && !changedCategory}
            request={askGemini}
            canRefresh={!changing && queue.data.ai_suggestions_enabled && current.suggestion_state !== 'manual' && suggestion && !suggestion.category && !transaction.category_id}
            retry={() => retryRead(true)} />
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
          </> : <p className="review-history-source">Statement account · {accounts.pathFor(transaction.account_id) ?? 'Account unavailable'}</p>}
          {!resolutionFirst && resolutionActions}
        </article>
      </div>
      <details className="review-keys"><summary>Keyboard shortcuts</summary>
        <p><kbd>↑</kbd> <kbd>↓</kbd> Move between transactions{!readOnly && canResolve &&
          <> · <kbd>E</kbd> Edit category · <kbd>A</kbd> Approve</>}</p>
      </details>
    </>}
    {!loading && pending === 0 && !queue.error && <section className="review-clear">
      <CircleCheck size={32} aria-hidden="true" /><h2 ref={detailHeading} tabIndex={-1}>{accountFilter ? 'No transactions for this account' : isPending
        ? from && to ? 'No pending transactions in this period' : 'Your queue is clear'
        : view === 'reconciliation' ? 'Nothing needs attention' : 'No excluded or matched transactions'}</h2>
      <p>{accountFilter ? 'Clear the account filter to see other statement accounts.'
        : isPending ? 'New transactions that need a decision will appear here after a bank sync or CSV import.'
        : 'Transactions you move here from Review will appear in this list.'}</p>
      {accountFilter && <button type="button" className="button button-secondary"
        onClick={() => changeFilter(next => next.delete('account_id'))}>Clear account filter</button>}
      {isPending && (queue.data?.counts.reconciliation ?? 0) > 0 &&
        <Link to="/app/review?resolution=reconciliation">View Needs attention</Link>}
      <Link to="/app">Back to dashboard</Link>
      {!receipt?.approved && <Link to="/app/transactions">View transactions</Link>}
    </section>}
    {dialog && <ReviewDialog dialog={dialog} busy={busy} error={error} changed={changed} accounts={accounts} group={group}
      expenseCategories={[...categoryById.values()].filter(entry => entry.kind === 'expense' && entry.is_active !== false)}
      onRestore={restoreFocus} onClose={() => { setError(''); setDialog(null); }}
      onSave={saveSettings} onConfirm={approveBulk} onCategorize={categorizePurchases}
      onMove={moveToReconciliation}>{list}{pagination}</ReviewDialog>}
  </section>;
}

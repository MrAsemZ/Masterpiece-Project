import { useEffect, useRef, useState } from 'react';
import { Check, CircleCheck, Inbox, ReceiptText, Tag } from 'lucide-react';
import { Link } from 'react-router-dom';
import * as Dialog from '@radix-ui/react-dialog';
import { appRequest } from './client';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import { useCustomer } from './useCustomer';
import './import-review.css';
import './review-ledger.css';

export default function ReviewPage() {
  const [page, setPage] = useState(1);
  const categories = useAppData('categories');
  const { readOnly, reason } = useCustomer();
  const [selected, setSelected] = useState({});
  const [activeId, setActiveId] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [bulkOpen, setBulkOpen] = useState(false);
  const [createFor, setCreateFor] = useState(null);
  const [categoryName, setCategoryName] = useState('');
  const [kind, setKind] = useState('expense');
  const [confirmCategory, setConfirmCategory] = useState(null);
  const [deduction, setDeduction] = useState('0');
  const categoryTrigger = useRef(null);
  const categorySelect = useRef(null);
  const detailHeading = useRef(null);
  const pendingFocus = useRef(false);
  const bulkTrigger = useRef(null);
  const createTrigger = useRef(null);
  const paused = busy || bulkOpen || createFor !== null || confirmCategory !== null;
  const queue = useAppData('review', page === 1 ? undefined : { page }, {
    refetchInterval(query) {
      const { data, dataUpdateCount } = query.state;
      if (paused || !data?.ai_suggestions_enabled || dataUpdateCount >= 7) return false;
      return data.data.some(item => !item.transaction.category_id && item.suggestion && !item.suggestion.category)
        ? 5000 : false;
    },
  });
  const items = queue.data?.data ?? [];
  const current = items.find(item => item.transaction.id === activeId) ?? items[0];
  const transaction = current?.transaction;
  const suggestion = current?.suggestion;
  const chosenId = current ? chosen(current) : 0;
  const category = categories.data?.data.find(entry => entry.id === chosenId);
  const high = items.filter(item => item.suggestion?.confidence_band === 'high' && item.suggestion.category &&
    chosen(item) === item.suggestion.category.id &&
    (item.transaction.category_id ?? item.suggestion.category.id) === item.suggestion.category.id).slice(0, 100);
  useEffect(() => {
    if (pendingFocus.current && detailHeading.current) {
      detailHeading.current.focus();
      pendingFocus.current = false;
    }
  }, [transaction?.id, queue.data, busy]);
  function chosen(item) { return selected[item.transaction.id] ?? item.transaction.category_id ?? item.suggestion?.category?.id ?? 0; };
  async function refresh() {
    const result = await queue.reload();
    if (result.data && page > result.data.last_page) setPage(result.data.last_page);
    window.dispatchEvent(new CustomEvent('customer-data-changed', { detail: { refreshedPage: page } }));
  }
  async function approve(item) {
    if (busy || readOnly || !chosen(item)) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await appRequest('approve', { category_id: chosen(item) }, { id: item.transaction.id });
      pendingFocus.current = true;
      setNotice(`${item.transaction.merchant || item.transaction.description} approved.`);
      await refresh();
    }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not approve this transaction. Please try again.'); }
    finally { setBusy(false); }
  };
  async function bulk() {
    if (busy || readOnly || !high.length) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const response = await appRequest('bulkApprove', { transaction_ids: high.map(item => item.transaction.id) });
      if (!Array.isArray(response?.approved_transaction_ids) || !Array.isArray(response?.skipped_transaction_ids)) {
        throw new Error('Could not verify the approvals. Refresh the queue before retrying.');
      }
      pendingFocus.current = true;
      setNotice(`${response.approved_transaction_ids.length} approved. ${response.skipped_transaction_ids.length} skipped.`);
      setBulkOpen(false);
      await refresh();
    }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not approve these transactions. Please try again.'); }
    finally { setBusy(false); }
  };
  async function create(event) {
    event.preventDefault();
    if (readOnly || busy || createFor === null) return;
    setBusy(true); setError('');
    try {
      const response = await appRequest('categoryCreate', { name: categoryName.trim(), kind });
      if (!response?.category?.id) throw new Error('Could not verify the new category. Refresh the list before retrying.');
      const updated = await categories.reload();
      if (updated.error) throw new Error('Category created. Reload the category list to select it.');
      setSelected(value => ({ ...value, [createFor]: response.category.id }));
      setCreateFor(null);
      setNotice('Category created. Review and approve the transaction when ready.');
    }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not create this category. Please try again.'); }
    finally { setBusy(false); }
  };
  async function saveCategory(item) {
    if (busy || readOnly || !chosen(item)) return;
    setBusy(true); setError('');
    try { await appRequest('reviewCategory', { category_id: chosen(item) }, { id: item.transaction.id }); setNotice('Category saved. Transaction is still waiting for approval.'); await refresh(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not save the category.'); }
    finally { setBusy(false); }
  };
  async function reject(item) {
    if (busy || readOnly || !item.suggestion) return;
    setBusy(true); setError('');
    try { await appRequest('reject', { suggestion_id: item.suggestion.id }, { id: item.transaction.id }); setSelected(value => { const next = { ...value }; delete next[item.transaction.id]; return next; }); setNotice('Suggestion rejected. Choose a category to continue.'); await refresh(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not reject the suggestion.'); }
    finally { setBusy(false); }
  };
  async function confirm(event) {
    event.preventDefault();
    if (!confirmCategory || readOnly || busy) return;
    setBusy(true); setError('');
    try { await appRequest('categoryUpdate', { is_reviewed: true, deductible_percentage: confirmCategory.kind === 'expense' ? Number(deduction) : 0 }, { id: confirmCategory.id }); await categories.reload(); setConfirmCategory(null); setNotice('Category confirmed.'); window.dispatchEvent(new Event('customer-data-changed')); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not confirm this category.'); }
    finally { setBusy(false); }
  };
  function keyboard(event) {
    if (event.target.closest('input, select, textarea, a, [contenteditable="true"], button:not(.review-row)')) return;
    if (event.repeat || event.altKey || event.ctrlKey || event.metaKey || bulkOpen || createFor !== null || confirmCategory !== null) return;
    if (!current || busy) return;
    const row = event.target.closest('.review-row');
    const focused = row ? items.find(item => String(item.transaction.id) === row.dataset.id) : current;
    if (!focused) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const index = items.indexOf(focused) + (event.key === 'ArrowDown' ? 1 : -1);
      if (items[index]) selectItem(items[index]);
    }
    if (readOnly) return;
    if (focused !== current) return;
    if (event.key.toLowerCase() === 'a') { event.preventDefault(); approve(current); }
    if (event.key.toLowerCase() === 'e') { event.preventDefault(); categorySelect.current?.focus(); }
  };

  function selectItem(item) {
    setError('');
    setActiveId(item.transaction.id);
    if (current === item) detailHeading.current?.focus();
    else pendingFocus.current = true;
  }

  const optionElements = categories.data?.data.map(category => <option key={category.id} value={category.id}>{category.name}{!category.is_reviewed ? ' — unreviewed' : ''}</option>);

  const reviewDetail = current && (
    <article className="review-detail" aria-labelledby="review-merchant">
      <div className="review-dateline"><ReceiptText size={18} aria-hidden="true" />
        <time dateTime={transaction.transacted_at}>{transaction.transacted_at}</time>
      </div>
      <h2 id="review-merchant" ref={detailHeading} tabIndex={-1}>{transaction.merchant || transaction.description}</h2>
      {transaction.merchant && transaction.description !== transaction.merchant && <p className="review-description">{transaction.description}</p>}
      <strong className="review-amount">{money(transaction.amount_cents)}</strong>
      <section className="review-suggestion" data-band={suggestion?.confidence_band} aria-label="Category suggestion">
        <div className="review-suggestion-meta"><span><Tag size={16} aria-hidden="true" />{suggestion?.source === 'ai' ? 'AI suggestion' : suggestion?.category ? 'Rule suggestion' : 'Suggested category'}</span>
          {suggestion?.category && <span>{suggestion.confidence}% · {suggestion.confidence_band} confidence</span>}
        </div>
        <h3>{suggestion?.category?.name || 'No suggestion'}</h3>
        {suggestion?.reason && <p>{suggestion.reason}</p>}
        {queue.data.ai_suggestions_enabled && suggestion && !suggestion.category && <button type="button" className="ir-secondary" disabled={busy} onClick={() => void queue.reload()}>Refresh suggestions</button>}
      </section>
      <label htmlFor="review-category">Bookkeeping category</label>
      <select id="review-category" ref={categorySelect} value={chosenId} disabled={readOnly || busy || !categories.data}
        aria-describedby={category && !category.is_reviewed ? 'review-deduction-note' : undefined}
        title={readOnly ? reason : undefined} onChange={event => {
          if (event.target.value === 'create') {
            createTrigger.current = event.target;
            setCategoryName('');
            setCreateFor(transaction.id);
          } else {
            setSelected(value => ({ ...value, [transaction.id]: Number(event.target.value) }));
          }
        }}>
        <option value={0}>Choose a category</option>{optionElements}<option value="create">Create a category…</option>
      </select>
      {category && !category.is_reviewed && <div className="review-attention" id="review-deduction-note">
        <p>This category stays out of deductions until you confirm its settings.</p>
        {category.created_by !== 'system' && <ActionButton disabled={busy} onClick={event => {
          categoryTrigger.current = event.currentTarget;
          setDeduction(String(category.deductible_percentage));
          setConfirmCategory(category);
        }}>Confirm category settings</ActionButton>}
      </div>}
      <div className="review-actions">
        <ActionButton className="ir-primary" disabled={busy || !chosenId} onClick={() => approve(current)}><Check size={16} aria-hidden="true" />Approve transaction</ActionButton>
        <ActionButton disabled={busy || !chosenId || transaction.category_id === chosenId} onClick={() => saveCategory(current)}>Save category</ActionButton>
        {suggestion && <ActionButton className="review-text-action" disabled={busy} onClick={() => reject(current)}>Reject suggestion</ActionButton>}
      </div>
    </article>
  );

  const bulkDialog = (
    <Dialog.Root open={bulkOpen} onOpenChange={setBulkOpen}>
      <Dialog.Portal>
        <Dialog.Overlay className="ir-dialog-overlay" />
        <Dialog.Content className="ir-dialog" onCloseAutoFocus={event => {
          event.preventDefault();
          if (bulkTrigger.current && !bulkTrigger.current.disabled) bulkTrigger.current.focus();
          else detailHeading.current?.focus();
        }}>
          <Dialog.Title>Approve high-confidence suggestions?</Dialog.Title>
          <Dialog.Description>Approve the {high.length} unchanged high-confidence suggestions shown on this page. Check the categories before continuing.</Dialog.Description>
          <ul>{high.map(item => <li key={item.transaction.id}>{item.transaction.description} — {item.suggestion?.category?.name}</li>)}</ul>
          {error && <p role="alert" className="ir-error">{error}</p>}
          <div className="ir-actions"><ActionButton className="ir-primary" disabled={busy} onClick={() => bulk()}>{busy ? 'Approving…' : 'Confirm approval'}</ActionButton><Dialog.Close className="ir-secondary">Cancel</Dialog.Close></div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );

  const createDialog = (
    <Dialog.Root open={createFor !== null} onOpenChange={open => { if (!open) setCreateFor(null); }}>
      <Dialog.Portal>
        <Dialog.Overlay className="ir-dialog-overlay" />
        <Dialog.Content className="ir-dialog" onCloseAutoFocus={event => { event.preventDefault(); createTrigger.current?.focus(); }}>
          <Dialog.Title>Create a category</Dialog.Title>
          <Dialog.Description>Give similar transactions a clear name. New categories need review before they count as deductions.</Dialog.Description>
          <form className="ir-form" onSubmit={create}>
            <label>Category name<input required maxLength={120} value={categoryName} onChange={event => setCategoryName(event.target.value)} disabled={readOnly || busy} /></label>
            <label>Kind<select value={kind} onChange={event => setKind(event.target.value)} disabled={readOnly || busy}><option value="expense">Expense — money spent</option><option value="income">Income — money received</option><option value="excluded">Excluded — outside business activity</option></select></label>
            {error && <p role="alert" className="ir-error">{error}</p>}
            <div className="ir-actions"><ActionButton className="ir-primary" type="submit" disabled={busy || !categoryName.trim()}>{busy ? 'Creating…' : 'Create category'}</ActionButton><Dialog.Close className="ir-secondary" type="button">Cancel</Dialog.Close></div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );

  const confirmDialog = (
    <Dialog.Root open={confirmCategory !== null} onOpenChange={open => { if (!open) setConfirmCategory(null); }}>
      <Dialog.Portal>
        <Dialog.Overlay className="ir-dialog-overlay" />
        <Dialog.Content className="ir-dialog" onCloseAutoFocus={event => { event.preventDefault(); categoryTrigger.current?.focus(); }}>
          <Dialog.Title>Confirm category</Dialog.Title>
          <Dialog.Description>Review {confirmCategory?.name}. This confirms the category settings, not the transaction.</Dialog.Description>
          <form className="ir-form" onSubmit={confirm}>
            {confirmCategory?.kind === 'expense' && <label>Deductible percentage<input type="number" min="0" max="100" step="1" required value={deduction} onChange={event => setDeduction(event.target.value)} /></label>}
            <p>Choose the percentage that applies to your business. Confirmed settings cannot be changed here.</p>
            {error && <p role="alert" className="ir-error">{error}</p>}
            <div className="ir-actions"><ActionButton type="submit" disabled={busy}>Confirm category</ActionButton><Dialog.Close className="ir-secondary">Cancel</Dialog.Close></div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );

  return (
    <section className="ir-page review-ledger" onKeyDown={keyboard}>
      <header className="review-header">
        <div><h1>Review queue</h1><p>Check each suggested category before the transaction enters your books.</p></div>
        {!!items.length && <ActionButton ref={bulkTrigger} disabled={busy || !high.length} onClick={() => { setError(''); setBulkOpen(true); }}>Approve high confidence ({high.length})</ActionButton>}
      </header>
      <SampleNotice endpoint="review" />
      <CustomerState loading={queue.loading || categories.loading} error={queue.error || categories.error} retry={() => { queue.reload(); categories.reload(); }} />
      {error && <p className="ir-error" role="alert">{error}</p>}
      <div role="status" className="review-receipt">{notice && <><CircleCheck size={17} aria-hidden="true" />{notice}</>}</div>
      {current && <div className="review-workspace">
        <section className="review-inbox" aria-labelledby="review-inbox-title">
          <div className="review-inbox-title"><Inbox size={19} aria-hidden="true" /><h2 id="review-inbox-title">Pending review</h2><span aria-label={`${queue.data.counts.pending} pending`}>{queue.data.counts.pending}</span></div>
          <ul>{items.map(item => {
            const entry = item.transaction;
            const isCurrent = entry.id === transaction.id;
            return <li key={entry.id}><button type="button" className="review-row" data-id={entry.id} aria-current={isCurrent ? 'true' : undefined} disabled={busy} onClick={() => selectItem(item)}>
              <span className="review-row-identity"><strong>{entry.merchant || entry.description}</strong><small>{entry.transacted_at}{isCurrent && ' · In review'}</small></span>
              <span className="review-row-money">{money(entry.amount_cents)}</span>
            </button></li>;
          })}</ul>
        </section>
        {reviewDetail}
      </div>}
      {queue.data?.counts.pending === 0 && !queue.error && <section className="review-clear">
        <CircleCheck size={32} aria-hidden="true" /><h2 ref={detailHeading} tabIndex={-1}>Your queue is clear</h2>
        <p>New transactions will appear here after a bank sync or CSV import.</p>
        <Link to="/app">Back to dashboard</Link><Link to="/app/transactions">View transactions</Link>
      </section>}
      {queue.data?.last_page > 1 || page > 1 ? <nav className="ir-pagination" aria-label="Review pages">
        <button disabled={page <= 1 || busy} onClick={() => setPage(page - 1)}>Previous</button>
        <span>Page {page} of {queue.data?.last_page ?? page}</span>
        <button disabled={page >= (queue.data?.last_page ?? page) || busy} onClick={() => setPage(page + 1)}>Next</button>
      </nav> : null}
      {current && <p className="review-keys">With a transaction focused: <kbd>↑</kbd> <kbd>↓</kbd> move{!readOnly && <> · <kbd>E</kbd> edit category · <kbd>A</kbd> approve</>}</p>}
      {bulkDialog}
      {createDialog}
      {confirmDialog}
    </section>
  );
}

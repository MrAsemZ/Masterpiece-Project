import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import AccountParentPicker from './AccountParentPicker';
import { accountTypes } from './accountPaths';
import { ActionButton } from './shared';
import { money } from './data';

function CategoryForm({ dialog, busy, error, onSave, accounts }) {
  const { category } = dialog;
  const [name, setName] = useState('');
  const [kind, setKind] = useState('expense');
  const [parent, setParent] = useState('');
  const [percentage, setPercentage] = useState(String(category?.deductible_percentage ?? 0));
  const canNest = kind !== 'excluded';
  const parentPath = parent ? accounts.pathFor(Number(parent)) : accountTypes[kind];

  function submit(event) {
    event.preventDefault();
    if (category) {
      onSave({ is_reviewed: true, deductible_percentage: category.kind === 'expense' ? Number(percentage) : 0 });
    } else if (name.trim()) {
      onSave({ name: name.trim(), kind, ...(canNest && parent ? { parent_account_id: Number(parent) } : {}) });
    }
  }

  return <>
    <Dialog.Title>{category ? 'Confirm category' : 'Create a category'}</Dialog.Title>
    <Dialog.Description>{category
      ? <>Review the settings for <strong>{category.name}</strong>. The transaction will stay pending.</>
      : 'Give the category a name. For income or expenses, you can put its account under an existing account.'}</Dialog.Description>
    <form className="ir-form" onSubmit={submit}>
      {category ? <>
        {category.kind === 'expense' && <label>Deductible percentage
          <input type="number" min="0" max="100" step="1" required value={percentage}
            disabled={busy} onChange={event => setPercentage(event.target.value)} />
        </label>}
        <p>Confirmed settings cannot be changed here.</p>
      </> : <>
        <label>Category name<input required maxLength={255} value={name} onChange={event => setName(event.target.value)} disabled={busy} /></label>
        <label>Type<select value={kind} onChange={event => { setKind(event.target.value); setParent(''); }} disabled={busy}>
          <option value="expense">Expense — money spent</option>
          <option value="income">Income — money received</option>
          <option value="excluded">Excluded — outside business activity</option>
        </select></label>
        {canNest && <>
          <AccountParentPicker accounts={accounts.data?.data ?? []} type={kind} value={parent}
            onChange={setParent} disabled={busy || accounts.loading || !!accounts.error} />
          {accounts.loading && <p role="status">Loading parent accounts…</p>}
          {accounts.error && <button type="button" onClick={() => void accounts.reload()}>Retry parent accounts</button>}
          {name.trim() && parentPath && <p className="review-path-hint">Record to <strong>{parentPath} › {name.trim()}</strong></p>}
        </>}
      </>}
      {error && <p role="alert" className="ir-error">{error}</p>}
      <div className="ir-actions">
        <ActionButton className="ir-primary" type="submit" disabled={busy || (!category && !name.trim())}>
          {category ? (busy ? 'Confirming…' : 'Confirm category') : (busy ? 'Creating…' : 'Create category')}
        </ActionButton>
        <Dialog.Close type="button">Cancel</Dialog.Close>
      </div>
    </form>
  </>;
}

export function ReviewPostingPaths({ paths }) {
  return <dl className="review-posting-paths" aria-live="polite">
    <div><dt>{paths.sourceLabel}</dt><dd>{paths.source}</dd></div>
    <div><dt>Record to</dt><dd>{paths.destination}</dd></div>
  </dl>;
}

function BulkConfirmation({ purchases, changed, error, busy, onConfirm }) {
  return <>
    <Dialog.Title>Approve high-confidence transactions?</Dialog.Title>
    <Dialog.Description>Check the amounts and categories before adding {purchases.length} {purchases.length === 1 ? 'transaction' : 'transactions'} to your books.</Dialog.Description>
    <ul className="review-bulk-list">
      {purchases.map(({ transaction, suggestion, paths }) => <li key={transaction.id}>
        <div><strong>{transaction.merchant || transaction.description}</strong>
          <small>{transaction.transacted_at} · {suggestion.confidence}% confidence</small>
        </div>
        <strong className="review-bulk-amount">{money(transaction.amount_cents)}</strong>
        <ReviewPostingPaths paths={paths} />
      </li>)}
    </ul>
    {changed && !busy && <p role="alert" className="ir-error">The selection changed. Close this list and review the new selection.</p>}
    {error && <p role="alert" className="ir-error">{error}</p>}
    <div className="ir-actions">
      <ActionButton className="ir-primary" disabled={busy || changed} onClick={onConfirm}>{busy ? 'Approving…' : 'Confirm approval'}</ActionButton>
      <Dialog.Close data-bulk-cancel disabled={busy}>Cancel</Dialog.Close>
    </div>
  </>;
}

function ReviewSelection({ purchases, accounts, busy, ids, setIds, label, showMerchant }) {
  return <fieldset className="review-merchant-items" disabled={busy}>
    <legend>{label}</legend>
    {purchases.map(({ transaction }) => <label key={transaction.id}>
      <input type="checkbox" checked={ids.has(transaction.id)} onChange={event => {
        const checked = event.target.checked;
        setIds(previous => {
          const next = new Set(previous);
          if (checked) next.add(transaction.id);
          else next.delete(transaction.id);
          return next;
        });
      }} />
      <span>{showMerchant && <strong>{transaction.merchant || transaction.description}</strong>}
        {transaction.transacted_at} · {money(transaction.amount_cents)}
        <small>{accounts.pathFor(transaction.account_id)}{transaction.category && ` · ${transaction.category.name}`}</small>
      </span>
    </label>)}
  </fieldset>;
}

function MerchantCategoryForm({ dialog, purchases, busy, error, onSave, accounts, categories }) {
  const [ids, setIds] = useState(() => new Set(purchases.map(item => item.transaction.id)));
  const [categoryId, setCategoryId] = useState(() => dialog.category?.kind === 'expense' ? dialog.category.id : 0);
  const [remember, setRemember] = useState(false);
  const category = categories.find(entry => entry.id === categoryId);
  return <form className="ir-form" onSubmit={event => {
    event.preventDefault();
    if (ids.size >= 2 && category) onSave([...ids], category.id, remember);
  }}>
    <label>Expense category<select value={category?.id ?? 0} required disabled={busy} onChange={event => setCategoryId(Number(event.target.value))}>
      <option value={0}>Choose a category</option>
      {categories.map(entry => <option key={entry.id} value={entry.id}>{entry.name}</option>)}
    </select></label>
    {category && <p className="review-path-hint">Record to <strong>{accounts.pathFor(category.record_account_id) ?? category.name}</strong></p>}
    <ReviewSelection purchases={purchases} accounts={accounts} busy={busy} ids={ids} setIds={setIds} label="Matching purchases" />
    <label className="review-remember-category"><input type="checkbox" disabled={busy}
      checked={remember} onChange={event => setRemember(event.target.checked)} /> Suggest this category for future {dialog.merchant} purchases</label>
    {error && <p role="alert" className="ir-error">{error}</p>}
    <div className="ir-actions">
      <ActionButton type="submit" className="ir-primary" disabled={busy || ids.size < 2 || !category}>
        {busy ? 'Approving…' : `Approve ${ids.size} purchases`}
      </ActionButton>
      <Dialog.Close type="button" disabled={busy}>Cancel</Dialog.Close>
    </div>
  </form>;
}

function MerchantBatch({ dialog, group, busy, error, onApprove, accounts, categories }) {
  const purchases = group.data?.data ?? [];
  return <>
    <Dialog.Title>Review matching purchases</Dialog.Title>
    <Dialog.Description>Choose one category for the {dialog.merchant} purchases you want to approve together.</Dialog.Description>
    {group.isFetching && !busy ? <p role="status">Finding matching purchases…</p>
      : group.error ? <><p role="alert">Could not load matching purchases.</p><ActionButton onClick={() => group.reload()}>Try again</ActionButton></>
        : purchases.length < 2 ? <p>There are fewer than two matching purchases to approve together.</p>
          : <>
            {group.data.total > purchases.length && <p>Review the first {purchases.length} of {group.data.total} purchases.</p>}
            <MerchantCategoryForm key={purchases.map(item => item.revision).join(',')} dialog={dialog} purchases={purchases}
              busy={busy} error={error} onSave={onApprove} accounts={accounts} categories={categories} />
          </>}
  </>;
}

function BulkReconciliation({ purchases, busy, error, accounts, onMove }) {
  const [ids, setIds] = useState(new Set());
  const all = ids.size === purchases.length;
  return <>
    <Dialog.Title>Move transactions to Needs attention</Dialog.Title>
    <Dialog.Description>Choose which transactions on this page need more work.</Dialog.Description>
    <form className="ir-form" onSubmit={event => {
      event.preventDefault();
      if (ids.size) onMove([...ids]);
    }}>
      <ActionButton type="button" disabled={busy} onClick={() => setIds(new Set(all ? [] : purchases.map(({ transaction }) => transaction.id)))}>
        {all ? 'Clear selection' : 'Select all on this page'}
      </ActionButton>
      <ReviewSelection purchases={purchases} accounts={accounts} busy={busy} ids={ids} setIds={setIds} label="Pending transactions" showMerchant />
      {error && <p role="alert" className="ir-error">{error}</p>}
      <div className="ir-actions">
        <ActionButton type="submit" className="ir-primary" disabled={busy || ids.size === 0}>Move selected ({ids.size})</ActionButton>
        <Dialog.Close disabled={busy}>Cancel</Dialog.Close>
      </div>
    </form>
  </>;
}

export function ReviewDialog({ dialog, onClose, onRestore, busy, error, onSave, onConfirm, onCategorize, onMove, changed, accounts, group, expenseCategories, children }) {
  const list = dialog.type === 'list';
  const saving = ['bulk', 'merchant', 'reconcile'].includes(dialog.type) && busy;
  return <Dialog.Root open onOpenChange={open => { if (!open && !saving) onClose(); }}>
    <Dialog.Portal>
      <Dialog.Overlay className="ir-dialog-overlay review-overlay" />
      <Dialog.Content className="ir-dialog review-dialog" onCloseAutoFocus={event => {
        event.preventDefault();
        onRestore(dialog);
      }} onOpenAutoFocus={event => {
        const active = event.currentTarget.querySelector('.review-row[aria-current], [data-bulk-cancel]');
        if (active) {
          event.preventDefault();
          active.focus();
        }
      }}>
        {list ? <>
          <Dialog.Title>{dialog.title}</Dialog.Title>
          <Dialog.Description>Choose a transaction to review its details.</Dialog.Description>
          {children}
        </> : dialog.type === 'bulk'
          ? <BulkConfirmation purchases={dialog.purchases} changed={changed} error={error} busy={busy} onConfirm={onConfirm} />
          : dialog.type === 'merchant'
            ? <MerchantBatch dialog={dialog} group={group} busy={busy} error={error} onApprove={onCategorize}
              accounts={accounts} categories={expenseCategories} />
            : dialog.type === 'reconcile'
              ? <BulkReconciliation purchases={dialog.purchases} busy={busy} error={error} accounts={accounts} onMove={onMove} />
              : <CategoryForm dialog={dialog} error={error} busy={busy} onSave={onSave} accounts={accounts} />}
        <Dialog.Close className="review-dismiss" aria-label="Close" disabled={saving}><X size={18} aria-hidden="true" /></Dialog.Close>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

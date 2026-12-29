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
    <Dialog.Title>Approve high-confidence suggestions?</Dialog.Title>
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

export function ReviewDialog({ dialog, onClose, onRestore, busy, error, onSave, onConfirm, changed, accounts, children }) {
  const list = dialog.type === 'list';
  const submittingBulk = dialog.type === 'bulk' && busy;
  return <Dialog.Root open onOpenChange={open => { if (!open && !submittingBulk) onClose(); }}>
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
          <Dialog.Title>Pending review</Dialog.Title>
          <Dialog.Description>Choose a transaction to check its category.</Dialog.Description>
          {children}
        </> : dialog.type === 'bulk'
          ? <BulkConfirmation purchases={dialog.purchases} changed={changed} error={error} busy={busy} onConfirm={onConfirm} />
          : <CategoryForm dialog={dialog} error={error} busy={busy} onSave={onSave} accounts={accounts} />}
        <Dialog.Close className="review-dismiss" aria-label="Close" disabled={submittingBulk}><X size={18} aria-hidden="true" /></Dialog.Close>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

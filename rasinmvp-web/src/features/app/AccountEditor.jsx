import { useId, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import * as Dialog from '@radix-ui/react-dialog';
import AccountParentPicker from './AccountParentPicker';
import { appRequest } from './client';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';
import './support-pages.css';

const typeHints = {
  asset: 'Use this for checking, savings, or another bank account that holds business money.',
  liability: 'Use this for a credit card statement. The account tracks what the business owes.',
  equity: 'Use this to organize accounts that track the owner’s share of the business.',
  income: 'Adds a category for money the business earns and an account for its posted activity.',
  expense: 'Adds a category for business costs. You can review its settings when you use it in Review.',
};

export default function AccountEditor({ account, onCreated, disabled, triggerLabel, chartAccounts }) {
  const client = useQueryClient();
  const { readOnly } = useCustomer();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [type, setType] = useState('');
  const [parent, setParent] = useState('');
  const typeInput = useId();
  const typeHint = useId();
  const creatingCategory = !account && ['income', 'expense'].includes(type);
  const title = account ? 'Manage account' : 'Add account';

  function changeOpen(value) {
    if (busy) return;
    setOpen(value);
    setError('');
    setType('');
    setParent('');
  }

  async function save(event) {
    event.preventDefault();
    if (readOnly || busy || disabled) return;
    const values = new FormData(event.currentTarget);
    const name = String(values.get('name')).trim();
    if (!name) {
      setError('Enter an account name.');
      return;
    }
    const code = String(values.get('code') ?? '').trim();
    const body = account
      ? { name, is_active: values.get('status') === 'active' }
      : creatingCategory ? { name, kind: type } : { name, type, ...(code && { code }) };
    if (!account && parent) body.parent_account_id = Number(parent);
    const endpoint = account ? 'accountUpdate' : creatingCategory ? 'categoryCreate' : 'accountCreate';
    setBusy(true);
    setError('');
    try {
      const response = await appRequest(endpoint, body, account ? { id: account.id } : {});
      const saved = creatingCategory ? response?.category : response?.account;
      if (!saved?.id) throw new Error('Could not confirm the save. Check the account list before trying again.');
      await Promise.all(['chart', 'accounts'].map(key => client.invalidateQueries({ queryKey: ['customer', key] })));
      if (!account && !creatingCategory) onCreated?.(saved);
      window.dispatchEvent(new Event('customer-data-changed'));
      setOpen(false);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not save the account. Try again.');
    } finally {
      setBusy(false);
    }
  }

  return <Dialog.Root open={open} onOpenChange={changeOpen}>
    <Dialog.Trigger asChild>
      <ActionButton type="button" disabled={disabled} aria-label={account ? 'Manage ' + account.name : undefined}>
        {account ? 'Manage' : triggerLabel || title}
      </ActionButton>
    </Dialog.Trigger>
    <Dialog.Portal>
      <Dialog.Overlay className="support-dialog-overlay" />
      <Dialog.Content className="support-dialog">
        <Dialog.Title>{title}</Dialog.Title>
        <Dialog.Description>{account
          ? 'Code ' + account.code + ' · Archiving keeps past activity visible.'
          : chartAccounts ? 'Choose an account type and give it a name you’ll recognize.'
            : 'Choose the type shown on your statement and give this account a name you’ll recognize.'}</Dialog.Description>
        <form onSubmit={save} className="support-form">
          <label>Name<input name="name" required maxLength={255} defaultValue={account?.name} placeholder={account ? undefined : 'For example, Studio checking'} disabled={busy} /></label>
          {account ? <label>Status<select name="status" disabled={busy} defaultValue={account.is_active ? 'active' : 'archived'}>
            <option value="active">Active</option><option value="archived">Archived</option>
          </select></label> : <>
            <label htmlFor={typeInput}>Account type</label>
            <select id={typeInput} name="type" required value={type} disabled={busy} aria-describedby={typeHint}
              onChange={event => { setType(event.target.value); setParent(''); }}>
              <option value="">Choose a type</option>
              <option value="asset">{chartAccounts ? 'Assets · Bank account' : 'Bank account'}</option>
              <option value="liability">{chartAccounts ? 'Liabilities · Credit card' : 'Credit card'}</option>
              {chartAccounts && <><option value="equity">Equity</option><option value="income">Income</option><option value="expense">Expenses</option></>}
            </select>
            <p id={typeHint} className="muted">{typeHints[type] ?? (chartAccounts
              ? 'The type determines where the account appears in your chart.'
              : 'Choose Bank account for checking or savings, or Credit card for card statements.')}</p>
            {chartAccounts && type && <AccountParentPicker accounts={chartAccounts} type={type} value={parent} onChange={setParent} disabled={busy} />}
            {!creatingCategory && <details><summary>Advanced · choose a code</summary>
              <label>Account code (optional)<input name="code" maxLength={10} placeholder="Automatic" disabled={busy} /></label>
            </details>}
          </>}
          {error && <p role="alert" className="form-error">{error}</p>}
          <div className="support-actions">
            <Dialog.Close asChild><ActionButton type="button" disabled={busy}>Cancel</ActionButton></Dialog.Close>
            <ActionButton type="submit" disabled={busy || (!account && !type)}>{busy ? 'Saving…' : account ? 'Save changes' : title}</ActionButton>
          </div>
        </form>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

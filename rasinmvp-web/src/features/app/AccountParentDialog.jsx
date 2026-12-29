import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import * as Dialog from '@radix-ui/react-dialog';
import AccountParentPicker from './AccountParentPicker';
import { accountPathLabel, accountTypes } from './accountPaths';
import { appRequest } from './client';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';

export default function AccountParentDialog({ account, accounts, close, onMoved, restoreFocus }) {
  const client = useQueryClient();
  const { readOnly } = useCustomer();
  const initial = String(account.parent_account_id ?? '');
  const [parent, setParent] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const byId = new Map(accounts.map(item => [item.id, item]));
  const destination = parent ? byId.get(Number(parent)) : null;
  const destinationPath = destination ? accountPathLabel(destination, byId) : accountTypes[account.type];

  async function save(event) {
    event.preventDefault();
    if (busy || readOnly || parent === initial) return;
    const parentId = parent ? Number(parent) : null;
    setBusy(true);
    setError('');
    try {
      const response = await appRequest('accountMove', { parent_account_id: parentId }, { id: account.id });
      if (response?.account?.id !== account.id || response.account.parent_account_id !== parentId) {
        throw new Error('Could not confirm the change. Check the account list before trying again.');
      }
      await Promise.all(['chart', 'accounts'].map(key => client.invalidateQueries({ queryKey: ['customer', key] })));
      onMoved(parentId);
      close();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not move this account.');
    } finally {
      setBusy(false);
    }
  }

  return <Dialog.Root open onOpenChange={value => { if (!value && !busy) close(); }}>
    <Dialog.Portal>
      <Dialog.Overlay className="support-dialog-overlay" />
      <Dialog.Content className="support-dialog" onCloseAutoFocus={event => { event.preventDefault(); restoreFocus(account.id); }}>
        <Dialog.Title>Move account</Dialog.Title>
        <Dialog.Description>Choose a parent for {account.name}. Its subaccounts move with it.</Dialog.Description>
        <form className="support-form" onSubmit={save}>
          <AccountParentPicker accounts={accounts} type={account.type} accountId={account.id} value={parent} onChange={setParent} disabled={busy} />
          <p className="account-destination muted">New location <strong>{destinationPath} › {account.name}</strong></p>
          {error && <p role="alert" className="form-error">{error}</p>}
          <div className="support-actions">
            <Dialog.Close asChild><button type="button" disabled={busy}>Cancel</button></Dialog.Close>
            <ActionButton type="submit" disabled={busy || parent === initial}>{busy ? 'Moving…' : 'Move account'}</ActionButton>
          </div>
        </form>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

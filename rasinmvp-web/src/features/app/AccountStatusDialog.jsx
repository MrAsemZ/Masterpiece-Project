import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { Link } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { appRequest } from './client';
import { money, useAppData } from './data';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';

export default function AccountStatusDialog({ account, through, activeChildren, close, onChanged, onShowChildren, restoreFocus }) {
  const client = useQueryClient();
  const { readOnly } = useCustomer();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const archiving = account.is_active;
  const title = archiving ? 'Archive account' : 'Restore account';
  const pending = useAppData('transactions', { account_id: account.id, status: 'pending', per_page: 1 }, {
    enabled: archiving,
    refetchOnMount: 'always',
  });
  const checksIncomplete = archiving && (pending.isFetching || !pending.data || pending.error || pending.data.total > 0 || activeChildren.length > 0);

  async function save(event) {
    event.preventDefault();
    if (readOnly || busy || checksIncomplete) return;
    setBusy(true);
    setError('');
    try {
      const response = await appRequest('accountUpdate', { is_active: !archiving }, { id: account.id });
      if (response?.account?.id !== account.id || response.account.is_active !== !archiving) {
        throw new Error('Could not confirm the change. Check the account list before trying again.');
      }
      await Promise.all(['chart', 'accounts'].map(key => client.invalidateQueries({ queryKey: ['customer', key] })));
      onChanged();
      close();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not update the account. Try again.');
      if (archiving) void pending.reload();
    } finally {
      setBusy(false);
    }
  }

  return <Dialog.Root open onOpenChange={value => { if (!value && !busy) close(); }}>
    <Dialog.Portal>
      <Dialog.Overlay className="support-dialog-overlay" />
      <Dialog.Content className="support-dialog" onCloseAutoFocus={event => { event.preventDefault(); restoreFocus(); }}>
        <Dialog.Title>{title}</Dialog.Title>
        <Dialog.Description>{archiving
          ? <>Archive <strong>{account.name}</strong> to hide it from the default chart and remove it from future selections. Its past activity stays visible.</>
          : <>Restore <strong>{account.name}</strong> to make it active again.</>}</Dialog.Description>
        <form className="support-form" onSubmit={save}>
          {archiving && <>
            <p className="account-destination">Posted balance {Number.isFinite(account.balance_cents)
              ? <strong>{money(account.balance_cents)} through <time dateTime={through}>{through}</time></strong>
              : <strong>Unavailable</strong>}</p>
            <p className="muted">Archiving keeps all recorded entries and leaves the balance in this account.</p>
            {pending.isFetching && <p role="status">Checking pending transactions…</p>}
            {pending.error && <p role="alert">Could not check pending transactions. <button type="button" onClick={() => void pending.reload()}>Try again</button></p>}
            {pending.data?.total > 0 && <p>
              <Link to={`/app/transactions?account_id=${account.id}&status=pending`}>View pending transactions ({pending.data.total})</Link> before archiving.
            </p>}
            {activeChildren.length > 0 && <p>
              Move or archive the active subaccounts first. <button type="button" onClick={onShowChildren}>Show subaccounts</button>
            </p>}
          </>}
          {error && <p role="alert" className="form-error">{error}</p>}
          <div className="support-actions">
            <Dialog.Close asChild><button type="button" disabled={busy}>Cancel</button></Dialog.Close>
            <ActionButton type="submit" disabled={busy || !!checksIncomplete}>{busy ? 'Saving…' : title}</ActionButton>
          </div>
        </form>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

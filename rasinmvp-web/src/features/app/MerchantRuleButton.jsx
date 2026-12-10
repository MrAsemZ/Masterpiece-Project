import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { appRequest } from './client';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';

export default function MerchantRuleButton({ transaction }) {
  const { readOnly } = useCustomer();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [saved, setSaved] = useState(false);
  async function save() {
    if (readOnly || busy || !transaction.category_id) return;
    setBusy(true); setError('');
    try { await appRequest('ruleCreate', { merchant: transaction.merchant || transaction.description, category_id: transaction.category_id }); setSaved(true); setOpen(false); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not save this rule.'); }
    finally { setBusy(false); }
  }
  return <Dialog.Root open={open} onOpenChange={setOpen}><Dialog.Trigger asChild><ActionButton type="button" disabled={!transaction.category_id || saved}>{saved ? 'Rule saved' : 'Always use this category'}</ActionButton></Dialog.Trigger><Dialog.Portal><Dialog.Overlay className="ir-dialog-overlay" /><Dialog.Content className="ir-dialog"><Dialog.Title>Save merchant rule</Dialog.Title><Dialog.Description>Future imports matching {transaction.merchant || transaction.description} will suggest {transaction.category?.name}. You still approve each transaction.</Dialog.Description>{error && <p role="alert" className="ir-error">{error}</p>}<div className="ir-actions"><ActionButton onClick={() => void save()} disabled={busy}>Save rule</ActionButton><Dialog.Close className="ir-secondary">Cancel</Dialog.Close></div></Dialog.Content></Dialog.Portal></Dialog.Root>;
}
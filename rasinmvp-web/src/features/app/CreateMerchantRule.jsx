import { useId, useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { Button } from '../../components/ui';
import { appRequest } from './client';
import { categoryAccountLabel } from './accountPaths';
import { useAppData } from './data';
import { ActionButton, CustomerState } from './shared';

const options = [
  ['suggest', 'Suggest a category'],
  ['exact', 'Auto-approve by merchant and amount'],
  ['ai_category', 'Auto-approve by category and AI confidence'],
];

function amountCents(input) {
  if (!/^\d{1,12}(\.\d{1,2})?$/.test(input)) return 0;
  const [dollars, fraction = ''] = input.split('.');
  return Number(dollars + fraction.padEnd(2, '0'));
}

export default function RuleEditor({ draft, restoreFocus, close, onSave, pathFor }) {
  const [kind, setKind] = useState(draft.mode ?? 'suggest');
  const [category, setCategory] = useState(draft.category_id ?? draft.category?.id ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const categoryId = useId();
  const categories = useAppData('categories');
  const suggests = kind === 'suggest';
  const available = (categories.data?.data ?? []).filter(item => suggests
    || (item.kind === 'expense' && item.is_reviewed && (kind !== 'ai_category' || item.created_by === 'system')));
  const hasCategory = available.some(item => item.id === Number(category));

  async function save(event) {
    event.preventDefault();
    if (busy || !hasCategory) return;
    const fields = new FormData(event.currentTarget);
    const merchant = String(fields.get('merchant') ?? '').trim();
    const amount = amountCents(String(fields.get('amount') ?? '').trim());
    if ((kind !== 'ai_category' && !merchant) || (kind === 'exact' && amount < 1)) {
      setError(!merchant ? 'Enter the merchant name.' : 'Enter an amount greater than zero with up to two decimal places.');
      return;
    }

    const definition = { category_id: Number(category) };
    if (kind !== 'ai_category') definition.merchant = merchant;
    if (kind === 'exact') definition.amount_cents = amount;
    if (kind === 'ai_category') definition.minimum_confidence = Number(fields.get('minimum_confidence'));
    if (!suggests) definition.kind = kind;
    const endpoint = suggests
      ? (draft.id ? 'merchantRuleUpdate' : 'ruleCreate')
      : (draft.id ? 'purchaseRuleUpdate' : 'purchaseRuleCreate');
    setBusy(true);
    setError('');
    try {
      await appRequest(endpoint, definition, draft.id ? { id: draft.id } : undefined);
      onSave(suggests);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not save this rule.');
      setBusy(false);
    }
  }

  return <Dialog.Root open onOpenChange={open => { if (!open && !busy) close(); }}>
    <Dialog.Portal>
      <Dialog.Overlay className="dialog-overlay" />
      <Dialog.Content className="dialog-content purchase-rule-dialog"
        onEscapeKeyDown={event => { if (busy) event.preventDefault(); }}
        onCloseAutoFocus={event => { event.preventDefault(); restoreFocus(); }}>
        <Dialog.Title className="dialog-title">{draft.id ? 'Edit rule' : 'New rule'}</Dialog.Title>
        <Dialog.Description className="dialog-description">Choose what Rasin should do when a future transaction matches.</Dialog.Description>
        <form className="purchase-rule-form" onSubmit={save}>
          <fieldset disabled={busy}>
            <label>What should Rasin do?
              <select value={kind} onChange={event => { setKind(event.target.value); setError(''); }}>
                {options.filter(([value]) => !draft.id || (value === 'suggest') === (draft.mode === 'suggest'))
                  .map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </label>
            {kind !== 'ai_category' && <label>Merchant name
              <input name="merchant" required maxLength={255} defaultValue={draft.merchant ?? ''} />
              <small>{suggests ? 'Use the merchant name, or the full description when no merchant is shown.' : 'The purchase must have this merchant name and the exact amount.'}</small>
            </label>}
            {kind === 'exact' && <label>Exact purchase amount (USD)
              <input name="amount" required inputMode="decimal" defaultValue={draft.amount_cents ? (draft.amount_cents / 100).toFixed(2) : ''} />
            </label>}
            <div className="purchase-rule-field">
              <label htmlFor={categoryId}>{suggests ? 'Category' : 'Expense category'}</label>
              <select id={categoryId} required value={hasCategory ? category : ''} disabled={!available.length}
                onChange={event => setCategory(event.target.value)}>
                <option value="">Choose a category</option>
                {available.map(item => <option key={item.id} value={item.id}>{categoryAccountLabel(item, pathFor)}</option>)}
              </select>
              {kind === 'ai_category' && <small>Choose from Rasin’s reviewed expense categories. These are the categories Rasin AI can suggest.</small>}
            </div>
            {kind === 'ai_category' && <label>Minimum AI confidence (%)
              <input name="minimum_confidence" type="number" required min={85} max={100} step={1} defaultValue={draft.minimum_confidence ?? 95} />
              <small>Enter 85 to 100. Lower-confidence suggestions stay in Review unless a separate exact-match rule applies.</small>
            </label>}
          </fieldset>
          <CustomerState loading={categories.loading} error={categories.error} retry={categories.reload} />
          {categories.data && !available.length && <p>No eligible categories are available.</p>}
          <p>{suggests ? 'You still review and approve transactions that match this rule.' : 'This rule will be paused when saved. Enable it when you’re ready.'}</p>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="dialog-actions">
            <Dialog.Close asChild><Button type="button" disabled={busy}>Cancel</Button></Dialog.Close>
            <ActionButton type="submit" variant="primary" disabled={busy || !!categories.error || !hasCategory}>
              {busy ? 'Saving…' : suggests ? 'Save rule' : 'Save as paused'}
            </ActionButton>
          </div>
        </form>
      </Dialog.Content>
    </Dialog.Portal>
  </Dialog.Root>;
}

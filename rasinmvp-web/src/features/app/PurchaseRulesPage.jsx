import { useRef, useState } from 'react';
import * as AlertDialog from '@radix-ui/react-alert-dialog';
import { Link, useLocation } from 'react-router-dom';
import { Button, Card, PageTitle, StatusBadge } from '../../components/ui';
import RuleEditor from './CreateMerchantRule';
import { appRequest } from './client';
import { categoryAccountLabel } from './accountPaths';
import { money, useAppData } from './data';
import { ActionButton, CustomerState } from './shared';
import { useCustomer } from './useCustomer';
import { useAccountPaths } from './useAccountPaths';
import './purchase-rules.css';

function ruleDetails(rule, category) {
  if (rule.mode === 'suggest') {
    return ['Category suggestion', rule.merchant, `Suggest ${category} in Review.`];
  }
  if (rule.mode === 'exact') {
    return ['Auto-approval', `${rule.merchant} · exactly ${money(rule.amount_cents)}`, `Approve the purchase in ${category}.`];
  }
  return ['Auto-approval', `${category} · ${rule.minimum_confidence ?? 95}% AI confidence or higher`, 'Approve matching purchases.'];
}

function RuleCard({ rule, reload, onEdit, categoryLabel }) {
  const { readOnly } = useCustomer();
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const trigger = useRef(null);
  const suggests = rule.mode === 'suggest';
  const [action, match, result] = ruleDetails(rule, categoryLabel);
  const canEnable = !!rule.category && rule.category.is_active !== false;

  async function setEnabled(enabled) {
    if (readOnly || busy) return;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await appRequest(suggests ? 'merchantRuleUpdate' : 'purchaseRuleUpdate', { enabled }, { id: rule.id });
      await reload();
      setNotice(enabled ? 'Rule enabled.' : 'Rule paused.');
      setConfirming(false);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not update this rule.');
    } finally {
      setBusy(false);
    }
  }

  function toggle() {
    if (!rule.enabled && !suggests) {
      setError('');
      setConfirming(true);
      return;
    }
    void setEnabled(!rule.enabled);
  }

  return <Card className="purchase-rule-card">
    <div className="purchase-rule-top">
      <p className="muted">{action}</p>
      <StatusBadge status={rule.enabled ? 'Enabled' : 'Paused'} tone={rule.enabled ? 'green' : 'neutral'} />
    </div>
    <h3>{match}</h3>
    <p>{result}</p>
    {rule.enabled && rule.first_purchase_date && <p className="muted">Purchase dates from <time dateTime={rule.first_purchase_date}>{rule.first_purchase_date}</time> (UTC).</p>}
    {!rule.enabled && !canEnable && <p className="muted">Edit this rule to choose an available category.</p>}
    <div className="purchase-rule-actions">
      <ActionButton type="button" disabled={busy} onClick={event => onEdit(rule, event.currentTarget)}>Edit rule</ActionButton>
      <ActionButton ref={trigger} type="button" disabled={busy || (!rule.enabled && !canEnable)} onClick={toggle}>
        {rule.enabled ? 'Pause rule' : 'Enable rule'}
      </ActionButton>
    </div>
    <p role="status">{notice}</p>
    {error && !confirming && <p className="form-error" role="alert">{error}</p>}
    <AlertDialog.Root open={confirming} onOpenChange={value => { if (!busy) setConfirming(value); }}>
      <AlertDialog.Portal>
        <AlertDialog.Overlay className="dialog-overlay" />
        <AlertDialog.Content className="dialog-content purchase-rule-dialog"
          onCloseAutoFocus={event => { event.preventDefault(); trigger.current?.focus(); }}>
          <AlertDialog.Title className="dialog-title">Enable auto-approval?</AlertDialog.Title>
          <AlertDialog.Description className="dialog-description">
            {match}. {result} New matching purchases dated today or later go straight to Transactions. Possible duplicates and bank corrections stay in Review.
          </AlertDialog.Description>
          {error && <p className="form-error" role="alert">{error}</p>}
          <div className="dialog-actions">
            <AlertDialog.Cancel asChild><Button type="button" disabled={busy}>Cancel</Button></AlertDialog.Cancel>
            <ActionButton type="button" variant="primary" onClick={() => void setEnabled(true)} disabled={busy}>
              {busy ? 'Enabling…' : 'Enable auto-approval'}
            </ActionButton>
          </div>
        </AlertDialog.Content>
      </AlertDialog.Portal>
    </AlertDialog.Root>
  </Card>;
}

function Rules({ initialDraft }) {
  const { readOnly } = useCustomer();
  const merchants = useAppData('merchantRules');
  const approvals = useAppData('purchaseRules');
  const categories = useAppData('categories');
  const accounts = useAccountPaths();
  const [draft, setDraft] = useState(initialDraft ?? null);
  const [filter, setFilter] = useState('all');
  const [notice, setNotice] = useState('');
  const trigger = useRef(null);
  const newButton = useRef(null);
  const list = [
    ...(merchants.data?.data ?? []).map(rule => ({ ...rule, mode: 'suggest', enabled: rule.is_active })),
    ...(approvals.data?.data ?? []).map(rule => ({
      ...rule,
      mode: rule.kind === 'recurring' ? 'exact' : rule.kind === 'meals' ? 'ai_category' : rule.kind,
    })),
  ];
  const visible = list.filter(rule => filter === 'all' || (rule.mode === 'suggest') === (filter === 'suggest'));
  const categoryById = new Map(categories.data?.data.map(category => [category.id, category]));
  const complete = !!merchants.data && !!approvals.data && !merchants.error && !approvals.error;
  const reload = mode => mode === 'suggest' ? merchants.reload() : approvals.reload();

  function edit(rule, source) {
    trigger.current = source;
    setNotice('');
    setDraft(rule);
  }

  function saved(suggests) {
    setDraft(null);
    setNotice(suggests ? 'Category suggestion saved.' : 'Auto-approval rule saved as paused.');
    setFilter('all');
    void reload(suggests ? 'suggest' : 'exact');
  }

  return <div className="purchase-rules">
    <PageTitle title="Rules" description="Choose what Rasin suggests or approves for future transactions."
      actions={<ActionButton ref={newButton} type="button" variant="primary" onClick={event => edit({}, event.currentTarget)}>New rule</ActionButton>} />
    <p className="purchase-rule-scope">Auto-approval starts paused. Possible duplicates and bank corrections stay in <Link to="/app/review">Review</Link>.</p>
    <div role="status">{notice}</div>
    <CustomerState loading={merchants.loading || approvals.loading} />
    {merchants.error && <CustomerState error={merchants.error} retry={merchants.reload} />}
    {approvals.error && <CustomerState error={approvals.error} retry={approvals.reload} />}
    {(categories.error || accounts.error) && <Button type="button" onClick={() => {
      if (categories.error) void categories.reload();
      if (accounts.error) void accounts.reload();
    }}>Retry category paths</Button>}
    <section className="purchase-rule-list" aria-label="Saved rules">
      <div className="purchase-rule-top"><h2>Saved rules</h2>
        {list.length > 0 && <label className="purchase-rule-filter">Show
          <select value={filter} onChange={event => setFilter(event.target.value)}>
            <option value="all">All rules</option><option value="suggest">Category suggestions</option><option value="approve">Auto-approval</option>
          </select>
        </label>}
      </div>
      {complete && !list.length && <Card className="purchase-rule-card"><p>No rules yet. Create a rule to choose what happens when a transaction matches.</p></Card>}
      {complete && !!list.length && !visible.length && <p>No saved rules match this filter.</p>}
      <div className="purchase-rule-layout">
        {visible.map(rule => <RuleCard key={rule.id} rule={rule} reload={() => reload(rule.mode)} onEdit={edit}
          categoryLabel={categoryAccountLabel(categoryById.get(rule.category?.id) ?? rule.category, accounts.pathFor)} />)}
      </div>
    </section>
    {draft && !readOnly && <RuleEditor draft={draft} restoreFocus={() => (trigger.current ?? newButton.current)?.focus()}
      close={() => setDraft(null)} onSave={saved} pathFor={accounts.pathFor} />}
  </div>;
}

export default function PurchaseRulesPage() {
  const location = useLocation();
  return <Rules key={location.key} initialDraft={location.state?.ruleDraft} />;
}

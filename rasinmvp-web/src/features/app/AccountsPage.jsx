import { useState } from 'react';
import * as Dialog from '@radix-ui/react-dialog';
import { appRequest } from './client';
import { endpointUsesMock } from './mockConfig';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import { useCustomer } from './useCustomer';
import './support-pages.css';

const groupNames = { asset: 'Assets', liability: 'Liabilities', equity: 'Equity', income: 'Income', expense: 'Expenses' };
const groupHints = { asset: 'Money and things the business owns.', liability: 'Money the business owes.', equity: "The owner's share of the business.", income: 'Money earned by the business.', expense: 'Costs of running the business.' };

export default function AccountsPage() {
  const chart = useAppData('chart');
  const { readOnly } = useCustomer();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  async function addAccount(event) {
    event.preventDefault(); if (readOnly || busy) return;
    const values = new FormData(event.currentTarget);
    setBusy(true); setError('');
    try { await appRequest('accountCreate', { code: values.get('code'), name: values.get('name'), type: values.get('type') }); setOpen(false); chart.reload(); window.dispatchEvent(new Event('customer-data-changed')); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not add the account. Please try again.'); }
    finally { setBusy(false); }
  }
  return <div className="support-page"><header className="page-title"><div><h1>Chart of Accounts</h1><p className="muted">The buckets your money moves between.</p></div><Dialog.Root open={open} onOpenChange={setOpen}><Dialog.Trigger asChild><ActionButton type="button" disabled={endpointUsesMock('accountCreate')} title="Account creation is not available yet.">Add account</ActionButton></Dialog.Trigger><Dialog.Portal><Dialog.Overlay className="support-dialog-overlay" /><Dialog.Content className="support-dialog"><Dialog.Title>Add account</Dialog.Title><Dialog.Description>Use this for another bank account or card, so you can import its CSV.</Dialog.Description><form onSubmit={addAccount} className="support-form"><label>Code<input name="code" required maxLength={10} /></label><label>Name<input name="name" required /></label><label>Type<select name="type"><option value="asset">Asset (bank account)</option><option value="liability">Liability (credit card)</option></select></label>{error && <p role="alert" className="form-error">{error}</p>}<div className="support-actions"><Dialog.Close asChild><ActionButton type="button">Cancel</ActionButton></Dialog.Close><ActionButton type="submit" disabled={busy}>{busy ? 'Adding…' : 'Add account'}</ActionButton></div></form></Dialog.Content></Dialog.Portal></Dialog.Root></header>
    <SampleNotice endpoint="chart" /><p className="muted">Account balances are placeholders while accounting calculations are pending.</p>{endpointUsesMock('accountCreate') && <p className="muted">Adding bank accounts is not available yet. Existing accounts can be used for imports.</p>}<CustomerState loading={chart.loading} error={chart.error} retry={chart.reload} />
    {chart.data && <><p className="muted">{chart.data.period.from} to {chart.data.period.to}</p><section className="support-metrics"><div className="card"><span>Accounts</span><strong>{chart.data.account_count}</strong></div><div className="card"><span>Revenue</span><strong>{money(chart.data.revenue_cents)}</strong></div><div className="card"><span>Expenses</span><strong>{money(chart.data.expenses_cents)}</strong></div></section>{chart.data.groups.length === 0 ? <section className="card support-empty"><h2>No accounts yet</h2><p>Add a bank account or card to get started.</p></section> : chart.data.groups.map(group => <section className="card support-account-group" key={group.type}><div className="support-actions"><div><h2>{groupNames[group.type]}</h2><p className="muted">{groupHints[group.type]}</p></div><strong>{money(group.total_cents)}</strong></div><div className="support-account-list">{group.accounts.length === 0 ? <p className="muted">No accounts in this group.</p> : group.accounts.map(account => <div key={account.id} className="support-account-row"><span className="muted">{account.code}</span><div><strong>{account.name}</strong><small className="muted">{account.is_system ? 'System account' : 'Custom account'} · {account.is_active ? 'Active' : 'Inactive'}</small></div><span>{money(account.balance_cents)}</span></div>)}</div></section>)}<p className="muted">Deductible expenses — costs included in your tax estimate: {chart.data.deductible_expenses_cents === null ? 'Not available yet' : money(chart.data.deductible_expenses_cents)}</p></>}
  </div>;
}
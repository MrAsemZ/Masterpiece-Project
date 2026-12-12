import { useState } from 'react';
import { Link } from 'react-router-dom';
import * as Dialog from '@radix-ui/react-dialog';
import { appRequest } from './client';
import { endpointUsesMock } from './mockConfig';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import { useCustomer } from './useCustomer';
import './support-pages.css';

const groupNames = { asset: 'Assets', liability: 'Liabilities', equity: 'Equity', income: 'Income', expense: 'Expenses' };
const groupHints = { asset: 'Money and things the business owns.', liability: 'Money the business owes.', equity: "The owner's share of the business.", income: 'Money earned by the business.', expense: 'Costs of running the business.' };

function AccountDirectory({ chart }) {
  const [search, setSearch] = useState('');
  const [type, setType] = useState('');
  const needle = search.trim().toLowerCase();
  const groups = chart.groups.filter(group => !type || group.type === type)
    .map(group => ({ ...group, accounts: group.accounts.filter(account =>
      (account.code + ' ' + account.name).toLowerCase().includes(needle)) }))
    .filter(group => !needle || group.accounts.length);
  if (!chart.groups.length) return <section className="card support-empty"><h2>No accounts yet</h2><p>Your bookkeeping accounts will appear here.</p></section>;
  return <div className="account-directory">
    <aside className="account-types"><h2>Accounts by type</h2><button type="button" aria-pressed={!type} onClick={()=>setType('')}>All accounts <strong>{chart.account_count}</strong></button>
      {chart.groups.map(group => <button key={group.type} type="button" aria-pressed={type === group.type} onClick={()=>setType(group.type)}>
        <span>{groupNames[group.type]}</span><b>{group.accounts.length}</b><span aria-hidden="true" className="account-size"><i style={{width:(100 * group.accounts.length / Math.max(1, chart.account_count))+'%'}}/></span>
      </button>)}</aside>
    <section className="account-register" aria-label="Account directory">
      <label className="account-search">Find an account<input type="search" value={search} placeholder="Account name or code" onChange={e=>setSearch(e.target.value)}/></label>
      {!groups.length && <p role="status">No accounts match “{search}”.</p>}
      {groups.map(group=><details key={group.type + (needle ? '-search' : '')} open className="card support-account-group">
        <summary className="account-summary"><div><h2>{groupNames[group.type]}</h2><p className="muted">{groupHints[group.type]}</p></div>
          <strong>{needle ? group.accounts.length + ' matching' : money(group.total_cents)}</strong></summary>
        <div className="support-account-list">{!group.accounts.length && <p>No accounts in this group.</p>}
          {group.accounts.map(account=><div key={account.id} className="support-account-row">
            <span className="muted">{account.code}</span><div><strong>{account.name}</strong><small className="muted">{account.is_system ? 'System account' : 'Custom account'} · {account.is_active ? 'Active' : 'Inactive'}</small></div><span>{money(account.balance_cents)}</span>
          </div>)}</div>
      </details>)}
    </section>
  </div>;
}

export default function AccountsPage() {
  const chart = useAppData('chart');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const through = chart.data?.period.to < today ? chart.data.period.to : today;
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
  return <div className="support-page"><header className="page-title"><div><h1>Chart of Accounts</h1><p className="muted">Approved activity by account.</p></div><Dialog.Root open={open} onOpenChange={setOpen}><Dialog.Trigger asChild><ActionButton type="button" disabled={endpointUsesMock('accountCreate')} title={endpointUsesMock('accountCreate') ? 'Account creation is not available yet.' : undefined}>Add account</ActionButton></Dialog.Trigger><Dialog.Portal><Dialog.Overlay className="support-dialog-overlay" /><Dialog.Content className="support-dialog"><Dialog.Title>Add account</Dialog.Title><Dialog.Description>Use this for another bank account or card, so you can import its CSV.</Dialog.Description><form onSubmit={addAccount} className="support-form"><label>Code<input name="code" required maxLength={10} /></label><label>Name<input name="name" required /></label><label>Type<select name="type"><option value="asset">Asset (bank account)</option><option value="liability">Liability (credit card)</option></select></label>{error && <p role="alert" className="form-error">{error}</p>}<div className="support-actions"><Dialog.Close asChild><ActionButton type="button">Cancel</ActionButton></Dialog.Close><ActionButton type="submit" disabled={busy}>{busy ? 'Adding…' : 'Add account'}</ActionButton></div></form></Dialog.Content></Dialog.Portal></Dialog.Root></header>
    <SampleNotice endpoint="chart" />{endpointUsesMock('accountCreate') && <p className="muted">Existing bookkeeping accounts are available for imports.</p>}<CustomerState loading={chart.loading} error={chart.error} retry={chart.reload} />
    {chart.data && <>
      <p className="muted">Income and expenses cover {chart.data.period.from} through {through} (UTC). Assets, liabilities and equity include earlier recorded activity. Opening bank balances are unknown.</p>
      <section className="support-metrics">
        <div className="card"><span>Accounts</span><strong>{chart.data.account_count}</strong></div>
        <div className="card"><span>Revenue</span><strong>{money(chart.data.revenue_cents)}</strong></div>
        <div className="card"><span>Expenses</span><strong>{money(chart.data.expenses_cents)}</strong></div>
      </section>
      <AccountDirectory chart={chart.data} />
      <p>Book expenses include the full cost. <Link to="/app/tax-estimate?year=2026">See how deductions work in the 2026 federal preview</Link>.</p>
    </>}
  </div>;
}

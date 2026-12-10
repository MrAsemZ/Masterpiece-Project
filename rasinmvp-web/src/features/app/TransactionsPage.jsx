import MerchantRuleButton from './MerchantRuleButton';
import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ActionButton, CustomerState, SampleNotice } from './shared';
import { money, useAppData } from './data';
import { useCustomer } from './useCustomer';
import './import-review.css';

export default function TransactionsPage() {
  const { readOnly, reason } = useCustomer();
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('q') || '');
  const query = Object.fromEntries(params.entries());
  const result = useAppData('transactions', query);
  function update(key, value) { if (readOnly) return; const next = new URLSearchParams(params); if (value) next.set(key, value); else next.delete(key); if (key !== 'page') next.delete('page'); setParams(next); }
  function submit(event) { event.preventDefault(); update('q', search); }
  return <section className="ir-page"><header><p className="ir-eyebrow">YOUR TRANSACTION RECORD</p><h1>Transactions</h1><p>Imported transactions, with their categories and review status.</p></header><SampleNotice endpoint="transactions" /><form className="ir-filters" onSubmit={submit}><label>Search transactions<input disabled={readOnly} title={readOnly ? reason : undefined} type="search" value={search} onChange={e => setSearch(e.target.value)} placeholder="Description or merchant" /></label><ActionButton type="submit">Search</ActionButton><label>Status<select disabled={readOnly} title={readOnly ? reason : undefined} value={params.get('status') || ''} onChange={e => update('status', e.target.value)}><option value="">All statuses</option><option value="pending">Pending review</option><option value="approved">Approved</option></select></label></form>
    <CustomerState loading={result.loading} error={result.error} retry={result.reload} />
    {result.data && (result.data.data.length === 0 ? <div className="ir-card ir-empty"><h2>{params.size ? 'No matching transactions' : 'No transactions yet'}</h2><p>{params.size ? 'Try another search or status.' : 'Imported transactions appear here, with their status.'}</p><Link to="/app/import">Import transactions</Link></div> : <><div className="ir-card ir-table-wrap"><table className="ir-table"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Status</th><th>Merchant rule</th><th className="ir-money">Amount</th></tr></thead><tbody>{result.data.data.map(item => <tr key={item.id}><td data-label="Date">{item.transacted_at}</td><td data-label="Description"><strong>{item.merchant || item.description}</strong>{item.merchant && <span className="ir-muted ir-block">{item.description}</span>}</td><td data-label="Category">{item.category?.name || 'Uncategorized'}</td><td data-label="Status"><span className={`ir-status ${item.status}`}>{item.status === 'approved' ? '✓ Approved' : '○ Pending review'}</span></td><td data-label="Merchant rule"><MerchantRuleButton transaction={item} /></td><td data-label="Amount" className="ir-money">{money(item.amount_cents)}</td></tr>)}</tbody></table></div><nav aria-label="Transaction pages" className="ir-pagination"><ActionButton disabled={result.data.current_page <= 1} onClick={() => update('page', String(result.data.current_page - 1))}>Previous</ActionButton><span>Page {result.data.current_page} of {result.data.last_page}</span><ActionButton disabled={result.data.current_page >= result.data.last_page} onClick={() => update('page', String(result.data.current_page + 1))}>Next</ActionButton></nav></>)}
  </section>;
}
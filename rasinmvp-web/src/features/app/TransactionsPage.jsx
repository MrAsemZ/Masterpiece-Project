import { Link, useSearchParams } from 'react-router-dom';
import { Button } from '../../components/ui';
import MerchantRuleButton from './MerchantRuleButton';
import { CustomerState } from './shared';
import { money, useAppData } from './data';
import './import-review.css';

function Filters({ params, update }) {
  const categories = useAppData('categories');
  function submit(event) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget));
    update({ ...values, q: values.q.trim(), page: '' });
  }
  return <>
    <form className="ir-filters" onSubmit={submit}>
      <label>Search transactions
        <input type="search" name="q" defaultValue={params.get('q') || ''} maxLength={255} placeholder="Description or merchant" />
      </label>
      <Button type="submit">Search</Button>
      <label>Status
        <select value={params.get('status') || ''} onChange={event => update({ status: event.target.value, page: '' })}>
          <option value="">All statuses</option><option value="pending">Pending review</option><option value="approved">Approved</option>
        </select>
      </label>
      <label>Sort by
        <select value={params.get('sort') || 'transacted_at'} onChange={event => update({ sort: event.target.value, page: '' })}>
          <option value="transacted_at">Date</option><option value="amount_cents">Amount</option><option value="description">Description</option>
        </select>
      </label>
      <label>Order
        <select value={params.get('direction') || 'desc'} onChange={event => update({ direction: event.target.value, page: '' })}>
          <option value="desc">Descending</option><option value="asc">Ascending</option>
        </select>
      </label>
      <details className="transaction-range" open={['from', 'to', 'category_id'].some(key => params.has(key))}>
        <summary>Category and dates</summary>
        <div className="ir-filters">
          <label>Category
            <select name="category_id" key={categories.data ? 'ready' : 'loading'} defaultValue={params.get('category_id') || ''} disabled={!categories.data}>
              <option value="">All categories</option><option value="uncategorized">Uncategorized</option>
              {categories.data?.data.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select>
          </label>
          <label>From<input type="date" name="from" defaultValue={params.get('from') || ''} /></label>
          <label>To<input type="date" name="to" defaultValue={params.get('to') || ''} /></label>
          <Button type="submit">Apply filters</Button>
        </div>
        {categories.error && <Button type="button" onClick={() => void categories.reload()}>Retry categories</Button>}
      </details>
    </form>
    {!!params.size && <div className="ir-actions">
      {params.has('import_batch_id') && <span>Showing one import</span>}
      {params.has('account_id') && <span>Showing one account</span>}
      <Link to="/app/transactions">Clear all filters</Link>
    </div>}
  </>;
}

export default function TransactionsPage() {
  const [params, setParams] = useSearchParams();
  const result = useAppData('transactions', Object.fromEntries(params));
  const page = result.data;
  function update(changes) {
    const next = new URLSearchParams(params);
    for (const [key, value] of Object.entries(changes)) {
      if (value) next.set(key, String(value));
      else next.delete(key);
    }
    setParams(next);
  }
  return <section className="ir-page">
    <header><h1>Transactions</h1><p>Imported transactions, categories and review status.</p></header>
    <Filters key={params.get('q') + '/' + params.get('from') + '/' + params.get('to') + '/' + params.get('category_id')} params={params} update={update} />
    <CustomerState loading={result.loading} error={result.error} retry={result.reload} />
    {page && <p role="status" className="ir-muted">{page.total} {page.total === 1 ? 'transaction' : 'transactions'}</p>}
    {page && (page.data.length === 0 ? <div className="ir-card ir-empty">
      <h2>{params.size ? 'No matching transactions' : 'No transactions yet'}</h2>
      {params.size ? <p>Try a different search or clear the filters.</p> : <Link to="/app/import">Import transactions</Link>}
    </div> : <>
      <div className="ir-card ir-table-wrap"><table className="ir-table"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Status</th><th>Merchant rule</th><th className="ir-money">Amount</th></tr></thead><tbody>{page.data.map(item => 
        <tr key={item.id}>
          <td data-label="Date">{item.transacted_at}</td>
          <td data-label="Description"><strong>{item.merchant || item.description}</strong>{item.merchant && item.merchant !== item.description && <span className="ir-muted ir-block">{item.description}</span>}</td>
          <td data-label="Category">{item.category?.name || 'Uncategorized'}</td>
          <td data-label="Status"><span className={`ir-status ${item.status}`}>{item.status === 'approved' ? '✓ Approved' : '○ Pending review'}</span></td>
          <td data-label="Merchant rule"><MerchantRuleButton transaction={item} /></td>
          <td data-label="Amount" className="ir-money">{money(item.amount_cents)}</td>
        </tr>)}
      </tbody></table></div>
      {page.last_page > 1 && <nav aria-label="Transaction pages" className="ir-pagination">
        <Button disabled={page.current_page <= 1} onClick={() => update({ page: page.current_page - 1 })}>Previous</Button>
        <span>Page {page.current_page} of {page.last_page}</span>
        <Button disabled={page.current_page >= page.last_page} onClick={() => update({ page: page.current_page + 1 })}>Next</Button>
      </nav>}
    </>)}
  </section>;
}

import { useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Check, ChevronDown, Clock3, SlidersHorizontal, X } from 'lucide-react';
import { Button } from '../../components/ui';
import { bankConnectionLabel } from './bankConnectionLabel';
import { categoryAccountLabel } from './accountPaths';
import MerchantRuleButton from './MerchantRuleButton';
import { CustomerState, SampleNotice } from './shared';
import { pollSuggestions, suggestionLabel, suggestionOriginLabel } from './suggestions';
import { money, useAppData, usePagedData } from './data';
import { useAccountPaths } from './useAccountPaths';
import './import-review.css';
import './history.css';

const filterLabels = {
  posting: 'Journal entry', bank_connection_id: 'Bank', bank_attention: 'Bank changes', q: 'Search', status: 'Status', account_id: 'Account', ledger_account_id: 'Posted to account', import_batch_id: 'Import',
  category_id: 'Category', from: 'From', to: 'To',
};

function AppliedFilters({ params, update, categories, connections, pathFor }) {
  function filterValue(key, value) {
    if (key === 'category_id') {
      if (value === 'uncategorized') return 'Uncategorized';
      const category = categories?.data.find(item => String(item.id) === value);
      return category ? categoryAccountLabel(category, pathFor) : '#' + value;
    }
    if (key === 'status') return value === 'approved' ? 'Approved' : value === 'pending' ? 'Pending review' : value;
    if (key === 'bank_connection_id' || key === 'bank_attention') {
      return bankConnectionLabel(connections?.data.find(item => String(item.id) === value));
    }
    if (key === 'ledger_account_id' || key === 'account_id') return pathFor(Number(value)) ?? '#' + value;
    if (key === 'import_batch_id') return '#' + value;
    return value;
  }

  return <div className="history-active" role="group" aria-label="Applied filters">
    {Object.entries(filterLabels).map(([key, label]) => {
      const value = params.get(key);
      if (!value) return null;
      const text = label + ' · ' + filterValue(key, value);
      return <button type="button" key={key} aria-label={'Remove ' + text} onClick={() => update({ [key]: '', page: '' })}>
        <span>{text}</span><X size={14} aria-hidden="true"/>
      </button>;
    })}
    <Link to="/app/transactions">Clear all filters</Link>
  </div>;
}

function Filters({ params, update, pathFor }) {
  const categories = useAppData('categories');
  const connections = useAppData('bankConnections', undefined, {
    enabled: params.has('bank_connection_id') || params.has('bank_attention'),
  });
  const applied = {
    q: params.get('q') || '',
    category_id: params.get('category_id') || '',
    from: params.get('from') || '',
    to: params.get('to') || '',
  };
  const filterKey = JSON.stringify(applied);
  const [form, setForm] = useState(() => ({ key: filterKey, values: applied }));
  const fields = form.key === filterKey ? form.values : applied;
  if (form.key !== filterKey) setForm({ key: filterKey, values: applied });

  function change(event) {
    const { name, value } = event.target;
    setForm({ key: filterKey, values: { ...fields, [name]: value } });
  }

  function submit(event) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget));
    update({ ...values, q: values.q.trim(), page: '' });
  }
  return <>
    <form className="history-filters" onSubmit={submit}>
      <label>Search transactions
        <input type="search" name="q" value={fields.q} onChange={change} maxLength={255} placeholder="Description or merchant" />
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
      <details className="history-range">
        <summary><SlidersHorizontal size={16} aria-hidden="true"/>Category and dates<ChevronDown size={16} aria-hidden="true"/></summary>
        <div>
          <label>Category
            <select name="category_id" value={fields.category_id} onChange={change} disabled={!categories.data}>
              <option value="">All categories</option><option value="uncategorized">Uncategorized</option>
              {categories.data?.data.map(item => <option key={item.id} value={item.id}>{categoryAccountLabel(item, pathFor)}</option>)}
            </select>
          </label>
          <label>From<input type="date" name="from" value={fields.from} onChange={change} /></label>
          <label>To<input type="date" name="to" value={fields.to} onChange={change} /></label>
          <Button type="submit">Apply filters</Button>
        </div>
        {categories.error && <Button type="button" onClick={() => void categories.reload()}>Retry categories</Button>}
      </details>
    </form>
    {Object.keys(filterLabels).some(key => params.has(key)) &&
      <AppliedFilters params={params} update={update} categories={categories.data} connections={connections.data} pathFor={pathFor} />}
  </>;
}

function PostedAccount({ transaction, accounts, activeAccount }) {
  const id = transaction.posted_account_id;
  const path = accounts.pathFor(id);

  return <div className="history-posted">
    <small>Posted to</small>
    {path ? (String(id) === activeAccount ? <span>{path}</span>
      : <Link to={`/app/transactions?ledger_account_id=${id}`}>{path}</Link>)
      : <span>{id && accounts.loading ? 'Loading account…' : 'Account unavailable'}</span>}
  </div>;
}

export default function TransactionsPage() {
  const [params, setParams] = useSearchParams();
  const results = useRef(null);
  const accounts = useAccountPaths();
  const bankHistory = params.has('bank_connection_id');
  const result = usePagedData('transactions', Object.fromEntries(params), {
    refetchInterval: pollSuggestions,
    refetchOnMount: bankHistory ? 'always' : true,
  });
  const inspecting = params.get('posting') === 'missing';
  const changing = result.changing;
  const requested = Number(params.get('page') || 1);
  const page = result.data;
  const pageFailed = !!result.error && !!page && requested !== page.current_page;
  const filtered = Object.keys(filterLabels).some(key => params.has(key));
  const bankOnly = bankHistory && !Object.keys(filterLabels).some(key => key !== 'bank_connection_id' && params.has(key));
  const beyondEnd = Number(params.get('page')) > 1;
  function update(changes) {
    const next = new URLSearchParams(params);
    for (const [key, value] of Object.entries(changes)) {
      if (value) next.set(key, String(value));
      else next.delete(key);
    }
    setParams(next);
  }
  function retry() {
    results.current?.focus({ preventScroll: true });
    void result.reload();
  }
  return <section className="ir-page transaction-history">
    <header><h1>Transactions</h1><p>Transaction history · Imported amounts, categories and review status.</p></header>
    <div className="ir-actions"><Link to="/app/rules">Manage rules</Link></div>
    {(bankHistory || params.has('bank_attention')) && <div className="ir-actions">
      <Link to="/app/bank-connections">Back to Bank connections</Link>
      <Button type="button" disabled={result.isFetching} onClick={() => void result.reload()}>Refresh transactions</Button>
    </div>}
    {params.has('ledger_account_id') && <Link to="/app/accounts">Back to Chart of Accounts</Link>}
    {inspecting && <p>These approvals have no journal entry. Use the transaction numbers when asking for help. Do not import them again.</p>}
    <SampleNotice endpoint="transactions"/>
    <Filters params={params} update={update} pathFor={accounts.pathFor} />
    {accounts.error && <Button type="button" onClick={() => void accounts.reload()}>Retry account names</Button>}
    <CustomerState loading={result.loading} error={result.error} retry={retry} />
    {page && <p role="status" className="history-count">{page.total} {page.total === 1 ? 'transaction' : 'transactions'}
      {changing ? ' · Loading page ' + requested + '…' : result.error ? ' · Showing previous results' : ''}</p>}
    {page && (page.data.length === 0 ? <div className="ir-card ir-empty">
      <h2>{beyondEnd ? 'No transactions on this page' : bankOnly ? 'No transactions from this bank yet' : filtered ? 'No matching transactions' : 'No transactions yet'}</h2>
      {beyondEnd ? <Button onClick={() => update({ page: '' })}>First page</Button> :
        bankOnly ? <><p>Refresh this list after the bank check finishes.</p><Link to="/app/transactions">View all transactions</Link></> :
          filtered ? <><p>Try a different search or clear the filters.</p><Link to="/app/transactions">View all transactions</Link></> :
          <Link to="/app/import">Import transactions</Link>}
    </div> : <>
      <div ref={results} className="ir-card ir-table-wrap" tabIndex={0} role="region" aria-label="Transaction results" aria-busy={changing}><table className="ir-table"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Status</th><th>Rule</th><th className="ir-money">Amount</th></tr></thead><tbody>{page.data.map(item => 
        <tr key={item.id}>
          <td data-label="Date">{item.transacted_at}{inspecting && <small className="ir-block">Transaction #{item.id}</small>}</td>
          <td data-label="Description"><strong>{item.merchant || item.description}</strong>{item.merchant && item.merchant !== item.description && <span className="ir-muted ir-block">{item.description}</span>}</td>
          <td data-label="Category"><div className="history-category">
            {item.category?.name ?? (item.status === 'approved' ? 'Uncategorized' : item.suggestion?.category ? 'Awaiting approval' : suggestionLabel(item.suggestion_state))}
            {item.status === 'approved' && <PostedAccount transaction={item} accounts={accounts} activeAccount={params.get('ledger_account_id')} />}
            {item.status === 'pending' && item.suggestion?.category && <details className="history-suggestion">
              <summary>{suggestionOriginLabel(item.suggestion)} · {item.suggestion.category.name} · {item.suggestion.confidence}%</summary>
              <span>{item.suggestion.reason}</span>
            </details>}
            {item.possible_overlap && !item.review_resolution && <small className="ir-block">Possible duplicate · review individually</small>}
          </div></td>
          <td data-label="Status">{item.removed && <strong className="ir-block">Removed by bank</strong>}{item.needs_attention && <strong className="ir-block">Bank change · needs review</strong>}<span className={`ir-status ${item.status}`}>{item.status === 'approved' ? <><Check size={14} aria-hidden="true"/> {item.refund_of_transaction_id ? 'Refund recorded' : item.auto_approval ? 'Approved by rule' : 'Approved'}</> : <><Clock3 size={14} aria-hidden="true"/> {item.review_resolution === 'duplicate' ? 'Duplicate excluded'
            : item.review_resolution === 'matched' ? 'Matched to existing entry' : item.review_resolution === 'zero_amount' ? 'Zero amount excluded'
              : item.review_resolution === 'reconciliation' ? 'Needs reconciliation' : 'Pending review'}</>}</span>
            {item.auto_approval && <small className="ir-block">{['meals', 'ai_category'].includes(item.auto_approval.kind) ? 'AI confidence rule' : 'Exact-match rule'}</small>}</td>
          <td data-label="Rule">{inspecting ? 'Read-only' : <MerchantRuleButton transaction={item} disabled={changing || !!result.error} />}</td>
          <td data-label="Amount" className="ir-money">{money(item.amount_cents)}</td>
        </tr>)}
      </tbody></table></div>
      {page.last_page > 1 && <nav aria-label="Transaction pages" className="ir-pagination">
        <Button aria-disabled={changing || pageFailed || page.current_page <= 1} onClick={() => !changing && !pageFailed && page.current_page > 1 && update({ page: page.current_page - 1 })}>Previous</Button>
        <span role="status">{changing ? 'Loading page ' + requested + '…' : pageFailed
          ? 'Page ' + requested + ' could not load. Showing page ' + page.current_page + '.'
          : 'Page ' + page.current_page + ' of ' + page.last_page}</span>
        <Button aria-disabled={changing || pageFailed || page.current_page >= page.last_page} onClick={() => !changing && !pageFailed && page.current_page < page.last_page && update({ page: page.current_page + 1 })}>Next</Button>
      </nav>}
    </>)}
  </section>;
}

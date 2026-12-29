import { useState } from 'react';
import { Button } from '../../components/ui';
import { useAppData } from './data';

const issues = {
  missing: ['Missing journal entries', 'Ask support to check the approval history. Include the transaction number and date.'],
  multiple: ['Multiple entries for one transaction', 'Ask support to compare the entries for each transaction.'],
  unmatched: ['Entries without a matching approval and date', 'Ask support to check the source and posting date.'],
  line_count_errors: ['Entries without exactly two lines', 'Ask support to check the lines for these journal entries.'],
  bank_changes: ['Changes from the bank', 'Compare these transactions with your bank statement before relying on totals.'],
};

function Reference({ row }) {
  const label = (row.type === 'entry' ? 'Journal entry' : 'Transaction') + ' #' + row.id;
  const source = row.source === 'bank' ? 'Bank feed' : row.source === 'import' ? 'Import' : 'Other source';
  const details = row.type === 'transaction' && [
    source, row.removed && 'Removed by bank', !row.category_selected && 'No category selected',
  ].filter(Boolean).join(' · ');

  return <li aria-label={[label, row.date, details].filter(Boolean).join(', ')}>
    <strong>{label}</strong>
    <time dateTime={row.date}>{row.date}</time>
    {details && <span>{details}</span>}
  </li>;
}

function ReferenceList({ scope, issue }) {
  const [page, setPage] = useState(1);
  const { data, error, isFetching, reload } = useAppData('bookStatus', { scope, issue, page }, { staleTime: 0 });

  return <div className="book-references" aria-busy={isFetching}>
    <p>{issues[issue][1]}</p>
    {error ? <div role="alert">Could not load references. <Button type="button" onClick={() => void reload()}>Try again</Button></div>
      : isFetching || !data ? <p role="status">Checking references…</p>
        : <>
          <p role="status">{data.total} {data.total === 1 ? 'record' : 'records'} · {scope === 'year' ? data.from + ' through ' : 'All dates through '}{data.through}</p>
          {data.data.length ? <ul>{data.data.map(row => <Reference key={row.id} row={row} />)}</ul> : <p>No records on this page. Refresh books to check the report again.</p>}
        </>}
    {(page > 1 || data?.last_page > 1) && <nav aria-label="Journal reference pages">
      <Button type="button" aria-disabled={isFetching || page === 1} onClick={() => !isFetching && page > 1 && setPage(page - 1)}>Previous</Button>
      <span>Page {page}</span>
      <Button type="button" aria-disabled={isFetching || !data || page >= data.last_page} onClick={() => !isFetching && data && page < data.last_page && setPage(page + 1)}>Next</Button>
    </nav>}
  </div>;
}

export default function BookReferences({ scope, counts }) {
  const [selected, setSelected] = useState(null);
  const available = Object.keys(issues).filter(key => counts[key] > 0);
  if (!available.length) return <p>These checks found no matching records. The report still needs a journal review.</p>;

  return <section className="book-inspection" aria-label="Journal inspection">
    {available.map(key => <div key={key}>
      <Button type="button" aria-expanded={selected === key}
        onClick={() => setSelected(selected === key ? null : key)}>
        {selected === key ? 'Hide references' : 'Inspect journal'} · {issues[key][0]} ({counts[key]})
      </Button>
      {selected === key && <ReferenceList scope={scope} issue={key} />}
    </div>)}
  </section>;
}

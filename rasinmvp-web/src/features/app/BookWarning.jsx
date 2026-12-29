import { Link } from 'react-router-dom';
import { Button } from '../../components/ui';
import { useAppData } from './data';
import BookReferences from './BookReferences';
import './book-warning.css';

export default function BookWarning({ error, retry, scope }) {
  const conflict = error.status === 409;
  const { data: summary, reload, isFetching, error: statusError } = useAppData('bookStatus', { scope }, {
    enabled: conflict,
    staleTime: 0,
    refetchOnWindowFocus: false,
  });
  const data = conflict && !statusError ? summary : null;
  const missing = data?.missing;
  const range = data && new URLSearchParams({ posting: 'missing', from: data.from, to: data.through });
  return <section className="book-warning" aria-label="Report status">
    <h2>{scope === 'all' ? 'Balances unavailable' : 'Totals unavailable'}</h2>
    <p role="alert">{error.message}</p>
    {conflict && statusError && <p role="alert">Could not check the journal. Refresh books to retry.</p>}
    {missing > 0 && <div className="book-checks">
      <Link to={'/app/transactions?' + range}>{missing} approved {missing === 1 ? 'transaction has' : 'transactions have'} no journal entry</Link>
    </div>}
    {data && !isFetching && <BookReferences scope={scope} counts={data} />}
    {conflict && <p>Ask for a journal review before relying on these figures. Do not import the same purchases again.</p>}
    <div><Button type="button" disabled={isFetching} onClick={() => {
      if (conflict) void reload();
      void retry();
    }}>Refresh books</Button>
      <Link to="/app/help">Get help</Link>
      <Link to="/app/transactions?status=approved">Approved activity</Link>
    </div>
  </section>;
}

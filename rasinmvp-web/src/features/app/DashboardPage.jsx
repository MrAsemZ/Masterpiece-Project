import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, FileUp, Landmark, ListChecks, NotebookText } from 'lucide-react';
import { Button } from '../../components/ui';
import { useAuth } from '../auth/useAuth';
import { CustomerState, SampleNotice } from './shared';
import BookWarning from './BookWarning';
import BooksOverview from './BooksOverview';
import { useAppData } from './data';
import './dashboard-auth.css';
import './books.css';

const syncDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });

function GettingStarted({ imported }) {
  const { data, loading, error, reload } = useAppData('bankConnections');
  const connections = data?.data ?? [];
  const repair = connections.some(item => item.status === 'reconnect_required');
  const pending = connections.some(item => item.status === 'pending');
  const connected = connections.some(item => item.status === 'connected');
  const synced = connections.map(item => new Date(item.last_synced_at || '').getTime()).filter(Number.isFinite);
  const last = synced.length ? new Date(Math.max(...synced)) : null;

  let status = 'Connect a bank to sync your transactions, or upload a bank statement as a CSV.';
  if (loading) status = 'Checking your bank connections…';
  else if (error) status = 'Couldn’t refresh your bank connections.';
  else if (repair) status = 'A bank needs authorization again. You can upload a CSV while you wait.';
  else if (pending) status = 'Bank linked. Waiting for the first sync to finish.';
  else if (imported) status = 'Your first import is complete. Check your transaction history.';
  else if (connected) status = 'Bank connected. No transactions have come through yet. Check your sync or upload a CSV.';

  return <section className="books-start">
    <div className="books-start-first">
      <Landmark size={28} aria-hidden="true"/>
      <h2>Bring in your transactions</h2>
      <p role="status">{status}</p>
      {last && <p className="muted">Last successful sync · <time dateTime={last.toISOString()}>{syncDate.format(last)}</time></p>}
      <div>
        <Link className="button button-primary" to="/app/bank-connections">
          {connections.length ? 'Manage bank connections' : 'Connect bank'} <ArrowRight size={16} aria-hidden="true"/>
        </Link>
        <Link className="button button-secondary" to="/app/import"><FileUp size={16} aria-hidden="true"/> Upload a CSV</Link>
        {error && <Button type="button" onClick={() => void reload()}>Retry connections</Button>}
      </div>
    </div>
    <div className="books-next">
      <h2>What happens next</h2>
      <div><ListChecks size={20} aria-hidden="true"/>
        <div><h3>Review suggestions</h3>
          <p>Choose a category for each transaction before you approve it.</p>
          {imported && <Link to="/app/transactions">View transactions</Link>}
        </div>
      </div>
      <div><NotebookText size={20} aria-hidden="true"/>
        <div><h3>See your books</h3>
          <p>Approved transactions appear here with your revenue, expenses and net profit.</p>
        </div>
      </div>
      <Link to="/app/help">How Rasin works <ArrowRight size={15} aria-hidden="true"/></Link>
    </div>
  </section>;
}

export default function DashboardPage() {
  const { auth } = useAuth();
  const { data, loading, error, reload } = useAppData('dashboard');
  const [today] = useState(() => new Date().toISOString().slice(0, 10));
  const through = data?.period.to < today ? data.period.to : today;
  const newCustomer = !error && data?.state === 'new';
  return <div className="customer-ledger-page customer-books">
    <header className="page-title dashboard-masthead">
      <div><h1>{newCustomer ? `Welcome to Rasin${auth?.user.name ? `, ${auth.user.name}` : ''}` : 'Your books'}</h1>
        {data && !error && <p className="muted">{newCustomer ? "Let’s get your books started." : <>
          Approved activity · <time dateTime={data.period.from}>{data.period.from}</time> through <time dateTime={through}>{through}</time> (UTC)
        </>}</p>}
      </div>
      {(data || error) && !newCustomer && <Link className="button button-secondary dashboard-link" to="/app/bank-connections"><Landmark size={16} aria-hidden="true"/> Bank connections</Link>}
    </header>
    <SampleNotice endpoint="dashboard"/>
    <CustomerState loading={loading}/>
    {error && <><BookWarning scope="year" error={error} retry={reload} />
      <BooksOverview data={null} through={through}/></>}
    {!error && data && (newCustomer ? <GettingStarted imported={data.onboarding.first_import}/> : <BooksOverview data={data} through={through}/>)}
  </div>;
}

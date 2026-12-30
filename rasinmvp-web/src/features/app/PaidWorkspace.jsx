import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Button } from '../../components/ui';
import { useAppData } from './data';
import { PaidAccessContext } from './PaidAccessContext';

const paidPages = new Set([
  '/app/bank-connections', '/app/import', '/app/review', '/app/transactions', '/app/rules', '/app/purchase-rules',
  '/app/accounts', '/app/chart-of-accounts', '/app/assistant', '/app/tax', '/app/tax-estimate',
]);

export default function PaidWorkspace({ pathname, search, children }) {
  const { data, error, reload } = useAppData('paidAccess', undefined, {
    refetchOnMount: 'always', refetchOnWindowFocus: 'always', refetchInterval: 15000,
  });
  const [expiredCheck, setExpiredCheck] = useState(null);
  const [blockedCheck, setBlockedCheck] = useState(null);
  const state = error ? 'unavailable' : data?.state === 'active' && data.checked_at === expiredCheck ? 'expired'
    : data?.state === 'active' && data.checked_at === blockedCheck ? 'locked' : data?.state ?? 'loading';

  useEffect(() => {
    const denied = () => { setBlockedCheck(data?.checked_at); void reload(); };
    window.addEventListener('paid-access-denied', denied);
    return () => window.removeEventListener('paid-access-denied', denied);
  }, [data?.checked_at, reload]);

  useEffect(() => {
    if (data?.state !== 'active' || !data.paid_until) return;
    const remaining = Date.parse(data.paid_until) - Date.parse(data.checked_at);
    const deadline = performance.now() + remaining;
    let timer;
    function check() {
      const delay = deadline - performance.now();
      if (delay > 0) timer = window.setTimeout(check, Math.min(delay, 2_000_000_000));
      else { setExpiredCheck(data.checked_at); void reload(); }
    }
    check();
    return () => window.clearTimeout(timer);
  }, [data, reload]);

  const reason = state === 'loading' ? 'Checking subscription access…'
    : state === 'unavailable' ? 'Subscription status is unavailable right now.'
      : state === 'expired' ? 'Your paid period ended. Renew to use bookkeeping features.'
        : 'Subscribe to unlock imports, AI suggestions, and transaction review actions.';
  const page = pathname.toLowerCase().replace(/\/+$/, '');
  const restricted = paidPages.has(page);
  const checkoutReturn = page === '/app/profile' && new URLSearchParams(search).get('billing') === 'success';

  return <PaidAccessContext.Provider value={{ state, restricted, reason, reload }}>
    {state !== 'active' && !checkoutReturn && <aside className="workspace-paid-notice" id="workspace-paid-notice" aria-label="Bookkeeping access">
      <p role="status">{reason}</p>
      {state === 'unavailable' ? <Button type="button" onClick={() => void reload()}>Refresh access</Button>
        : state !== 'loading' && <Link className="button button-secondary" to="/app/profile#billing">
          {state === 'expired' ? 'Renew subscription' : 'See subscription plans'}</Link>}
    </aside>}
    {children}
  </PaidAccessContext.Provider>;
}

import { useState } from 'react';
import { ReceiptText } from 'lucide-react';
import { Button } from '../../components/ui';
import { appRequest } from './client';
import { money, useAppData } from './data';
import { ActionButton, SampleNotice } from './shared';
import { useCustomer } from './useCustomer';

function PaymentRows({ rows, today }) {
  if (!rows.length) return <p className="muted payment-empty">No payments recorded yet.</p>;
  return <dl className="customer-ledger-rows">
    {rows.map(payment => <div key={payment.id}>
      <dt><time dateTime={payment.paid_on}>{payment.paid_on}</time>
        {payment.paid_on > today && <small>Future date · not counted yet</small>}
      </dt>
      <dd>{money(payment.amount_cents)}</dd>
    </div>)}
  </dl>;
}

function PaymentHistory({ year, today }) {
  const { data, loading, error, reload } = useAppData('taxPayments', { year });
  if (loading) return <p role="status">Loading payments…</p>;
  if (error) return <div className="support-prose">
    <p role="alert">Could not load payment history. {error.message}</p>
    <Button type="button" onClick={() => reload()}>Try again</Button>
  </div>;
  if (!data) return <p role="status">Waiting for a connection to load payments.</p>;
  return <PaymentRows rows={data.data} today={today} />;
}

export default function TaxPayments({ year, today, snapshot }) {
  const { readOnly } = useCustomer();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  async function save(event) {
    event.preventDefault();
    if (readOnly || busy) return;
    setNotice('');
    const form = event.currentTarget;
    const values = new FormData(form);
    const amount = String(values.get('amount'));
    if (!/^\d+(\.\d{1,2})?$/.test(amount)) { setError('Enter a dollar amount with up to two decimal places.'); return; }
    const [dollars, cents = ''] = amount.split('.');
    const amountCents = Number(dollars) * 100 + Number(cents.padEnd(2, '0'));
    if (!Number.isSafeInteger(amountCents) || amountCents < 1) { setError('Enter a positive amount.'); return; }
    setBusy(true);
    setError('');
    try {
      const response = await appRequest('taxPaymentCreate', {
        tax_year: year, paid_on: values.get('paid_on'), amount_cents: amountCents,
      });
      setNotice(`Payment of ${money(response.payment.amount_cents)} recorded for ${year}.`);
      form.reset();
      window.dispatchEvent(new Event('customer-data-changed'));
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not record this payment.');
    } finally {
      setBusy(false);
    }
  }

  return <section id="tax-payments" className="card tax-payments" tabIndex={-1}>
    <div>
      <h2>Payments recorded for {year}</h2>
      <p>Only federal payments assigned to this year and dated through today (UTC) count toward the preview. Future dates stay in history.</p>
      <SampleNotice endpoint="taxPayments" />
      {snapshot ? <PaymentRows rows={snapshot} today={today} /> : <PaymentHistory year={year} today={today} />}
    </div>
    <form className="support-form" onSubmit={save}>
      <h3><ReceiptText size={18} aria-hidden="true" />Record a payment</h3>
      <p>This records a payment you already made. It does not send money. Categorizing a bank transaction won’t add it here. Record each payment once.</p>
      <fieldset disabled={readOnly || busy}>
        <label>Payment date<input name="paid_on" type="date" required /></label>
        <label>Amount (USD)<input name="amount" inputMode="decimal" placeholder="0.00" required /></label>
      </fieldset>
      {error && <p role="alert" className="form-error">{error}</p>}
      <ActionButton type="submit" variant="primary" disabled={busy}>{busy ? 'Recording…' : 'Record payment'}</ActionButton>
      {notice && <p className="payment-confirmed" role="status">{notice}</p>}
    </form>
  </section>;
}

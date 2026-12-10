import { useState } from 'react';
import { appRequest } from './client';
import { money, useAppData } from './data';
import { ActionButton, CustomerState } from './shared';
import { useCustomer } from './useCustomer';

export default function TaxPayments({ year }) {
  const payments = useAppData('taxPayments', { year });
  const { readOnly } = useCustomer();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  async function save(event) {
    event.preventDefault(); if (readOnly || busy) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const amount = String(values.get('amount'));
    if (!/^\d+(\.\d{1,2})?$/.test(amount)) { setError('Enter a dollar amount with up to two decimal places.'); return; }
    const [dollars, cents = ''] = amount.split('.');
    const amountCents = Number(dollars) * 100 + Number(cents.padEnd(2, '0'));
    if (!Number.isSafeInteger(amountCents) || amountCents < 1) { setError('Enter a positive amount.'); return; }
    setBusy(true); setError(''); setNotice('');
    try { const response = await appRequest('taxPaymentCreate', { tax_year: year, paid_on: values.get('paid_on'), amount_cents: amountCents }); setNotice(`Payment of ${money(response.payment.amount_cents)} recorded.`); form.reset(); window.dispatchEvent(new Event('customer-data-changed')); }
    catch (cause) { setError(cause instanceof Error ? cause.message : 'Could not record this payment.'); }
    finally { setBusy(false); }
  }
  return <section className="card support-form"><h2>Payments you recorded</h2><CustomerState loading={payments.loading} error={payments.error} retry={payments.reload} />{payments.data && (payments.data.data.length ? <dl className="customer-ledger-rows">{payments.data.data.map(payment => <div key={payment.id}><dt>{payment.paid_on}<small>{payment.tax_year}</small></dt><dd>{money(payment.amount_cents)}</dd></div>)}</dl> : <p>No payments recorded yet.</p>)}<form className="support-form" onSubmit={save}><h3>Record a payment</h3><p>This records a payment you already made. It does not send money.</p><fieldset disabled={readOnly || busy}><label>Payment date<input name="paid_on" type="date" required /></label><label>Amount (USD)<input name="amount" inputMode="decimal" placeholder="0.00" required /></label></fieldset>{error && <p role="alert" className="form-error">{error}</p>}<p role="status">{notice}</p><ActionButton type="submit" disabled={busy}>{busy ? 'Recording…' : 'Record payment'}</ActionButton></form></section>;
}
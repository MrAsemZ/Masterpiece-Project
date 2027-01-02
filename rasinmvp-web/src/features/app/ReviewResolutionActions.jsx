import { useState } from 'react';
import { ActionButton } from './shared';

const statementGroups = [['asset', 'Bank accounts'], ['liability', 'Credit cards']];

function StatementAccountOptions({ accounts }) {
  return statementGroups.map(([type, label]) => {
    const group = accounts.filter(account => account.type === type);
    return group.length > 0 && <optgroup key={type} label={label}>
      {group.map(account => <option key={account.id} value={account.id}>
        {account.name} ({account.code}){account.is_active ? '' : ' · Archived'}
      </option>)}
    </optgroup>;
  });
}

export function ReviewAccountFilter({ accounts, selected, disabled, onChange }) {
  return <label htmlFor="review-account-filter">Statement account
    <select id="review-account-filter" value={selected} disabled={disabled} onChange={event => onChange(event.target.value)}>
      <option value="">All bank and card accounts</option>
      <StatementAccountOptions accounts={accounts} />
    </select>
  </label>;
}

export function VendorRefundReview({ purchases, locked, busy, onRecord }) {
  const [purchaseId, setPurchaseId] = useState('');

  return <section className="review-resolution" aria-label="Vendor refund">
    {purchases.length > 0 ? <form className="review-source-form" onSubmit={event => {
      event.preventDefault();
      if (purchaseId && !locked) onRecord(Number(purchaseId));
    }}>
      <label>Original purchase
        <select value={purchaseId} disabled={locked} onChange={event => setPurchaseId(event.target.value)}>
          <option value="">Choose the purchase this refund covers</option>
          {purchases.map(purchase => <option key={purchase.id} value={purchase.id}>
            {purchase.date} · {purchase.description} · {purchase.category}
          </option>)}
        </select>
      </label>
      <p className="review-path-hint">The refund goes back to the original expense category.</p>
      <ActionButton type="submit" variant="primary" disabled={locked || !purchaseId}>
        {busy ? 'Recording…' : 'Record refund'}
      </ActionButton>
    </form> : <p className="review-attention" role="status">
      No original purchase is ready to match. Check that the full purchase was approved on the same card this year.
    </p>}
  </section>;
}

export function ReviewResolutionActions({ item, accounts, blocker, fixSource, locked, onResolve, approval, secondary }) {
  const [accountId, setAccountId] = useState('');
  const { transaction, duplicate_match: match } = item;
  const state = transaction.review_resolution;
  const alternatives = accounts.data?.data.filter(account => account.can_import && account.id !== transaction.account_id) ?? [];

  if (state && state !== 'reconciliation') {
    return <div className="review-resolution">
      <p>{state === 'matched' ? 'This statement line is linked to an existing entry in your books.'
        : state === 'duplicate' ? 'This duplicate was kept in history without adding it to your books.'
        : 'This zero amount was kept in history without adding it to your books.'}</p>
      <ActionButton disabled={locked} onClick={() => onResolve('restore')}>Return to review</ActionButton>
    </div>;
  }

  const canChange = item.can_change_source && alternatives.length > 0;
  const showAccountFix = canChange && fixSource;
  const isZero = transaction.amount_cents === 0;
  const canMove = state !== 'reconciliation' && !isZero;
  const showMove = canMove && !!blocker && !showAccountFix && !match;
  const accountForm = canChange && <form className="review-source-form" onSubmit={event => {
    event.preventDefault();
    if (accountId) onResolve('change_source', { account_id: Number(accountId) });
  }}>
    <label>Correct statement account
      <select value={accountId} disabled={locked} onChange={event => setAccountId(event.target.value)}>
        <option value="">Select the account on the statement</option>
        <StatementAccountOptions accounts={alternatives} />
      </select>
    </label>
    <ActionButton type="submit" disabled={locked || !accountId}>Save statement account</ActionButton>
  </form>;
  const hasMore = secondary.length > 0 || (canChange && !showAccountFix) || (canMove && !showMove);

  return <div className="review-resolution">
    {blocker && <p className="review-attention" role="status">{blocker}</p>}
    {showAccountFix && accountForm}
    {match && <section className="review-match" aria-label="Compare transactions">
      <h3>{match.has_posting ? 'Possible match in your books' : 'Possible duplicate'}</h3>
      <p>Same date and amount as this entry.</p>
      <div className="review-match-entry">
        <strong>{match.merchant || match.description}</strong>
        <span>{accounts.pathFor(match.account_id) ?? 'Account unavailable'}</span>
        <small>{match.has_posting ? 'Posted' : match.status === 'approved' ? 'Approved · posting missing' : 'To review'}</small>
      </div>
      <div className="review-actions">
        <ActionButton className="ir-primary" disabled={locked || transaction.needs_attention}
          onClick={() => onResolve(match.has_posting ? 'match_existing' : 'duplicate', { duplicate_of_transaction_id: match.id })}>
          {match.has_posting ? 'Match to existing entry' : 'Mark as duplicate'}
        </ActionButton>
        {approval}
      </div>
    </section>}
    {!match && <div className="review-actions">
      {approval}
      {isZero && <ActionButton className="ir-primary" disabled={locked} onClick={() => onResolve('zero_amount')}>Exclude zero amount</ActionButton>}
      {showMove && <ActionButton className="ir-primary" disabled={locked} onClick={() => onResolve('reconciliation')}>Move to Needs attention</ActionButton>}
    </div>}
    {state === 'reconciliation' && <div className="review-actions">
      <ActionButton variant="ghost" disabled={locked} onClick={() => onResolve('restore')}>Move back to review</ActionButton>
    </div>}
    {hasMore && <details className="review-more">
      <summary>More transaction actions</summary>
      <div className="review-more-content">
        {secondary}
        {canChange && !showAccountFix && <details>
          <summary>Change statement account</summary>{accountForm}
        </details>}
        {canMove && !showMove && <ActionButton variant="ghost" disabled={locked} onClick={() => onResolve('reconciliation')}>Move to Needs attention</ActionButton>}
      </div>
    </details>}
  </div>;
}

import { useId } from 'react';

function isWithinAccount(candidate, accountId, byId) {
  const visited = new Set();
  for (let item = candidate; item && !visited.has(item.id); item = byId.get(item.parent_account_id)) {
    if (item.id === accountId) return true;
    visited.add(item.id);
  }
  return false;
}

export default function AccountParentPicker({ accounts, type, value, onChange, disabled, accountId }) {
  const id = useId();
  const byId = new Map(accounts.map(account => [account.id, account]));
  const parents = accounts.filter(account => account.type === type && (account.is_active || String(account.id) === value) &&
    (accountId == null || !isWithinAccount(account, accountId, byId)));

  return <div className="account-parent-field">
    <label htmlFor={id}>Parent account</label>
    <select id={id} value={value} disabled={disabled} aria-describedby={id + '-hint'} onChange={event => onChange(event.target.value)}>
      <option value="">No parent</option>
      {parents.map(parent => <option key={parent.id} value={parent.id}>
        {parent.name} ({parent.code}){parent.is_active ? '' : ' · Archived'}
      </option>)}
    </select>
    <p id={id + '-hint'} className="muted">Choose where the account appears in Chart of Accounts.</p>
  </div>;
}

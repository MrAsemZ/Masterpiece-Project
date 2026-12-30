import { Link } from 'react-router-dom';
import { ActionButton } from './shared';
import { useCustomer } from './useCustomer';

export default function MerchantRuleButton({ transaction, disabled }) {
  const { readOnly } = useCustomer();
  const merchant = transaction.merchant || transaction.description;
  if (!transaction.category_id || !merchant) return <span className="muted">Choose a category first</span>;
  if (disabled || readOnly) return <ActionButton type="button" disabled>Create rule</ActionButton>;
  return <Link className="button button-secondary button-sm" to="/app/rules"
    state={{ ruleDraft: {
      mode: 'suggest', merchant, category_id: transaction.category_id,
      amount_cents: transaction.amount_cents < 0 ? -transaction.amount_cents : null,
    } }}>
    Create rule
  </Link>;
}

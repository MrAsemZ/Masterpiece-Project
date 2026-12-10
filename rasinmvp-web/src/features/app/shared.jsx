import { Button, StatePanel } from '../../components/ui';
import { endpointUsesMock } from './mockConfig';
import { useCustomer } from './useCustomer';

/**
 * @typedef {Object} CustomerStateProps
 * @property {boolean} loading
 * @property {unknown} error
 * @property {Function} [retry]
 */
export function CustomerState({ loading, error, retry }) {
  if (loading) return <StatePanel kind="loading" title="Loading your books…" />;
  if (error) return <StatePanel title="Could not load this page" detail={error instanceof Error ? error.message : 'Please try again.'} action={retry && <ActionButton onClick={retry}>Try again</ActionButton>} />;
  return null;
}

/**
 * @typedef {Object} SampleNoticeProps
 * @property {string} endpoint
 */
export function SampleNotice({ endpoint }) { return endpointUsesMock(endpoint) ? <p className="customer-sample" role="note">Sample data · Changes here affect this demo only.</p> : null; }

/**
 * @typedef {Object} ActionButtonProps
 * @property {boolean} [disabled]
 * @property {string} [title]
 * @property {'primary'|'secondary'|'danger'|'ghost'} [variant]
 * @property {'sm'|'md'} [size]
 */
export function ActionButton({ disabled, title, ...props }) {
  const { readOnly, reason } = useCustomer();
  return <Button {...props} disabled={readOnly || disabled} title={readOnly ? reason : title} aria-describedby={readOnly ? 'customer-readonly' : undefined} />;
}
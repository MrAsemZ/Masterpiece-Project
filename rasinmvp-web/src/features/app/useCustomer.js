import { useContext } from 'react';
import { useAuth } from '../auth/useAuth';
import { PaidAccessContext } from './PaidAccessContext';

/**
 * @returns {{ readOnly: boolean, impersonating: boolean, reason: string, reasonId: string }}
 */
export function useCustomer() {
  const { auth } = useAuth();
  const access = useContext(PaidAccessContext);
  const impersonating = Boolean(auth?.impersonating);
  const locked = Boolean(access?.restricted && access.state !== 'active');
  return { readOnly: impersonating || locked, impersonating,
    reason: impersonating ? 'Read-only: viewing as a customer. Changes are disabled.' : access?.reason ?? '',
    reasonId: impersonating ? 'customer-readonly' : 'workspace-paid-notice' };
}

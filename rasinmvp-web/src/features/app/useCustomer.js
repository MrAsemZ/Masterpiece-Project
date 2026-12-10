import { useAuth } from '../auth/useAuth';

/**
 * @returns {{ readOnly: boolean, reason: string }}
 */
export function useCustomer() {
  const { auth } = useAuth();
  return { readOnly: Boolean(auth?.impersonating), reason: 'Read-only: viewing as a customer. Changes are disabled.' };
}
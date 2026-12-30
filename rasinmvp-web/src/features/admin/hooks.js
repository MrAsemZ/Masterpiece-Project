import { useQuery } from '@tanstack/react-query';
import { adminApi } from './api';

/**
 * @typedef {readonly [string, ...string[]]} QueryKey
 */

/**
 * @template T
 * @param {QueryKey} queryKey
 * @param {() => Promise<T>} queryFn
 * @returns {{data: T|undefined, isLoading: boolean, isError: boolean, error: Error|null, refetch: Function}}
 */
function useQueryWrapper(queryKey, queryFn, options) {
  return useQuery({ queryKey, queryFn, ...options });
}

export const adminKeys = {
  overview: ['admin', 'overview'],
  overviewSupplement: ['admin', 'overview-supplement'],
  users: (params) => ['admin', 'users', params],
  user: (id, page = 1) => ['admin', 'user', id, page],
  audit: (params) => ['admin', 'audit', params],
  accuracy: ['admin', 'accuracy'],
  subscriptions: (month, page) => ['admin', 'subscriptions', month, page],
};

export function useOverview() { return useQueryWrapper(adminKeys.overview, adminApi.overview); }
export function useOverviewSupplement() { return useQueryWrapper(adminKeys.overviewSupplement, adminApi.overviewSupplement); }
export function useUsers(params) {
  return useQueryWrapper(adminKeys.users(params), () => adminApi.users(params));
}
export function useUserLookup(q) {
  const params = { q, page: 1 };
  return useQueryWrapper(adminKeys.users({ lookup: q }), () => adminApi.users(params), { enabled: q.trim().length >= 2, staleTime: 15_000 });
}
export function useAdminUser(id, page = 1) { return useQueryWrapper(adminKeys.user(id, page), () => adminApi.user(id, page)); }
export function useAuditLog(params) {
  return useQueryWrapper(adminKeys.audit(params), () => adminApi.auditLog(params));
}
export function useAiAccuracy() { return useQueryWrapper(adminKeys.accuracy, adminApi.accuracy); }
export function useSubscriptions(month, page) {
  return useQueryWrapper(adminKeys.subscriptions(month, page), () => adminApi.subscriptions(month, page), { retry: false });
}

// User-detail tabs intentionally own their selectors; each can later switch to a separate endpoint.
function useUserDetail(id, page = 1) { return useAdminUser(id, page); }
export function useUserOverviewData(id, page = 1) {
  return useUserDetail(id, page).data;
}
export function useUserTransactionsData(id, page = 1) { return useUserDetail(id, page).data?.transactions; }
export function useUserSuggestionsData(id, page = 1) { return useUserDetail(id, page).data?.suggestions; }
export function useUserTaxPaymentsData(id, page = 1) { return useUserDetail(id, page).data?.tax_payments; }
export function useUserChatData(id, page = 1) { return useUserDetail(id, page).data?.chat_messages; }
export function useUserActivityData(id, page = 1) { return useUserDetail(id, page).data?.audit_log; }

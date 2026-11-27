import { useQuery } from '@tanstack/react-query';
import { adminApi } from './api';
import type { AdminUserDetailResponse } from './types';

export const adminKeys = {
  overview: ['admin', 'overview'] as const,
  overviewSupplement: ['admin', 'overview-supplement'] as const,
  users: (params: object) => ['admin', 'users', params] as const,
  user: (id: number, page = 1) => ['admin', 'user', id, page] as const,
  audit: (params: object) => ['admin', 'audit', params] as const,
  accuracy: ['admin', 'accuracy'] as const,
  subscriptions: ['admin', 'subscriptions'] as const,
};

export function useOverview() { return useQuery({ queryKey: adminKeys.overview, queryFn: adminApi.overview }); }
export function useOverviewSupplement() { return useQuery({ queryKey: adminKeys.overviewSupplement, queryFn: adminApi.overviewSupplement }); }
export function useUsers(params: { q?: string; plan?: string; page?: number }) {
  return useQuery({ queryKey: adminKeys.users(params), queryFn: () => adminApi.users(params) });
}
export function useUserLookup(q: string) {
  const params = { q, page: 1 };
  return useQuery({ queryKey: adminKeys.users({ lookup: q }), queryFn: () => adminApi.users(params), enabled: q.trim().length >= 2, staleTime: 15_000 });
}
export function useAdminUser(id: number, page = 1) { return useQuery({ queryKey: adminKeys.user(id, page), queryFn: () => adminApi.user(id, page) }); }
export function useAuditLog(params: { user_id?: number; action?: string; page?: number }) {
  return useQuery({ queryKey: adminKeys.audit(params), queryFn: () => adminApi.auditLog(params) });
}
export function useAiAccuracy() { return useQuery({ queryKey: adminKeys.accuracy, queryFn: adminApi.accuracy }); }
export function useSubscriptions() { return useQuery({ queryKey: adminKeys.subscriptions, queryFn: adminApi.subscriptions }); }

// User-detail tabs intentionally own their selectors; each can later switch to a separate endpoint.
function useUserDetail(id: number, page = 1) { return useAdminUser(id, page); }
export function useUserOverviewData(id: number, page = 1) {
  return useUserDetail(id, page).data as AdminUserDetailResponse | undefined;
}
export function useUserTransactionsData(id: number, page = 1) { return useUserDetail(id, page).data?.transactions; }
export function useUserSuggestionsData(id: number, page = 1) { return useUserDetail(id, page).data?.suggestions; }
export function useUserTaxPaymentsData(id: number, page = 1) { return useUserDetail(id, page).data?.tax_payments; }
export function useUserChatData(id: number, page = 1) { return useUserDetail(id, page).data?.chat_messages; }
export function useUserActivityData(id: number, page = 1) { return useUserDetail(id, page).data?.audit_log; }

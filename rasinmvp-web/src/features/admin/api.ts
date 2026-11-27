import { api } from '../../lib/api';
import type {
  AdminOverviewResponse, AdminUserDetailResponse, AdminUser, AiAccuracyResponse,
  AuditLogResponse, ImpersonationStartResponse, ImpersonationStopResponse,
  MutationUserResponse, OverviewSupplement, SubscriptionsResponse,
} from './types';
import { MOCK_ENDPOINTS, endpointUsesMock } from './mockConfig';
import { overviewSupplementMock, subscriptionsMock } from './mocks';

export const adminApi = {
  overview: async () => (await api.get<AdminOverviewResponse>('/api/admin/overview')).data,
  overviewSupplement: async (): Promise<OverviewSupplement | null> => {
    if (MOCK_ENDPOINTS.overviewSupplement.mock) return endpointUsesMock('overviewSupplement') ? overviewSupplementMock : null;
    return (await api.get<OverviewSupplement>(MOCK_ENDPOINTS.overviewSupplement.path)).data;
  },
  users: async (params: { q?: string; plan?: string; page?: number }) =>
    (await api.get<import('./types').Paginated<AdminUser>>('/api/admin/users', { params })).data,
  user: async (id: number, page = 1) => (await api.get<AdminUserDetailResponse>(`/api/admin/users/${id}`, { params: { page } })).data,
  suspend: async (id: number) => (await api.post<MutationUserResponse>(`/api/admin/users/${id}/suspend`)).data,
  unsuspend: async (id: number) => (await api.post<MutationUserResponse>(`/api/admin/users/${id}/unsuspend`)).data,
  anonymize: async (id: number) => (await api.delete<MutationUserResponse>(`/api/admin/users/${id}`)).data,
  auditLog: async (params: { user_id?: number; action?: string; page?: number }) =>
    (await api.get<AuditLogResponse>('/api/admin/audit-log', { params })).data,
  accuracy: async () => (await api.get<AiAccuracyResponse>('/api/admin/ai-accuracy')).data,
  subscriptions: async (): Promise<SubscriptionsResponse | null> => {
    if (MOCK_ENDPOINTS.subscriptions.mock) return endpointUsesMock('subscriptions') ? subscriptionsMock : null;
    return (await api.get<SubscriptionsResponse>(MOCK_ENDPOINTS.subscriptions.path)).data;
  },
  startImpersonation: async (id: number) => (await api.post<ImpersonationStartResponse>(`/api/admin/impersonate/${id}`)).data,
  stopImpersonation: async () => (await api.delete<ImpersonationStopResponse>('/api/admin/impersonate')).data,
};

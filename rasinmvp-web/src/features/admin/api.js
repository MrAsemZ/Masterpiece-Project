import { api } from '../../lib/api';
import { MOCK_ENDPOINTS, endpointUsesMock } from './mockConfig';
import { overviewSupplementMock, subscriptionsMock } from './mocks';

/**
 * @template T
 * @typedef {Object} AdminApiError
 * @property {string} message
 * @property {Record<string, string[]>} [errors]
 */

export const adminApi = {
  overview: async () => (await api.get('/api/admin/overview')).data,
  overviewSupplement: async () => {
    if (MOCK_ENDPOINTS.overviewSupplement.mock) return endpointUsesMock('overviewSupplement') ? overviewSupplementMock : null;
    return (await api.get(MOCK_ENDPOINTS.overviewSupplement.path)).data;
  },
  users: async (params) => (await api.get('/api/admin/users', { params })).data,
  user: async (id, page = 1) => (await api.get(`/api/admin/users/${id}`, { params: { page } })).data,
  suspend: async (id) => (await api.post(`/api/admin/users/${id}/suspend`)).data,
  unsuspend: async (id) => (await api.post(`/api/admin/users/${id}/unsuspend`)).data,
  auditLog: async (params) => (await api.get('/api/admin/audit-log', { params })).data,
  accuracy: async () => (await api.get('/api/admin/ai-accuracy')).data,
  subscriptions: async () => {
    if (MOCK_ENDPOINTS.subscriptions.mock) return endpointUsesMock('subscriptions') ? subscriptionsMock : null;
    return (await api.get(MOCK_ENDPOINTS.subscriptions.path)).data;
  },
  startImpersonation: async (id) => (await api.post(`/api/admin/impersonate/${id}`)).data,
  stopImpersonation: async () => (await api.delete('/api/admin/impersonate')).data,
};
import { api } from '../../lib/api';
import { MOCK_ENDPOINTS, endpointUsesMock } from './mockConfig';
import { overviewMock, overviewSupplementMock, subscriptionsMock, usersMock, userDetailMock, auditLogMock, accuracyMock } from './mocks';

/**
 * @template T
 * @typedef {Object} AdminApiError
 * @property {string} message
 * @property {Record<string, string[]>} [errors]
 */

export const adminApi = {
  overview: async () => {
    if (endpointUsesMock('overview')) return overviewMock;
    return (await api.get('/api/admin/overview')).data;
  },
  overviewSupplement: async () => {
    if (endpointUsesMock('overviewSupplement')) return overviewSupplementMock;
    return (await api.get(MOCK_ENDPOINTS.overviewSupplement.path)).data;
  },
  users: async (params) => {
    if (endpointUsesMock('users')) return usersMock;
    return (await api.get('/api/admin/users', { params })).data;
  },
  user: async (id, page = 1) => {
    if (endpointUsesMock('users')) return userDetailMock;
    return (await api.get(`/api/admin/users/${id}`, { params: { page } })).data;
  },
  suspend: async (id) => (await api.post(`/api/admin/users/${id}/suspend`)).data,
  unsuspend: async (id) => (await api.post(`/api/admin/users/${id}/unsuspend`)).data,
  auditLog: async (params) => {
    if (endpointUsesMock('auditLog')) return auditLogMock;
    return (await api.get('/api/admin/audit-log', { params })).data;
  },
  accuracy: async () => {
    if (endpointUsesMock('accuracy')) return accuracyMock;
    return (await api.get('/api/admin/ai-accuracy')).data;
  },
  subscriptions: async (month, page) => {
    if (endpointUsesMock('subscriptions')) return subscriptionsMock;
    try {
      return (await api.get(MOCK_ENDPOINTS.subscriptions.path, { params: { month, page } })).data;
    } catch (error) {
      if (error.response?.status === 404) return null;
      throw error;
    }
  },
  supportReports: async (params, signal) => (await api.get('/api/admin/support-reports', { params, signal })).data,
  supportReport: async (id, signal) => (await api.get(`/api/admin/support-reports/${encodeURIComponent(id)}`, { signal })).data,
  updateSupportReport: async (id, status) => (await api.patch(`/api/admin/support-reports/${encodeURIComponent(id)}`, { status })).data,
  stopImpersonation: async () => (await api.delete('/api/admin/impersonate')).data,
};

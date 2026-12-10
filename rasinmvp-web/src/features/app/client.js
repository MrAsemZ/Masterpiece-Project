import axios from 'axios';
import { api } from '../../lib/api';
import { sampleBilling } from './mocks';
import { endpointUsesMock, MOCK_ENDPOINTS } from './mockConfig';

let readOnly = false;
export function setCustomerReadOnly(value) { readOnly = value; }
export async function customerSession() {
  return (await api.get('/api/user')).data;
}

/**
 * @template T
 * @param {string} key
 * @param {unknown} [body]
 * @param {Record<string, string|number>} [params]
 * @returns {Promise<T>}
 */
export async function appRequest(key, body, params = {}) {
  const endpoint = MOCK_ENDPOINTS[key];
  if (!endpoint) throw new Error('Unknown customer endpoint: ' + key);
  if (readOnly && endpoint.method !== 'GET') throw new Error('Read-only: viewing as a customer. Changes are disabled.');
  if (endpointUsesMock(key)) {
    if (key === 'billing') return structuredClone(sampleBilling);
    throw new Error(key === 'accountCreate' ? 'Account creation is not available yet.' : 'Billing actions are not available yet.');
  }
  const url = endpoint.path.replace(':id', encodeURIComponent(String(params.id ?? '')));
  const query = { ...params }; delete query.id;
  try {
    if (endpoint.method !== 'GET') await api.get('/sanctum/csrf-cookie');
    return (await api.request({ method: endpoint.method, url, data: body, params: query })).data;
  } catch (cause) {
    /**
     * @typedef {Object} ApiError
     * @property {string} message
     * @property {Record<string, string[]>} [errors]
     */
    if (axios.isAxiosError(cause)) {
      const response = cause.response?.data;
      throw new Error(response?.errors ? Object.values(response.errors).flat().join(' ') : response?.message || 'Could not reach the API. Please try again.');
    }
    throw cause;
  }
}
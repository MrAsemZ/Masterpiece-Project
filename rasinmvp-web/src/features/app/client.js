import axios from 'axios';
import { api } from '../../lib/api';
import { endpointUsesMock, MOCK_ENDPOINTS } from './mockConfig';
import { recordSupportFailure, trackSupportRequest } from '../support/reportContext';

let readOnly = false;
export function setCustomerReadOnly(value) { readOnly = value; }

export async function customerSession(signal) {
  const { data } = await api.get('/api/user', { signal });
  const id = data?.user?.id;
  if (!id && !(id === 0 && data.impersonating?.read_only)) throw new Error('Could not confirm your session.');
  return data;
}

/**
 * @template T
 * @param {string} key
 * @param {unknown} [body]
 * @param {Record<string, string|number>} [params]
 * @param {AbortSignal} [signal]
 * @returns {Promise<T>}
 */
export async function appRequest(key, body, params = {}, signal = undefined) {
  const endpoint = MOCK_ENDPOINTS[key];
  if (!endpoint) throw new Error('Unknown customer endpoint: ' + key);
  if (readOnly && endpoint.method !== 'GET') throw new Error('Read-only: viewing as a customer. Changes are disabled.');
  if (endpointUsesMock(key)) throw new Error('This feature is unavailable.');
  const url = endpoint.path.replace(':id', encodeURIComponent(String(params.id ?? '')));
  const query = { ...params }; delete query.id;
  const supportRequest = trackSupportRequest(key);
  try {
    return (await api.request({ method: endpoint.method, url, data: body, params: query, signal })).data;
  } catch (cause) {
    /**
     * @typedef {Object} ApiError
     * @property {string} message
     * @property {Record<string, string[]>} [errors]
     */
    if (axios.isAxiosError(cause)) {
      if (!axios.isCancel(cause)) recordSupportFailure(supportRequest, cause.response?.status, cause.response?.headers?.['x-request-id']);
      const response = cause.response?.data;
      if (response?.code === 'paid_access_required') window.dispatchEvent(new Event('paid-access-denied'));
      if (cause.response?.status === 419) throw new Error('Your session expired. Reload the page and try again.');
      if (cause.response?.status >= 500 && cause.response.status !== 503) throw new Error('The service is temporarily unavailable. Please try again.');
      const error = new Error(response?.errors ? Object.values(response.errors).flat().join(' ') : response?.message || 'Could not reach the API. Please try again.');
      error.status = cause.response?.status;
      if (response?.errors) error.fieldErrors = response.errors;
      throw error;
    }
    throw cause;
  }
}

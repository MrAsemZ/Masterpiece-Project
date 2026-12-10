/** Set an endpoint to true here only while its real API endpoint is unavailable. */
export const MOCK_ENDPOINTS = {
  overviewSupplement: { method: 'GET', path: '/api/admin/overview-metrics', mock: false },
  subscriptions: { method: 'GET', path: '/api/admin/subscriptions', mock: true },
};

/**
 * @typedef {Object} MockEndpointConfig
 * @property {string} method
 * @property {string} path
 * @property {boolean} mock
 */

/**
 * @typedef {keyof typeof MOCK_ENDPOINTS} MockEndpoint
 */

/**
 * @param {MockEndpoint} endpoint
 * @returns {boolean}
 */
export function endpointUsesMock(endpoint) {
  return import.meta.env.VITE_USE_MOCKS === 'true' && MOCK_ENDPOINTS[endpoint].mock;
}

/** Current mock list (when VITE_USE_MOCKS=true). */
export const MOCKED_ENDPOINTS = Object.entries(MOCK_ENDPOINTS)
  .filter(([, endpoint]) => endpoint.mock)
  .map(([, endpoint]) => `${endpoint.method} ${endpoint.path}`);
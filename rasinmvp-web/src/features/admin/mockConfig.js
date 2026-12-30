/** Set an endpoint to true here only while its real API endpoint is unavailable. */
export const MOCK_ENDPOINTS = {
  overview: { method: 'GET', path: '/api/admin/overview', mock: false },
  overviewSupplement: { method: 'GET', path: '/api/admin/overview-metrics', mock: false },
  subscriptions: { method: 'GET', path: '/api/admin/subscriptions', mock: false },
  users: { method: 'GET', path: '/api/admin/users', mock: false },
  auditLog: { method: 'GET', path: '/api/admin/audit-log', mock: false },
  accuracy: { method: 'GET', path: '/api/admin/ai-accuracy', mock: false },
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
  return MOCK_ENDPOINTS[endpoint].mock;
}

/** Current mock list. */
export const MOCKED_ENDPOINTS = Object.entries(MOCK_ENDPOINTS)
  .filter(([, endpoint]) => endpoint.mock)
  .map(([, endpoint]) => `${endpoint.method} ${endpoint.path}`);

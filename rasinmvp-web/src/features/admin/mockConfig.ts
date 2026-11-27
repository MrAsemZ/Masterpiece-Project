/** Set an endpoint to true here only while its real API endpoint is unavailable. */
export const MOCK_ENDPOINTS = {
  overviewSupplement: { method: 'GET', path: '/api/admin/overview-metrics', mock: true },
  subscriptions: { method: 'GET', path: '/api/admin/subscriptions', mock: true },
} as const;

export type MockEndpoint = keyof typeof MOCK_ENDPOINTS;

export function endpointUsesMock(endpoint: MockEndpoint): boolean {
  return import.meta.env.VITE_USE_MOCKS === 'true' && MOCK_ENDPOINTS[endpoint].mock;
}

/** Current mock list (when VITE_USE_MOCKS=true). */
export const MOCKED_ENDPOINTS = Object.entries(MOCK_ENDPOINTS)
  .filter(([, endpoint]) => endpoint.mock)
  .map(([, endpoint]) => `${endpoint.method} ${endpoint.path}`);

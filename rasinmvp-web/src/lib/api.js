import axios from 'axios';

/**
 * @typedef {Object} ApiConfig
 * @property {string} baseURL
 * @property {boolean} withCredentials
 * @property {boolean} withXSRFToken
 * @property {Object} headers
 */

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

// Share Sanctum's cookie refresh across concurrent writes, including admin actions.
// A failed write is never replayed automatically.
let csrfRequest;
api.interceptors.request.use(async config => {
  if (!['get', 'head', 'options'].includes(config.method)) {
    csrfRequest ??= api.get('/sanctum/csrf-cookie').finally(() => { csrfRequest = undefined; });
    await csrfRequest;
  }
  return config;
});

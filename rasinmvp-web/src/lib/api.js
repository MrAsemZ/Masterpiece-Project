import axios from 'axios';

/**
 * @typedef {Object} ApiConfig
 * @property {string} baseURL
 * @property {boolean} withCredentials
 * @property {boolean} withXSRFToken
 * @property {Object} headers
 */

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
});
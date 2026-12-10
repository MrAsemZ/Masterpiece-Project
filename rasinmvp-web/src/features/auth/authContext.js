import { createContext } from 'react';

/**
 * @typedef {Object} AuthValue
 * @property {AuthUserResponse|null} auth
 * @property {boolean} loading
 * @property {() => Promise<void>} refresh
 * @property {() => Promise<void>} signOut
 */

export const AuthContext = createContext(null);
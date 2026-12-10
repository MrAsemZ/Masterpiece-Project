import { createContext } from 'react';

/**
 * @typedef {Object} ToastAction
 * @property {string} label
 * @property {() => void | Promise<void>} run
 */

/**
 * @typedef {Object} ToastMessage
 * @property {number} id
 * @property {string} title
 * @property {string} [detail]
 * @property {'success'|'error'|'info'} tone
 * @property {ToastAction} [action]
 */

/**
 * @typedef {Object} ToastContextValue
 * @property {(message: Omit<ToastMessage, 'id'>) => void} toast
 */

export const ToastContext = createContext(null);
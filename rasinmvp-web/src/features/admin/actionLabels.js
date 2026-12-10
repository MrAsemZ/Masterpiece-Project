/** Maps audit action codes to plain labels for the admin UI. */

/**
 * @typedef {Object} ActionLabelMap
 * @property {string} [key]
 */

export const actionLabels = {
  'auth.registered': 'Registered',
  'auth.login': 'Logged in',
  'auth.login_failed': 'Failed login',
  'auth.logout': 'Logged out',
  'auth.password_reset': 'Password reset',
  'auth.password_reset_requested': 'Password reset requested',
  'model.created': 'Created a record',
  'model.updated': 'Changed a record',
  'model.deleted': 'Deleted a record',
  'admin.user.suspended': 'Suspended a user',
  'admin.user.unsuspended': 'Restored a user',
};

/**
 * Returns a human-readable label for an action code.
 * @param {string} action
 * @returns {string}
 */
export function getActionLabel(action) {
  if (action in actionLabels) return actionLabels[action];
  return action.replace(/\./g, ' ').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
/**
 * @typedef {Object} ShortcutContext
 * @property {Function} navigate
 * @property {() => void} focusUserSearch
 * @property {(section?: 'density'|'shortcuts') => void} openSettings
 * @property {() => void} closeSettings
 */

/**
 * @typedef {Object} AdminShortcut
 * @property {string} key
 * @property {string} description
 * @property {'Global'} scope
 * @property {(context: ShortcutContext) => void} handler
 */

/**
 * @returns {AdminShortcut[]}
 */
export function createAdminShortcuts() {
  return [
    { key: '/', description: 'Focus user search', scope: 'Global', handler: context => context.focusUserSearch() },
    { key: '?', description: 'Open settings at keyboard shortcuts', scope: 'Global', handler: context => context.openSettings('shortcuts') },
    { key: 'g then o', description: 'Go to Overview', scope: 'Global', handler: context => context.navigate('/admin') },
    { key: 'g then u', description: 'Go to Users', scope: 'Global', handler: context => context.navigate('/admin/users') },
    { key: 'g then a', description: 'Go to Audit log', scope: 'Global', handler: context => context.navigate('/admin/audit-log') },
    { key: 'Esc', description: 'Close settings or navigation menu', scope: 'Global', handler: context => context.closeSettings() },
  ];
}

/**
 * @type {AdminShortcut[]}
 */
export const shortcutRegistry = createAdminShortcuts();
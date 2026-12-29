export const themeStorageKey = 'rasin.theme';
export const darkThemeQuery = '(prefers-color-scheme: dark)';

export function themePreference(value) {
  return value === 'light' || value === 'dark' ? value : 'system';
}

export function readThemePreference() {
  try {
    return themePreference(window.localStorage.getItem(themeStorageKey));
  } catch {
    return 'system';
  }
}

export function saveThemePreference(value) {
  try {
    window.localStorage.setItem(themeStorageKey, value);
  } catch {
    // The preference still works for this page if storage is unavailable.
    // A browser with blocked storage will use System on the next load.
  }
}

export function applyTheme(preference, useDark = window.matchMedia(darkThemeQuery).matches) {
  document.documentElement.dataset.theme = preference === 'system' ? (useDark ? 'dark' : 'light') : preference;
}

export const motionStorageKey = 'rasin.motion';
export const reducedMotionQuery = '(prefers-reduced-motion: reduce)';

export function readMotion() {
  try {
    const saved = window.localStorage.getItem(motionStorageKey);
    return saved === 'full' || saved === 'reduced' ? saved : 'system';
  } catch {
    return 'system';
  }
}

export function applyMotion(value, reduced = window.matchMedia(reducedMotionQuery).matches) {
  document.documentElement.dataset.motion = value === 'system' ? (reduced ? 'reduced' : 'full') : value;
}

import { useCallback, useEffect, useLayoutEffect, useMemo, useState } from 'react';
import { ThemeContext } from './ThemeContext';
import { applyMotion, motionStorageKey, readMotion, reducedMotionQuery, applyTheme, darkThemeQuery, readThemePreference, saveThemePreference, themePreference, themeStorageKey } from './preference';

function readFlag(key, enabledValue) {
  try { return localStorage.getItem(key) === enabledValue; } catch { return false; }
}

function useAppearanceFlag(key, attribute, on, off) {
  const [enabled, setEnabled] = useState(() => readFlag(key, on));
  useLayoutEffect(() => {
    document.documentElement.dataset[attribute] = enabled ? on : off;
  }, [enabled, attribute, on, off]);
  useEffect(() => {
    const sync = event => { if (!event.key || event.key === key) setEnabled(readFlag(key, on)); };
    window.addEventListener('storage', sync);
    return () => window.removeEventListener('storage', sync);
  }, [key, on]);
  const change = useCallback(value => {
    setEnabled(value);
    try { localStorage.setItem(key, value ? on : off); } catch { /* Session preference still applies. */ }
  }, [key, on, off]);
  return [enabled, change];
}

export default function ThemeProvider({ children }) {
  const [preference, setPreference] = useState(readThemePreference);
  const [motion, setPreferenceMotion] = useState(readMotion);
  const setMotion = useCallback(value => {
    setPreferenceMotion(value);
    try { localStorage.setItem(motionStorageKey, value); } catch { /* Keep the session choice. */ }
  }, []);
  useLayoutEffect(() => {
    const media = window.matchMedia(reducedMotionQuery);
    applyMotion(motion, media.matches);
    if (motion !== 'system') return undefined;
    const sync = event => applyMotion(motion, event.matches);
    media.addEventListener('change', sync);
    return () => media.removeEventListener('change', sync);
  }, [motion]);
  const [compact, setCompact] = useAppearanceFlag('rasin.table-density', 'tableDensity', 'compact', 'comfortable');
  const [contrast, setContrast] = useAppearanceFlag('rasin.contrast', 'contrast', 'high', 'standard');
  const setTheme = useCallback(value => {
    const next = themePreference(value);
    saveThemePreference(next);
    setPreference(next);
  }, []);

  useLayoutEffect(() => {
    const scheme = window.matchMedia(darkThemeQuery);
    applyTheme(preference, scheme.matches);
    if (preference !== 'system') return undefined;
    const sync = event => applyTheme(preference, event.matches);
    scheme.addEventListener('change', sync);
    return () => scheme.removeEventListener('change', sync);
  }, [preference]);

  useEffect(() => {
    const sync = event => {
      if (!event.key || event.key === motionStorageKey) setPreferenceMotion(readMotion());
      if (event.key === themeStorageKey || event.key === null) setPreference(readThemePreference());
    };
    window.addEventListener('storage', sync);
    return () => window.removeEventListener('storage', sync);
  }, []);

  const value = useMemo(() => ({ preference, setTheme, motion, setMotion, compact, setCompact, contrast, setContrast }), [preference, setTheme, motion, setMotion, compact, setCompact, contrast, setContrast]);
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

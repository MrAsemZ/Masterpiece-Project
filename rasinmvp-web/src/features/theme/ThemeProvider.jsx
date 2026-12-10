import { useCallback, useEffect, useLayoutEffect, useMemo, useState } from 'react';
import { ThemeContext } from './ThemeContext';
import { applyTheme, darkThemeQuery, readThemePreference, saveThemePreference, themePreference, themeStorageKey } from './preference';

export default function ThemeProvider({ children }) {
  const [preference, setPreference] = useState(readThemePreference);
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
      if (event.key === themeStorageKey || event.key === null) setPreference(readThemePreference());
    };
    window.addEventListener('storage', sync);
    return () => window.removeEventListener('storage', sync);
  }, []);

  const value = useMemo(() => ({ preference, setTheme }), [preference, setTheme]);
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

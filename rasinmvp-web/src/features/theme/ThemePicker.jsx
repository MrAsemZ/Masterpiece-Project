import { useContext, useId } from 'react';
import { ThemeContext } from './ThemeContext';

export default function ThemePicker() {
  const { preference, setTheme } = useContext(ThemeContext);
  const id = useId();
  return <div className="theme-picker">
    <label htmlFor={id}>Theme</label>
    <select id={id} value={preference} onChange={event => setTheme(event.target.value)}>
      <option value="system">System</option>
      <option value="light">Light</option>
      <option value="dark">Dark</option>
    </select>
  </div>;
}

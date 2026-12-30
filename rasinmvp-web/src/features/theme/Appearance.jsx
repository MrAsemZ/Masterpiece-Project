import { useContext } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { SlidersHorizontal, X } from 'lucide-react';
import ThemePicker from './ThemePicker';
import { ThemeContext } from './ThemeContext';

export function ContrastControl() {
  const { contrast, setContrast } = useContext(ThemeContext);
  return <label className="contrast-control"><input type="checkbox" checked={contrast} onChange={e=>setContrast(e.target.checked)}/>Higher contrast</label>;
}

export function MotionPicker() {
  const { motion, setMotion } = useContext(ThemeContext);
  return <label className="theme-picker motion-picker">Motion
    <select value={motion} onChange={event => setMotion(event.target.value)}>
      <option value="system">System</option>
      <option value="full">Full</option>
      <option value="reduced">Reduced</option>
    </select>
  </label>;
}

export default function Appearance({ iconOnly = false }) {
  const { compact, setCompact } = useContext(ThemeContext);
  return <Popover.Root><Popover.Trigger className="appearance-trigger" aria-label="Appearance" title="Appearance"><SlidersHorizontal size={16} aria-hidden="true"/>{!iconOnly && <span>Appearance</span>}</Popover.Trigger>
    <Popover.Portal><Popover.Content aria-label="Appearance" className="appearance-panel" collisionPadding={12} sideOffset={8}>
      <div className="appearance-title"><strong>Appearance</strong><Popover.Close aria-label="Close appearance"><X size={18}/></Popover.Close></div>
      <ThemePicker/><MotionPicker/><label className="theme-picker">Table density<select aria-label="Table density" value={compact?'compact':'comfortable'} onChange={e=>setCompact(e.target.value==='compact')}><option value="comfortable">Comfortable</option><option value="compact">Compact</option></select></label>
      <ContrastControl/>
    </Popover.Content></Popover.Portal></Popover.Root>;
}

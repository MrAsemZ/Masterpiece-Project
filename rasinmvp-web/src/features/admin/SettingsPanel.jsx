import { useId, useRef } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { Settings, X } from 'lucide-react';
import { ContrastControl, MotionPicker } from '../theme/Appearance';
import ThemePicker from '../theme/ThemePicker';

/**
 * @typedef {Object} SettingsPanelProps
 * @property {boolean} open
 * @property {(open: boolean) => void} onOpenChange
 * @property {'density'|'shortcuts'|null} focusSection
 * @property {boolean} compact
 * @property {(compact: boolean) => void} onDensityChange
 * @property {AdminShortcut[]} shortcuts
 */

/**
 * @typedef {Object} AdminShortcut
 * @property {string} key
 * @property {string} description
 * @property {'Global'} scope
 * @property {(context: any) => void} handler
 */

export function SettingsPanel({ open, onOpenChange, focusSection, compact, onDensityChange, shortcuts }) {
  const densityId = useId();
  const shortcutsId = useId();
  const densityHeading = useRef(null);
  const shortcutHeading = useRef(null);
  return <Popover.Root open={open} onOpenChange={onOpenChange}>
    <Popover.Trigger asChild><button type="button" className="settings-trigger" aria-label="Admin settings" title="Admin settings"><Settings size={18} aria-hidden="true" /></button></Popover.Trigger>
    <Popover.Portal><Popover.Content className="settings-popover" side="bottom" align="end" sideOffset={9} onOpenAutoFocus={event => {
      const heading = focusSection === 'shortcuts' ? shortcutHeading.current : focusSection === 'density' ? densityHeading.current : null;
      if (heading) {
        event.preventDefault();
        heading.focus();
      }
    }}>
      <div className="settings-heading"><div><Popover.Title className="settings-title">Admin settings</Popover.Title><Popover.Description className="settings-description">Personal preferences and quick navigation.</Popover.Description></div><Popover.Close asChild><button type="button" className="icon-button" aria-label="Close settings"><X size={17} /></button></Popover.Close></div>
      <section className="settings-section"><ThemePicker /><MotionPicker /><ContrastControl /></section>
      <section className="settings-section" aria-labelledby={densityId}><h3 id={densityId} ref={densityHeading} tabIndex={-1}>Table density</h3><p>Choose how much detail fits in each table.</p><div className="density-options" role="group" aria-label="Table density">
        <button type="button" aria-pressed={!compact} onClick={() => onDensityChange(false)}>Comfortable</button><button type="button" aria-pressed={compact} onClick={() => onDensityChange(true)}>Compact</button>
      </div></section>
      <section className="settings-section" aria-labelledby={shortcutsId}><h3 id={shortcutsId} ref={shortcutHeading} tabIndex={-1}>Keyboard shortcuts</h3><p>Available anywhere in the admin, except while typing.</p><dl className="shortcut-list">{shortcuts.map(shortcut => <div key={shortcut.key}><dt><kbd>{shortcut.key.replace(' then ', ' → ')}</kbd></dt><dd><span>{shortcut.description}</span><small>{shortcut.scope}</small></dd></div>)}</dl></section>
      <p className="settings-motion">System motion follows your device preference.</p>
      <Popover.Arrow className="settings-arrow" />
    </Popover.Content></Popover.Portal>
  </Popover.Root>;
}

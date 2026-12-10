import { useEffect, useState } from 'react';
import { useUserLookup } from './hooks';

export function AuditUserPicker({ value, onChange }) {
  const [text, setText] = useState('');
  const [debounced, setDebounced] = useState('');
  const [selected, setSelected] = useState(null);
  const [activeIndex, setActiveIndex] = useState(-1);
  const term = text.trim();
  const numeric = /^\d+$/.test(term);
  const showResults = term.length >= 2 && !numeric;
  const search = showResults && term === debounced ? debounced : '';
  const lookup = useUserLookup(search);
  useEffect(() => {
    if (!showResults) return;
    const timer = window.setTimeout(() => setDebounced(term), 300);
    return () => window.clearTimeout(timer);
  }, [showResults, term]);
  const selectedUser = selected && String(selected.id) === value ? selected : null;
  const matches = lookup.data?.data.slice(0, 6) ?? [];
  const activeUser = matches[activeIndex];

  function selectUser(candidate) {
    setSelected(candidate);
    setText('');
    setDebounced('');
    setActiveIndex(-1);
    onChange(String(candidate.id));
  }

  return <div className="audit-user-picker">
    <label htmlFor="audit-user-search">User</label>
    {value && !text && <span className="selected-user-chip"><span>{selectedUser ? `${selectedUser.name} · ${selectedUser.email}` : `User ID #${value}`}</span><button type="button" aria-label="Remove user filter" title="Remove user filter" onClick={() => { setSelected(null); onChange(''); }}>×</button></span>}
    <input id="audit-user-search" role="combobox" aria-autocomplete="list" aria-expanded={showResults} aria-controls={showResults ? 'audit-user-results' : undefined} aria-activedescendant={activeUser ? `audit-user-option-${activeUser.id}` : undefined} autoComplete="off" inputMode="search" value={text} onChange={event => {
      const nextText = event.target.value;
      setText(nextText);
      setSelected(null);
      setActiveIndex(-1);
      if (/^\d+$/.test(nextText.trim())) onChange(nextText.trim());
      else if (value) onChange('');
    }} onBlur={() => { if (numeric) setText(''); }} onKeyDown={event => {
      if (event.key === 'Enter' && numeric) { event.preventDefault(); setText(''); }
      else if (event.key === 'ArrowDown' && matches.length) { event.preventDefault(); setActiveIndex(index => (index + 1) % matches.length); }
      else if (event.key === 'ArrowUp' && matches.length) { event.preventDefault(); setActiveIndex(index => index <= 0 ? matches.length - 1 : index - 1); }
      else if (event.key === 'Enter' && activeUser) { event.preventDefault(); selectUser(activeUser); }
      if (event.key === 'Escape') { setText(''); setDebounced(''); }
    }} placeholder="Search name/email or enter ID" />
    {showResults && <div className="user-picker-results" id="audit-user-results" role="listbox" aria-label="Matching users">
      {!search || lookup.isFetching ? <p role="status">Searching users…</p> : lookup.isError ? <p role="status">Could not find users.</p> : matches.length ? matches.map((candidate, index) => <button type="button" role="option" id={`audit-user-option-${candidate.id}`} aria-selected={index === activeIndex} key={candidate.id} onMouseEnter={() => setActiveIndex(index)} onClick={() => selectUser(candidate)}><strong>{candidate.name}</strong><span>{candidate.email}{candidate.business_name ? ` · ${candidate.business_name}` : ''}</span></button>) : <p>No matching users</p>}
    </div>}
    {text && numeric && <span className="picker-hint">Press Enter or leave the field to filter by ID #{text}</span>}
  </div>;
}
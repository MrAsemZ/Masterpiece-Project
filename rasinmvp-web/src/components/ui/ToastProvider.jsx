import { useCallback, useMemo, useState } from 'react';
import { CheckCircle2, CircleAlert, Info, X } from 'lucide-react';
import { ToastContext } from './ToastContext';
import { Button } from './index';

let nextToastId = 1;

/**
 * @typedef {Object} ToastProviderProps
 * @property {React.ReactNode} children
 */

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const dismiss = useCallback((id) => setToasts(items => items.filter(item => item.id !== id)), []);
  const toast = useCallback((message) => {
    const id = nextToastId++;
    setToasts(items => {
      const remaining = message.group ? items.filter(item => item.group !== message.group) : items;
      return [...remaining, { ...message, id }];
    });
    window.setTimeout(() => dismiss(id), 6500);
  }, [dismiss]);
  const value = useMemo(() => ({ toast }), [toast]);
  return <ToastContext.Provider value={value}>
    {children}
    <div className="toast-stack" aria-live="polite" aria-relevant="additions text" aria-label="Notifications">
      {toasts.map(item => {
        const Icon = item.tone === 'success' ? CheckCircle2 : item.tone === 'error' ? CircleAlert : Info;
        return <div className={`toast toast-${item.tone}`} key={item.id} role={item.tone === 'error' ? 'alert' : 'status'}>
          <Icon size={18} aria-hidden="true" /><div className="toast-copy"><strong>{item.title}</strong>{item.detail && <span>{item.detail}</span>}</div>
          {item.action && <Button variant="secondary" size="sm" onClick={() => { item.action?.run(); dismiss(item.id); }}>{item.action.label}</Button>}
          <button className="toast-close" aria-label="Dismiss notification" onClick={() => dismiss(item.id)}><X size={16} /></button>
        </div>;
      })}
    </div>
  </ToastContext.Provider>;
}

import { useCallback, useMemo, useState, type PropsWithChildren } from 'react';
import { CheckCircle2, CircleAlert, Info, X } from 'lucide-react';
import { ToastContext, type ToastMessage } from './ToastContext';
import { Button } from './index';

let nextToastId = 1;
export function ToastProvider({ children }: PropsWithChildren) {
  const [toasts, setToasts] = useState<ToastMessage[]>([]);
  const dismiss = useCallback((id: number) => setToasts(items => items.filter(item => item.id !== id)), []);
  const toast = useCallback((message: Omit<ToastMessage, 'id'>) => {
    const id = nextToastId++;
    setToasts(items => [...items, { ...message, id }]);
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
          {item.action && <Button variant="secondary" size="sm" onClick={() => { void item.action?.run(); dismiss(item.id); }}>{item.action.label}</Button>}
          <button className="toast-close" aria-label="Dismiss notification" onClick={() => dismiss(item.id)}><X size={16} /></button>
        </div>;
      })}
    </div>
  </ToastContext.Provider>;
}

import { useEffect, type ButtonHTMLAttributes, type PropsWithChildren, type ReactNode } from 'react';
import * as AlertDialog from '@radix-ui/react-alert-dialog';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { Check, CircleAlert, Clock3, Copy, Inbox, Info } from 'lucide-react';
import { useToast } from './useToast';

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'danger' | 'ghost'; size?: 'sm' | 'md' };
export function Button({ variant = 'secondary', size = 'md', className = '', ...props }: ButtonProps) {
  return <button className={`button button-${variant} button-${size} ${className}`} {...props} />;
}
export function Card({ children, className = '' }: PropsWithChildren<{ className?: string }>) {
  return <section className={`card ${className}`}>{children}</section>;
}
export function Badge({ children, tone = 'neutral' }: PropsWithChildren<{ tone?: 'neutral' | 'green' | 'amber' | 'red' }>) {
  return <span className={`badge badge-${tone}`}>{children}</span>;
}
export function SampleData() { return <Badge tone="amber">Sample data</Badge>; }
export function StatusBadge({ status, tone }: { status: string; tone: 'green' | 'amber' | 'red' | 'neutral' }) {
  const Icon = tone === 'green' ? Check : tone === 'amber' ? Clock3 : tone === 'red' ? CircleAlert : Info;
  return <Badge tone={tone}><span className="badge-content"><Icon size={13} aria-hidden="true" />{status}</span></Badge>;
}
export function CopyButton({ value, label }: { value: string | number; label: string }) {
  const toast = useToast();
  async function copy() {
    try {
      await navigator.clipboard.writeText(String(value));
      toast({ title: 'Copied to clipboard', detail: label, tone: 'success' });
    } catch {
      toast({ title: 'Could not copy', detail: 'Clipboard access is unavailable in this browser.', tone: 'error' });
    }
  }
  return <button type="button" className="copy-button" aria-label={`Copy ${label}`} title={`Copy ${label}`} onClick={() => void copy()}><Copy size={14} aria-hidden="true" /></button>;
}
export function Skeleton({ className = '' }: { className?: string }) { return <span className={`skeleton ${className}`} aria-hidden="true" />; }
export function LoadingTable({ rows = 5, columns = 4 }: { rows?: number; columns?: number }) {
  return <div className="skeleton-table" role="status" aria-label="Loading results">{Array.from({ length: rows }, (_, row) => <div className="skeleton-row" key={row}>{Array.from({ length: columns }, (_, column) => <Skeleton key={column} />)}</div>)}</div>;
}
export function PageTitle({ title, description, actions }: { title: string; description?: ReactNode; actions?: ReactNode }) {
  return <header className="page-title"><div><h1>{title}</h1>{description && <p className="muted">{description}</p>}</div>{actions}</header>;
}
export function StatePanel({ title, detail, action, kind = 'empty' }: { title: string; detail?: string; action?: ReactNode; kind?: 'empty' | 'loading' }) {
  const Icon = kind === 'loading' ? Clock3 : Inbox;
  return <div className={`state-panel state-${kind}`} role="status"><span className="state-illustration"><Icon size={23} aria-hidden="true" /></span><strong>{title}</strong>{detail && <p>{detail}</p>}{action}</div>;
}
export function ErrorPanel({ error, retry }: { error: unknown; retry?: () => void }) {
  const message = error instanceof Error ? error.message : 'Please try again.';
  const toast = useToast();
  useEffect(() => { toast({ title: 'Could not load data', detail: message, tone: 'error' }); }, [error, message, toast]);
  return <StatePanel title="Could not load this page" detail={message} action={retry && <Button onClick={retry}>Try again</Button>} />;
}
export function ConfirmDialog({ trigger, title, description, confirmText, onConfirm, variant = 'primary', children, disabled = false, onOpenChange }: {
  trigger: ReactNode; title: string; description: ReactNode; confirmText: string; onConfirm: () => void | Promise<void>; variant?: ButtonProps['variant']; children?: ReactNode; disabled?: boolean; onOpenChange?: (open: boolean) => void;
}) {
  return <AlertDialog.Root onOpenChange={onOpenChange}><AlertDialog.Trigger asChild>{trigger}</AlertDialog.Trigger><AlertDialog.Portal>
    <AlertDialog.Overlay className="dialog-overlay" />
    <AlertDialog.Content className="dialog-content">
      <AlertDialog.Title className="dialog-title">{title}</AlertDialog.Title>
      <AlertDialog.Description className="dialog-description">{description}</AlertDialog.Description>
      {children}
      <div className="dialog-actions"><AlertDialog.Cancel asChild><Button>Cancel</Button></AlertDialog.Cancel>
        <AlertDialog.Action asChild><Button variant={variant} disabled={disabled} onClick={onConfirm}>{confirmText}</Button></AlertDialog.Action></div>
    </AlertDialog.Content>
  </AlertDialog.Portal></AlertDialog.Root>;
}
export const Tabs = TabsPrimitive.Root;
export const TabsList = TabsPrimitive.List;
export const TabsTrigger = TabsPrimitive.Trigger;
export const TabsContent = TabsPrimitive.Content;

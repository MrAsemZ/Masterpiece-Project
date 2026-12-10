import { useEffect } from 'react';
import * as AlertDialog from '@radix-ui/react-alert-dialog';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { Check, CircleAlert, Clock3, Copy, Info } from 'lucide-react';
import { useToast } from './useToast';

/**
 * @typedef {Object} ButtonProps
 * @property {'primary'|'secondary'|'danger'|'ghost'} [variant='secondary']
 * @property {'sm'|'md'} [size='md']
 * @property {string} [className='']
 */

/**
 * @param {ButtonProps} param0
 */
export function Button({ variant = 'secondary', size = 'md', className = '', ...props }) {
  return <button className={`button button-${variant} button-${size} ${className}`} {...props} />;
}

/**
 * @typedef {Object} CardProps
 * @property {React.ReactNode} children
 * @property {string} [className='']
 */

/**
 * @param {CardProps} param0
 */
export function Card({ children, className = '' }) {
  return <section className={`card ${className}`}>{children}</section>;
}

/**
 * @typedef {Object} BadgeProps
 * @property {React.ReactNode} children
 * @property {'neutral'|'green'|'amber'|'red'} [tone='neutral']
 */

/**
 * @param {BadgeProps} param0
 */
export function Badge({ children, tone = 'neutral' }) {
  return <span className={`badge badge-${tone}`}>{children}</span>;
}

export function SampleData() { return <span className="badge badge-neutral sample-data">Sample data</span>; }

/**
 * @typedef {Object} StatusBadgeProps
 * @property {string} status
 * @property {'green'|'amber'|'red'|'neutral'} tone
 */

/**
 * @param {StatusBadgeProps} param0
 */
export function StatusBadge({ status, tone }) {
  const Icon = tone === 'green' ? Check : tone === 'amber' ? Clock3 : tone === 'red' ? CircleAlert : Info;
  return <Badge tone={tone}><span className="badge-content"><Icon size={13} aria-hidden="true" />{status}</span></Badge>;
}

/**
 * @typedef {Object} CopyButtonProps
 * @property {string|number} value
 * @property {string} label
 */

/**
 * @param {CopyButtonProps} param0
 */
export function CopyButton({ value, label }) {
  const toast = useToast();
  async function copy() {
    try {
      await navigator.clipboard.writeText(String(value));
      toast({ title: 'Copied to clipboard', detail: label, tone: 'success' });
    } catch {
      toast({ title: 'Could not copy', detail: 'Clipboard access is unavailable in this browser.', tone: 'error' });
    }
  }
  return <button type="button" className="copy-button" aria-label={`Copy ${label}`} title={`Copy ${label}`} onClick={copy}><Copy size={14} aria-hidden="true" /></button>;
}

/**
 * @typedef {Object} SkeletonProps
 * @property {string} [className='']
 */

/**
 * @param {SkeletonProps} param0
 */
export function Skeleton({ className = '' }) { return <span className={`skeleton ${className}`} aria-hidden="true" />; }

/**
 * @typedef {Object} LoadingTableProps
 * @property {number} [rows=5]
 * @property {number} [columns=4]
 */

/**
 * @param {LoadingTableProps} param0
 */
export function LoadingTable({ rows = 5, columns = 4 }) {
  return <div className="skeleton-table" role="status" aria-label="Loading results">{Array.from({ length: rows }, (_, row) => <div className="skeleton-row" key={row}>{Array.from({ length: columns }, (_, column) => <Skeleton key={column} />)}</div>)}</div>;
}

/**
 * @typedef {Object} PageTitleProps
 * @property {string} title
 * @property {React.ReactNode} [description]
 * @property {React.ReactNode} [actions]
 */

/**
 * @param {PageTitleProps} param0
 */
export function PageTitle({ title, description, actions }) {
  return <header className="page-title"><div><h1>{title}</h1>{description && <p className="muted">{description}</p>}</div>{actions}</header>;
}

/**
 * @typedef {Object} StatePanelProps
 * @property {string} title
 * @property {string} [detail]
 * @property {React.ReactNode} [action]
 * @property {'empty'|'loading'} [kind='empty']
 */

/**
 * @param {StatePanelProps} param0
 */
export function StatePanel({ title, detail, action, kind = 'empty' }) {
  return <div className={`state-panel state-${kind}`} role="status">
    <span className="state-illustration" aria-hidden="true">
      {kind === 'loading' ? <Clock3 size={23} /> :
        <svg width="30" height="30" viewBox="0 0 30 30" fill="none" stroke="currentColor" strokeWidth="1.25" strokeLinecap="round" strokeLinejoin="round">
          <path d="M6 4.5h16a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6zM6 9h18M11 9v15.5M14 13h6M14 17h6M15 21h4m-4 1.5h4" />
        </svg>}
    </span>
    <strong>{title}</strong>{detail && <p>{detail}</p>}{action}
  </div>;
}

/**
 * @typedef {Object} ErrorPanelProps
 * @property {unknown} error
 * @property {Function} [retry]
 */

/**
 * @param {ErrorPanelProps} param0
 */
export function ErrorPanel({ error, retry }) {
  const message = error instanceof Error ? error.message : 'Please try again.';
  const toast = useToast();
  useEffect(() => { toast({ title: 'Could not load data', detail: message, tone: 'error' }); }, [error, message, toast]);
  return <StatePanel title="Could not load this page" detail={message} action={retry && <Button onClick={retry}>Try again</Button>} />;
}

/**
 * @typedef {Object} ConfirmDialogProps
 * @property {React.ReactNode} trigger
 * @property {string} title
 * @property {React.ReactNode} description
 * @property {string} confirmText
 * @property {Function} onConfirm
 * @property {'primary'|'secondary'|'danger'|'ghost'} [variant]
 * @property {React.ReactNode} [children]
 * @property {boolean} [disabled=false]
 * @property {Function} [onOpenChange]
 */

/**
 * @param {ConfirmDialogProps} param0
 */
export function ConfirmDialog({ trigger, title, description, confirmText, onConfirm, variant = 'primary', children, disabled = false, onOpenChange }) {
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
import * as Dialog from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { Button, StatusBadge } from '../../components/ui';
import { getActionLabel } from './actionLabels';
import './styles/audit.css';

const secretKey = /password|passphrase|token|two.?factor|secret|recovery.?code|api.?key|private.?key|credential/i;

function redactSecrets(value) {
  if (Array.isArray(value)) return value.map(redactSecrets);
  if (value && typeof value === 'object') return Object.fromEntries(
    Object.entries(value)
      .filter(([key]) => !secretKey.test(key))
      .map(([key, entry]) => [key, redactSecrets(entry)])
  );
  return value;
}

function prettyJson(value) {
  if (value === undefined) return '—';
  if (value === null) return 'null';
  if (typeof value === 'string') return value;
  try { return JSON.stringify(value, null, 2); } catch { return String(value); }
}

/**
 * @typedef {Object} ChangeRow
 * @property {string} field
 * @property {unknown} before
 * @property {unknown} after
 */

/**
 * @param {AuditEvent} event
 * @returns {ChangeRow[]}
 */
function computeChanges(event) {
  const before = (redactSecrets(event.before_values ?? {}) ?? {});
  const after = (redactSecrets(event.after_values ?? {}) ?? {});
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])]
    .filter(key => JSON.stringify(before[key]) !== JSON.stringify(after[key]));
  return keys.map(key => ({ field: key, before: before[key], after: after[key] }));
}

function fullDate(value) {
  return new Date(value).toLocaleString(undefined, {
    weekday: 'long', month: 'long', day: 'numeric', year: 'numeric',
    hour: 'numeric', minute: '2-digit', second: '2-digit', timeZoneName: 'short'
  });
}

export function ChangesDialog({ event }) {
  const changes = computeChanges(event);
  if (!changes.length) return <span className="diff-none">No changes</span>;

  const userName = event.user?.name ?? (event.user_id == null ? 'System' : `#${event.user_id}`);
  const userEmail = event.user?.email ?? '';
  const actorLabel = event.actor === 'admin' && event.acting_as_admin_id
    ? `admin (acting as #${event.acting_as_admin_id})`
    : event.actor;

  return (
    <Dialog.Root>
      <Dialog.Trigger asChild>
        <Button size="sm" className="audit-change-trigger">View changes</Button>
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="changes-dialog-overlay audit-dialog-overlay" />
        <Dialog.Content className="audit-dialog">
          <header className="audit-dialog-header">
            <div className="audit-dialog-title-row">
              <div>
                <Dialog.Title>{getActionLabel(event.action)}</Dialog.Title>
                <Dialog.Description className="audit-dialog-meta">
                  <span>Event #{event.id}</span>
                  <time dateTime={event.created_at}>{fullDate(event.created_at)}</time>
                </Dialog.Description>
              </div>
              <Dialog.Close asChild>
                <button type="button" className="audit-dialog-close" aria-label="Close changes dialog" title="Close changes dialog">
                  <X size={20} aria-hidden="true" />
                </button>
              </Dialog.Close>
            </div>
          </header>

          <div className="audit-dialog-body" role="region" aria-label="Event details and field changes" tabIndex={0}>
            <dl className="audit-dialog-details">
              <div><dt>Actor</dt><dd>{actorLabel}</dd></div>
              <div><dt>About</dt><dd>{userName}{userEmail && <span> · {userEmail}</span>}</dd></div>
              <div><dt>IP</dt><dd>{event.ip ?? '—'}</dd></div>
              {event.user?.status && (
                <div>
                  <dt>User status</dt>
                  <dd><StatusBadge status={event.user.status} tone={event.user.status === 'active' ? 'green' : event.user.status === 'suspended' ? 'red' : 'neutral'} /></dd>
                </div>
              )}
            </dl>
            <ul className="audit-diff-list" aria-label="Field changes">
              {changes.map(change => (
                <li className="audit-diff-field" key={change.field}>
                  <h3><code>{change.field}</code></h3>
                  <dl className="audit-diff-values">
                    <div><dt>Before</dt><dd><pre>{prettyJson(change.before)}</pre></dd></div>
                    <div><dt>After</dt><dd><pre>{prettyJson(change.after)}</pre></dd></div>
                  </dl>
                </li>
              ))}
            </ul>
          </div>

          <footer className="audit-dialog-footer">
            <Dialog.Close asChild><Button variant="secondary">Close</Button></Dialog.Close>
          </footer>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
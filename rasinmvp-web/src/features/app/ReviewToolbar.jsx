import { useRef, useState } from 'react';
import * as Popover from '@radix-ui/react-popover';
import { Filter, ListChecks, List, ChevronDown } from 'lucide-react';
import { ReviewAccountFilter } from './ReviewResolutionActions';
import { ActionButton } from './shared';

const sourceOptions = { all: 'All transactions', ai: 'Rasin AI', rule: 'Saved and built-in', none: 'No suggestion' };

export function ReviewToolbar({
  view, views, data, changing, onView, account, source, accountOptions, accountUnavailable, onAccount, onSource, onClear,
  onList, batch, onBatch,
}) {
  const [batchOpen, setBatchOpen] = useState(false);
  const batchTrigger = useRef(null);
  const movingFocus = useRef(false);
  const filterCount = Number(Boolean(account)) + Number(source !== 'all');
  const pending = view === 'pending';

  function openBatch(type) {
    movingFocus.current = true;
    setBatchOpen(false);
    onBatch(type, batchTrigger.current);
  }

  return <div className="review-navigation">
    <nav className="review-views" aria-label="Review views">
      {Object.entries(views).map(([key, label]) => <button key={key} type="button" aria-pressed={key === view}
        disabled={changing} onClick={() => onView(key)}>
        <span>{label}</span>{data && <span className="review-tab-count">{data.counts[key] ?? 0}</span>}
      </button>)}
    </nav>
    <div className="review-tools">
      {onList && <button type="button" className="button button-secondary review-list-trigger" aria-haspopup="dialog" disabled={changing}
        onClick={onList}><List size={16} aria-hidden="true" /> Transactions</button>}
      <Popover.Root>
        <Popover.Trigger className="button button-secondary" disabled={changing}><Filter size={15} aria-hidden="true" />
          Filters{filterCount > 0 && <span className="review-filter-count">{filterCount}</span>}
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content className="review-tool-popover" align="end" sideOffset={6} collisionPadding={12} aria-label="Transaction filters">
            <ReviewAccountFilter accounts={accountOptions} selected={account} disabled={changing || accountUnavailable} onChange={onAccount} />
            {pending && <label htmlFor="review-source-filter">Suggestion source
              <select id="review-source-filter" value={source} disabled={changing} onChange={event => onSource(event.target.value)}>
                {Object.entries(sourceOptions).map(([key, label]) => <option value={key} key={key}>{label}</option>)}
              </select>
            </label>}
            {filterCount > 0 && <button type="button" className="button button-ghost" disabled={changing} onClick={onClear}>Reset filters</button>}
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>
      {batch && <ActionButton disabled={batch.locked || batch.loading || !!batch.error || !batch.ready}
        onClick={event => onBatch('bulk', event.currentTarget)}>Approve high confidence ({batch.ready})</ActionButton>}
      {batch && <Popover.Root open={batchOpen} onOpenChange={setBatchOpen}>
        <Popover.Trigger ref={batchTrigger} className="button button-secondary" disabled={changing}>
          <ListChecks size={16} aria-hidden="true" /> Batch actions <ChevronDown size={13} aria-hidden="true" />
        </Popover.Trigger>
        <Popover.Portal>
          <Popover.Content className="review-tool-popover review-batch-popover" align="end" sideOffset={6}
            collisionPadding={12} aria-label="Batch actions" onCloseAutoFocus={event => {
              if (movingFocus.current) {
                event.preventDefault();
                movingFocus.current = false;
              }
            }}>
            {(batch.loading || batch.error || !batch.ready) && <p role="status">
              {batch.loading ? 'Checking which transactions can be approved…'
                : batch.error ? 'Could not check approvals. Refresh the queue and try again.' : 'No high-confidence transactions are ready to approve.'}
            </p>}
            <ActionButton disabled={batch.locked}
              onClick={() => openBatch('reconcile')}>Move selected to Needs attention</ActionButton>
          </Popover.Content>
        </Popover.Portal>
      </Popover.Root>}
    </div>
  </div>;
}

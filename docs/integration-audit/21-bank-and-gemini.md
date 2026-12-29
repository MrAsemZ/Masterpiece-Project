# Phase 2 verification

20 December 2026. The customer browser was read only. All imports, jobs, failures and provider calls described below used disposable SQLite memory. No saved customer transaction was changed.

## Browser evidence

In the existing Edge customer session, Review showed 148 pending transactions. The new source filters reported 5 AI suggestions, 8 rule suggestions and 135 with no saved category proposal. Opening AI showed Travel at 95% and a Travel suggestion at 100%. Rules showed a 90% rule match. The 100% AI result remained pending and presented an Approve transaction control. I did not approve it. No suggestion on the first unfiltered page was an incomplete view of the queue, which the new filters address.

Bank connections showed connected Sandbox accounts and the new warning that automatic bank updates are off. The existing configuration has neither a reachable webhook nor scheduled catch-up enabled. I did not trigger a sync in Edge. The Assistant page identified Gemini. I did not submit an existing customer's question.

## Executed isolated checks

- A fresh synthetic CSV queued one eligible unmatched purchase automatically. The existing queue worker path called real Gemini. Google returned HTTP 200 with STOP. The saved answer was Travel at 90% with a reason, while GitHub kept a 90% local rule and a refund stayed manual. All transactions remained pending and no entry was posted.
- The hourly catch-up event, when enabled in memory, queued one bank sync. A simulated Plaid page created two purchases. One entered Gemini's queue. A real Gemini call returned Travel at 95% with a reason. A second scheduler pass skipped the recently synced connection.
- A simulated multi-page Plaid failure preserved the cursor and committed rows. Restart applied remaining updates once. A login-required response marked the connection for reconnection. A removed row left review, and a changed pending purchase retained one transaction.
- A bank change before Gemini started originally left two jobs for the same purchase. The old job now checks a server-side input fingerprint and skipped the model call. The latest job made one provider call and used the revised amount. No provider text is stored on the queued job.
- In memory, 429 and 503 responses scheduled bounded retries. The third attempt saved a 100% suggestion while the transaction remained pending with zero postings. An exhausted request became unavailable. A 91-second wait displayed delayed and blocked a duplicate request. Invalid category, no match and a category edit while Gemini was working all preserved customer control.
- A real Gemini assistant reply to a synthetic question was saved and reloaded in memory. A question containing contact information was rejected. Another customer saw no chat history.

## Limits

The browser check proves that previously saved AI suggestions render, including confidence and explicit approval. The real new-suggestion check ran through the current application code and real Gemini in disposable memory, outside the existing browser. It does not establish that the current long-running worker has reloaded these edits. That worker started before this batch. It also does not prove unattended Plaid Sandbox delivery in the saved workspace. The configured bank catch-up and webhook modes are both off. The 135 rows without a category proposal include several possible states and cannot be called 135 Gemini failures.

A full MySQL PHPUnit suite was not run because it refreshes test tables, which conflicts with the standing no-database-change instruction. New PHPUnit cases were written and checked for PHP syntax. The in-memory cases ran as described.

## Review points

1. Reopen Review and use the source filters. An AI score never authorizes an approval.
2. For unattended Sandbox bank updates, review a reachable webhook or enable the existing scheduled catch-up mode, then run a scheduler and current queue worker under supervision. This needs a separate operating decision. The current UI identifies the manual-only state.
3. Check provider quota and privacy handling before sending real customer descriptions. The synthetic tests used fictional descriptions and did not print credentials.

No dev server, worker, watcher or browser was started. One-shot PHP, build, lint and inspection processes exited. The user's existing Vite, API, worker and Edge session were left running.

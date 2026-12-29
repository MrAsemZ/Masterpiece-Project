# Background processing and recovery

The runtime selected a database-backed queue. No PHP worker, scheduler or Stripe listener was observed in the local process check. No background processing was started during this audit.

| Work | Trigger and execution | Recovery semantics | Operator evidence needed |
|---|---|---|---|
| CSV | [ImportController.php:17-24](../../api/app/Http/Controllers/Api/ImportController.php#L17) processes the batch in the request | Batch lookup and per-account duplicate checks | Request duration, memory, largest supported file, duplicate counts after retry |
| Plaid | Creation, manual sync or signed callback queues SyncPlaidConnection on default | [SyncPlaidConnection.php:13-24](../../api/app/Jobs/SyncPlaidConnection.php#L13) has three attempts with 15 and 60 second backoff | Oldest job, failed jobs, cursor progress, last successful sync, reconnect count |
| Bank cursor | [PlaidSync.php:22-112](../../api/app/Services/Banking/PlaidSync.php#L22) reads pages and rechecks under lock | Mutation during pagination restarts from the cursor. Login-required transitions to reconnect_required | Race two deliveries, fail mid-page, assert one committed delta and unchanged cursor on failure |
| Category inference | [TransactionSuggestion.php:60-71](../../api/app/Services/Categorization/TransactionSuggestion.php#L60) queues eligible IDs after commit on gemini | [SuggestWithGemini.php:16-69](../../api/app/Jobs/SuggestWithGemini.php#L16) has one attempt and rechecks inputs. Unmatched remains reviewable | Queue age, provider timeouts, unmatched volume and stale answer discards |
| Assistant | [ChatController.php:32-46](../../api/app/Http/Controllers/Api/ChatController.php#L32) responds synchronously then stores a pair | Browser draft can survive failure | Latency, failure, duplicate prompt risk after lost response |
| Stripe | [StripeReconciler.php:19-76](../../api/app/Services/Billing/StripeReconciler.php#L19) reconciles in webhook request | Event identity and provider retrieval. Test failure before completion and later replay | Last verified event, missing events, unmatched customer, provider/local divergence |
| Digest | [api/routes/console.php:13-21](../../api/routes/console.php#L13) schedules rasin:digest every five minutes without overlap when available | Per-user day claim. Failed or interrupted delivery requires reconciliation | Scheduler heartbeat, claimed age, sent, failed, skipped and missed windows |
| SMS | [SmsChallenges.php:22-86](../../api/app/Services/Auth/SmsChallenges.php#L22) and [TwilioSmsVerification.php:44-55](../../api/app/Services/Auth/TwilioSmsVerification.php#L44) run inline | Throttle, expiry and one-time challenge | Provider errors and abuse metrics without codes or phone numbers |
| Account events | [AppServiceProvider.php:79-125](../../api/app/Providers/AppServiceProvider.php#L79) listens for defined Fortify events | Check successful and failed paths, including link generation | Audit count by event without message contents |

## Timing matters

- The bank status poll does not fetch a provider delta. There is no independent periodic Plaid catch-up registered in the inspected console routes. Long sequences of 500-row pages with a 15-second request timeout can exceed a worker timeout. Measure actual runtime before choosing worker timeout and a longer queue retry interval.
- The default worker does not drain gemini. A running inference worker also cannot bypass the feature switch. Browser suggestion refresh is bounded. Revisit the queue after delayed work and preserve unsaved choices.
- [DailyDigestSender.php:32-55](../../api/app/Services/Notifications/DailyDigestSender.php#L32) checks local time from 00:05 through 01:04 for the previous day, including the opt-in cutoff. [DailyDigestSender.php:76-104](../../api/app/Services/Notifications/DailyDigestSender.php#L76) claims a day before delivery. An existing failed or interrupted claim can prevent a later automatic send. Reconcile provider delivery before retry. No automatic backfill for a missed whole window was found.
- [DailyDigestSender.php:110-128](../../api/app/Services/Notifications/DailyDigestSender.php#L110) counts transactions and suggestions by creation time and accepted or corrected suggestions by approval time. A model update after midnight could be attributed to the earlier day. Test a delayed answer and agree whether the digest describes activity or original imports.

## Runbook for a separately authorized rehearsal

The following commands are references only. Workers can mutate data and call providers. First verify the effective environment, database, queue, isolated cache, synthetic data, mock transports and owner authorization. Never attach a test worker to development jobs.

| Directory | Purpose | Command |
|---|---|---|
| api | Serve local HTTP, verify port first | `php artisan serve --host=localhost --port=8000 --tries=1` |
| rasinmvp-web | Serve web, fail if occupied | `npm run dev -- --host localhost --port 5173 --strictPort` |
| api | Drain only approved bank jobs | `php artisan queue:work --queue=default --stop-when-empty` |
| api | Drain only approved suggestion jobs | `php artisan queue:work --queue=gemini --stop-when-empty` |
| api | Inspect scheduled work | `php artisan schedule:list` |
| api | Run due commands in an isolated rehearsal | `php artisan schedule:run` |
| Operator terminal | Forward test events if CLI is available and approved | `stripe listen --forward-to http://localhost:8000/api/billing/webhook/stripe` |

Stop on an occupied port and identify its holder. Keep listener credentials private. In production, use supervised independent queues, one scheduler heartbeat each minute, shared locking where needed, worker reload after deployment, monitored retries and direct HTTPS callbacks. Do not run development servers or the Stripe CLI as production infrastructure.

Engineering owns failed jobs, stalled cursors and scheduler alarms. Support needs a non-sensitive incident reference and a customer-visible retry path. The owner approves financial reconciliation, exceptions, resend policy and spend. Preserve original records, stop affected automation when state is uncertain and verify the final state before replay.

---

[Summary](00-executive-summary.md) · [Next · end to end journeys](08-end-to-end-journeys.md) · [Evidence](14-evidence-index.md)


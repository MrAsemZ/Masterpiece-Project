# Phase 1 • Journal inspection

19 December 2026 · Local customer browser and separate disposable fixtures

**Status** — Read-only diagnosis implemented. Historical reconciliation is blocked. The reason for the five missing entries is unverified. Seeing Bank feed identifies the source only. It does not establish that the sync caused a missing posting.

## Browser evidence

Used the existing signed-in Edge session on localhost. Opened Dashboard → Inspect journal, followed the missing-entries link to Transactions, then opened Chart of Accounts → Inspect journal. The year and all-time inspections each listed five bank-feed references. Matching transaction numbers and dates appeared on all three screens. The filtered history showed five read-only merchant-rule cells. Hiding the references restored the disclosure button. After changing the accessible names, Edge exposed separate reference, date and source phrases on both warning screens.

The dashboard still displayed Totals unavailable and Accounts still displayed Balances unavailable. The account directory remained present. Keep the references inside the signed-in application. No merchant, account identifier, amount, provider identifier or credential belongs in this report.

**Manual check** — Open Dashboard → Inspect journal. Compare the references to the missing-entry link and to Accounts. Confirm the relevant approvals against the original bank statement and available audit history with the owner. Never reimport or repeat approval as a repair.

## Isolated checks executed

Used disposable SQLite in memory with a database identity guard, synthetic data, no external HTTP calls and no MySQL triggers. Requests used the Laravel HTTP kernel for the diagnostic and history paths. The approval and banking cases called services directly.

| Case | Observed |
| --- | --- |
| Structural diagnostics | 11 missing postings, 1 transaction with multiple entries, 1 unmatched entry, 2 entries with invalid line counts and 1 bank change. All five detail totals matched summary counts. The second page returned the eleventh reference. |
| Scope and privacy | Earlier year included only in all-time, future excluded. Removed approved row visible only in missing inspection. Second customer saw zero missing rows. A foreign-linked entry exposed only its own type, ID and date. Invalid issue and page zero returned 422. Audit count unchanged. |
| Single and bulk approvals | Three synthetic purchases of $100, $9 and $10 produced three balanced entries and six lines. The repeated single approval returned 409. Bulk skipped the already approved row and a repeat bulk request added nothing. Dashboard and chart each reported 11900 expense cents, dashboard net profit was −11900 cents. |
| Posting failure | An injected exception left the fourth transaction and suggestion pending with unchanged audit and posting counts. |
| Simulated bank and AI path | Two inputs, one automatic Gemini queue job consumed in process, rule 90% and simulated AI 95%, both pending with zero postings. Repeat sync created no extra rows or jobs. Two explicit approvals produced two entries and four lines. A later simulated removal and amount change flagged both bank references and preserved the original amount and entry count. |
| Build and static checks | Vite output in a temporary directory, final line “✓ built in 1.16s”. Lint ended with “> oxlint”, exit 0. All seven changed PHP files reported no syntax errors. |

**Unverified** — Real Plaid callbacks, live Gemini, autonomous worker consumption, MySQL concurrency and triggers, full PHPUnit, and the new PHPUnit regression test. The normal suite refreshes database tables, which conflicts with the current database restriction. No persistent test database was used. No posting, repair, account edit or import was submitted from the browser. Normal authenticated page reads can trigger existing session and activity tracking.

## Owner handoff

1. From the signed-in inspection, identify each transaction by number and date. Check the original source, category, approval event and historical deployment context. Compare journal ownership and dates. Escalate cross-customer anomalies separately.
2. The current posting service rejects a historical approval without a fresh status transition. Never bypass that restriction. An owner-controlled investigation and separately authorized correction are required. Preserve evidence and prepare a dry run, rollback procedure and append-only history before any write.
3. After an approved repair, recheck structural counts, the verified reports, account mapping and independent expected balances. A zero diagnostic count alone cannot certify the books. Keep paid onboarding on hold.

## Files changed in this step

- `api/app/Services/BookStatus.php` — Share the customer-scoped checks between summary counts and ordered reference pages.
- `api/app/Http/Requests/Api/BookStatusRequest.php` — Validate the scope, issue and page.
- `api/app/Http/Controllers/Api/AccountController.php` — Handle the optional inspection request.
- `api/app/Http/Resources/Api/BookReferenceResource.php` — Limit each reference to its safe display fields.
- `api/app/Services/CustomerTransactions.php` — Include removed approvals in the missing-entry filter only.
- `api/app/Http/Resources/Api/TransactionResource.php` — Identify a removed record in that inspection.
- `api/tests/Feature/ConnectedWorkflowTest.php` — Add cross-customer, privacy, history and validation regression assertions.
- `rasinmvp-web/src/features/app/BookWarning.jsx` — Show the inspection and a diagnostic failure state in both reports.
- `rasinmvp-web/src/features/app/BookReferences.jsx` — Render on-demand references, next steps and paging.
- `rasinmvp-web/src/features/app/book-warning.css` — Lay out reference rows, numbers and mobile controls.
- `rasinmvp-web/src/features/app/TransactionsPage.jsx` — Show matching IDs and suppress rule actions during inspection.
- `docs/user-app-endpoints.md` — Document the optional query and response shapes.
- `docs/rasin-seven-phase-plan.md` — Set delivery order, dependencies, tasks and acceptance evidence.
- `docs/rasin-product-checklist.md` — Link the current delivery plan and journal findings.
- `PROJECT_PLAN.md` — Record status, roadmap and remaining owner dependency.
- `docs/integration-audit/20-journal-inspection.md` — Record checks, limitations and handoff.

No servers, watchers, workers or browsers were started for this step. One-shot PHP, build, lint and file inspection commands exited. The pre-existing browser and services were left running.

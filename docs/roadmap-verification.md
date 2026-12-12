# Rasin implementation and verification · December 12, 2026

**Ready for local review with synthetic data.** The browser now uses Laravel sessions and customer records. The public demo is separate. Admin subscriptions still show labelled sample data. Account creation in the chart remains disabled because there is no corresponding write endpoint.

## What changed

| Area | Outcome and evidence |
| --- | --- |
| Session and access | A clean browser with a stale mock login was redirected to sign in. Registration, reload, logout, customer login and admin login ran through the Laravel kernel. Impersonation opened the customer area. A profile write returned 403. Exit returned to Users. |
| Import and review | The initial four-row CSV kept two identical same-day purchases. Replay left four rows. Creating, selecting, saving and confirming a category produced no postings. GitHub approval posted 10,000 cents on each side. Bulk confirmation added the two eligible rows. After the last manual approval, four entries had eight lines and 12,100 cents on each side. |
| Transaction history and preferences | Search, status, category, date range and server sorting reached Laravel in the query string. A renamed business, opted-in email summary and demo conversation survived reload. |
| Accounting and tax presentation | Dashboard and Chart of Accounts use the existing book reports. The 2026 federal scenario is explicitly requested after the assumptions. Pending transactions blocked the preview with 409. Resolving them enabled the result. Recording a payment refreshed the preview without changing journal totals. The accounting and tax engines are unchanged. |
| Import and approval performance | The importer fingerprints rows before taking the account lock and writes groups of 250. Audit filtering is shared with ordinary model events. Bulk approval locks the transactions first and preloads dependencies. [Batch tests](../api/tests/Feature/BatchOperationsTest.php) cover replay, audit rows, rollback and query budgets. |
| Suggestions and chat | Local merchant and keyword rules run first. With explicit opt-in, Gemini can suggest a system category for an unmatched row. A worker rechecks the pending row before saving. Even a 100% suggestion needs approval. The assistant receives only the current question. [Provider tests](../api/tests/Feature/GeminiTest.php) used simulated HTTP. See [setup and restrictions](gemini.md). |
| UX and accessibility | The dashboard brings pending items above the chart on phones. Verified pointer confirmation, grouped Undo, closed-account restrictions, audit focus return, reduced motion and keyboard shortcuts. At 390 × 844 the audit dialog filled the viewport with stacked values. |
| Integrations and QA | Automated checks exercised Plaid sync, Stripe billing and webhook state, daily digest settings and SMS challenges. No external financial transaction, bank connection, message delivery or live AI request was made. |

## Test boundary

The existing PHP and Node listeners held both fixed ports. The harness left them untouched. Playwright opened the production React build with intercepted localhost requests. A separate PHP process passed those requests to the Laravel HTTP kernel, held session cookies in memory and rolled back each synthetic run. The framework was in testing mode. Actual network CORS, browser cookie attributes and CSRF enforcement remain unverified. The visual matrix and simulated failure cases used fixture responses.

Only the pre-existing `rasinmvp_test` schema was used. The guard checked Laravel's effective configuration, the active MySQL database name and the empty test tables. It prohibited destructive commands and skipped schema refresh. No migration, reset, new package or change to the development database was required.

| Check | Observed result |
| --- | --- |
| Production build in an external output directory | Exit 0, built in 2.16 s |
| Frontend lint | Exit 0, no diagnostics |
| Guarded full PHPUnit | OK (173 tests, 3936 assertions) |
| Browser routes | 26 screens × 3 widths × 2 themes. All 156 had headings. No page overflow, uncaught page errors or missing fixture routes in this matrix. |
| Appearance combinations | 120 renders covering both densities, both themes and standard or high contrast. All settings matched. |
| Automated accessibility sampling | 1,397 solid-color samples met their size-based thresholds. Eight routes fit a simulated 200% CSS zoom. The 320 px check also found no page overflow. Manual screen reader, native zoom and touch testing remain open. |

### Local performance

These measurements use synthetic data and the in-process kernel. They describe this machine under test, without production network traffic. Earlier and repeat measurements were separate runs.

| Work | Earlier audit | Repeat after changes |
| --- | --- | --- |
| Import 10,000 rows | 108.76 s, 40,028 queries | 15.42 s, 228 queries, 48 MiB peak |
| Bulk approve 100 | 6.89 s, 2,202 queries | 3.42 s, 1,805 queries, all 100 approved |

The paced read test alternated dashboard, review, pending transactions and chart of accounts against 100 or 10,000 rows per customer. Ten workers across six stages returned 1,199 HTTP 200 responses. The separate ten-minute soak and 15-second recovery returned 907 HTTP 200 responses. The five-customer, 10,000-row stage had a 14.08 s p95 during overlapping work. An isolated repeat returned 427 HTTP 200 responses, p95 161.44 ms and maximum 203.22 ms. The difference remains unexplained. The tests used separate customers and READ COMMITTED isolation. Repeat on a production-like environment before making a capacity commitment. Import remains synchronous.

## Before release

1. Check sign-in, CSRF cookies, logout and session expiry on the actual localhost browser and API pair. Test another browser and an assistive technology user journey.
2. Validate [Plaid Sandbox](plaid-sandbox.md) Link, webhook delivery, bank removal and worker recovery with a test institution. Check [Stripe Sandbox](stripe-sandbox.md) Checkout, signed webhook, receipt, portal and cancellation with provider test data. Confirm the deployment schema independently before enabling billing.
3. Verify the email scheduler and OTP delivery with approved test destinations. Set an approved public support address. Legal and tax review remain owner decisions.
4. Leave Gemini disabled for real customer data pending review of the provider terms, privacy, costs and accuracy. A simulated 100% response verifies approval controls. Real-world quality remains unmeasured.
5. Investigate concurrent latency and profile posting costs with the accounting owner. Approval reversals, historical reconciliation, custom account creation and the real admin subscriptions endpoint remain separate work.

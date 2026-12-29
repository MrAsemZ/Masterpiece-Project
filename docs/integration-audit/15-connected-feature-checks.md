# What works from the screen through MySQL

16 December 2026 · WAMP follow-up · synthetic customers and administrator

**Signup works. The chart reads actual balances. Customers cannot add a standalone account or build a nested tree.** Creating an expense category through Review is connected and produces a corresponding ledger account.

**Fix first** — The bulk approval dialog can post a different category from the one it shows. This was reproduced twice. See the [original confirmation](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/bulk-confirmation.png), [resulting transaction](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/posted-activity.png) and [posted balances](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/posted-accounts.png).

This follow-up supersedes the earlier database-unavailable finding for the flows below. The original fixture audit remains a separate snapshot. No application fixes are included.

## Accounts and the account tree

| Customer action | Result | Evidence |
|---|---|---|
| Register a business | PASS | POST /register 201, GET /api/user 200 and GET /api/dashboard 200. One user, 19 accounts in MySQL |
| Open Chart of Accounts | PASS | GET /api/chart-of-accounts 200. [Starter chart](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/starter-accounts.png) shows one asset, one liability, one equity, two income and fourteen expense accounts |
| Filter, search and collapse | PASS | After creating an extra expense category, Expenses displayed 15 accounts. Searching code 5000 returned exactly Software & subscriptions. Collapsing the section hid the row |
| Add a standalone checking or card account | UNAVAILABLE | Add account was disabled. An authenticated POST /api/accounts returned 405. GET /api/accounts?importable=true returned 200 |
| Create a category and linked expense account | PASS | POST /api/categories 201 returned Studio Tools at 0% and unreviewed. The chart grew from 19 to 20 accounts. Code 5001 held $12 after approval |
| Confirm category settings and save selection | PASS | PATCH /api/categories/{id} 200 and PATCH /api/review-queue/{id}/category 200. The selection survived reopening Review |
| Make a parent, subaccount or nested rollup | MISSING | The screen groups by type. The [account schema](../../api/database/migrations/2026_11_26_094858_create_accounts_table.php), [API](../../api/app/Http/Controllers/Api/ChartOfAccountsController.php) and [React view](../../rasinmvp-web/src/features/app/AccountsPage.jsx) have no parent relationship or nesting operation |
| Rename, move, archive or open the ledger by clicking an account | MISSING | No such controls in the inspected chart or matching account mutations in the route inventory. Account rows display amounts |
| Distinguish account origin | PARTIAL | Studio Tools appeared as “System account” because [the category creation hook](../../api/app/Models/Category.php#L52) marks generated accounts as system. The simulated linked bank appeared as “Custom account”. Confirm whether these labels communicate the intended source |

**How to connect the missing pieces** — For standalone accounts, agree on the valid source types and unique per-customer codes. Wire the existing form to a customer-scoped POST and refresh both Chart and the CSV picker. Test collision, foreign ownership, impersonation and reopening. For a transaction drill-down, the existing transaction query accepts account_id. A real hierarchy needs its own design for parent ownership, cycle prevention, type compatibility and rollups. No hierarchy or schema change was attempted.

## Import, review and books

| Action | Result | Evidence |
|---|---|---|
| Select import account and upload CSV | PASS | The picker showed Checking and Credit Card. Multipart POST /api/imports returned 202. Four pending purchases included two identical café rows |
| Replay the same CSV | PASS | First batch imported four and skipped zero. Replay imported zero and skipped four |
| Show row errors | PASS | One valid row imported. Lines 2 and 3 displayed missing date and invalid amount. A separate file missing the amount column returned 422 |
| See suggestions | PASS for rules | GitHub and both café rows were eligible for high-confidence review. North Lane had no suggestion |
| Reject and replace | PASS | Reject returned 200. Selecting Office expense and approving saved that change in transaction history |
| Single approval | PASS | POST /api/review-queue/{id}/approve 200. Reopening the chart after GitHub showed Checking −$100 and Software +$100 |
| Normal bulk approval | PASS | POST /api/review-queue/approve-bulk 200. The two remaining café purchases posted once each |
| Approve from a stale tab | FAIL | The visible Software confirmation produced an Office expense posting. Reproduction below |
| Search, filter and sort history | PASS | GET /api/transactions with q, status, sort, category_id, from and to returned 200. React displayed one matching approved $100 purchase |
| Save an always-use rule | PASS | POST /api/rules 201. A later GitHub purchase suggested Office expense at 100%, with merchant-rule attribution |
| Automatically approve at 100% | INTENTIONALLY OFF | The new row stayed pending. Journal count stayed at one in this scenario. The rule selected a category only |
| Reconcile books and dashboard | PASS for this case | Four entries, eight lines, 12,100 cents debit and 12,100 cents credit. [Dashboard](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/dashboard.png) showed $121 expenses, −$121 net and zero pending |
| Reconcile accounts after reload | PASS | [Chart](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/accounts-after-approval.png) showed Checking −$121, Software $100, Meals $9 and Studio Tools $12 |
| Explore monthly chart | PASS with synthetic bank data | Pinning January showed −$8.25. View approved transactions requested status=approved, from=2026-01-01 and to=2026-01-31. One matching row appeared |

### Reproduce the incorrect bulk posting

1. Open Review in tab A with a GitHub purchase suggested as Software & subscriptions. Open the high-confidence confirmation.
2. In tab B of the same session, change GitHub to Office expense and click Save category. The PATCH returned 200.
3. Return to A. The dialog still displays Software & subscriptions for $100. Confirm remains enabled.
4. Confirm in A. The bulk POST returned 200. The chart then showed Office expense $100 and Software $0.

[React submits IDs](../../rasinmvp-web/src/features/app/ReviewPage.jsx#L223). [Laravel locks the current rows and prefers saved categories](../../api/app/Services/Review/CustomerReview.php#L74). Locking prevents a simultaneous write during processing but does not compare the current values with the earlier confirmation. Propose a server-generated snapshot tied to the reviewed transaction, amount, source, category and suggestion. Compare under lock, skip or reject changed rows and require a fresh confirmation. Recheck the two-tab case and the ordinary bulk path before release. Single-row stale amounts remain unverified.

## Tax, assistant, banks and profile

| Action | Result | Evidence |
|---|---|---|
| Request preview with pending purchases | PASS | The explicit 2026 estimate returned 409 with a visible instruction to finish review |
| Request preview after approval | PASS for wiring | GET /api/tax-estimate with the 2026 scenario returned 200. [Preview](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/tax-preview.png) showed $116.50 deductible against $121 of expenses, including $4.50 of the $9 Meals total |
| Record a payment | PASS | POST /api/tax-payments 201. Reload showed [March 15 and $20](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/tax-payment.png). This records history only |
| Assistant before first approval | PASS | Customer saw the first-approval requirement |
| Send and retrieve chat | PARTIAL | POST /api/assistant/messages 201, GET 200. [History](../../../../../Users/Orange/.codex/visualizations/2026/11/30/01a22c4c-03c0-7850-bf46-40e7a418cfe8/Rasin-Frontend-Evolution/connected-checks-20261216/assistant.png) showed the question and a clearly labelled demo reply after reopening. Live Gemini was not tested |
| Connect bank and sync | PARTIAL | Simulated Plaid Link and provider HTTP. Real Rasin link-token 200, exchange 201, manual sync 202. Repeated sync left one purchase. Approval posted $8.25 to the connected account. The CSV picker correctly excluded it |
| Update name and business | PASS | PATCH /api/profile 200. Both fields persisted after reopening |
| Update password and sign in | PASS | PUT /user/password 200, POST /logout 204, POST /login 200 with the new password |
| Forgot password | FAIL | POST /forgot-password returned 500 for the registered customer. Laravel threw RouteNotFoundException constructing the mail. Build a trusted link to the existing React reset page and verify expiry and reuse |
| Daily email preferences | PASS for settings | PATCH /api/notifications/daily-digest 200. Enabled and America/New_York survived reopening. No delivery attempted |
| SMS | CONFIGURATION REQUIRED | GET /api/security/sms 200. UI reported delivery unavailable. Enrollment, verification and real SMS remain unverified |
| Billing | BLOCKED | GET /api/billing?page=1 returned 503 with the local configuration. [Signing secret guard](../../api/app/Services/Billing/StripeService.php#L41) rejected it. Checkout, portal and receipts were not exercised |

## Administration and isolation

| Action | Result | Evidence |
|---|---|---|
| Customer separation | PASS for tested IDs | A second browser customer had a new dashboard and received 404 on the first customer’s batch. A customer request for admin users returned 403 |
| Admin overview and metrics | PARTIAL | Both GETs returned 200. Customer counts rendered. Paid subscription reconciliation remains unverified |
| Recent import errors | FAIL | A successful four-row batch with an empty error array appeared as one logged import error. [Importer](../../api/app/Services/Import/CustomerCsvImporter.php#L50) stores an array. [Overview](../../api/app/Http/Controllers/Admin/AdminOverviewController.php#L33) counts any non-null value. Include failed batches or nonempty errors only |
| Find and open customer | PASS | Search, active status and trial filters reached the API together. View opened detail and showed the posted GitHub journal entry |
| Suspend and restore | PASS | Both confirmed POSTs returned 200. The existing customer session received 403 while suspended. The detail control changed back after restoration |
| Read-only impersonation | PASS | Start 200, banner visible, write control disabled. A direct authenticated profile write and admin users request both returned 403. Exit returned 200 |
| Audit log | PASS | Actor and from-date reached Laravel together. View changes opened. Escape closed it and focus returned to the trigger |
| Accuracy | PASS for agreement display | API and screen reported two unchanged and one changed out of three approvals, 66.67%, under keyword rules. This is not a measurement of Gemini quality |
| Admin subscriptions | SAMPLE | The sample label appeared and no subscription API request was made |

## Test boundaries and cleanup

- Edge used the existing React production build on localhost port 5173. A temporary HTTP adapter on localhost port 8000 passed requests through the Laravel HTTP kernel with cookie sessions, CSRF enabled and the actual controllers, services and MySQL queries. The adapter reconstructed uploaded files and kept one transaction open for rollback. This was not an Apache or ordinary multi-worker deployment test.
- The preflight checked both Laravel configuration and the live MySQL connection for rasinmvp_test. All 26 migration names were recorded, six append-only triggers were present and the other 28 tables were empty. The test used synthetic roles and temporary category fixtures. No schema changes or migrations. No development database access.
- Each run rolled back. The final readback found only the same 26 migration records across 29 tables. MySQL auto-increment counters can advance despite rollback. No attempt was made to reset them.
- Provider calls were isolated. Plaid responses and Link were simulated, the bank job ran synchronously, and outbound mail and model calls were disabled. No external accounts, charges, email or SMS. Live provider behavior, asynchronous workers, concurrency under load, full PHPUnit and tax-law correctness remain unverified.
- The temporary web and API listeners, PHP test kernels, Node harnesses and headless browsers exited. Both application ports were free afterward. The owner’s WAMP services were left running. Screenshot links are machine-local.

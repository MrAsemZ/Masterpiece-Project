# Rasin customer walkthrough and verification

17 December 2026 · [Repair plan](18-customer-repair-plan.md)

## Scope and method

Use the signed-in customer website first, trace each symptom through the code second, then plan repairs. Record failures before retrying. A running process, a green suite or a successful isolated fixture cannot establish that a customer screen works.

The walkthrough used the existing Microsoft Edge session at http://localhost:5173 with the user's Laravel server and worker. The narrow window used the customer navigation menu. Evidence below is transcribed from the visible screens and accessibility tree. No customer screenshots, identifiers, credentials or amounts are included. This is a sample of a changing queue. The earlier 144 count and the later 149 count were separate observations.

No customer records were created, imported, approved, rejected or edited. No checkout, sync or model retry was initiated. Normal page requests can update session or last-active metadata. No direct database queries against the development database, migrations, environment edits or server restarts were needed.

## 1. Walk the product

| ID | Customer action and expected result | Observed in Edge | Verdict |
| --- | --- | --- | --- |
| D1 | Open Dashboard and press Refresh books. Expect available figures or a specific recovery step. | Couldn’t refresh approved totals, monthly profit or the pending count. The same message returned after retry. Navigation still had a pending count. | Failed |
| B1 | Open Profile, locate Billing, retry status. Expect a subscription state or an explicit no-plan state. | Stripe Sandbox was visible. Billing status was unavailable before and after retry. No subscription status could be established. | Failed |
| T1 | Open Transactions. Press Next and watch the rows, pager, URL and browser document. | 25 rows and a pager became zero rows, loading text and no pager, then 25 rows and a pager. The URL gained ?page=2. The accessibility document remained 34. | Navigation worked. Visible interruption reproduced |
| X1 | Open Tax Estimate and press Preview 2026 estimate. Expect a result or an actionable blocker. | Preparing preview changed to Preview unavailable. “Resolve pending transactions in this tax period before estimating.” A review link was present. | Blocked by the current rule |
| A1 | Open Chart of Accounts and locate the account hierarchy. | “The journal is incomplete or inconsistent. Reconcile the affected transactions.” No accounts or balances appeared. | Failed |
| A2 | Open Add account and inspect defaults. Cancel without saving. | The dialog showed Name, an empty Code with an example, and Type set to Bank account. No automatic code was supplied. | Manual entry confirmed. Saving unverified |
| R1 | Open Review and inspect an unmatched row. Press Refresh suggestions. | 149 pending. “No suggestion” and “No category rule matched.” remained after refresh. No confidence displayed. | No visible progress or explanation of AI state |
| R2 | Select the rideshare row in Pending review. Inspect its source, score, category, warning and bulk control. | AI suggestion, Travel, 95%, high confidence, a reason and Travel selected. A similar purchase warning was shown. Approve high confidence (0) was disabled. | A saved AI suggestion rendered. Bulk exclusion matched the warning |
| R3 | Distinguish suggestion from posting. | The suggested purchase remained pending. No approval button was pressed. | Consistent with the current approval requirement |

A displayed AI suggestion proves a saved result was rendered. It does not show when the job ran, how many of the 149 rows were processed or whether newly imported rows are working today. The earlier synthetic Gemini run cannot answer those questions. No evidence supports the previous blanket claim that all unmatched rows predated activation.

## 2. Trace the website to the application

Paths below start under `rasinmvp-web/src/features/app/` or `api/app/`. HTTP codes below come from service checks or source, not a captured network trace of the customer's browser.

| ID | Code trace | Conclusion and uncertainty |
| --- | --- | --- |
| D1, A1 | DashboardPage.jsx → GET /api/dashboard → Http/Controllers/Api/DashboardController.php → Services/Accounting/LedgerReportService.php → VerifiedLedgerReader.php → LedgerIntegrityService.php. AccountsPage.jsx uses GET /api/chart-of-accounts and the cumulative report. | Both readers validate journal coverage and consistency. The chart displayed the integrity message. The dashboard replaces its error with generic text. A shared integrity failure is plausible. Chart history starts earlier than the dashboard, so the exact dashboard cause and failing records remain unverified. |
| B1 | BillingSection.jsx → GET /api/billing → Http/Controllers/Api/BillingController.php → Services/Billing/StripeService.php, requireConfiguration. | The sandbox key and price passed local format checks. The signing secret check failed. The controller runs this before reading subscriptions or invoices. The UI replaces the specific reason. This does not establish the customer's Stripe status. |
| T1 | TransactionsPage.jsx uses React Router search parameters. data.js includes params in the TanStack Query key and returns current query data. Page data gates the table and pager. ReviewPage.jsx also derives rows from the current page query. | An uncached page discards the rendered rows during fetch. A full browser reload was not observed. TransactionResource.php exposes the assigned category. CustomerTransactions.php loads that relation, while ReviewItemResource.php exposes the separate suggestion. Transactions can therefore say Uncategorized while Review shows a suggestion. |
| X1 | TaxPage.jsx requests the explicit 2026 scenario. Services/Tax/FederalTaxEstimator.php checks reviewable transactions before ledger verification. | A single pending item in the applicable date range blocks the estimate. The overall queue count is not the count in the period. A separate integrity blocker may follow. No calculation was changed. |
| A2 | AccountsPage.jsx requires Code. Http/Requests/Api/ManualAccountRequest.php requires it on create. Services/ManualAccounts.php takes the supplied code. The accounts migration requires a unique code per customer and has no parent column. | Mandatory manual entry is an implementation decision. A generated code fits existing storage. Current groups are five account types with lists, without custom parent relationships. |
| R1, R2, R3 | Services/Import/CsvChunkWriter.php and Services/Categorization/TransactionSuggestion.php schedule eligible unmatched rows. Jobs/SuggestWithGemini.php updates the pending suggestion. ReviewPage.jsx only reloads saved results on Refresh suggestions. | A worker does not rescan every old purchase. One attempt, a null answer or a skipped row can leave the original reason unchanged. The UI only renders confidence alongside a category. Possible overlaps are excluded from bulk approval. User approval is still required to post. |

## 3. Controlled checks

The Laravel service checks used ephemeral SQLite in memory with artificial data and blocked outbound HTTP. The Stripe configuration check evaluated readiness locally without calling Stripe or exposing any values. No PHPUnit run is claimed.

| Condition | Actual result |
| --- | --- |
| Only a pending purchase with a local rule | Dashboard and chart services returned. Tax preview raised 409 for pending activity. |
| Same pending purchase in the transaction history resource | The suggestion held 90 confidence. Neither an assigned category nor a suggestion was available in that history resource. |
| Synthetic approval without a journal entry | Dashboard, chart and tax services each raised 409 for an incomplete or inconsistent journal. This is a reproduction of a failure mode, not a diagnosis of a specific customer record. |
| Current billing prerequisites | Local readiness raised BillingFailure 503 for unconfigured Stripe Sandbox webhook verification. |

## Remaining verification

Use a separate synthetic session for new imports, queue work, approval, duplicate handling, account writes, browser reload and cross-customer checks. Keep real customer data out of provider calls. Run the full suite only on rasinmvp_test under the approved database constraints. The current walkthrough did not verify every page of the queue, change a subscription, test a successful webhook, validate dollar amounts or certify tax correctness. No production-readiness claim follows from this audit.

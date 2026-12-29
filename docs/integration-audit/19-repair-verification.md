# Repair verification

19 December 2026 · [Whole product checklist](../rasin-product-checklist.md)

## What was verified

The original [walkthrough](17-customer-walkthrough.md) identified failed customer screens. The follow-up used the existing narrow Microsoft Edge window. No synthetic purchases were inserted in the customer's books. No user purchases were approved or sent to Gemini by the walkthrough.

| Area | Evidence from the follow-up | Open |
| --- | --- | --- |
| Dashboard | A warning linked to /app/transactions?posting=missing with a year-to-date range. That page contained exactly five rows, all approved. Review count remained visible. | Totals and balances cannot be verified until journal coverage is reconciled. |
| Accounts | Five type headings, 35 account activity links, name and type by default. Advanced exposed Account code (optional). | Did not save a new account into the existing workspace. |
| Transactions | Page one showed AI and rule labels. Page two had the same document ID, 25 rows and the pager. | The updated page finished before a separate mid-fetch sample. Delayed, failed and rapid navigation still need browser evidence. |
| Review | Observed Waiting for Gemini and Check for updates. Earlier observation included an AI suggestion at 95% and a duplicate warning. | Worker process predates code changes. End-to-end completion of a new job through that process is unverified. |
| Tax | After refetch the 2026 page showed 148 pending through December 19. The review link carried both dates and opened 148 pending. Preview was disabled. | No customer estimate calculated. |
| Billing | The first retry revealed missing local Stripe subscription storage. After handling missing storage, Profile showed unknown status, unavailable invoices and a disabled Subscribe action. | Real billing remains blocked. No checkout or account-status inference. |

## Isolated verification

- In-memory Laravel check with synthetic purchases, outbound HTTP faked and no connection to the development database. Account codes were 1100, 1101 after archiving the first, and 2100 for the card.
- One in-period purchase was retained and a prior-year row excluded. The wrong owner raised ModelNotFoundException. A repeated retry returned 409. A simulated quota error left one queued retry. The next response appeared as Travel with confidence 95, pending with zero postings.
- In a deliberately inconsistent fixture the coverage count and filtered transaction count both returned one. The check exposed a transient attribute being marked dirty. Moving progress outside persisted attributes resolved the error on rerun.
- PHP syntax checks succeeded for all 21 listed PHP files. Frontend build exited 0 with “built in 1.55s”. Lint exited 0 with “> oxlint” and no diagnostics.
- Added regression cases have not run in PHPUnit. The standard MySQL suite would write test fixtures, and the previous temporary-table approach could not execute the import query. No new suite pass is claimed.

## Changed files

- [BookStatus.php](../../api/app/Services/BookStatus.php) — Count missing and multiple postings, unmatched entries, line counts and changed bank sources.
- [ManualAccounts.php](../../api/app/Services/ManualAccounts.php) — Allocate available account codes inside the existing user lock.
- [ManualAccountRequest.php](../../api/app/Http/Requests/Api/ManualAccountRequest.php) — Allow a generated code by default.
- [TransactionIndexRequest.php](../../api/app/Http/Requests/Api/TransactionIndexRequest.php) — Validate the missing-posting filter.
- [AccountController.php](../../api/app/Http/Controllers/Api/AccountController.php) — Expose scoped coverage counts.
- [BillingController.php](../../api/app/Http/Controllers/Api/BillingController.php) — Read local status where available and distinguish missing storage from missing configuration.
- [ReviewQueueController.php](../../api/app/Http/Controllers/Api/ReviewQueueController.php) — Add scoped suggestion requests and date filtering.
- [Transaction.php](../../api/app/Models/Transaction.php) — Add the missing-entry scope and a transient progress field.
- [CustomerTransactions.php](../../api/app/Services/CustomerTransactions.php) — Load category suggestions, overlap flags and exception filters.
- [CustomerReview.php](../../api/app/Services/Review/CustomerReview.php) — Filter the review count and page by period.
- [GeminiClient.php](../../api/app/Services/Gemini/GeminiClient.php) — Classify transient provider failures.
- [GeminiCategorizer.php](../../api/app/Services/Categorization/GeminiCategorizer.php) — Distinguish no match, manual review and provider errors.
- [SuggestionProgress.php](../../api/app/Services/Categorization/SuggestionProgress.php) — Read and expire per-customer suggestion progress.
- [TransactionSuggestion.php](../../api/app/Services/Categorization/TransactionSuggestion.php) — Queue explicit retries with a lock, stale revision check and deduplication.
- [SuggestWithGemini.php](../../api/app/Jobs/SuggestWithGemini.php) — Limit transient retries and check the original revision.
- [ReviewItemResource.php](../../api/app/Http/Resources/Api/ReviewItemResource.php) — Expose progress and retry eligibility.
- [SuggestionResource.php](../../api/app/Http/Resources/Api/SuggestionResource.php) — Share suggested category, confidence and reason.
- [TransactionResource.php](../../api/app/Http/Resources/Api/TransactionResource.php) — Expose pending suggestions in transaction history.
- [api.php](../../api/routes/api.php) — Register customer diagnostics and rate-limited suggestion routes.
- [ConnectedWorkflowTest.php](../../api/tests/Feature/ConnectedWorkflowTest.php) — Add coverage, account code, date and billing regression cases.
- [GeminiTest.php](../../api/tests/Feature/GeminiTest.php) — Add scoped, deduplicated and stale retry coverage.
- [AccountsPage.jsx](../../rasinmvp-web/src/features/app/AccountsPage.jsx) — Offer optional code entry and a directory fallback.
- [accounts.css](../../rasinmvp-web/src/features/app/accounts.css) — Draw account branches and format optional controls.
- [BillingSection.jsx](../../rasinmvp-web/src/features/app/BillingSection.jsx) — Display local or unknown status and disable unavailable Stripe actions.
- [BookWarning.jsx](../../rasinmvp-web/src/features/app/BookWarning.jsx) — Show exceptions with links to affected activity.
- [book-warning.css](../../rasinmvp-web/src/features/app/book-warning.css) — Style blocked report notices.
- [BooksOverview.jsx](../../rasinmvp-web/src/features/app/BooksOverview.jsx) — Keep the queue and recent activity usable independently of totals.
- [DashboardPage.jsx](../../rasinmvp-web/src/features/app/DashboardPage.jsx) — Display the reason for a blocked financial report.
- [ReviewPage.jsx](../../rasinmvp-web/src/features/app/ReviewPage.jsx) — Keep review page and period in the URL, explain suggestions and offer individual retry.
- [review-ledger.css](../../rasinmvp-web/src/features/app/review-ledger.css) — Improve review labels and controls.
- [TransactionsPage.jsx](../../rasinmvp-web/src/features/app/TransactionsPage.jsx) — Retain compatible page data and show proposed categories, reasons and overlap.
- [history.css](../../rasinmvp-web/src/features/app/history.css) — Style proposal details and paging.
- [TaxPage.jsx](../../rasinmvp-web/src/features/app/TaxPage.jsx) — Show pending count and link to the corresponding review period.
- [tax-preview.css](../../rasinmvp-web/src/features/app/tax-preview.css) — Style tax readiness.
- [CustomerLayout.jsx](../../rasinmvp-web/src/features/app/CustomerLayout.jsx) — Refresh period-specific queues after changes.
- [MerchantRuleButton.jsx](../../rasinmvp-web/src/features/app/MerchantRuleButton.jsx) — Block actions on retained stale rows.
- [data.js](../../rasinmvp-web/src/features/app/data.js) — Scope page retention to the same customer and filters.
- [client.js](../../rasinmvp-web/src/features/app/client.js) — Forward cancellation and HTTP status.
- [suggestions.js](../../rasinmvp-web/src/features/app/suggestions.js) — Share progress labels and polling conditions.
- [mockConfig.js](../../rasinmvp-web/src/features/app/mockConfig.js) — Register the new API endpoints.
- [types.d.ts](../../rasinmvp-web/src/features/app/types.d.ts) — Describe additional response fields.

The [project status](../../PROJECT_PLAN.md), [whole-product checklist](../rasin-product-checklist.md) and this report capture evidence and open work. No schema, credentials, provider configuration, journal, tax formula or admin subscription endpoint was edited. Existing user-started Edge, Vite, Laravel and queue processes were left in place. One-shot diagnostic, build and lint processes exited.

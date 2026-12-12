# Customer API status

## Milestone B · December 11, 2026

The three financial routes now accept the explicit 2026 single-business preview. It reads Milestone A’s verified journal and recorded payments. The ordinary tax route retains the labeled placeholder. The [implementation guide](tax-engine-explained.md) explains the supported scenario and its assumptions.

Focused regressions passed with 54 tests and 798 assertions. The full suite ran 160 tests and 1,377 assertions and reproduced the same 13 errors and one failure in Stripe as the pre-change baseline. The run excluding the two affected Stripe classes passed with 137 tests and 1,320 assertions. The checkout migration remains unapplied in the existing test schema.

| Workspace file | Change |
| --- | --- |
| [api/app/Services/Accounting/LedgerReportService.php](../api/app/Services/Accounting/LedgerReportService.php) | Reads postings through the shared verifier. |
| [api/app/Services/Accounting/VerifiedLedgerReader.php](../api/app/Services/Accounting/VerifiedLedgerReader.php) | Shares batched journal verification across books and tax. |
| [api/app/Services/Tax/FederalTaxEstimator.php](../api/app/Services/Tax/FederalTaxEstimator.php) | Reads the verified period, expense settings and recorded payments. |
| [api/app/Services/Tax/FederalTaxCalculator2026.php](../api/app/Services/Tax/FederalTaxCalculator2026.php) | Implements the 2026 single-filer worksheet. |
| [api/app/Services/Tax/DeductibleExpensePolicy.php](../api/app/Services/Tax/DeductibleExpensePolicy.php) | Applies reviewed rates, the meal cap and the vehicle restriction. |
| [api/app/Services/Tax/TaxArithmetic.php](../api/app/Services/Tax/TaxArithmetic.php) | Checks cent ranges and rounds integer ratios. |
| [api/app/Services/Tax/UnsupportedTaxScenario.php](../api/app/Services/Tax/UnsupportedTaxScenario.php) | Identifies a calculation that the scenario cannot support. |
| [api/app/Http/Requests/Api/FinancialReportRequest.php](../api/app/Http/Requests/Api/FinancialReportRequest.php) | Validates the opt-in scenario and supported year. |
| [api/app/Http/Controllers/Api/TaxController.php](../api/app/Http/Controllers/Api/TaxController.php) | Serves the calculated response for explicit preview requests. |
| [api/app/Http/Controllers/Api/DashboardController.php](../api/app/Http/Controllers/Api/DashboardController.php) | Reports preview readiness alongside book profit. |
| [api/app/Http/Controllers/Api/ChartOfAccountsController.php](../api/app/Http/Controllers/Api/ChartOfAccountsController.php) | Adds the calculated deduction amount for the preview. |
| [api/app/Http/Resources/Api/TaxPaymentResource.php](../api/app/Http/Resources/Api/TaxPaymentResource.php) | Shares the existing payment record shape. |
| [api/tests/Unit/FederalTaxCalculator2026Test.php](../api/tests/Unit/FederalTaxCalculator2026Test.php) | Tests bracket anchors, earnings boundaries, losses and rounding. |
| [api/tests/Feature/FederalTaxPreviewTest.php](../api/tests/Feature/FederalTaxPreviewTest.php) | Tests the preview through real journal and payment records. |
| [docs/tax-engine-explained.md](../docs/tax-engine-explained.md) | Explains the code, formulas, examples and verification. |
| [docs/user-app-endpoints.md](../docs/user-app-endpoints.md) | Documents scenario queries, responses and conflicts. |
| [docs/status-api.md](../docs/status-api.md) | Records the Milestone B files and results. |
| [PROJECT_PLAN.md](../PROJECT_PLAN.md) | Records the preview scope and remaining work. |

## Milestone A · December 11, 2026

Single and bulk approvals now post balanced journal entries. The dashboard and chart read the same verified lines. Incomplete historical coverage blocks affected reports. No prior approval was backfilled. Federal calculations remain a placeholder. See [the accounting guide](accounting-engine-explained.md) for examples, limitations and verification commands.

The existing `rasinmvp_test` schema was reused with destructive commands disabled. The 40 focused tests passed with 656 assertions. The full suite ran 141 tests and 1,156 assertions with the same 13 errors and one failure in Stripe tests as the pre-change run. The test schema lacks the checkout and masked-card migration. It was left unchanged.

### Milestone A files

| Workspace path | Change |
| --- | --- |
| [api/app/Services/Accounting/LedgerApprovalPosting.php](../api/app/Services/Accounting/LedgerApprovalPosting.php) | Added the implementation behind the existing approval and reporting interface. |
| [api/app/Services/Accounting/JournalPostingService.php](../api/app/Services/Accounting/JournalPostingService.php) | Added locked, retry-safe posting and persisted line verification. |
| [api/app/Services/Accounting/LedgerAccountResolver.php](../api/app/Services/Accounting/LedgerAccountResolver.php) | Added customer-specific account resolution, supported directions and review checks. |
| [api/app/Services/Accounting/UnsupportedPosting.php](../api/app/Services/Accounting/UnsupportedPosting.php) | Distinguishes a skippable classification from a failed write. |
| [api/app/Services/Accounting/LedgerIntegrityService.php](../api/app/Services/Accounting/LedgerIntegrityService.php) | Checks coverage, amounts, owners, dates, account sides and integer limits. |
| [api/app/Services/Accounting/LedgerReportService.php](../api/app/Services/Accounting/LedgerReportService.php) | Computes income, expenses, monthly profit, balances and group totals. |
| [api/app/Providers/AppServiceProvider.php](../api/app/Providers/AppServiceProvider.php) | Binds the customer accounting interface to the ledger. |
| [api/app/Services/Review/CustomerReview.php](../api/app/Services/Review/CustomerReview.php) | Keeps approval and posting atomic, including bulk skips and owner checks. |
| [api/app/Http/Controllers/Api/DashboardController.php](../api/app/Http/Controllers/Api/DashboardController.php) | Requests verified figures even when an orphan entry might be the only record. |
| [api/app/Http/Controllers/Api/ChartOfAccountsController.php](../api/app/Http/Controllers/Api/ChartOfAccountsController.php) | Reads accounts and totals consistently and rejects missing figures. |
| [api/tests/Feature/AccountingTest.php](../api/tests/Feature/AccountingTest.php) | Adds 27 cases including the six-transaction reconciliation, rollback, lock contention and malformed history. |
| [api/tests/Feature/PlaidSandboxTest.php](../api/tests/Feature/PlaidSandboxTest.php) | Provides a category account and checks that a changed feed preserves the entry and blocks reporting. |
| [docs/accounting-engine-explained.md](../docs/accounting-engine-explained.md) | Explains the implementation, examples, verification procedure and limitations. |
| [docs/user-app-endpoints.md](../docs/user-app-endpoints.md) | Records successful responses and approval and reporting errors. |
| [docs/status-api.md](../docs/status-api.md) | Records this milestone and the full-suite baseline comparison. |
| [PROJECT_PLAN.md](../PROJECT_PLAN.md) | Records completed accounting work and leaves recovery and tax work for separate approval. |

## Batch 1

Implemented the customer-scoped import, categorization, review, transaction, category, dashboard, account picker, and tax estimate routes. See [the contract](user-app-endpoints.md) for paths and payloads.

- `routes/api.php` and `EnsureCustomer.php` apply customer session access. Existing middleware blocks impersonated writes.
- `CsvTransactionReader.php`, `CustomerCsvImporter.php`, and `KeywordCategorizer.php` handle validated imports, deduplication, and local suggestions. The existing transactions and suggestions migrations add merchant, source, reason, and per-account fingerprint uniqueness.
- `CustomerReview.php` locks pending rows and preserves suggested and final category IDs. The audit observer records one row per changed model. A single request can change multiple models.
- Customer controllers, request classes, and resources implement the contract. The dashboard has a state field and the tax stub has an explicit placeholder flag.
- Batch 1 used placeholders for both interfaces. Milestone A replaced the accounting binding. `TaxEstimator` still uses its placeholder.

PHPUnit on `rasinmvp_test`: 56 tests passed, 402 assertions. Tests cover the import and review flow, cross-customer isolation, real impersonation sessions, and audit row counts.

Batch 1 local reset of `rasinmvp`: completed with explicit approval in one reset covering both batches. Ran `migrate:fresh`, then `CategorySeeder` and `AdminSeeder`. Verified the merchant, suggestion source and reason columns, per-account fingerprint uniqueness, 18 system categories, one admin, and zero customers.

## Batch 2

Implemented merchant rules, tax payment list and create, chart of accounts, assistant history and posting, and profile update. Profile read reuses the existing session endpoint.

- `MerchantRules.php` and `RuleController.php` save customer-specific merchant rules. Later imports give those rules priority over keyword guesses and keep transactions pending.
- `TaxPaymentController.php` records and lists payment facts. It shares the payment shape with the estimate endpoint.
- `ChartOfAccountsController.php` first listed the customer's accounts. Milestone A added verified journal balances.
- `ChatController.php` saves questions and replies. `AssistantResponder` is bound to a local demo reply with a null source.
- `ProfileController.php` updates name and business name. Session reads and Fortify email/password flows retain their existing shapes.
- Account closure is a documented TODO. Customer billing and bank-account creation were outside these batches.

Full PHPUnit on `rasinmvp_test`: 60 tests passed, 464 assertions. The follow-up tests exercise merchant matching, private data, read-only chart amounts, payment validation, profile updates, and assistant availability and audit behavior.

Batch 2 made no additional migration edits and was covered by the approved shared reset.

## Files changed

Paths in this list are relative to `api/` unless otherwise indicated.

- Routing and binding: `routes/api.php`, `config/rasin.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Middleware/EnsureCustomer.php`.
- Schema: `database/migrations/2026_11_26_094901_create_transactions_table.php`, `database/migrations/2026_11_26_094902_create_suggestions_table.php`.
- Models: `app/Models/Account.php`, `app/Models/Transaction.php`, `app/Models/Suggestion.php`.
- Controllers in `app/Http/Controllers/Api/`: `AccountController.php`, `CategoryController.php`, `ChartOfAccountsController.php`, `ChatController.php`, `DashboardController.php`, `ImportController.php`, `ProfileController.php`, `ReviewQueueController.php`, `RuleController.php`, `TaxController.php`, `TaxPaymentController.php`, `TransactionController.php`.
- Requests in `app/Http/Requests/Api/`: `CsvImportRequest.php`, `TaxYearRequest.php`, `TransactionIndexRequest.php`.
- Resources in `app/Http/Resources/Api/`: `AccountResource.php`, `AssistantMessageResource.php`, `CategoryResource.php`, `CustomerPage.php`, `ImportBatchResource.php`, `MerchantRuleResource.php`, `ReviewItemResource.php`, `TaxPaymentResource.php`, `TransactionResource.php`.
- Services in `app/Services/`: `Accounting/ApprovalPosting.php`, `Accounting/PlaceholderApprovalPosting.php`, `Assistant/AssistantResponder.php`, `Assistant/PlaceholderAssistantResponder.php`, `Categorization/Categorizer.php`, `Categorization/KeywordCategorizer.php`, `Categorization/MerchantRules.php`, `CustomerTransactions.php`, `CustomCategoryCreator.php`, `Import/CsvTransactionReader.php`, `Import/CustomerCsvImporter.php`, `Review/ConfidenceBand.php`, `Review/CustomerReview.php`, `Tax/PlaceholderTaxEstimator.php`, `Tax/TaxEstimator.php`.
- Tests in `tests/Feature/`: `AdminOverviewMetricsTest.php` (unique fixture fingerprints), `CustomerDemoApiTest.php`, `CustomerFollowupApiTest.php`, `CustomerImportTest.php`.
- Docs: `docs/status-api.md`, `docs/user-app-endpoints.md`.

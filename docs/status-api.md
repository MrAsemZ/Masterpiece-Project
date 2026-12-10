# Customer API status

## Batch 1

Implemented the customer-scoped import, categorization, review, transaction, category, dashboard, account picker, and tax estimate routes. See [the contract](user-app-endpoints.md) for paths and payloads.

- `routes/api.php` and `EnsureCustomer.php` apply customer session access. Existing middleware blocks impersonated writes.
- `CsvTransactionReader.php`, `CustomerCsvImporter.php`, and `KeywordCategorizer.php` handle validated imports, deduplication, and local suggestions. The existing transactions and suggestions migrations add merchant, source, reason, and per-account fingerprint uniqueness.
- `CustomerReview.php` locks pending rows and preserves suggested and final category IDs. The audit observer records one row per changed model. A single request can change multiple models.
- Customer controllers, request classes, and resources implement the contract. The dashboard has a state field and the tax stub has an explicit placeholder flag.
- `ApprovalPosting` and `TaxEstimator` use `TODO(user)` placeholders. No journal entry is posted, and no accounting or tax amount is calculated.

PHPUnit on `rasinmvp_test`: 56 tests passed, 402 assertions. Tests cover the import and review flow, cross-customer isolation, real impersonation sessions, and audit row counts.

Batch 1 local reset of `rasinmvp`: completed with explicit approval in one reset covering both batches. Ran `migrate:fresh`, then `CategorySeeder` and `AdminSeeder`. Verified the merchant, suggestion source and reason columns, per-account fingerprint uniqueness, 18 system categories, one admin, and zero customers.

## Batch 2

Implemented merchant rules, tax payment list and create, chart of accounts, assistant history and posting, and profile update. Profile read reuses the existing session endpoint.

- `MerchantRules.php` and `RuleController.php` save customer-specific merchant rules. Later imports give those rules priority over keyword guesses and keep transactions pending.
- `TaxPaymentController.php` records and lists payment facts. It shares the payment shape with the estimate endpoint.
- `ChartOfAccountsController.php` lists the customer's real accounts. Its balances are placeholders from the owner accounting boundary.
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

# Implementation roadmap

Start with M0 and a separate in-memory M1 reproduction. Prioritize P0 work inside each milestone. Billing policy and privacy decisions can proceed while database access is unavailable. The order below describes dependencies and review points. It does not authorize implementation.

| Milestone | Scope | Findings | Review lead |
|---|---|---|---|
| M0 | Establish a trustworthy baseline | F01 | Local operator |
| M1 | Restore password recovery and align profile policy | F02, F09 | API and identity owner |
| M2 | Protect confirmed decisions and audit privacy | F03, F08, F10 | API and privacy owner |
| M3 | Resolve bank exceptions and overlapping history | F04, F05 | Banking and accounting owner |
| M4 | Reconcile books and the 2026 preview | F11 | Accounting and tax owner |
| M5 | Complete bank synchronization and optional AI | F12, F13, F14 | Banking and AI owner |
| M6 | Prove email delivery and SMS recovery | F15, F16 | Delivery and identity owner |
| M7 | Connect test billing to an owner-approved policy | F06, F07, F17 | Billing and admin owner |
| M8 | Close product gaps and clarify claims | F18, F20, F21, F22, F23 | Product owner |
| M9 | Rehearse the release and document operations | F19, F24 | Release owner |

No migration is approved. Existing storage may be sufficient for individual UI and policy fixes. A durable new history, reconciliation, entitlement or identity workflow requires a schema impact assessment before proposing storage changes. The file lists are inspection targets. The scope statement limits edits.

## M0 · Establish a trustworthy baseline

**Prerequisites** — None. Owner restores MySQL availability and authorizes the target for metadata inspection.

Inventory effective runtime, route list, session and queue settings, required tables and audit triggers. Compare migration files to metadata without touching application rows. Verify selected test database before discussing any suite run.

**Boundary** — Read-only evidence report only. No tests that initialize, refresh or write a database.

**Inspect** — [phpunit.xml](../../api/phpunit.xml), [database.php](../../api/config/database.php), [queue.php](../../api/config/queue.php), [api.php](../../api/routes/api.php), [CreateNewUser.php](../../api/app/Actions/Fortify/CreateNewUser.php), [RegistrationTest.php](../../api/tests/Feature/RegistrationTest.php), [CustomerImportTest.php](../../api/tests/Feature/CustomerImportTest.php)

**Configuration** — DB_HOST, DB_DATABASE, APP_ENV, SESSION_DRIVER, QUEUE_CONNECTION

**Acceptance** — Show sanitized target checks, migration drift, test isolation and remaining approvals. A failed connection stays BLOCKED. Stop before remediation.

**If a check fails** — Do not start the application or run a queued job. Preserve the original environment.

## M1 · Restore password recovery and align profile policy

**Prerequisites** — M0 before database exercises. The notification URL test can run independently in memory. Owner chooses whether email changes are supported.

Use an app-level reset URL callback with the trusted SPA origin, URL-encoded token and email. Preserve broker validation, prevent reset material from reaching logs and align the alternate Fortify updater with the owner’s policy. Never patch vendor files.

**Boundary** — Limit proposed changes to API registration, approved profile policy and focused recovery tests. Keep the existing React query contract. No schema work.

**Inspect** — [AppServiceProvider.php](../../api/app/Providers/AppServiceProvider.php), [FortifyServiceProvider.php](../../api/app/Providers/FortifyServiceProvider.php), [UpdateUserProfileInformation.php](../../api/app/Actions/Fortify/UpdateUserProfileInformation.php), [fortify.php](../../api/config/fortify.php), [CustomerAuthPage.jsx](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx), [ProfilePage.jsx](../../rasinmvp-web/src/features/app/ProfilePage.jsx)

**Configuration** — FRONTEND_URL, MAIL_MAILER

**Acceptance** — Construct a real notification in memory without sending. Test special characters and trusted origin. With separate test approval verify unknown and known email responses, expiry, replay, new login, profile and password regressions.

**If a check fails** — Keep outbound mail disabled on failure. Restore prior callback registration if required and do not publish recovery claims.

## M2 · Protect confirmed decisions and audit privacy

**Prerequisites** — M0. Owner confirms closed-account rules and acceptable audit fields.

Reproduce the stale confirmation with two tabs and one feed edit first. If confirmed, compare the displayed facts with locked data using the existing fields. Reject or skip stale rows and refresh the dialog. Test closed-state parity and review admin chat visibility separately from preventing new private content entering audit events according to owner policy.

**Boundary** — Make separate proposed patches for review, status and audit. Scope status work to the suspension mutation. Keep protected posting internals, last-active behavior and historical audits unchanged. No schema change.

**Inspect** — [ReviewQueueController.php](../../api/app/Http/Controllers/Api/ReviewQueueController.php), [ReviewItemResource.php](../../api/app/Http/Resources/Api/ReviewItemResource.php), [CustomerReview.php](../../api/app/Services/Review/CustomerReview.php), [ReviewPage.jsx](../../rasinmvp-web/src/features/app/ReviewPage.jsx), [ReviewDialogs.jsx](../../rasinmvp-web/src/features/app/ReviewDialogs.jsx), [AdminUserController.php](../../api/app/Http/Controllers/Admin/AdminUserController.php), [AuditObserver.php](../../api/app/Observers/AuditObserver.php), [AuditLogger.php](../../api/app/Services/AuditLogger.php)

**Configuration** — No new configuration

**Acceptance** — Two-tab amount and category conflicts, duplicate submit, removed row, mixed batch, 100% manual decision, no-op audit, closed customer and sensitive marker tests. Verify a blocked impersonated mutation has no effect.

**If a check fails** — If a confirmation contract is incompatible, disable affected bulk actions until client and server agree. Preserve single-row review only where safe.

## M3 · Resolve bank exceptions and overlapping history

**Prerequisites** — M0 and M2. Owner defines overlap policy and the permitted correction workflow.

Expose safe exception facts for the affected customer and guide them to a resolution. Warn about overlapping statement periods and repeated Items. Preserve distinct same-day purchases. Do not infer duplicates solely from amount and date.

**Boundary** — Read bank, import and ledger logic as evidence. Proposed edits limited to safe resource fields, UI warnings, navigation and tests. Owner handles any correction, new persistence or posting logic separately.

**Inspect** — [TransactionResource.php](../../api/app/Http/Resources/Api/TransactionResource.php), [TransactionsPage.jsx](../../rasinmvp-web/src/features/app/TransactionsPage.jsx), [BankConnectionsPage.jsx](../../rasinmvp-web/src/features/app/BankConnectionsPage.jsx), [ImportPage.jsx](../../rasinmvp-web/src/features/app/ImportPage.jsx), [CustomerCsvImporter.php](../../api/app/Services/Import/CustomerCsvImporter.php), [PlaidSync.php](../../api/app/Services/Banking/PlaidSync.php), [LedgerIntegrityService.php](../../api/app/Services/Accounting/LedgerIntegrityService.php)

**Configuration** — No new configuration

**Acceptance** — Repeat CSV and bank imports, partial overlap, distinct purchases, pending removal and approved modification. Verify each affected row is discoverable, another customer cannot see it and journals remain untouched.

**If a check fails** — Keep reconciliation manual if uncertain. Never silently discard a transaction or reopen an approved entry.

## M4 · Reconcile books and the 2026 preview

**Prerequisites** — M0, M2 and M3. Owner supplies expected accounting and tax examples.

Trace confirmed source, journal, verified report, explicit preview and payment treatment on one set of synthetic fixtures. Distinguish sample, unavailable, pending and supported states. Record discrepancies for the owner.

**Boundary** — Verification and proposed disclosure wording only. All calculations, rates, journal and tax service code are read-only. No schema change.

**Inspect** — [AccountingTest.php](../../api/tests/Feature/AccountingTest.php), [FederalTaxPreviewTest.php](../../api/tests/Feature/FederalTaxPreviewTest.php), [FederalTaxCalculator2026Test.php](../../api/tests/Unit/FederalTaxCalculator2026Test.php), [TaxController.php](../../api/app/Http/Controllers/Api/TaxController.php), [FederalTaxEstimator.php](../../api/app/Services/Tax/FederalTaxEstimator.php), [TaxPage.jsx](../../rasinmvp-web/src/features/app/TaxPage.jsx), [TaxPayments.jsx](../../rasinmvp-web/src/features/app/TaxPayments.jsx), [BooksOverview.jsx](../../rasinmvp-web/src/features/app/BooksOverview.jsx)

**Configuration** — No new configuration

**Acceptance** — Cover deposit, bank and card expense, unreviewed deduction, confirmation, meals, unsupported vehicle case, wrong year and later payment. Tie series and totals to the same report period.

**If a check fails** — If a discrepancy appears, hold the affected preview. Provide a synthetic reproduction to the owner.

## M5 · Complete bank synchronization and optional AI

**Prerequisites** — M0 and M3. Approve bank callback or local catch-up strategy, provider data policy and budget separately.

Stage A proves manual sync, signed callback, cursor retries, freshness and same-Item repair. Stage B proves rule precedence and named queue fallback. Stage C verifies the independent assistant. Preserve customer confirmation at all confidence levels.

**Boundary** — Propose one stage at a time. Use existing services and fake providers. Do not revoke real Items, change credentials or introduce a new table. Escalate any need for new persistence.

**Inspect** — [PlaidConnectionController.php](../../api/app/Http/Controllers/Api/PlaidConnectionController.php), [PlaidWebhookController.php](../../api/app/Http/Controllers/Api/PlaidWebhookController.php), [PlaidSync.php](../../api/app/Services/Banking/PlaidSync.php), [SyncPlaidConnection.php](../../api/app/Jobs/SyncPlaidConnection.php), [BankConnectionsPage.jsx](../../rasinmvp-web/src/features/app/BankConnectionsPage.jsx), [TransactionSuggestion.php](../../api/app/Services/Categorization/TransactionSuggestion.php), [SuggestWithGemini.php](../../api/app/Jobs/SuggestWithGemini.php), [GeminiCategorizer.php](../../api/app/Services/Categorization/GeminiCategorizer.php), [ChatController.php](../../api/app/Http/Controllers/Api/ChatController.php), [AssistantPage.jsx](../../rasinmvp-web/src/features/app/AssistantPage.jsx)

**Configuration** — PLAID_CLIENT_ID, PLAID_SANDBOX_SECRET, PLAID_WEBHOOK_URL, QUEUE_CONNECTION, GEMINI_API_KEY, GEMINI_MODEL, RASIN_CATEGORIZER, RASIN_ASSISTANT

**Acceptance** — Missed event, out-of-order duplicate, stale cursor, reconnect cancellation, unknown merchant, late response after user edit, malformed model answer, outage, no automatic posting and chat isolation. Prove source labels match active configuration.

**If a check fails** — Fallback to manual refresh, local rules, manual review and clearly labelled demo chat. Leave real provider activation to the owner.

## M6 · Prove email delivery and SMS recovery

**Prerequisites** — M1. Owner approves sender, timing, resend and lost-phone policy.

Model local-day windows, opt-in timing and failed delivery reconciliation using an isolated sink. Prove SMS enrollment and login challenge separation. Design recovery before enabling phone changes.

**Boundary** — Keep email and OTP in separate proposed patches. Use fake clock and delivery only. New identity recovery storage or external contact requires a new decision.

**Inspect** — [DailyDigestSender.php](../../api/app/Services/Notifications/DailyDigestSender.php), [DailyDigestController.php](../../api/app/Http/Controllers/Api/DailyDigestController.php), [console.php](../../api/routes/console.php), [NotificationSettings.jsx](../../rasinmvp-web/src/features/app/NotificationSettings.jsx), [SmsChallenges.php](../../api/app/Services/Auth/SmsChallenges.php), [SmsSecurityController.php](../../api/app/Http/Controllers/Api/SmsSecurityController.php), [SmsLoginController.php](../../api/app/Http/Controllers/Auth/SmsLoginController.php), [SmsOtpTest.php](../../api/tests/Feature/SmsOtpTest.php), [DailyDigestTest.php](../../api/tests/Feature/DailyDigestTest.php)

**Configuration** — MAIL_MAILER, RASIN_DAILY_DIGEST_ENABLED, RASIN_DAILY_DIGEST_TIMEZONE, TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_SERVICE_SID

**Acceptance** — Check duplicate schedule, opt-out, inactive user, missed window, crash after claim, day transition, late AI change, OTP retry limits, replay, stale session, outage and customer recovery.

**If a check fails** — Pause new enrollment and delivery if uncertain. Never bypass protection for enrolled accounts or resend without reconciliation.

## M7 · Connect test billing to an owner-approved policy

**Prerequisites** — M0 first. Owner approves billing state matrix and supplies protected admin contract. No paid release before other P0 gates.

Reconcile test Checkout, customer, subscription, invoices and events. Compare observed states to legacy admin counts. Specify trial, delinquency, grace, cancellation and receipt behavior before any access changes.

**Boundary** — Propose customer-side and fake-provider tests only. Legacy users.stripe_id, money code, admin overview, subscription endpoints and schema are off limits. Submit owner handoff for shared entitlement and reporting.

**Inspect** — [StripeService.php](../../api/app/Services/Billing/StripeService.php), [StripeReconciler.php](../../api/app/Services/Billing/StripeReconciler.php), [StripeWebhookController.php](../../api/app/Http/Controllers/Api/StripeWebhookController.php), [BillingController.php](../../api/app/Http/Controllers/Api/BillingController.php), [BillingSection.jsx](../../rasinmvp-web/src/features/app/BillingSection.jsx), [User.php](../../api/app/Models/User.php), [AdminOverviewMetrics.php](../../api/app/Services/AdminOverviewMetrics.php), [SubscriptionsPage.jsx](../../rasinmvp-web/src/features/admin/SubscriptionsPage.jsx), [StripeWebhookTest.php](../../api/tests/Feature/StripeWebhookTest.php)

**Configuration** — STRIPE_SECRET_KEY, STRIPE_PRICE_ID, STRIPE_WEBHOOK_SECRET, FRONTEND_URL

**Acceptance** — Fake signed events, duplicate click, delayed completion, invalid signature, out-of-order updates, cancellation, receipt isolation and portal return. Verify no access change based solely on query parameters.

**If a check fails** — Keep checkout gated and admin samples explicit if records or policy disagree. Never switch to live mode.

## M8 · Close product gaps and clarify claims

**Prerequisites** — M2 and M7 decisions where applicable. Owner provides a contact destination, legal content and the release feature list.

Plan contact and support escalation, account closure requests, additional manual accounts, assistant history and metric population labels. Separate an intentionally disabled control from a failed integration. Keep prototype-only reversal outside the product.

**Boundary** — Propose front-end changes only to approved items in React JavaScript. Separate missing API contracts for approval. Do not invent legal text, endpoints, financial behavior or metrics.

**Inspect** — [PublicPages.jsx](../../rasinmvp-web/src/features/public/PublicPages.jsx), [HelpPage.jsx](../../rasinmvp-web/src/features/app/HelpPage.jsx), [AccountsPage.jsx](../../rasinmvp-web/src/features/app/AccountsPage.jsx), [AssistantPage.jsx](../../rasinmvp-web/src/features/app/AssistantPage.jsx), [AccuracyPage.jsx](../../rasinmvp-web/src/features/admin/AccuracyPage.jsx), [AuditLogPage.jsx](../../rasinmvp-web/src/features/admin/AuditLogPage.jsx), [AiAccuracy.php](../../api/app/Services/AiAccuracy.php), [ChatController.php](../../api/app/Http/Controllers/Api/ChatController.php)

**Configuration** — VITE_CONTACT_EMAIL

**Acceptance** — Check copy and approved mail-client paths, keyboard operation, empty and disabled states, long histories, sample badges, confidence disclosures and mobile navigation. Ensure no fake successful submission.

**If a check fails** — Retain explicit unavailable states and labels until every dependent contract is verified.

## M9 · Rehearse the release and document operations

**Prerequisites** — M0–M8 findings closed, accepted or explicitly excluded. Owner approves isolated environment and measurement limits.

Execute approved portions of the journey and performance matrices, record resource and recovery evidence, and prepare setup documentation using blank configuration names. Make a launch decision per capability.

**Boundary** — Evidence and proposed documentation only. Any load test, restore, destructive reset, schema or configuration action requires separate explicit approval.

**Inspect** — [phpunit.xml](../../api/phpunit.xml), [rasin.php](../../api/config/rasin.php), [console.php](../../api/routes/console.php), [roadmap-verification.md](../../docs/roadmap-verification.md), [rasin-full-test-plan.md](../../docs/rasin-full-test-plan.md)

**Configuration** — See report 11 for all names

**Acceptance** — Reconcile build, lint, isolated PHPUnit, two-customer sessions, read-only admin, ledger evidence, browser captures at three widths and both themes, queue retries and recovery. Mark every unavailable check UNVERIFIED.

**If a check fails** — Hold launch on unresolved P0 risks, isolate unready optional functions and document the owner and next evidence required.

For every release, rerun relevant existing tests, the full authorized suite, build and lint. Require fresh evidence after a fix, include known limitations and stop all processes started for the work. [Copy-ready prompts](13-implementation-prompts.md) keep each milestone independent.

---

[Summary](00-executive-summary.md) · [Next · implementation prompts](13-implementation-prompts.md) · [Evidence](14-evidence-index.md)


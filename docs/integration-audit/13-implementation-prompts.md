# Prompts for the next implementation sessions

Copy one block at a time. The agent should plan the narrowest safe step and wait for approval before building. Each prompt assumes the audit is available in this repository. Re-read current files because the snapshot can become stale.

## M0 · Establish a trustworthy baseline

```text
Work on Rasin M0 only. Establish a trustworthy baseline.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — None. Owner restores MySQL availability and authorizes the target for metadata inspection.

Inventory effective runtime, route list, session and queue settings, required tables and audit triggers. Compare migration files to metadata without touching application rows. Verify selected test database before discussing any suite run.

F01 · Storage readiness
PDO 2002 prevented schema inspection. Sessions, queues and the five billing migrations are unconfirmed.
Compare read-only migration metadata on an approved target, verify test resolver separately, report drift without applying it.

Files to inspect
- api/phpunit.xml
- api/config/database.php
- api/config/queue.php
- api/routes/api.php
- api/app/Actions/Fortify/CreateNewUser.php
- api/tests/Feature/RegistrationTest.php
- api/tests/Feature/CustomerImportTest.php

Scope — Read-only evidence report only. No tests that initialize, refresh or write a database.
Configuration names to check privately — DB_HOST, DB_DATABASE, APP_ENV, SESSION_DRIVER, QUEUE_CONNECTION.
Acceptance — Show sanitized target checks, migration drift, test isolation and remaining approvals. A failed connection stays BLOCKED. Stop before remediation.
On failure — Do not start the application or run a queued job. Preserve the original environment.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M1 · Restore password recovery and align profile policy

```text
Work on Rasin M1 only. Restore password recovery and align profile policy.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0 before database exercises. The notification URL test can run independently in memory. Owner chooses whether email changes are supported.

Use an app-level reset URL callback with the trusted SPA origin, URL-encoded token and email. Preserve broker validation, prevent reset material from reaching logs and align the alternate Fortify updater with the owner’s policy. Never patch vendor files.

F02 · Password recovery
The email builder depends on a missing named route. Customers cannot complete normal recovery.
Build trusted frontend URL and assert in-memory notification, single use and expiry.

F09 · Profile policy
Email is read-only on screen but a separate Fortify updater accepts it. Email verification is disabled.
Choose a single policy, test both routes and preserve ordinary name and password updates.

Files to inspect
- api/app/Providers/AppServiceProvider.php
- api/app/Providers/FortifyServiceProvider.php
- api/app/Actions/Fortify/UpdateUserProfileInformation.php
- api/config/fortify.php
- rasinmvp-web/src/features/app/CustomerAuthPage.jsx
- rasinmvp-web/src/features/app/ProfilePage.jsx

Scope — Limit proposed changes to API registration, approved profile policy and focused recovery tests. Keep the existing React query contract. No schema work.
Configuration names to check privately — FRONTEND_URL, MAIL_MAILER.
Acceptance — Construct a real notification in memory without sending. Test special characters and trusted origin. With separate test approval verify unknown and known email responses, expiry, replay, new login, profile and password regressions.
On failure — Keep outbound mail disabled on failure. Restore prior callback registration if required and do not publish recovery claims.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M2 · Protect confirmed decisions and audit privacy

```text
Work on Rasin M2 only. Protect confirmed decisions and audit privacy.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0. Owner confirms closed-account rules and acceptable audit fields.

Reproduce the stale confirmation with two tabs and one feed edit first. If confirmed, compare the displayed facts with locked data using the existing fields. Reject or skip stale rows and refresh the dialog. Test closed-state parity and review admin chat visibility separately from preventing new private content entering audit events according to owner policy.

F03 · Approval intent
Locking occurs after the dialog opens. Current saved category or amount may differ from the reviewed values.
Reproduce a two-tab edit, add expected snapshot checks if confirmed, test individual and bulk conflict without posting.

F08 · Audit privacy
Admin detail includes chat content. Key-based filtering may also leave private text in append-only events.
Use synthetic markers, approve field allowlists, test admin resource and rendered changes. Never rewrite historical events.

F10 · Closed customer status
UI hides actions. The mutation checks suspension and customer type without explicitly rejecting closed records.
Confirm intended policy and prove closed requests leave status and audit unchanged. Test exit when status changes during impersonation.

Files to inspect
- api/app/Http/Controllers/Api/ReviewQueueController.php
- api/app/Http/Resources/Api/ReviewItemResource.php
- api/app/Services/Review/CustomerReview.php
- rasinmvp-web/src/features/app/ReviewPage.jsx
- rasinmvp-web/src/features/app/ReviewDialogs.jsx
- api/app/Http/Controllers/Admin/AdminUserController.php
- api/app/Observers/AuditObserver.php
- api/app/Services/AuditLogger.php

Scope — Make separate proposed patches for review, status and audit. Scope status work to the suspension mutation. Keep protected posting internals, last-active behavior and historical audits unchanged. No schema change.
Configuration names to check privately — No new configuration.
Acceptance — Two-tab amount and category conflicts, duplicate submit, removed row, mixed batch, 100% manual decision, no-op audit, closed customer and sensitive marker tests. Verify a blocked impersonated mutation has no effect.
On failure — If a confirmation contract is incompatible, disable affected bulk actions until client and server agree. Preserve single-row review only where safe.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M3 · Resolve bank exceptions and overlapping history

```text
Work on Rasin M3 only. Resolve bank exceptions and overlapping history.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0 and M2. Owner defines overlap policy and the permitted correction workflow.

Expose safe exception facts for the affected customer and guide them to a resolution. Warn about overlapping statement periods and repeated Items. Preserve distinct same-day purchases. Do not infer duplicates solely from amount and date.

F04 · Bank overlap
Per-account CSV identity and per-connection bank identity do not reconcile overlapping history. Duplicate spend could be approved.
Agree a source cutover and customer warning. Test identical legitimate rows and conflicting sources without automatic merging.

F05 · Changed approved bank row
Integrity checks can block reports. Transaction output omits the exception that the customer must resolve.
Expose affected source safely, link to support and define owner correction procedure. Test modification and removal without journal mutation.

Files to inspect
- api/app/Http/Resources/Api/TransactionResource.php
- rasinmvp-web/src/features/app/TransactionsPage.jsx
- rasinmvp-web/src/features/app/BankConnectionsPage.jsx
- rasinmvp-web/src/features/app/ImportPage.jsx
- api/app/Services/Import/CustomerCsvImporter.php
- api/app/Services/Banking/PlaidSync.php
- api/app/Services/Accounting/LedgerIntegrityService.php

Scope — Read bank, import and ledger logic as evidence. Proposed edits limited to safe resource fields, UI warnings, navigation and tests. Owner handles any correction, new persistence or posting logic separately.
Configuration names to check privately — No new configuration.
Acceptance — Repeat CSV and bank imports, partial overlap, distinct purchases, pending removal and approved modification. Verify each affected row is discoverable, another customer cannot see it and journals remain untouched.
On failure — Keep reconciliation manual if uncertain. Never silently discard a transaction or reopen an approved entry.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M4 · Reconcile books and the 2026 preview

```text
Work on Rasin M4 only. Reconcile books and the 2026 preview.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0, M2 and M3. Owner supplies expected accounting and tax examples.

Trace confirmed source, journal, verified report, explicit preview and payment treatment on one set of synthetic fixtures. Distinguish sample, unavailable, pending and supported states. Record discrepancies for the owner.

F11 · Preview scope
The default estimator is a placeholder. Only explicit supported requests reach the calculator.
Confirm disclosures and reconcile real books, tax preview and payment dates. Test unsupported and pending cases.

Files to inspect
- api/tests/Feature/AccountingTest.php
- api/tests/Feature/FederalTaxPreviewTest.php
- api/tests/Unit/FederalTaxCalculator2026Test.php
- api/app/Http/Controllers/Api/TaxController.php
- api/app/Services/Tax/FederalTaxEstimator.php
- rasinmvp-web/src/features/app/TaxPage.jsx
- rasinmvp-web/src/features/app/TaxPayments.jsx
- rasinmvp-web/src/features/app/BooksOverview.jsx

Scope — Verification and proposed disclosure wording only. All calculations, rates, journal and tax service code are read-only. No schema change.
Configuration names to check privately — No new configuration.
Acceptance — Cover deposit, bank and card expense, unreviewed deduction, confirmation, meals, unsupported vehicle case, wrong year and later payment. Tie series and totals to the same report period.
On failure — If a discrepancy appears, hold the affected preview. Provide a synthetic reproduction to the owner.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M5 · Complete bank synchronization and optional AI

```text
Work on Rasin M5 only. Complete bank synchronization and optional AI.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0 and M3. Approve bank callback or local catch-up strategy, provider data policy and budget separately.

Stage A proves manual sync, signed callback, cursor retries, freshness and same-Item repair. Stage B proves rule precedence and named queue fallback. Stage C verifies the independent assistant. Preserve customer confirmation at all confidence levels.

F12 · Automatic bank updates
Callback unset, no independent catch-up schedule. Polling can display old data forever.
Test approved callback or bounded catch-up with the existing cursor service. Report stale sync visibly.

F13 · Bank lifecycle
A login-required Item lacks a complete update-mode repair and disconnect path.
Design same-Item repair and controlled revocation with retained book history. Test cancel, reconnect and ownership.

F14 · Inference and chat
Rule mode and a demo assistant are selected. The default worker alone cannot service Gemini.
Separate opt-in, fake provider first, prove no override, no automatic approval, no excess context and accurate source labels.

Files to inspect
- api/app/Http/Controllers/Api/PlaidConnectionController.php
- api/app/Http/Controllers/Api/PlaidWebhookController.php
- api/app/Services/Banking/PlaidSync.php
- api/app/Jobs/SyncPlaidConnection.php
- rasinmvp-web/src/features/app/BankConnectionsPage.jsx
- api/app/Services/Categorization/TransactionSuggestion.php
- api/app/Jobs/SuggestWithGemini.php
- api/app/Services/Categorization/GeminiCategorizer.php
- api/app/Http/Controllers/Api/ChatController.php
- rasinmvp-web/src/features/app/AssistantPage.jsx

Scope — Propose one stage at a time. Use existing services and fake providers. Do not revoke real Items, change credentials or introduce a new table. Escalate any need for new persistence.
Configuration names to check privately — PLAID_CLIENT_ID, PLAID_SANDBOX_SECRET, PLAID_WEBHOOK_URL, QUEUE_CONNECTION, GEMINI_API_KEY, GEMINI_MODEL, RASIN_CATEGORIZER, RASIN_ASSISTANT.
Acceptance — Missed event, out-of-order duplicate, stale cursor, reconnect cancellation, unknown merchant, late response after user edit, malformed model answer, outage, no automatic posting and chat isolation. Prove source labels match active configuration.
On failure — Fallback to manual refresh, local rules, manual review and clearly labelled demo chat. Leave real provider activation to the owner.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M6 · Prove email delivery and SMS recovery

```text
Work on Rasin M6 only. Prove email delivery and SMS recovery.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M1. Owner approves sender, timing, resend and lost-phone policy.

Model local-day windows, opt-in timing and failed delivery reconciliation using an isolated sink. Prove SMS enrollment and login challenge separation. Design recovery before enabling phone changes.

F15 · Daily email
Log transport and feature off. Stale delivery claims or missed windows need recovery.
Use an isolated SMTP sink, fake time, reconcile before retry and test after-midnight corrections.

F16 · SMS and recovery
Provider unavailable. No complete lost-phone replacement journey.
Keep enrollment gated until recovery, throttling, replay and outage handling are proven with fakes.

Files to inspect
- api/app/Services/Notifications/DailyDigestSender.php
- api/app/Http/Controllers/Api/DailyDigestController.php
- api/routes/console.php
- rasinmvp-web/src/features/app/NotificationSettings.jsx
- api/app/Services/Auth/SmsChallenges.php
- api/app/Http/Controllers/Api/SmsSecurityController.php
- api/app/Http/Controllers/Auth/SmsLoginController.php
- api/tests/Feature/SmsOtpTest.php
- api/tests/Feature/DailyDigestTest.php

Scope — Keep email and OTP in separate proposed patches. Use fake clock and delivery only. New identity recovery storage or external contact requires a new decision.
Configuration names to check privately — MAIL_MAILER, RASIN_DAILY_DIGEST_ENABLED, RASIN_DAILY_DIGEST_TIMEZONE, TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_SERVICE_SID.
Acceptance — Check duplicate schedule, opt-out, inactive user, missed window, crash after claim, day transition, late AI change, OTP retry limits, replay, stale session, outage and customer recovery.
On failure — Pause new enrollment and delivery if uncertain. Never bypass protection for enrolled accounts or resend without reconciliation.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M7 · Connect test billing to an owner-approved policy

```text
Work on Rasin M7 only. Connect test billing to an owner-approved policy.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0 first. Owner approves billing state matrix and supplies protected admin contract. No paid release before other P0 gates.

Reconcile test Checkout, customer, subscription, invoices and events. Compare observed states to legacy admin counts. Specify trial, delinquency, grace, cancellation and receipt behavior before any access changes.

F06 · Checkout and delivery
Signing guard fails before checkout. Payment confirmation cannot be established.
Confirm schema and test listener, then prove signed lifecycle, stale order, duplicates, portal and receipt ownership.

F07 · Subscription authority
Separate records feed billing while paid admin scope checks stripe_id. Customer middleware has no entitlement rule.
Owner selects trial, grace, cancellation and delinquency policy. Compare a single synthetic subscription across UI, access, admin and revenue.

F17 · Admin subscriptions
The admin view has no registered subscription route and returns sample content.
Keep sampled until owner supplies contract and tenant-safe API. Check active and cancelled fixtures against reconciled data.

Files to inspect
- api/app/Services/Billing/StripeService.php
- api/app/Services/Billing/StripeReconciler.php
- api/app/Http/Controllers/Api/StripeWebhookController.php
- api/app/Http/Controllers/Api/BillingController.php
- rasinmvp-web/src/features/app/BillingSection.jsx
- api/app/Models/User.php
- api/app/Services/AdminOverviewMetrics.php
- rasinmvp-web/src/features/admin/SubscriptionsPage.jsx
- api/tests/Feature/StripeWebhookTest.php

Scope — Propose customer-side and fake-provider tests only. Legacy users.stripe_id, money code, admin overview, subscription endpoints and schema are off limits. Submit owner handoff for shared entitlement and reporting.
Configuration names to check privately — STRIPE_SECRET_KEY, STRIPE_PRICE_ID, STRIPE_WEBHOOK_SECRET, FRONTEND_URL.
Acceptance — Fake signed events, duplicate click, delayed completion, invalid signature, out-of-order updates, cancellation, receipt isolation and portal return. Verify no access change based solely on query parameters.
On failure — Keep checkout gated and admin samples explicit if records or policy disagree. Never switch to live mode.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M8 · Close product gaps and clarify claims

```text
Work on Rasin M8 only. Close product gaps and clarify claims.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M2 and M7 decisions where applicable. Owner provides a contact destination, legal content and the release feature list.

Plan contact and support escalation, account closure requests, additional manual accounts, assistant history and metric population labels. Separate an intentionally disabled control from a failed integration. Keep prototype-only reversal outside the product.

F18 · Launch disclosures and help
Contact currently copies text. Support destination, provider disclosures and account-closure process need owner decisions.
Provide a reachable contact and documented support escalation. Verify actual handling with an authorized synthetic request only.

F20 · Manual accounts
Add account is disabled and its POST route is absent. Additional manual sources have no UI path.
Agree allowed codes and types, uniqueness and audit semantics, then prove CSV selection or defer explicitly.

F21 · Agreement metrics
Approved suggestions can include rules and null proposals. Admin buckets differ from review bands.
Label populations, compare manual, keyword, merchant and Gemini fixtures. Owner approves any shared metric change.

F22 · History and sorting
Assistant API is paginated, first page is surfaced. Audit sort controls await an API contract.
Prove older messages are reachable before promising full history. Keep unsupported sorting disabled.

F23 · Prototype undo
The prototype describes undo approval. The API inventory has no reversal route.
Keep reversal outside current controls and require owner-approved accounting design first.

Files to inspect
- rasinmvp-web/src/features/public/PublicPages.jsx
- rasinmvp-web/src/features/app/HelpPage.jsx
- rasinmvp-web/src/features/app/AccountsPage.jsx
- rasinmvp-web/src/features/app/AssistantPage.jsx
- rasinmvp-web/src/features/admin/AccuracyPage.jsx
- rasinmvp-web/src/features/admin/AuditLogPage.jsx
- api/app/Services/AiAccuracy.php
- api/app/Http/Controllers/Api/ChatController.php

Scope — Propose front-end changes only to approved items in React JavaScript. Separate missing API contracts for approval. Do not invent legal text, endpoints, financial behavior or metrics.
Configuration names to check privately — VITE_CONTACT_EMAIL.
Acceptance — Check copy and approved mail-client paths, keyboard operation, empty and disabled states, long histories, sample badges, confidence disclosures and mobile navigation. Ensure no fake successful submission.
On failure — Retain explicit unavailable states and labels until every dependent contract is verified.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

## M9 · Rehearse the release and document operations

```text
Work on Rasin M9 only. Rehearse the release and document operations.

Read PROJECT_PLAN.md first, then root AGENTS.md, api/AGENTS.md and docs/integration-audit/09-product-gaps.md through 14-evidence-index.md. Inspect the files listed below. Report any conflict. Give a short plan first and wait for my OK before building.

Prerequisites — M0–M8 findings closed, accepted or explicitly excluded. Owner approves isolated environment and measurement limits.

Execute approved portions of the journey and performance matrices, record resource and recovery evidence, and prepare setup documentation using blank configuration names. Make a launch decision per capability.

F19 · Operational evidence
No live database, provider or failure-recovery rehearsal in this run.
Measure representative load, worker lag, backup restore and cross-tenant tests under separate approval.

F24 · Setup documentation
Environment example omits several integration switches, and old status text predates the ledger.
Document names only after approval and test clean onboarding without secret values.

Files to inspect
- api/phpunit.xml
- api/config/rasin.php
- api/routes/console.php
- docs/roadmap-verification.md
- docs/rasin-full-test-plan.md

Scope — Evidence and proposed documentation only. Any load test, restore, destructive reset, schema or configuration action requires separate explicit approval.
Configuration names to check privately — See report 11 for all names.
Acceptance — Reconcile build, lint, isolated PHPUnit, two-customer sessions, read-only admin, ledger evidence, browser captures at three widths and both themes, queue retries and recovery. Mark every unavailable check UNVERIFIED.
On failure — Hold launch on unresolved P0 risks, isolate unready optional functions and document the owner and next evidence required.

Never run any git command. No packages, generated configuration, secret values, migrations, seeds, schema or development database changes. No destructive commands. Leave owner-controlled money, tax, last active, admin overview metrics and admin subscriptions untouched. No provider calls, email, SMS, real bank activity or payments. Use synthetic inputs and fakes. Keep React code in JavaScript.

Only the lead may run approved PHPUnit checks after verifying the actual connection is rasinmvp_test and no unauthorized schema changes will occur. If blocked, mark UNVERIFIED and continue independent checks. Use localhost only, web 5173 and API 8000. Stop on a busy port and identify its process. Stop and list every server, worker, browser and harness you started.

Return changed files, sanitized evidence, final lines of authorized tests, remaining risks, owner decisions and manual checks. Separate static inspection, fixture checks and live results. Never report PASS from source alone. Stop at this milestone.
```

---

[Summary](00-executive-summary.md) · [Next · evidence index](14-evidence-index.md)


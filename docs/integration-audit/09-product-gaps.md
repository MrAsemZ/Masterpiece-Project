# Product gap register

P0 blocks the affected release or requires investigation before financial or private data is used. P1 blocks the relevant customer promise. P2 improves completeness. P3 is deferred. Effort is a planning judgment, from a localized change (S) through a coordinated workflow (L). Risks from code inspection require reproduction. No customer harm or production incident is asserted.

## P0

| ID and milestone | Finding and state | Impact and cause | Proposed connection and acceptance check | Evidence |
|---|---|---|---|---|
| F01 · M0 · S | **Storage readiness** · BLOCKED | PDO 2002 prevented schema inspection. Sessions, queues and the five billing migrations are unconfirmed | Compare read-only migration metadata on an approved target, verify test resolver separately, report drift without applying it | E1, E5, 11 |
| F02 · M1 · S | **Password recovery** · BROKEN | The email builder depends on a missing named route. Customers cannot complete normal recovery | Build trusted frontend URL and assert in-memory notification, single use and expiry | [fortify.php:134](../../api/config/fortify.php#L134), [CustomerAuthPage.jsx:49](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx#L49) |
| F03 · M2 · M | **Approval intent** · PARTIAL | Locking occurs after the dialog opens. Current saved category or amount may differ from the reviewed values | Reproduce a two-tab edit, add expected snapshot checks if confirmed, test individual and bulk conflict without posting | [CustomerReview.php:74-92](../../api/app/Services/Review/CustomerReview.php#L74), [ReviewItemResource.php:15](../../api/app/Http/Resources/Api/ReviewItemResource.php#L15) |
| F04 · M3 · L | **Bank overlap** · PARTIAL | Per-account CSV identity and per-connection bank identity do not reconcile overlapping history. Duplicate spend could be approved | Agree a source cutover and customer warning. Test identical legitimate rows and conflicting sources without automatic merging | [CustomerCsvImporter.php:62-70](../../api/app/Services/Import/CustomerCsvImporter.php#L62), [PlaidSync.php:195](../../api/app/Services/Banking/PlaidSync.php#L195) |
| F05 · M3 · L | **Changed approved bank row** · DISCONNECTED | Integrity checks can block reports. Transaction output omits the exception that the customer must resolve | Expose affected source safely, link to support and define owner correction procedure. Test modification and removal without journal mutation | [LedgerIntegrityService.php:55](../../api/app/Services/Accounting/LedgerIntegrityService.php#L55), [TransactionResource.php:12](../../api/app/Http/Resources/Api/TransactionResource.php#L12) |
| F06 · M7 · M | **Checkout and delivery** · CONFIGURATION REQUIRED | Signing guard fails before checkout. Payment confirmation cannot be established | Confirm schema and test listener, then prove signed lifecycle, stale order, duplicates, portal and receipt ownership | [StripeService.php:37-74](../../api/app/Services/Billing/StripeService.php#L37), [StripeReconciler.php:19](../../api/app/Services/Billing/StripeReconciler.php#L19) |
| F07 · M7 · L | **Subscription authority** · OWNER PROTECTED | Separate records feed billing while paid admin scope checks stripe_id. Customer middleware has no entitlement rule | Owner selects trial, grace, cancellation and delinquency policy. Compare a single synthetic subscription across UI, access, admin and revenue | [User.php:64-66](../../api/app/Models/User.php#L64), [AdminOverviewMetrics.php:19](../../api/app/Services/AdminOverviewMetrics.php#L19), [EnsureCustomer.php:13](../../api/app/Http/Middleware/EnsureCustomer.php#L13) |
| F08 · M2 · M | **Audit privacy** · PARTIAL | Admin detail includes chat content. Key-based filtering may also leave private text in append-only events | Use synthetic markers, approve field allowlists, test admin resource and rendered changes. Never rewrite historical events | [ChatController.php:41](../../api/app/Http/Controllers/Api/ChatController.php#L41), [AuditObserver.php:97](../../api/app/Observers/AuditObserver.php#L97), [AuditLogger.php:130](../../api/app/Services/AuditLogger.php#L130) |

## P1

| ID and milestone | Finding and state | Impact and cause | Proposed connection and acceptance check | Evidence |
|---|---|---|---|---|
| F09 · M1 · S | **Profile policy** · PARTIAL | Email is read-only on screen but a separate Fortify updater accepts it. Email verification is disabled | Choose a single policy, test both routes and preserve ordinary name and password updates | [ProfilePage.jsx:70](../../rasinmvp-web/src/features/app/ProfilePage.jsx#L70), [fortify.php:167](../../api/config/fortify.php#L167), [UpdateUserProfileInformation.php:35](../../api/app/Actions/Fortify/UpdateUserProfileInformation.php#L35) |
| F10 · M2 · S | **Closed customer status** · PARTIAL | UI hides actions. The mutation checks suspension and customer type without explicitly rejecting closed records | Confirm intended policy and prove closed requests leave status and audit unchanged. Test exit when status changes during impersonation | [AdminUserController.php:70](../../api/app/Http/Controllers/Admin/AdminUserController.php#L70), [BlockSuspendedUser.php:40](../../api/app/Http/Middleware/BlockSuspendedUser.php#L40) |
| F11 · M4 · M | **Preview scope** · OWNER PROTECTED | The default estimator is a placeholder. Only explicit supported requests reach the calculator | Confirm disclosures and reconcile real books, tax preview and payment dates. Test unsupported and pending cases | [TaxController.php:14](../../api/app/Http/Controllers/Api/TaxController.php#L14), [FederalTaxEstimator.php:40](../../api/app/Services/Tax/FederalTaxEstimator.php#L40) |
| F12 · M5 · M | **Automatic bank updates** · CONFIGURATION REQUIRED | Callback unset, no independent catch-up schedule. Polling can display old data forever | Test approved callback or bounded catch-up with the existing cursor service. Report stale sync visibly | [PlaidClient.php:14](../../api/app/Services/Banking/PlaidClient.php#L14), [api/routes/console.php:20](../../api/routes/console.php#L20) |
| F13 · M5 · L | **Bank lifecycle** · MISSING | A login-required Item lacks a complete update-mode repair and disconnect path | Design same-Item repair and controlled revocation with retained book history. Test cancel, reconnect and ownership | [PlaidSync.php:36](../../api/app/Services/Banking/PlaidSync.php#L36), [BankConnectionsPage.jsx:104](../../rasinmvp-web/src/features/app/BankConnectionsPage.jsx#L104) |
| F14 · M5 · M | **Inference and chat** · CONFIGURATION REQUIRED | Rule mode and a demo assistant are selected. The default worker alone cannot service Gemini | Separate opt-in, fake provider first, prove no override, no automatic approval, no excess context and accurate source labels | [TransactionSuggestion.php:50](../../api/app/Services/Categorization/TransactionSuggestion.php#L50), [AppServiceProvider.php:47](../../api/app/Providers/AppServiceProvider.php#L47) |
| F15 · M6 · M | **Daily email** · CONFIGURATION REQUIRED | Log transport and feature off. Stale delivery claims or missed windows need recovery | Use an isolated SMTP sink, fake time, reconcile before retry and test after-midnight corrections | [DailyDigestSender.php:18-128](../../api/app/Services/Notifications/DailyDigestSender.php#L18) |
| F16 · M6 · L | **SMS and recovery** · PARTIAL | Provider unavailable. No complete lost-phone replacement journey | Keep enrollment gated until recovery, throttling, replay and outage handling are proven with fakes | [SmsChallenges.php:22](../../api/app/Services/Auth/SmsChallenges.php#L22), [SmsSecurityController.php:31](../../api/app/Http/Controllers/Api/SmsSecurityController.php#L31) |
| F17 · M7 · M | **Admin subscriptions** · MOCKED | The admin view has no registered subscription route and returns sample content | Keep sampled until owner supplies contract and tenant-safe API. Check active and cancelled fixtures against reconciled data | [admin/mockConfig.js:5](../../rasinmvp-web/src/features/admin/mockConfig.js#L5), [admin/api.js:39](../../rasinmvp-web/src/features/admin/api.js#L39) |
| F18 · M8 · M | **Launch disclosures and help** · PARTIAL | Contact currently copies text. Support destination, provider disclosures and account-closure process need owner decisions | Provide a reachable contact and documented support escalation. Verify actual handling with an authorized synthetic request only | [PublicPages.jsx:5](../../rasinmvp-web/src/features/public/PublicPages.jsx#L5), [ProfilePage.jsx:57](../../rasinmvp-web/src/features/app/ProfilePage.jsx#L57) |
| F19 · M9 · L | **Operational evidence** · BLOCKED | No live database, provider or failure-recovery rehearsal in this run | Measure representative load, worker lag, backup restore and cross-tenant tests under separate approval | E5, E6, E7 |

## P2

| ID and milestone | Finding and state | Impact and cause | Proposed connection and acceptance check | Evidence |
|---|---|---|---|---|
| F20 · M8 · M | **Manual accounts** · DISCONNECTED | Add account is disabled and its POST route is absent. Additional manual sources have no UI path | Agree allowed codes and types, uniqueness and audit semantics, then prove CSV selection or defer explicitly | [AccountsPage.jsx:103-107](../../rasinmvp-web/src/features/app/AccountsPage.jsx#L103), [app/mockConfig.js:38](../../rasinmvp-web/src/features/app/mockConfig.js#L38) |
| F21 · M8 · M | **Agreement metrics** · PARTIAL | Approved suggestions can include rules and null proposals. Admin buckets differ from review bands | Label populations, compare manual, keyword, merchant and Gemini fixtures. Owner approves any shared metric change | [AiAccuracy.php:11](../../api/app/Services/AiAccuracy.php#L11), [AdminAiAccuracyController.php:22](../../api/app/Http/Controllers/Admin/AdminAiAccuracyController.php#L22) |
| F22 · M8 · S | **History and sorting** · DEFERRED | Assistant API is paginated, first page is surfaced. Audit sort controls await an API contract | Prove older messages are reachable before promising full history. Keep unsupported sorting disabled | [ChatController.php:23](../../api/app/Http/Controllers/Api/ChatController.php#L23), [AssistantPage.jsx:78](../../rasinmvp-web/src/features/app/AssistantPage.jsx#L78), [AuditLogPage.jsx:58](../../rasinmvp-web/src/features/admin/AuditLogPage.jsx#L58) |

## P3

| ID and milestone | Finding and state | Impact and cause | Proposed connection and acceptance check | Evidence |
|---|---|---|---|---|
| F23 · M8 · S | **Prototype undo** · DEFERRED | The prototype describes undo approval. The API inventory has no reversal route | Keep reversal outside current controls and require owner-approved accounting design first | E2, PROJECT_PLAN.md |
| F24 · M9 · S | **Setup documentation** · PARTIAL | Environment example omits several integration switches, and old status text predates the ledger | Document names only after approval and test clean onboarding without secret values | [api/config/rasin.php:4](../../api/config/rasin.php#L4), [rasin-project-brief.md:68](../../docs/rasin-project-brief.md#L68) |

## Decisions that belong to A’sem

- Whether a plan gates access at all, which billing states count as paying, and whether a customer who cannot pay can still read or export prior books.
- Which bank history overlaps a manual import and what corrections preserve journal history.
- Whether the alternate email update route should exist, how lost-phone and closure requests are handled and which content can enter long-lived audits.
- Whether optional providers can receive synthetic data only or eligible customer data under an approved privacy policy. A high confidence score does not grant authorization to post.

The [roadmap](12-implementation-roadmap.md) defines scope, dependencies, file ownership and database boundaries for each ID. [Setup](11-environment-and-provider-checklist.md) supplies corresponding configuration names.

---

[Summary](00-executive-summary.md) · [Next · production readiness](10-production-readiness.md) · [Evidence](14-evidence-index.md)


# Rasin • Seven-phase delivery plan

19 December 2026 · Start with accounting integrity · Owner review required before release

Use the [product checklist](rasin-product-checklist.md) for the baseline and the [QA matrix](rasin-full-test-plan.md) for case coverage. This is the delivery order. A change can be implemented while its live verification remains blocked.

**Progress** — Phase 1 inspection implemented. [Read the verification and owner handoff](integration-audit/20-journal-inspection.md). The affected books still require reconciliation. Phase 2 has an initial [verification report](integration-audit/21-bank-and-gemini.md). Real Gemini worked in disposable memory, and Edge rendered saved results. Unattended Sandbox updates in the saved workspace remain open.

## Working agreement

- Keep existing MySQL databases, schemas and records untouched. Use synthetic, disposable memory fixtures for write paths. Use the signed-in customer browser for read-only observation only. No replaying approvals, backfills or reimports into that workspace.
- The owner controls posting and tax calculations, overview metrics, last active and subscriptions APIs. Hand off reproducible failures with expected and observed results. Keep Plaid and Stripe in Sandbox. Send no customer data to AI or support during testing.
- Record the route, identity class, period, input, expected and observed result, evidence location and remaining blocker for each case. Distinguish a rendered check, a simulated provider, a real Sandbox call and an untested path. Redact personal data, credentials and provider IDs.
- Work in sequence. A blocked owner decision freezes the dependent action only. Continue independent work on synthetic examples. Recheck a failed case and its neighboring workflows before closing it.

## 1 · Restore confidence in the books — critical

**Goal** — Explain a blocked report down to the source records. Reconcile the dashboard, accounts and journal before showing financial figures.

1. Extend BookStatus and the shared Dashboard / Accounts warning with an on-demand, paged inspection. Show transaction or entry reference, date, issue and safe next step. Preserve the lightweight summary, period and customer scope. Keep amounts, descriptions and bank details out of the diagnostic payload.
2. Make the missing-posting drill-down match the diagnostic scope, including approved items removed by a bank. Keep normal history filtering intact. Suppress rule creation while inspecting exceptions.
3. Exercise zero, one and multiple postings, wrong dates, incomplete lines, bank changes, prior years and two customers. Check that reads create no audit rows. Trace single and bulk approvals, duplicate submissions and rollback on failure on isolated fixtures. Trace legacy approvals against available audit evidence before assigning a cause.
4. Give the owner references to investigate. Require an owner-approved correction procedure, preserved history, backup and a dry run before any repair. That work is outside this no-write authorization. Never assume the five observed gaps are the only defect.
5. After owner reconciliation, compare independent expected entries, account balances and report periods on a clean fixture and the affected workspace. If the structural list is empty but the verified report fails, keep figures hidden and escalate mapping, ownership and balance validation.

**Exit evidence** — Identical counts and references across warning and history, isolated reads, one balanced entry per valid approval, no extra entries on retry, verified reports after reload. The existing workspace stays blocked until reconciled.

## 2 · Bank synchronization and automatic categorization — critical

**Depends on** — The diagnostic safeguards in phase 1. Ingestion can be exercised independently of historical repairs.

1. Follow Plaid Link → exchange → queued sync → cursor → transaction history in Sandbox. Surface last successful sync, processing, reconnect and retry states. Simulate changed, removed and repeated events, a mid-page failure and disconnect during a job. Verify the cursor resumes without duplicating purchases.
2. Check the scheduler, queue names, worker age and failed jobs. Prove an unattended Sandbox update using scheduled catch-up when no publicly reachable webhook is configured. Separately verify signed callbacks if available. A manual sync proves only the manual path.
3. Run a labelled CSV and Sandbox sample including identical same-day purchases, a known merchant, a keyword, a novel expense, a transfer, a refund and an overlap. Identify which layer handled each row. Confirm the actual rule priority and eligible Gemini queue count. Keep descriptions synthetic.
4. Show source, category, confidence, reason and current processing state in review and history. Distinguish no match, disabled provider, delayed work and failure. Exercise timeout, 429, malformed reply, retry exhaustion, stale revisions and another customer. Reload before and after worker completion.
5. Check the assistant separately with a synthetic question, an unavailable provider and saved history. Ensure it explains its context and cannot approve or mutate transactions.

**Exit evidence** — Before/after queue counts, one outcome per input, repeat import and sync create no duplicates, late replies preserve customer choices. Even a 100% suggestion stays pending until explicitly approved. Record real Sandbox and model checks separately from fakes.

## 3 · Daily bookkeeping, accounts and tax preview — high

**Depends on** — A clean synthetic ledger and repeatable imports. Financial acceptance in the affected workspace depends on phase 1.

1. Walk registration → first source → import mapping and row errors → review. Verify a new bank and card receive unique codes, including archived codes and concurrent requests. Keep the optional custom code in Advanced. Verify archive and restore without losing history.
2. Check the account tree by type, keyboard expansion, search, empty groups and activity links with and without balances. The approved parent relationship is implemented as one additive migration. Verify nesting with the [workspace evidence](../rasinmvp-web/docs/status-web.md#workspace-fixes-and-account-hierarchy).
3. Exercise single approval, edit, dismissal, manual category, merchant rule, duplicate conflict, bulk threshold and two-tab conflicts. Verify confirmed category and suggestion remain distinct, unreviewed categories contribute no deductions and audit records represent real changes only.
4. Delay and fail page two. Preserve rows, focus and scroll while loading. Check search, dates, sort, URL, reload, back and retry. Never show the prior customer's rows. Match source, category and ledger filters to the API.
5. Trace one approved purchase through history, account activity, dashboard and the supported 2026 federal preview. Check pending counts inside and outside the period, payment history, unsupported years and the disabled action when blocked. Compare clean results to owner-supplied cases without changing formulas.

**Exit evidence** — A recorded purchase survives refresh with consistent dates, status and account activity. The preview either matches an approved example or explains the exact outstanding prerequisite.

## 4 · Access, communications and support — high

1. Test sign-up, duplicate address, login, session expiry, logout, reset link delivery, reuse and expiry using test recipients. Confirm a suspended customer can log out. Check closure and lost-phone policy with the owner before enabling irreversible actions.
2. Verify profile and business edits, consent and opt-out. Exercise a daily summary at the local-day boundary, retry and duplicate dispatch. Verify a no-activity day and confirm the summary separates suggestions from actual approvals.
3. Test SMS enrollment, expiry, resend limits, lockout and recovery using a fake sender first. Only use an approved test recipient for delivery checks. Label unconfigured delivery honestly.
4. Walk Help and Contact from public and signed-in pages. Verify draft versus actual delivery, support destination, failure recovery and privacy. Obtain owner review of legal copy and retention policy.
5. Verify admin user filters, details, suspension and no-op behavior, closed accounts, read-only impersonation, audit redaction and return to admin. Capture blocked requests and unchanged data, including direct requests.

**Exit evidence** — Two synthetic customers and a separate administrator, proof of isolation, delivery or clearly documented provider blockers, and a tested recovery path. Never mark a queued message as delivered.

## 5 · Stripe Sandbox and subscription visibility — high

1. Check Sandbox key mode, recurring price, signed webhook readiness and existing storage without disclosing secrets. Missing storage and signing configuration are known blockers. No migrations or live subscription creation.
2. Verify current unknown, unavailable, absent, active, past-due and cancelled UI states with fixtures. An unknown subscription must prevent duplicate checkout. Keep admin samples visibly labelled.
3. Once storage and signing are available, exercise hosted Checkout, double-click, cancellation, delayed confirmation, portal and customer-scoped receipts. Check signature rejection, duplicate delivery and out-of-order updates. Confirm UI state after a fresh login.
4. Give the owner a reconciliation case for admin subscription and paying-customer definitions. Keep Sandbox identity separate from real paying customers. Switch off samples only after the owner supplies and verifies the endpoint.

**Exit evidence** — One Sandbox lifecycle traced through verified events, customer billing and the authorized admin view. Repeated events produce no extra charges or duplicate invoices. No paid launch with unavailable status.

## 6 · Frontend experience and accessibility — high

1. Inventory public, authentication, onboarding, customer and admin routes, dialogs and empty, loading, error and populated states. Capture baselines at 390, 768 and 1440 pixels. Prioritize blockers over visual polish.
2. Walk the landing page through signup. Use clear pricing, honest product demonstrations and a visible next step. Review legal and contact navigation. Check focus, mobile menus and touch targets.
3. Apply the ledger design consistently to tables, account groups, warnings and chart labels. Distinguish sample values from verified data. Provide text equivalents for charts, readable numbers and shape or label cues alongside color.
4. Verify light, dark, contrast, density and reduced motion preferences, including persistence. Check portal dialogs, focus return, keyboard shortcuts, mobile Before/After and navigation. Animate transitions only when motion is enabled. Avoid full page reloads and layout jumps.

**Exit evidence** — Before/after screenshots, keyboard and screen-reader notes, measured contrast, no clipped controls or unintended horizontal scroll, and no loss of filter state.

## 7 · Release verification and operations — critical before launch

1. Pin the build and test environment. Verify isolation before any database-backed run. Run the full MySQL suite only on rasinmvp_test once database writes there are authorized. Run frontend build and lint. Record exact output and Git-independent file references.
2. Execute the complete visitor → customer → import → approval → reports → support → Sandbox billing path. Repeat with another customer, admin and impersonation. Check access boundaries, session handling, upload limits, safe error messages and audit redaction.
3. Run the performance cases in the QA matrix on isolated workloads. Record dataset size, concurrency, response percentiles, errors, queue delay, browser rendering and memory. Establish owner-approved budgets before calling results acceptable.
4. Simulate unavailable providers, interrupted imports, worker restart, duplicated events and stale cache. Rehearse recovery on disposable infrastructure only. Document startup, scheduler, monitoring, rollback and incident ownership.
5. Publish a sanitized evidence index with failed and unverified cases, owners and retest dates. Stop only processes started for the run. Require explicit owner review of financial integrity, customer isolation, support readiness and billing before launch.

**Exit evidence** — Reproducible results across the [full test plan](rasin-full-test-plan.md), no unresolved critical failures and an explicit release decision. Continue supervised synthetic demonstrations while gates remain open.

## Current priority · Support, paid access, and visual redesign

The [new MVP plan](rasin-mvp-support-billing-design.md) supersedes the delivery order above. Live customer impersonation is paused. Contextual support reports come next, then the two-plan Stripe Sandbox flow, paid access, Admin subscription revenue, and the dollar-inspired redesign. The separate accessibility and release-wide verification passes are deferred.

The [Chart of Accounts follow-up](chart-of-accounts-follow-up.md) is complete for the MVP. SMS enrollment, sign-in, expiry, and limits were checked with a simulated provider. Live SMS and lost-phone recovery still need an approved recipient and a recovery policy. [SMS verification](../rasinmvp-web/docs/status-web.md#phase-4--sms-sign-in)

Historical journal reconciliation remains with the accounting owner. Unattended Plaid Sandbox sync and the remaining import and review edge cases are open before launch. Transfers and posted-category corrections still need accounting policy approval.

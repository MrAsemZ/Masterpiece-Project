# Rasin product checklist and recovery plan

19 December 2026 · Local React and Laravel project · Decision for the owner

**Use Rasin for supervised synthetic demonstrations. Hold real bookkeeping and paid onboarding.** The main blocker is a mismatch between approvals and the journal. Edge showed five approved transactions with no journal entry. Rasin must preserve that warning until the owner reconciles the books. Making the screens usable does not make the balances trustworthy.

The [phase 2 evidence](integration-audit/21-bank-and-gemini.md) covers current Gemini calls and the customer Review filters. The saved bank connections still require an unattended update check.

Follow the [seven-phase delivery plan](rasin-seven-phase-plan.md) for implementation order. The [journal inspection evidence](integration-audit/20-journal-inspection.md) records the first implementation step and the remaining owner decision.

## What a customer should be able to do

A freelancer signs up, connects a sandbox bank or uploads a statement, checks proposed categories, resolves duplicates, approves a purchase and sees the same activity in the ledger, dashboard and applicable federal preview. The assistant explains how to use Rasin. The customer can manage their profile, security, notifications and subscription. Support staff can inspect issues without silently changing the books.

The following supersedes outdated status claims in the older project brief. **Observed** means visible in the signed-in Edge session. **Isolated** means exercised with synthetic data, separate from customer books. **Earlier evidence** refers to an older check. **Implemented** describes source inspection only. A whole area is not certified by one observed screen.

## Customer checklist

| Area | Evidence and current behavior | Remaining acceptance check |
| --- | --- | --- |
| Public website, legal and contact | Implemented. React pages and support drafts exist. Contact can open an email client or copy text. | Walk landing → signup on phone and desktop. Verify a reachable support destination, delivery expectations, pricing copy, legal and privacy review. |
| Registration, sign-in, recovery | Existing signed-in Edge session observed. Earlier synthetic registration and reset checks succeeded. SMTP is not selected locally. | Run a fresh registration, real test inbox reset, expired link, logout, and second customer isolation check. |
| Onboarding and source accounts | Earlier synthetic first-run flow. Live form defaults to Bank account and hides the optional code in Advanced. | Check empty accounts, first import, card creation, conflict and archive/restore in an isolated browser. |
| Bank sync | Plaid Sandbox credentials configured. The owner previously ran manual sync. Callback URL and scheduled catch-up are both off. | Verify initial and repeat sync, reconnect, disconnection and an actual unattended update. Keep sandbox mode. |
| CSV | Earlier replay and validation checks. Isolated import exercised during this repair. | Repeat mixed good and bad rows, identical same-day purchases and bank overlap through the current UI. |
| Categorization | Observed one saved AI Travel suggestion at 95% and other unmatched purchases. A later row showed Waiting for Gemini. Live model responses were previously verified on synthetic data. | Measure eligible, queued, attempted, suggested, manual and failed counts on a fresh labelled sample. Prove worker recovery and eventual results without sending real bank data. |
| Review and approvals | Observed possible duplicate, score and bulk exclusion. Isolated retry rejected a second request with 409 and a foreign owner could not access the row. Simulated 429 retried and returned a pending suggestion with zero postings. | Verify end-to-end retry in a new worker process, rejection, user edit, two-tab conflict and bulk safety. Pending is the approval state. A model score never authorizes a posting. |
| Transactions | Observed 25 rows on pages one and two, page URL change, both rule and AI labels, and a five-row missing-entry filter. | Capture in-flight row count and focus with deliberately delayed and failed responses. Check previous/back, search, sorting and page changes at three widths. |
| Accounts | Observed 35 account activity links under Assets, Liabilities, Equity, Income and Expenses while balances were blocked. In memory, generated codes skipped an archived bank and used a separate card range. | Verify concurrent code allocation and accessible collapse/search. The tree is by type. Arbitrary stored parent accounts are outside the no-schema-change plan. |
| Books and dashboard | Observed the missing-entry diagnostic, pending count and five approved rows reached from the warning. Financial totals remain blocked. | Owner must reconcile missing entries, then check other invariants, balance coverage and independent expected totals. Never fill gaps with zeroes. |
| Tax and payments | Observed 148 pending in the 2026 period. The link opened the same 148 rows with dates January 1 through December 19. The preview was disabled. | Clear blockers only through reviewed decisions in a safe workspace. Check a supported clean case, payment history, out-of-period records, unsupported years and owner-approved expected values. This is a limited preview, not filing. |
| AI assistant | Gemini selected. Earlier isolated live reply survived reload. Only the current question is sent by the assistant. | Confirm current browser response, failures, privacy, pagination and truthful limits. It has no access to customer balances or authority to act. |
| Profile, email and SMS | Settings and APIs implemented. Local daily digest readiness and Twilio settings are off. | Verify profile persistence, opt-in and opt-out, local-day digest timing, retries, OTP expiry, rate limiting and lost-phone recovery with controlled test recipients. |
| Billing | Observed Subscription status unknown, disabled Subscribe and unavailable invoices after the fallback change. Local Stripe signing configuration failed and the application log reported the subscription table missing. | Keep charges disabled. Confirm storage availability and webhook verification before testing Checkout, confirmation, duplicate events, cancellation, portal and receipts. No database change is assumed. |
| Closure and support | Request guidance exists. No verified self-service closure or lost-phone recovery flow. | Owner approves identity checks, retention, session revocation and recovery policy. Verify the customer can reach support. |

## Administration and operations

| Area | Current evidence | Remaining acceptance check |
| --- | --- | --- |
| Admin overview, users and audit | Routes and screens exist. Earlier checks covered selected workflows. No fresh full admin run here. | Reconcile counts, suspension, closed accounts, audit redaction, URL filters, shortcuts and dialog focus with two customers. |
| View as customer | Earlier read-only checks. | Verify actual blocked writes including AI retry, account changes and billing. Ensure exit remains available after status changes. |
| AI quality | Source and confidence groupings exist. Agreement after review does not measure missed suggestions. | Separate AI from merchant and keyword rules. Report suggestion coverage, no-match rate and agreement on labelled examples. |
| Admin subscriptions | Frontend endpoint still uses sample data. Owner controls the API and paid-scope policy. | Reconcile each sandbox status, user entitlement and aggregate metrics before taking payment. |
| Themes, accessibility and performance | An earlier fixture pass covered 156 screen combinations. It predated these repairs and flagged small controls. | Repeat at 390, 768 and 1440 pixels, light/dark, reduced motion, keyboard, screen reader, contrast and touch spacing. Run the six performance checks and a recovery drill. |
| Operations and privacy | Local services are separate processes. The observed worker started before the latest job changes. | Reload long-running workers under owner control, prove queue consumption, failure visibility, scheduling, recovery and customer isolation. Review provider data use before sending real transactions. |

## Prioritized work

### 1. Establish trustworthy books

- Open the missing-entry link, inspect the five source records under owner supervision and preserve the audit trail. Check missing, duplicate, date, ownership, account mapping, bank-change and line mismatches.
- The current no-write rule permits diagnosis only. The owner must separately authorize any correction. Do not bypass integrity checks, replay approvals or reimport statements.
- Finish when an independent fixture reconciles and the affected workspace returns verified dashboard, account and journal figures. Record each case separately.

### 2. Prove the ingestion and AI path

- Use an isolated workspace with a fresh worker and synthetic CSV plus Plaid Sandbox. Exercise a merchant rule, a keyword, an unmatched fare, a refund, a transfer, a duplicate and an edited row.
- Record the UI state before and after queue consumption. Confirm retries are bounded, only the owner can request a retry, and stale replies cannot overwrite customer decisions. Test automatic sync without a manual click.
- Finish when each eligible row has an explainable outcome and one explicit approval produces exactly one balanced posting. No automatic posting is authorized.

### 3. Complete the daily customer workflow

- Verify automatic account codes, review filtering, category confirmation and navigation under slow or failed requests. Keep selected and suggested categories distinct. Fix remaining mobile and keyboard issues.
- Validate the 2026 preview on a clean, supported fixture. Confirm pending items outside the period do not block it. Preserve the owner's tax and posting rules.
- Finish when a customer can follow a transaction from intake through the books and preview, refresh, and see the same result.

### 4. Finish account operations and support

- Verify recovery delivery, digest consent, SMS enrollment, identity recovery and the support channel. Review privacy and legal wording. Exercise admin actions with a separate customer.
- Finish when an operator can explain each account state and each attempted unauthorized change is rejected without a misleading success message.

### 5. Prove sandbox billing and release readiness

- Resolve Stripe storage and signing prerequisites only within separately approved scope. Verify status from confirmed events, billing history, portal and cancellation. Replace sampled admin subscriptions only with owner authorization.
- Run the complete isolated MySQL suite, frontend build and lint, browser matrix, load cases and recovery exercises. Capture sanitized evidence and any failures.
- Keep onboarding and charging on hold until all release-critical cases have current evidence. A build, configuration flag or fixture result cannot certify the customer environment.

## References and handoff

- [Customer repair verification and file list](integration-audit/19-repair-verification.md)
- [Original browser failures](integration-audit/17-customer-walkthrough.md) and [repair acceptance criteria](integration-audit/18-customer-repair-plan.md)
- [Full QA matrix](rasin-full-test-plan.md), [provider checklist](integration-audit/11-environment-and-provider-checklist.md) and [project decisions](../PROJECT_PLAN.md)

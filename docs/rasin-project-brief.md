# Rasin product and technical plan

> **Historical brief.** For the current state of posting, Gemini, the tax preview, account creation and billing, use the [December 19 product checklist](rasin-product-checklist.md).

Project snapshot · December 11, 2026

## What Rasin is

Rasin is an AI-assisted bookkeeping SaaS for US freelancers and small businesses. It helps people bring transactions in, decide how to categorize them, and use the approved records to understand their business and prepare for federal taxes. The planned subscription is $19.99 per month. The initial tax scope is US federal estimates for single filers.

The default journey starts with a Plaid bank connection. When Plaid makes a posted transaction available, Rasin syncs it and proposes a category with a confidence score and a reason. Customers can accept the suggestion, choose another category, or save their choice and finish reviewing later. A CSV upload offers the same review flow for customers who cannot or prefer not to link a bank. The intended accounting flow posts approved transactions to a double-entry journal, which supplies balances, dashboard figures, and inputs to the tax estimate.

Customers can opt into a daily email summarizing transaction and categorization activity in their time zone. The digest carries counts without amounts or merchant details. Customers who enroll a verified phone can use SMS as a second sign-in step after their password.

## Where we are

The core import-to-review flow is implemented in the repository. A’sem reported successful manual Plaid Sandbox syncs. Next, verify Stripe Sandbox checkout and automatic bank updates, then connect the categorization provider and complete the journal and financial outputs needed for a pilot.

| Area | Current state | Remaining work |
| --- | --- | --- |
| Customer access and settings | Registration, password sign-in and reset, profile updates, and persistent System, Light, and Dark appearance settings are implemented. | Exercise recovery and provider-backed flows. Self-service account closure is still an open feature. |
| Bank feed and CSV | Plaid Sandbox Link, connection status, verified webhook intake, and queued cursor sync are implemented. CSV validates rows, reports skips, and prevents same-file duplicates while retaining identical purchases that actually occurred twice. | Verify Link and webhook delivery with credentials and a reachable callback. Resolve overlap between bank and CSV imports. |
| Categorization and review | Merchant rules and keyword matching produce suggestions. The React Review Queue shows the pending list, the selected transaction, and its suggestion. Customers can save a category, approve individually, or bulk approve eligible high-confidence suggestions. | Connect the real AI categorizer. Decide how corrections to approved transactions should work. The design prototype shows Undo approval, and the shipped API has no reversal endpoint. |
| Transactions and accounting | Transaction history, category management, a chart of accounts, and the approval workflow use customer APIs. The posting interface is wired to a stub. | Implement and reconcile journal posting, dashboard totals, and account balances. Account creation from the customer UI is unavailable. |
| Tax and assistant | The tax page reads the estimator contract and customers can record payments they already made. The estimate is a labeled placeholder. Assistant history persists and the responder returns a stub reply. | Implement and validate the federal estimator. Connect assistant answers to reviewed financial figures and define their source. |
| Billing and admin | Admin overview metrics, users, suspension, audit filters, accuracy, and read-only impersonation are implemented. The customer profile uses Stripe Sandbox. The configured price is active at $19.99 USD monthly. Admin subscriptions still use sample data. | Apply the local billing migrations and verify Checkout, signed delivery, portal changes and paid invoices in the Sandbox. Admin subscription work remains with A’sem. |
| Email and SMS | Daily digest scheduling and delivery tracking, SMS enrollment, and the sign-in challenge are implemented. | Configure and verify SMTP and Twilio in a test environment. Decide how a customer recovers access after losing their phone. |

The December 11 backend run passed **114 PHPUnit tests and 900 assertions** on an isolated `rasinmvp_test`. Profile billing checks used simulated API and Stripe responses at 390, 768 and 1440px. The production build passed. Lint exited successfully with one existing unused import warning in `AdminLayout.jsx`. The earlier Review Queue checks covered saving a category, approving, moving focus, clearing the queue and impersonation in both themes. Real Stripe webhook delivery and financial calculations remain unverified.

## How it works in code

~~~text
React customer and admin apps
    -> Axios + Sanctum cookie session and CSRF
    -> Laravel routes, middleware, controllers, validation and resources
    -> Domain services and Eloquent models
    -> MySQL

Plaid Link + verified webhook -> queued sync -> transactions + suggestions
CSV upload -> row validation + fingerprinting -> transactions + suggestions
Pending transaction -> customer approval -> ApprovalPosting interface
Approved journal -> balances, dashboard and federal estimate (planned)
~~~

- **Frontend.** React 19 in JavaScript and JSX, Vite, React Router, TanStack Query, Axios, and Radix UI. [App.jsx](../rasinmvp-web/src/App.jsx) defines lazy-loaded customer and admin routes. [main.jsx](../rasinmvp-web/src/main.jsx) sets up query, theme, toast, and auth providers. [client.js](../rasinmvp-web/src/features/app/client.js) sends customer requests and obtains the CSRF cookie before writes. [index.css](../rasinmvp-web/src/index.css) defines the shared theme tokens.
- **API and access.** Laravel 13 and MySQL, with Fortify for account flows and Sanctum for browser sessions. [routes/api.php](../api/routes/api.php) separates the customer and admin routes. Customer operations scope their records to the authenticated customer. Middleware blocks writes during impersonation and restricts access for suspended or closed users. The audit log records changes and defined authentication events. MySQL triggers enforce append-only behavior. Last-activity tracking uses a quiet update and skips impersonated sessions.
- **Ingestion.** [PlaidSync.php](../api/app/Services/Banking/PlaidSync.php) reads provider updates, identifies transactions by provider ID, and advances the cursor after applying a batch. The connection stores an encrypted provider token. The current path accepts posted USD transactions. A correction or removal affecting an approved transaction is flagged for attention. [CustomerCsvImporter.php](../api/app/Services/Import/CustomerCsvImporter.php) builds import batches and uses an occurrence-aware fingerprint to distinguish repeated purchases.
- **Review and financial boundaries.** [TransactionSuggestion.php](../api/app/Services/Categorization/TransactionSuggestion.php) is the suggestion entry point. [CustomerReview.php](../api/app/Services/Review/CustomerReview.php) applies review decisions and calls the posting interface. [AppServiceProvider.php](../api/app/Providers/AppServiceProvider.php) wires the current categorizer and placeholder accounting, tax, and assistant implementations. The administrator accuracy metric measures the share of evaluated suggestions approved with their original category.
- **Data model.** Accounts and categories classify transactions, each import batch tracks its source and outcome, and suggestions retain their proposed and approved categories. Journal entries and lines are modeled for double-entry posting. The schema also holds audit events, recorded tax payments, chat messages, Plaid connections, and digest preferences and deliveries. Transaction amounts are signed integer cents. System categories are shared and custom categories are customer-owned. AI-created expense and excluded categories start at 0% and unreviewed. Unreviewed categories stay out of deductions.
- **Operations.** Local frontend and API use [localhost:5173](http://localhost:5173) and [localhost:8000](http://localhost:8000) to keep cookie authentication consistent. The app database is `rasinmvp` and the test database is `rasinmvp_test`. Plaid sync requires a queue worker and daily digests require a scheduler. Provider secrets belong in server configuration. [Plaid runbook](plaid-sandbox.md) · [Notifications runbook](customer-notifications.md) · [Stripe Sandbox guide](stripe-sandbox.md)

## Where we are going

1. **Prove intake through review.** Connect a Plaid Sandbox institution, receive a real update notification, sync a posted transaction, check its suggestion, and approve it. Repeat the delivery and sync, then exercise reconnect, correction, removal, and overlap with CSV. Verify that the same transaction cannot enter the books twice across sources.
2. **Connect real categorization.** A’sem chooses and connects the provider. Send the agreed fields only: date, description, merchant, and amount. Constrain outputs to valid categories and retain reasons, confidence, and model attribution. Establish what happens on timeout or invalid output. Keep the customer's review decision as the approval boundary.
3. **Complete the books and tax estimate.** A’sem implements the journal posting and financial calculations behind the existing interfaces. Verify balanced entries, retry safety, reconciliation, handling of approved bank corrections, and exclusion of unreviewed categories from deductions. Validate tax assumptions with a tax professional before release.
4. **Connect billing and communications.** Complete a test payment with the Stripe listener running and verify subscription states, portal access, and invoice visibility. Configure SMTP and Twilio and verify delivery, repeated runs, provider errors, and sign-in recovery.
5. **Continue Studio Ledger.** The Review Queue is the first implemented screen from the design direction. Bring the same ruled surfaces, tabular figures, clear status labels, and restrained amber accents to onboarding, dashboard, transactions, tax, and settings. Exercise empty, loading, and error states, disconnected banks, keyboard focus, and both themes at phone, tablet, and desktop widths. [Design notes](../rasinmvp-web/DESIGN.md)
6. **Prepare a pilot.** Confirm production CORS and cookie settings, disable debug output, set up queue and scheduler monitoring, verify backups and recovery, decide the closure and retention policy, and review legal copy and AI provider data-use terms. Define what support can see and do during customer impersonation.

The integration, accounting, and frontend tracks can progress in parallel. The pilot depends on accurate financial outputs, a verified bank-to-review flow, and working account, billing, and recovery paths.

## Main challenges and decisions

| Challenge | Decision or evidence needed |
| --- | --- |
| Bank feeds deliver updates, corrections, and removals over time. | Define how a customer reconciles overlap with CSV and resolves a change to an approved item. Prove that retries preserve the transaction and journal exactly once. |
| Categorization errors affect the books and downstream estimates. | Evaluate suggestions on representative transactions, including ambiguous merchants and transfers. Decide the policy for low confidence and final category coverage. Open category topics include transfers, owner’s draw, equipment, taxes and licenses, and vehicle expenses. |
| Approval currently changes status while posting is a stub. | Set posting and correction rules before presenting balances as authoritative. If Undo approval becomes a feature, define the journal reversal and audit behavior first. |
| External services can be delayed, unavailable, or misconfigured. | Verify real sandbox credentials and webhook delivery, expose actionable customer states, and monitor failures in sync, billing, email, and SMS. |
| Account closure and phone loss require explicit policies. | Design verified recovery after phone loss. For closure, define anonymization, session and token revocation, and retention of required ledger records. |

A’sem owns tax and money calculations and the protected admin surfaces for overview metrics, users’ last-active data, and subscriptions. The roadmap above is a proposed delivery order. The source documents remain the detailed record for scope, implementation notes, and API contracts. [Project plan](../PROJECT_PLAN.md) · [Customer API contract](user-app-endpoints.md) · [Backend status](status-api.md) · [Frontend status](../rasinmvp-web/docs/status-web.md)

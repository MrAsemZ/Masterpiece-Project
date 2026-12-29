\# Rasin: Project Plan



\## What Rasin is

An AI bookkeeping SaaS for US freelancers and small businesses.

The user connects their bank through Plaid. Rasin syncs arriving transactions
and the AI suggests a category with a confidence score. CSV import remains a
fallback. The user approves or changes each suggestion.

Approved transactions feed double-entry books and a federal tax

estimate (single filer, federal only, estimate not tax advice).

Plan: $19.99/month. AI categorization runs as Plaid makes transactions
available. The AI sees only date,

description, merchant and amount.



\## Stack

\- api/: Laravel 13, MySQL (rasinmvp), Sanctum cookie login, Fortify

\- rasinmvp-web/: React 19 in JavaScript (JS/JSX) + Vite, axios

\- design refrence/: old static HTML site (copy, numbers, flow, colors

&#x20; carry over to the React redesign)

\- Tests: PHPUnit on a separate MySQL DB (rasinmvp\_test, set in

&#x20; phpunit.xml, never in .env)



\## Decisions made

\- Separate Laravel API + React app, cookie auth (no API tokens)

\- Money = integer cents; transactions amount signed (negative = out)

\- Admin = users.is\_admin flag, set only by AdminSeeder (ADMIN\_EMAIL/

&#x20; ADMIN\_PASSWORD in .env), never via registration

\- Admin sees everything: users, subscriptions, transactions, AI data, logs

\- The audit log records real changes and the defined authentication events. It is append-only via MySQL triggers.

\- View as user (impersonation): read-only; no dedicated impersonation audit events

\- Suspended and closed accounts are blocked. Suspended users may still log out.

\- AI accuracy score = % of AI suggestions approved without category change

&#x20; (overall, per model, per confidence bucket)

\- "No category" = transactions.category\_id NULL

\- Account deletion = anonymize user, keep ledger rows
\- A future "close my account" flow must randomize the password and revoke existing sessions and tokens in addition to anonymizing the user.

\- Duplicate protection: fingerprint includes occurrence index

\- Plaid is the primary transaction source. Track the provider transaction ID and sync cursor, show last successful sync, and keep CSV as a fallback. Repeated updates must not duplicate transactions or rewrite approved bookkeeping entries.

\- Offer an opt-in daily email summary in the customer's selected time zone. Summarize transaction and categorization activity without including amounts or merchant details.

\- Offer SMS as a second sign-in step for customers who verify a phone. Keep email/password as the first step. Use provider configuration for live delivery.

\- Fortify: registration, password reset, profile/password updates only;

&#x20; passkeys and two-factor off

\- Categories: system categories have `user_id NULL` and are visible to all; custom categories are owned by a user and may be created by the user or the AI. The `is_reviewed` flag tracks review; the AI only picks the kind. Chart of accounts is per user.

\- AI-created expense and excluded categories start at 0% and unreviewed. Unreviewed categories never count as deductions in the estimate.



\## Status

DONE

\- \[x] API + React connection, cookie login

\- \[x] 12-table schema, migrate:fresh passes, append-only triggers

\- \[x] Registration with business\_name

\- \[x] Audit logging, suspend, admin middleware, impersonation, AI accuracy endpoint
\- \[x] 18 categories seeded, admin seeded
\- \[x] Admin dashboard front end in rasinmvp-web; API gaps documented
\- \[x] Admin dashboard visual/interaction polish: responsive screens, URL-backed state, accessibility/safety states, and frontend QA
\- \[x] Admin settings popover, shortcut registry, responsive user table, and audit user picker
\- \[x] Admin audit-log API filters, explicit resource fields, and feature coverage; frontend contract gaps documented
\- \[x] Audit logs are limited to changes: removed admin read events and admin anonymization endpoint
\- \[x] Impersonation creates no audit events; writes remain blocked, and admin accounts cannot be suspended, unsuspended, or impersonated
\- \[x] Admin front-end cleanup: Users list (View only, status badge, server-side status filter), User Detail (status badge in header, Account Status card in Overview with Suspend/Unsuspend, View as user with corrected copy), Audit Log (user column with name/email, Action labels, enabled actor/date filters, Changes dialog), all delete/anonymize references removed
\- \[x] Wave 0: root working rules recorded. Admin detail displays amounts from cents and uses the shared toast hook. Build and lint passed with existing warnings. PHPUnit passed 41 tests on rasinmvp_test. Rendered checks with stubbed responses covered currency, suspend, unsuspend, and Undo.
\- \[x] Wave 1: admin screenshots reviewed at 1440px and 390px. The owner approved the ledger direction with the refinements in rasinmvp-web/DESIGN.md.
\- \[x] Wave 2: shared ledger styles and empty states added. Six admin routes now load separately. Production build completed without the chunk-size warning.
\- \[x] Wave 3: admin shell, overview, users, user detail, audit, accuracy, and subscriptions updated. Customer app API contract and fixtures drafted. Frontend build and lint passed.
\- \[x] Wave 4: checked all seven admin behavior groups at 390px, 768px and 1440px with stubbed responses. Captured pointer-confirmed status changes and Undo, dialog geometry and focus return, filter requests, and screenshots. End-to-end customer impersonation still depends on the customer app.
\- \[x] API batch: tracked last activity without audit events, rejected closed impersonation targets, handled duplicate suspend and unsuspend requests, defaulted AI categories to 0%, and connected live overview metrics. PHPUnit passed 50 tests on rasinmvp_test and the frontend build passed.
\- \[x] Recreated the rasinmvp schema with owner approval and ran CategorySeeder then AdminSeeder. Verified users.last_active_at, 18 system categories, one admin, and zero customers.
\- \[x] Plaid Sandbox backend: Link endpoints, encrypted connection tokens, signed webhook intake, and queued transaction sync into the review queue. PHPUnit passed 63 tests on rasinmvp_test. The additive Plaid migration is installed locally.
\- \[x] React bank connection UI: dashboard onboarding and navigation lead to Plaid, with CSV fallback, connection status, last sync, and review links. Fixture browser checks passed at 390px, 768px and 1440px. A’sem reported successful manual Sandbox sync jobs on December 7. Automatic webhook delivery still needs external verification. See docs/plaid-sandbox.md.
\- \[x] Customer communications and theme: opt-in counts-only daily email in the customer's time zone, SMS sign-in verification for enrolled customers, and persistent System, Light, and Dark preferences. Additive migrations applied locally. PHPUnit passed 71 tests, and fixture browsers passed at 390px and 1440px. SMTP, live SMS and phone recovery remain pending. See docs/customer-notifications.md.

\- \[x] Created the editable [Rasin Studio Ledger design target](https://www.figma.com/design/6BX3seLXEsN2SOvdlKqhjY?node-id=2-2) for the customer dashboard and review queue. Desktop and phone prototypes cover changing a category, approving a transaction, undoing approval and returning to the journal. Future implementation can use the Figma components and existing customer fixtures.

\- \[x] Implemented the Studio Ledger customer Review Queue in React. The pending list and focused transaction panel support category changes, approval, and a clear-queue state. Browser checks with fixture API responses passed at 390, 768, and 1440px in both themes, including keyboard focus and read-only impersonation. Approval reversal remains outside the API contract.

\- \[x] December 11, 2026. Customer billing uses Stripe Sandbox Checkout, the customer portal, signed webhooks, masked payment details and paid invoice links. The configured Sandbox price was verified directly as active at $19.99 USD monthly. Admin subscription data and users.stripe_id remain separate. The full suite passed 114 tests and 900 assertions on an isolated rasinmvp_test. The production build passed. Lint exited successfully with the existing unused import warning in AdminLayout.jsx. Billing browser checks passed at 390, 768 and 1440px with simulated responses.

\- \[ ] Apply the five Stripe migrations to the development database after approval. Set up the Stripe CLI and webhook signing secret, then verify a complete Sandbox checkout, receipt, portal and cancellation. See [Stripe Sandbox setup](docs/stripe-sandbox.md).

\- \[x] December 11, 2026. Milestone A added double-entry posting to customer approvals, monthly book profit and chart balances. The [accounting guide](docs/accounting-engine-explained.md) covers the logic and the limits of incomplete history. On the existing test schema 40 focused tests passed with 656 assertions. The full suite retained the same 13 errors and one failure in Stripe tests as the baseline. No schema changes or historical backfill. Tax calculations remain protected.

\- \[x] December 11, 2026. Milestone B implemented the 2026 single-business federal scenario and its opt-in preview on the three financial routes. See the [tax engine guide](docs/tax-engine-explained.md). 54 focused tests passed with 798 assertions. The full suite reproduced the 14 existing Stripe test problems on the existing test schema. The customer release still needs assumptions and scope disclosures and tax review.

\- \[x] December 12, 2026. Restored server-backed customer sessions, CSV review, transaction filters, profile preferences and admin read-only access. Connected the opt-in 2026 preview to the existing calculation API. Added batch import and audit writes and optional [Gemini suggestions and chat](docs/gemini.md). Merchant and AI suggestions always require customer approval before posting. Unreviewed categories never count as deductions.

\- \[x] December 12 verification. PHPUnit passed 173 tests with 3,936 assertions on the existing rasinmvp_test schema. React build and lint passed. The browser journey used a local Laravel test kernel and synthetic data. All 26 screens were rendered at three widths in two themes. [Results and release checks](docs/roadmap-verification.md).

\- \[x] December 12, 2026. Implemented the [Studio Ledger frontend plan](docs/frontend-evolution-spec.md) in React. The public site has a resettable review demo and interactive tour. The workspaces include motion preferences, a phone-first review queue, signed chart exploration, filterable accounts, clearer assistant and onboarding states, and admin accuracy details. Build and lint passed. Intercepted browser tests covered 26 screens at 390, 768 and 1440 px in both themes plus narrow layouts and simulated zoom. A 100% suggestion still waits for approval. Native browser zoom, spoken screen-reader output and connected services remain unverified in this frontend pass. See [design decisions](rasinmvp-web/DESIGN.md).

\- \[x] December 16, 2026. Completed the [integration audit](docs/integration-audit/00-executive-summary.md) and [implementation roadmap](docs/integration-audit/12-implementation-roadmap.md). Build, lint and simulated browser checks passed. Reset email construction failed on a missing route. MySQL was unavailable, so schema state, PHPUnit and connected journeys remain unverified. No application or database changes were made.

\- \[x] December 16, 2026. [Connected browser and MySQL checks](docs/integration-audit/15-connected-feature-checks.md) verified signup, starter accounts, import, review, posting, reports and selected admin flows on rasinmvp_test. Synthetic writes were rolled back. Standalone account creation is unavailable. Bulk confirmation can post a different category after a second-tab edit. Password recovery and recent import error reporting also failed.

\- \[x] December 17, 2026. [Connected workflow fixes and evidence](docs/integration-audit/16-connected-update.md) cover approval conflicts, manual accounts, recovery, import issues, bank exceptions, chat and support. PHPUnit passed 181 tests with 4,015 assertions on the existing rasinmvp_test schema. Build and lint passed. Automated layout checks covered 156 fixture renders. Provider delivery remains unverified.

\- \[x] December 17, 2026. Activated [Gemini](docs/gemini.md) in the local synthetic workspace. Live Gemini returned Travel at 95% through both CSV and a simulated Plaid sync. The review page displayed the suggestion, confidence and reason. The transaction stayed pending. Chat returned a reply that survived refresh. Simulated provider failures preserved pending rows and left no partial chat. Browser checks used an in-memory Laravel harness. The session-only MySQL PHPUnit attempt stopped at error 1137 on a repeated temporary table reference. No persistent database changes.

\- \[x] December 17, 2026. [Customer walkthrough](docs/integration-audit/17-customer-walkthrough.md) reproduced dashboard, chart, billing and pagination failures in Edge. The tax preview was blocked by pending activity. A 95% AI suggestion and unmatched rows coexisted. Previous isolated verification does not establish that this workspace works. [Repair plan](docs/integration-audit/18-customer-repair-plan.md) was pending at that checkpoint.

2026-12-19. See the [whole-product checklist](docs/rasin-product-checklist.md) and [repair verification](docs/integration-audit/19-repair-verification.md) for current status. The customer repair plan is partially implemented. Edge confirmed five approved transactions missing postings, a usable account directory without balances, period-specific tax prerequisites and a safe unknown billing state. Financial reconciliation, Stripe storage and webhook setup, and full regression verification remain open.

2026-12-19. Phase 1 of the [seven-phase plan](docs/rasin-seven-phase-plan.md) is in progress. Dashboard, Accounts and Transactions showed the same five bank-feed approvals missing journal entries in Edge. Read-only references are available. Historical cause and reconciliation remain open. Isolated single and bulk approvals balanced. The [inspection report](docs/integration-audit/20-journal-inspection.md) separates browser observations, simulated providers and outstanding verification.

2026-12-20. Phase 2 implementation and [verification](docs/integration-audit/21-bank-and-gemini.md) cover Review source filters, delayed and failed Gemini jobs, and skipping a superseded bank job before calling Gemini. Edge showed 5 saved AI suggestions and a 100% result still pending. Synthetic in-memory CSV and scheduled bank paths called real Gemini successfully. Unattended Sandbox updates in the saved workspace remain unverified because the webhook and catch-up are off. The existing worker predates the edits. The full MySQL suite remains unrun under the no-database-change rule.

PENDING DECISIONS

\- \[ ] Final category list (18 now; Bank interest removed, no replacement;

&#x20;     open: transfers, Owner's draw rename, equipment, taxes/licenses,

&#x20;     vehicle %)




\## Roadmap

1\. Admin dashboard screens are in place. The audit page sends `actor`, `from`, `to`, `user_id`, `action`, and `page`. Its user picker uses the users endpoint for name and email lookup.

2\. API endpoint list (written in chat, saved here)

3\. Verify automatic Plaid Sandbox delivery through the existing webhook and queued sync. Check repeated deliveries, bank corrections, and removed transactions. Resolve CSV overlaps before production.

4\. Verify the React bank connection flow with a Sandbox institution through review and approval, including reconnect guidance and CSV fallback.

5\. Finish Stripe Sandbox verification. Keep Gemini limited to synthetic data until model quota, data terms, privacy controls and worker supervision have been reviewed. Recheck the standard MySQL suite when test database writes are allowed. Keep customer approval before posting. A’sem owns ledger and tax calculations and the admin subscriptions endpoint.

6\. Upgrade the frontend in small steps:

   - Audit the sign-up, connect-bank, dashboard, review, and transaction journeys at phone, tablet, and desktop widths.
   - Define shared ledger design tokens for color, type, spacing, and states. Keep the current Rasin light theme, then add a system-aware dark theme with a persistent user setting.
   - Apply the shared components to onboarding and review first, then dashboard, transactions, tax, settings, and admin. Keep keyboard interaction, focus return, and read-only boundaries working in both themes.
   - Verify both themes with real flows, empty and loading states, and disconnected accounts. Complete self-service account closure separately.

   - Add Email and SMS settings to Profile. Provide System, Light, and Dark appearance preferences in the shared app shell.

7\. Accessibility and safety pass (confirmations, labels, Esc, mobile nav)

8\. Pre-launch: tighten CORS from \* to real front-end origin, set APP\_DEBUG=false and APP\_ENV=production (error responses currently include stack traces and file paths), legal pages review by a lawyer,

&#x20;  tax percentages reviewed by a tax professional, confirm AI provider

&#x20;  terms (no training on user data), analytics decision



9\. Review historical journal coverage and design transfer, refund and bank correction workflows separately. Have a tax professional review the 2026 scenario and customer disclosures before rollout. Keep unreviewed categories out of deductions and preserve the full cost in the books.

10\. View as user now opens the customer workspace. Keep the browser and API write-blocking checks in the release checklist.

11\. Keep the chart grouped by account type without schema changes. Verify provider delivery, billing policy, bank corrections and accessibility before release. Review small hit targets on mobile with real input.

12\. Follow the [customer repair plan](docs/integration-audit/18-customer-repair-plan.md). Diagnose the ledger inconsistency before changing any financial behavior. Verify each repair in the customer workflow that failed.

13\. Use the [December 19 priority order and acceptance checks](docs/rasin-product-checklist.md) for the next release review. Keep customer posting decisions explicit and preserve the no-database-change boundary.

14\. Use the [phase tasks and release checks](docs/rasin-seven-phase-plan.md). Preserve existing data, refer the five historical approvals to the owner, and continue independent bank sync and AI verification on synthetic examples.

The owner writes and maintains money counting, tax calculations, and the admin endpoints for overview metrics, users' last active data, and subscriptions.


\## Code style

draft: the user will correct it

\- Keep controllers focused on HTTP handling; put reusable/business logic in services or other dedicated classes.
\- Validate request input before acting; use Laravel validation rules and return validation errors through Laravel's standard behavior.
\- Return JSON with `response()->json(...)`, using `JsonResponse` return types where appropriate; use clear keyed response objects.
\- Use singular PascalCase class names, camelCase methods/variables, and snake_case database/JSON fields. Admin controllers live under `App\Http\Controllers\Admin`; user API controllers live under `App\Http\Controllers\Api`.
\- Write audit events for real changes and the defined authentication events. Do not create audit rows for reads or impersonation. Include action, subject/changed values, actor details when needed, and request context.

\## Rules for the AI agent

\- Read this file first; update Status after each finished task

\- Never run any Git command (including status, add, commit, branch, stash, checkout, or reset).
\- Do not install packages or generate agent/config files unless the user explicitly asks.

\- Plan first and wait for approval before destructive commands

\- Never touch rasinmvp from tests; never print secrets

9. Process hygiene: before finishing any task, stop every dev server,
   watcher or browser you started (Vite, php artisan serve, headless
   browsers, test harnesses) and list what you stopped. Never leave a
   server running.
10. Fixed ports: the front end runs only on http://localhost:5173 and
    the API only on http://localhost:8000. If a port is busy, stop and
    tell me which process holds it; do not let a server move to another
    port.


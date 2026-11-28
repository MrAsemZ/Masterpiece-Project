\# Rasin: Project Plan



\## What Rasin is

An AI bookkeeping SaaS for US freelancers and small businesses.

The user uploads a bank CSV. The AI suggests a category for each

transaction with a confidence score. The user approves (or changes) each

one. Approved transactions feed double-entry books and a federal tax

estimate (single filer, federal only, estimate not tax advice).

Plan: $19.99/month. No bank connection; the AI sees only date,

description, merchant and amount.



\## Stack

\- api/: Laravel 13, MySQL (rasinmvp), Sanctum cookie login, Fortify

\- rasinmvp-web/: React 19 + TypeScript + Vite, axios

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

\- Everything is logged in audit\_log (append-only via MySQL triggers)

\- View as user (impersonation): read-only; no dedicated impersonation audit events

\- AI accuracy score = % of AI suggestions approved without category change

&#x20; (overall, per model, per confidence bucket)

\- "No category" = transactions.category\_id NULL

\- Account deletion = anonymize user, keep ledger rows
\- A future "close my account" flow must randomize the password and revoke existing sessions and tokens in addition to anonymizing the user.

\- Duplicate protection: fingerprint includes occurrence index

\- Fortify: registration, password reset, profile/password updates only;

&#x20; passkeys and two-factor off

\- Categories: system categories have `user_id NULL` and are visible to all; custom categories are owned by a user and may be created by the user or the AI. The `is_reviewed` flag tracks review; the AI only picks the kind. Chart of accounts is per user.



\## Status

DONE

\- \[x] API + React connection, cookie login

\- \[x] 12-table schema, migrate:fresh passes, append-only triggers

\- \[x] Registration with business\_name

\- \[x] Audit logging, suspend, admin middleware, impersonation, AI accuracy endpoint
\- \[x] 18 categories seeded, admin seeded, 15 tests passing
\- \[x] Admin dashboard front end in rasinmvp-web; API gaps documented
\- \[x] Admin dashboard visual/interaction polish: responsive screens, URL-backed state, accessibility/safety states, and frontend QA
\- \[x] Admin settings popover, shortcut registry, responsive user table, and audit user picker
\- \[x] Admin audit-log API filters, explicit resource fields, and feature coverage; frontend contract gaps documented
\- \[x] Audit logs are limited to changes: removed admin read events and admin anonymization endpoint
\- \[x] Impersonation creates no audit events; writes remain blocked, and admin accounts cannot be suspended, unsuspended, or impersonated

PENDING DECISIONS

\- \[ ] Final category list (18 now; Bank interest removed, no replacement;

&#x20;     open: transfers, Owner's draw rename, equipment, taxes/licenses,

&#x20;     vehicle %)




\## Roadmap

1\. Admin dashboard UI is complete. Audit-log filtering is done on the API side; the frontend still needs to send `q`, `actor`, `from`, and `to`, and improve the changes popup/types/user column. API audit logs record real changes only, with no dedicated impersonation events; frontend follow-up is pending user approval.

2\. API endpoint list (written in chat, saved here)

3\. Build user API: import CSV, review queue (approve/change category),

&#x20;  transactions, rules, chart of accounts, tax estimate + payments,

&#x20;  AI assistant chat, dashboard, self-service account deletion

4\. AI integration (categorization + chat), logged to audit\_log

5\. Stripe subscriptions + billing state in admin

6\. React redesign (keep colors): admin dashboard screens complete; next: new-user dashboard + import, Review

&#x20;  Queue, then the rest; admin screens; impersonation banner

7\. Accessibility and safety pass (confirmations, labels, Esc, mobile nav)

8\. Pre-launch: tighten CORS (currently \*), legal pages review by a lawyer,

&#x20;  tax percentages reviewed by a tax professional, confirm AI provider

&#x20;  terms (no training on user data), analytics decision



Money counting and tax calculation: written by the user by hand, do not implement.


\## Code style

draft: the user will correct it

\- Keep controllers focused on HTTP handling; put reusable/business logic in services or other dedicated classes.
\- Validate request input before acting; use Laravel validation rules and return validation errors through Laravel's standard behavior.
\- Return JSON with `response()->json(...)`, using `JsonResponse` return types where appropriate; use clear keyed response objects.
\- Use singular PascalCase class names, camelCase methods/variables, and snake_case database/JSON fields. Admin controllers live under `App\Http\Controllers\Admin`; user API controllers live under `App\Http\Controllers\Api`.
\- Write audit events only for real changes (including blocked write attempts); do not create audit rows for reads. Include action, subject/changed values, actor details when needed, and request context.

\## Rules for the AI agent

\- Read this file first; update Status after each finished task

\- Never run any Git command (including status, add, commit, branch, stash, checkout, or reset).
\- Do not install packages or generate agent/config files unless the user explicitly asks.

\- Plan first and wait for approval before destructive commands

\- Never touch rasinmvp from tests; never print secrets


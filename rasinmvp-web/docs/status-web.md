# Rasin frontend status

## Chart of Accounts · Tree and account actions

The directory is now a full-width account tree under Assets, Liabilities, Equity, Income and Expenses. The account rows identify the amount posted directly to each account. Group totals come from the API and remain labeled separately.

| Check | Executed result |
| --- | --- |
| Browse and search | The five groups, type filter, keyboard expansion, and search by name or code worked at 390, 768 and 1440 px. Clearing search restored the prior collapsed branch. Nested paths and long names fit in both themes. |
| Create and move | Adding a child sent `POST /api/categories` with its parent and returned 201. Moving an existing expense account sent `PATCH /api/accounts/{id}/parent` and returned 200. Moving back into a collapsed branch revealed the destination and returned focus to the moved row. Escape returned focus to the trigger. |
| History and fallback | The moved account kept its ID, $43.27 direct balance, and the same posted purchase in account activity. The isolated journal entry and line counts stayed the same through tree edits. A 409 from the chart opened the accounts directory with unavailable balances. |
| Read-only | A synthetic impersonation session could see account activity and the tree, with Add account and row actions disabled. The existing server-side impersonation checks were exercised separately in Laravel. |

All 54 browser checks passed using real Laravel routes with isolated SQLite. Laravel passed 6 tests with 71 assertions. Build finished with `✓ built in 1.24s` and lint exited 0 without diagnostics. The browser and all fixture processes were closed. Posting destinations and archive guidance are the next workstreams.

- [AccountsPage.jsx](../src/features/app/AccountsPage.jsx) renders the directory, branch state, row actions and activity links.
- [accounts.css](../src/features/app/accounts.css) lays out the nested rows and responsive controls.
- [AccountEditor.jsx](../src/features/app/AccountEditor.jsx) opens the shared editor with the selected parent and type.
- [AccountParentDialog.jsx](../src/features/app/AccountParentDialog.jsx) previews a move and reports the saved destination.
- [AccountParentPicker.jsx](../src/features/app/AccountParentPicker.jsx) shows parent paths and excludes descendants.
- [accountPaths.js](../src/features/app/accountPaths.js) formats paths from account relationships.
- [DESIGN.md](../DESIGN.md) records the tree layout and balance labels.
- [Chart of Accounts plan](../../docs/chart-of-accounts-follow-up.md) records the implementation sequence and acceptance checks.

## Phase 4 · Profile and daily email preferences

The daily email form was saving to the API and updating a different cache entry from the one it reads. A browser test reproduced stale consent and time zone values when leaving Profile and coming straight back. The form now updates the signed-in customer’s cached settings from the save response.

| Check | Executed evidence |
| --- | --- |
| Profile details | `PATCH /api/profile` returned 200. The updated business name appeared in the workspace header. Full name and business name survived reload, and Email address remained read-only. |
| Daily email settings | `PATCH /api/notifications/daily-digest` returned 200 for opt-in and opt-out. The updated settings appeared on immediate revisits without another preference request, and fresh reads confirmed persistence. An unconfigured mail transport was labeled in Profile. |
| Summary contents and timing | The isolated Laravel tests checked the previous local day across the daylight-saving time change in Los Angeles. The email counted three suggestions and two approvals, with distinct counts for unchanged and changed categories. Samples contained no merchant names or transaction amounts. |
| Delivery safeguards | An opted-out customer received no summary. An opted-in customer with no activity was skipped. Repeated command runs did not create duplicate sends. An ambiguous provider failure was recorded and suppressed on retry. |

The browser passed 30 checks across 390, 768 and 1440 px using real Laravel routes with isolated SQLite. The focused PHP suite passed 5 tests with 48 assertions. Build finished with `✓ built in 2.28s` and lint exited 0 without diagnostics. Temporary browsers and fixtures were closed. Live SMTP delivery remains unverified.

## Landing page verification and repair

The baseline browser showed a blank page because the product tour referenced an undefined amount. The revised page pairs the original Rasin ledger photograph and typography with a working sample review. The public reference informed the editorial story, the ledger presentation, and the section explaining how AI suggestions and accounting calculations work. [Design reference](https://ai-rasin.com/)

- The sample shows its reason and confidence, supports keyboard category selection, and reveals a balanced entry after approval. The selected category and approval carry into the interactive product tour. Reset restores the original sample. The monthly chart shows exact sample amounts.
- The copy keeps the supported bank and CSV imports, configurable approvals, double-entry records, monthly profit, the opt-in 2026 federal estimate, and the published $19.99 USD monthly price. The public pages and account entry routes were exercised. Billing still uses the existing workspace flow.
- The audit removed claims about complete self-service exports, permanent access after cancellation, automatic reconciliation, guaranteed accountant acceptance, broad encryption and data-sharing guarantees, and launch discounts. The existing code supports an encrypted Plaid connection token and flags certain bank changes for review. Retention and data requests refer to the existing draft and Contact page. Live billing and company-wide privacy or retention policies were outside this verification.

| Check | Executed result |
| --- | --- |
| Layout | Light and dark rendered at 360, 390, 768, 1024, 1440 and 1920 px. Header groups and top-level sections had no overlap, and the page had no horizontal overflow. The smallest measured contrast ratio among the sampled text colors was 6.03:1. |
| Interaction | All five section links, keyboard FAQ, sample approval, equal $24.99 debit and credit, reset, and product tour passed at all six widths. The sample journal kept Account, Debit and Credit visible in both the review and tour, with no horizontal overflow. Escape returned focus to the menu toggle at the three mobile and tablet widths. Reduced Motion disabled the sampled landing transitions. |
| Routes | All four Get started links, Sign in and Forgot password opened at 390 and 1440 px. The reset route, legacy login redirect, and the five footer pages opened. |
| Build and lint | Build ended with `✓ built in 648ms`. Lint exited 0 without diagnostics. The post-fix browser run recorded no unexpected warnings or errors. |

The browser evidence includes before and after images, full-page views, and the sample journal and monthly report. Temporary browser tabs were closed. The owner’s local servers were reused.

- [Landing.jsx](../src/features/public/Landing.jsx) contains the product story, pricing, FAQ and shared demo state.
- [LandingDemo.jsx](../src/features/public/LandingDemo.jsx) renders the sample review, journal and product previews.
- [landingSample.js](../src/features/public/landingSample.js) defines the sample purchase and categories.
- [PublicSite.jsx](../src/features/public/PublicSite.jsx) handles section navigation and mobile menu focus.
- [public.css](../src/features/public/public.css) defines the public layouts and responsive controls.
- [DESIGN.md](../DESIGN.md) records the approved sample interaction and exact-value chart guidance.

## Phase 4 · Account access and password recovery

A suspended customer could reach the logout route, but the browser’s preceding CSRF-cookie refresh returned 403. The refresh now works for an existing suspended session. Protected data stays blocked with `403 account_suspended`, and the account screen offers **Log out** and **Contact support**.

| Check | Executed evidence |
| --- | --- |
| Registration and sign-in | Pointer and keyboard runs at 390, 768 and 1440 px used real Laravel routes and disposable cookie sessions. Registration returned 201 and opened the workspace. Duplicate registration returned 422 and focused Email. Normal logout returned 204, and the app returned to sign-in after expiry. |
| Password recovery | Laravel rendered the recovery email in its in-memory mail transport for the known test recipient. The encoded URL preserved an address with a plus sign. The unknown address produced no message. A fresh reset returned 200, reuse and expiry returned 422, and only the new password signed in after reset. The browser also displayed the recovery acknowledgment. |
| Suspended access | At all three widths, `GET /api/user` returned 403 and the suspended screen appeared. The logout flow then returned 204 for both the CSRF-cookie refresh and logout. Subsequent protected reads returned 401 and a new login was still refused. |

The focused Laravel tests passed with 5 tests and 22 assertions on isolated SQLite. The browser passed 24 assertions across all three widths. Build finished with `✓ built in 580ms`. Lint exited 0 with four warnings in the untouched public landing page. The browser and all fixture processes were closed. No saved database was used. Production mail delivery and the full MySQL suite remain unverified.

## Phase 3 · Approved purchase walkthrough

At 390, 768 and 1440 px, a temporary Edge browser displayed data from the real Laravel routes running in a separate command-line process with SQLite in memory. Browser API requests were routed to that process. The existing API and saved MySQL databases were never used. The fixture included one service deposit, an April 8, 2026 gas purchase for $43.27, a pending item from 2025, and one recorded payment for each year.

| Check | API evidence | Rendered result |
| --- | --- | --- |
| Transactions | Approval returned 200. `GET /api/transactions` returned the approved row. | April 8, 2026, −$43.27, Approved, and F-150 Fuel fixture. |
| Account activity | `GET /api/chart-of-accounts` and the date-scoped `GET /api/transactions?ledger_account_id=22&to=2026-12-28&from=2026-01-01` returned 200. The purchase had one journal entry with a 4,327-cent debit to the child expense account and a matching credit to Business Checking. Neither parent received a posting. | The child showed a $43.27 balance. Clicking it showed the same approved purchase as the only result and reload preserved the row. |
| Dashboard | `GET /api/dashboard` returned 200. Synthetic revenue stayed at 1,000,000 cents, expenses rose by 4,327 cents and profit fell to 995,673 cents. | Expenses showed $43.27, net profit showed $9,956.73, and Recent transactions showed the purchase. |
| Tax Estimate | The isolated 2026 scenario returned 409 before approval. The browser’s opt-in request to `GET /api/tax-estimate?year=2026&scenario=single_business_2026` returned 200 after approval. | One in-period pending item disabled the preview. The 2025 pending item did not block it after approval. The preview showed $43.27 of deductible expenses under the fixture’s reviewed category setting and counted the $100.00 recorded for 2026. Selecting 2025 explained that there was no estimate and showed its separate $12.00 payment. |

All 30 browser assertions passed. The proof contains 57 browser requests and 21 screenshots. Read verification added no journal entries, audit events or tax payments. Those checks prove behavior with the isolated fixture. They do not establish that the saved workspace’s books reconcile.

Build finished with `✓ built in 628ms`. Lint exited 0 without diagnostics. The temporary Edge instance and all three Laravel fixture processes were closed. No application code changed.

## Phase 3 · Transaction history pagination

- Transaction history keeps the last page visible while the next page loads. If the request fails, the pager identifies both the requested and displayed pages. Retry moves focus to the results and requests the failed page again.
- Applying dates or a category keeps the filter panel open and preserves focus. The URL restores the form on Back or reload. Searching shows a loading state while the new results are fetched.
- Pointer and keyboard checks in Edge passed at 390, 768 and 1440 px with synthetic API responses. At each width, `GET /api/transactions?page=2` returned 503 followed by 200 on retry. The checks also covered scroll position during loading, date, search, sort, category, and the posted-account filter. Build finished with `✓ built in 823ms`. Lint exited 0 without diagnostics.
- This verifies the pagination part of Phase 3. The disposable browsers were closed and the existing servers were reused.

## Workspace fixes and account hierarchy

Chart of Accounts can create top-level accounts or subaccounts. Choose a type and an optional parent when adding an account, or use **Parent** on an existing row. The chart keeps children within their account type, opens ancestor branches when searching, and shows each account’s own balance. The API validates ownership, account type, active parents, and cycles. Equity accounts use the existing manual-account flow, and Income and Expenses use the existing category flow.

Import requires an explicit statement account. Add a bank or card directly from Import and keep the file selected. Appearance and the profile link share the workspace header. Both customer menus identify the current page, including visits through older account and tax URLs. Help contains per-screen guides and a searchable glossary.

- Build finished with `✓ built in 1.18s`. Lint exited 0 without diagnostics, and PHP syntax checks passed. An isolated SQLite upgrade preserved an existing posting and chart figures. The API fixture nested Vehicle Expenses, Fuel, and Ford F-150 Fuel, rejected self, circular, wrong-type, and foreign parent assignments, and moved the truck account to the top level without changing totals. Import saved a CSV under the newly created card.
- Real pointer and keyboard checks at 390, 768 and 1440 px used saved responses from the isolated API. They covered header controls and focus return, active navigation, explicit CSV account selection, searchable Help, parent selection, keyboard expansion, moving to the top level, and read-only impersonation. The Edge browsers and contexts were closed. [Requests and screenshots](C:/Users/Orange/AppData/Local/Temp/rasin-workspace-fixes-NDnhUi/results.json)
- The additive migration was verified in memory and later applied by itself to the local MySQL workspace. No dev server or worker was started for the hierarchy verification.

### Files changed for the workspace and hierarchy

- `api/database/migrations/2026_12_28_000001_add_parent_account_to_accounts_table.php` adds the nullable account reference.
- `api/app/Models/Account.php` declares the parent field and supports manual equity accounts.
- `api/app/Services/AccountHierarchy.php` validates parents and moves accounts under the customer lock.
- `api/app/Services/ManualAccounts.php` supports parent selection and allocates equity codes.
- `api/app/Services/CustomCategoryCreator.php` assigns a parent to a category-backed account during creation.
- `api/app/Http/Requests/Api/ManualAccountRequest.php` validates parent IDs and manual account types.
- `api/app/Http/Requests/Api/AccountParentRequest.php` validates move requests.
- `api/app/Http/Controllers/Api/AccountController.php` exposes account moves.
- `api/app/Http/Controllers/Api/CategoryController.php` accepts a parent on income and expense creation.
- `api/app/Http/Resources/Api/AccountResource.php` publishes parent IDs on account and chart reads.
- `api/routes/api.php` registers the customer-scoped move route.
- `api/tests/Feature/AccountHierarchyTest.php` covers nesting and parent validation.
- `rasinmvp-web/src/App.jsx` redirects the older route aliases with their query and fragment.
- `rasinmvp-web/src/features/app/CustomerLayout.jsx` puts Appearance beside the profile avatar.
- `rasinmvp-web/src/features/app/customer-shell.css` sizes the workspace actions and marks current links.
- `rasinmvp-web/src/ledger.css` styles the selected item in the mobile menu.
- `rasinmvp-web/src/features/app/AccountEditor.jsx` shares account creation and management between Chart and Import.
- `rasinmvp-web/src/features/app/AccountParentPicker.jsx` filters eligible parents by account type and branch.
- `rasinmvp-web/src/features/app/AccountParentDialog.jsx` saves a parent move and restores focus.
- `rasinmvp-web/src/features/app/AccountsPage.jsx` renders nested accounts and search results.
- `rasinmvp-web/src/features/app/accounts.css` styles branch controls and indentation.
- `rasinmvp-web/src/features/app/ImportPage.jsx` requires and explains the statement account selection.
- `rasinmvp-web/src/features/app/funding.css` lays out the statement account controls.
- `rasinmvp-web/src/features/app/HelpPage.jsx` adds screen guides and shared search.
- `rasinmvp-web/src/features/app/guides.css` styles the guide contents and articles.
- `rasinmvp-web/src/features/app/mockConfig.js` declares the account move endpoint.
- `rasinmvp-web/src/features/app/types.d.ts` records the parent field.
- `rasinmvp-web/docs/customer-browser-proof.cjs` explicitly selects an import account.
- `rasinmvp-web/docs/real-api-proof.cjs` explicitly selects an import account.
- `rasinmvp-web/DESIGN.md` records the header and account tree behavior.
- `docs/user-app-endpoints.md` records the hierarchy contract.
- `docs/rasin-seven-phase-plan.md` links the accepted schema change to verification.
- `rasinmvp-web/docs/status-web.md` records the completed implementation and pending migration.

## React redesign, December 11, 2026

The public site opens at `/`. Signed-in users can open their workspace from the header. Sign-in and registration use `/workspace` to continue to the customer or admin dashboard. Public product and pricing links lead to sections of the homepage. About, Contact, Legal, Terms and Privacy each have a direct URL.

**Verification.** The Vite production build ended with `✓ built in 886ms`. Oxlint exited 0 without diagnostics. Browser checks used the production bundle, headless Edge and intercepted API requests at 390, 768 and 1440px. The checks covered the sample review, sign-in redirect, chart baseline and exact figures, directory filters and search, assistant replies and prompts, persisted appearance preferences, read-only impersonation, admin suspension and Undo, and the audit dialog's size and focus return. The test harnesses closed their browsers. All data in the captures is fixture data.

**Publication dependencies.** Contact copies a message when the public support address is missing. Supply the public address through `VITE_CONTACT_EMAIL` at build time to open a pre-addressed email draft. Terms and Privacy display selected excerpts from existing drafts. Final legal copy and the real AI provider remain pending. Live integration with a running Laravel service was outside this frontend pass.

| File | Change |
| --- | --- |
| `index.html` | Set the public site title and description. |
| `src/App.jsx` | Add public routes, per-route titles and the authenticated workspace redirect. |
| `src/main.jsx` | Load the shared redesign stylesheet. |
| `src/ledger.css` | Style navigation, dashboards, charts, account groups, responsive layouts and appearance controls. |
| `src/assets/rasin-ledger.jpg` | Add the original ledger photograph illustration used on the homepage. |
| `src/features/public/PublicSite.jsx` | Implement the landing page, sample transaction review, product walkthrough, pricing and shared public navigation. |
| `src/features/public/PublicPages.jsx` | Implement About, Contact, legal navigation and draft Terms and Privacy pages. |
| `src/features/public/public.css` | Style the public pages at phone, tablet and desktop widths. |
| `src/features/theme/Appearance.jsx` | Add shared theme, density and contrast controls. |
| `src/features/theme/ThemeProvider.jsx` | Store and apply the preferences across the app. |
| `src/features/app/CustomerLayout.jsx` | Add workspace navigation, mobile menu and business identity. |
| `src/features/app/CustomerAuthPage.jsx` | Update the authentication layout, branding, preferences and return route. |
| `src/features/app/DashboardPage.jsx` | Keep new-user onboarding and render the active books overview. |
| `src/features/app/BooksOverview.jsx` | Show approved figures, a signed monthly chart and exact values, review preview and recent transactions. |
| `src/features/app/AccountsPage.jsx` | Add the type distribution, filters, account search and collapsible groups. |
| `src/features/app/AssistantPage.jsx` | Present chronological conversation history, demo identification, starter questions and the mobile composer. |
| `src/features/admin/AdminLayout.jsx` | Update the admin header and share density preferences. |
| `src/features/admin/SettingsPanel.jsx` | Add higher contrast alongside theme, density and keyboard settings. |
| `src/features/admin/OverviewPage.jsx` | Separate activity, business metrics and operations, and handle missing trend data. |
| `src/features/admin/AccuracyPage.jsx` | Give the chart rows a shared visual style and label the number of approvals. |
| `DESIGN.md` | Document the approved public and workspace design. |
| `docs/status-web.md` | Record verification, changed files and publication dependencies. |

## Earlier customer app work

## Bank connections — 2026-12-03

Dashboard onboarding, customer navigation, and the CSV import page now lead to the Bank connections screen. The screen loads Plaid Link on demand, shows connection status and the last successful sync, links into review, and offers CSV as a fallback. It blocks linking and manual sync during impersonation. The shared customer shell stylesheet is loaded from CustomerLayout.

Build passed (`✓ built in 331ms`). Lint exited 0 with existing unused-variable warnings in CustomerAuthPage and AdminLayout. The [browser fixture harness](bank-browser-proof.cjs) passed at 390px, 768px and 1440px. It checks Link-token failure, cancellation, duplicate success callbacks, token exchange, first and manual sync, reconnect guidance, CSV navigation, read-only mode and shell layout. It serves the compiled app through browser interception and closes Edge when done.

Live Plaid credentials and webhook setup are pending. See [Sandbox setup](../../docs/plaid-sandbox.md).

Files changed in this pass:

- `src/App.jsx` adds the lazy bank connections route.
- `src/features/app/CustomerLayout.jsx` links to bank connections and loads the customer shell stylesheet.
- `src/features/app/DashboardPage.jsx` leads onboarding into bank connections and keeps the CSV option.
- `src/features/app/dashboard-auth.css` lays out the two onboarding choices.
- `src/features/app/ImportPage.jsx` links back to automatic bank updates.
- `src/features/app/mockConfig.js` registers the live API paths.
- `src/features/app/BankConnectionsPage.jsx` renders bank status and connects the Link and sync actions.
- `src/features/app/plaidLink.js` loads the official browser SDK when requested.
- `src/features/app/bank-connections.css` styles the responsive bank connection screen.
- `docs/bank-browser-proof.cjs` verifies the fixture flow in Edge.
- `DESIGN.md` records banking and onboarding design choices.
- `docs/status-web.md` records the frontend verification.
- Root `PROJECT_PLAN.md` records the completed slice and the pending live check.
- Root `docs/plaid-sandbox.md` documents setup and verification limits.
- Root `docs/user-app-endpoints.md` links the bank connection contract.

## Integration pass (current)

Implemented endpoints now use the real API by default; only missing billing/account-creation routes remain mocked/unavailable. The simulated customer session has been removed. `/login` is shared by admins/customers; `/app/login` redirects to it. Profile saves use PATCH `/api/profile`. Dashboard state, immediate import completion, saved categories, category confirmation/rejection, tax placeholders/payments, merchant rules and chronological assistant history are integrated.

**Executed:** build PASS (`✓ built in 304ms`, 2387 modules); lint PASS (`> oxlint`, no diagnostics); full real-API pointer flow PASS at 390 and 1440. Both final runs verified registration, same-day duplicate preservation, invalid row, re-import deduplication, suggestions/category patch, single/bulk approval, cleared badge, transactions, placeholder tax, assistant persistence, profile persistence and real login. No stubs were used in those runs.

See [endpoint comparison](integration-endpoints.md) and [integration notes/evidence/retained test customers](integration-notes.md). API calculations and assistant responses remain explicit placeholders; billing and account creation still lack routes. Owner will check impersonation manually. Newly wired tax-payment, merchant-rule and category-confirmation/rejection writes are marked UNVERIFIED end to end in that report.

The earlier section below records the initial mock-based build and is historical; its mock defaults and pending-route list are superseded by the integration report.

Implemented inside `rasinmvp-web` only. No git commands, package installations, API/database changes, or edits to PROJECT_PLAN.md. Three subagents owned separate screen files and CSS; the primary agent integrated shared code and routing.

## Delivered

- Customer routes under `/app`: login, sign-up with business name and federal-only notice, forgot/reset password, dashboard, import, review, transactions, tax, assistant, profile/billing, help and accounts. Existing `/login` remains the admin sign-in; admins route to `/admin` and customers to `/app`.
- Ledger shell, queue count, Advanced accounts navigation and separate quiet navigation row on smaller screens.
- New-user checklist and active dashboard; uploaded/processing/completed/failed import rendering; category selection/creation, single approval and confirmed bulk approval; A/E/arrows shortcuts; transaction filters and pagination.
- Tax amounts and totals are response fields formatted from cents, with the requested disclaimer. No tax or monetary aggregate calculations were implemented.
- Assistant replies/provenance; profile/password forms; billing data and portal/receipt wiring; glossary copied from old Help; accounts and add-account dialog.
- Loading, error and empty rendering for data-backed screens. Radix dialogs close on Escape and return focus. Impersonation banner and disabled customer action controls with a shared reason, plus write rejection in the customer client. Banner Exit remains enabled.
- Per-endpoint switches in `src/features/app/mockConfig.ts`. Flags default to sample mode; setting an endpoint's `mock` to false sends its real request through the existing cookie API client. `VITE_USE_MOCKS=false` disables all customer mocks. `/api/user` stays live unless a mock login/registration explicitly established a demo session. The demo marker is stored in sessionStorage; passwords are not stored. Mock financial responses reuse the supplied fixtures and stay labeled Sample data.
- Approval/import invalidates all customer query caches, including inactive dashboard/tax queries.

## Executed verification

Build: **PASS**, `rtk proxy npm run build`, exit 0. Final line: `✓ built in 304ms` (2385 modules transformed).

Lint: **PASS**, `rtk proxy npm run lint`, exit 0. Final output: `> oxlint`; no warnings or errors.

Browser: **PASS**, `rtk proxy node docs/customer-browser-proof.cjs`, exit 0. Uses the already-installed Playwright runtime and Edge, not a new package. Tests replace endpoint flags in browser-served source, intercept `http://localhost:8000` requests, and never contact the database. Action buttons use actual `page.mouse.click` coordinates; file selection uses Playwright's file-input API; category changes use the focused native select's keyboard controls after a pointer click on Edit category.

| Width | Result | Executed assertions | Evidence |
| --- | --- | --- | --- |
| 390 | PASS | Sign-up payload/business name and notice; new dashboard; multipart upload and processing/done; create category; change category and approve one; confirm bulk high confidence; empty queue; tax cents and disclaimer; active dashboard; support screens; error retry; impersonation controls and zero writes; no horizontal overflow or page errors | [Review](evidence-customer/390-review.png), [tax](evidence-customer/390-tax.png), [read-only](evidence-customer/390-impersonation-review.png) |
| 768 | PASS | Same demo path and assertions; both dialogs' Escape/focus return | [Review](evidence-customer/768-review.png), [tax](evidence-customer/768-tax.png), [read-only](evidence-customer/768-impersonation-review.png) |
| 1440 | PASS | Same demo path and assertions; both dialogs' Escape/focus return | [Review](evidence-customer/1440-review.png), [tax](evidence-customer/1440-tax.png), [read-only](evidence-customer/1440-impersonation-review.png) |
| 390, default mocks | PASS | Pointer login and labeled active dashboard with no live API access | [Screenshot](evidence-customer/390-default-mock-dashboard.png), [result](evidence-customer/default-mock.json) |

Final browser output:

```text
PASS 390: signup, upload, single/bulk approval, category change, tax, responsive screenshots, impersonation; no page errors
PASS 768: signup, upload, single/bulk approval, category change, tax, responsive screenshots, impersonation; no page errors
PASS 1440: signup, upload, single/bulk approval, category change, tax, responsive screenshots, impersonation; no page errors
PASS default mock: pointer login and labeled active dashboard without live API
```

[Captured request URLs, assertions and screenshot filenames](evidence-customer/results.json). Examples include `POST http://localhost:8000/register`, `POST http://localhost:8000/api/imports`, `POST http://localhost:8000/api/categories`, `POST http://localhost:8000/api/review-queue/552/approve`, `POST http://localhost:8000/api/review-queue/approve-bulk`, and `GET http://localhost:8000/api/tax-estimate`. The harness asserts category ID 3 for the single approval and only high-confidence transaction 551 for bulk approval. It records URLs only, never credentials or auth payloads.

The initial browser passes exposed and led to fixes for the zero category selection fallback and stale inactive dashboard queries. Screenshots visually inspected include phone/desktop review and tablet tax. Screenshot coverage is not a full WCAG audit; contrast and assistive-technology certification remain UNVERIFIED.

## Contract requests and remaining verification

1. **New contract needed:** `POST /api/categories`, body `{ name, kind: 'income' | 'expense' | 'excluded' }`, response `{ category: Category }`. The demo returns an unreviewed category with 0% deduction; the owner must confirm real creation/review semantics. No API implementation added.
2. **Existing draft extension:** Fortify `PUT /user/profile-information` needs `business_name`. Until supported, leave this endpoint mocked or expect a server validation/contract limitation.
3. Proposed customer endpoints, including billing/assistant and owner-calculated figures/posting, still need backend implementation and contract confirmation. Real password reset email/token issuance, profile/password saves, billing portal/receipts, account creation, import failures and admin-to-customer impersonation lifecycle are **UNVERIFIED against a real API**. The banner/read-only checks are verified from stubbed `/api/user` responses.
4. Confirm draft fields `merchant`, `reason`, confidence bands, import progress/capabilities and upload limits as already noted in the root contract. The UI does not invent upload-size limits.
5. Help preserves all 11 supplied definitions, including their numerical examples. **Owner review needed:** legacy Help's 2026 standard deduction is $16,100; `sampleTaxEstimate` supplies $16,000. The app does not override either source or calculate a replacement. The legacy confidence threshold/QBI claims also require owner confirmation before production.
6. Sample billing portal/receipts are disabled with an explanation. They cannot produce real billing changes or documents. Sample reset requests explicitly say no real email/password change occurred.
7. Tax is display-only in this task; no payment-entry UI, category deduction-review form, account closure, or new backend features were added.

Manual checks before release: real Sanctum registration/login/reset and admin routing; actual CSV rejection/polling and large queues; keyboard A/E/arrows during rapid approvals; real profile/password/billing/account writes; real impersonation start/Exit; screen-reader and contrast review. No live backend behavior is claimed passing.

## Files changed

- `src/App.tsx` — customer routes, lazy screens and role-aware home redirect.
- `src/features/auth/AuthProvider.tsx` — demo-aware customer sessions, read-only client state and customer cache clearing.
- `src/features/auth/LoginPage.tsx` — clear demo session after successful real admin login.
- `src/features/app/CustomerLayout.tsx` — customer shell, role guard, queue badge, impersonation banner and invalidation.
- `src/features/app/customer-shell.css` — responsive customer navigation and shell styling.
- `src/features/app/CustomerAuthPage.tsx` — registration/login/reset forms and sample messaging.
- `src/features/app/DashboardPage.tsx` — first-use checklist and active dashboard.
- `src/features/app/TaxPage.tsx` — response-only tax estimate and recorded payments.
- `src/features/app/dashboard-auth.css` — scoped dashboard, auth and tax styling.
- `src/features/app/ImportPage.tsx` — CSV upload and import lifecycle.
- `src/features/app/ReviewPage.tsx` — review controls, keyboard handling and dialogs.
- `src/features/app/TransactionsPage.tsx` — filters, pagination and responsive rows.
- `src/features/app/import-review.css` — scoped import/review/transactions styling.
- `src/features/app/AssistantPage.tsx` — conversation, replies and provenance.
- `src/features/app/ProfilePage.tsx` — account/password forms and billing.
- `src/features/app/HelpPage.tsx` — reference glossary and CSV guidance.
- `src/features/app/AccountsPage.tsx` — account groups and creation dialog.
- `src/features/app/support-pages.css` — scoped support-screen styling.
- `src/features/app/client.ts` — real request dispatch, demo fixtures/state and read-only write guard.
- `src/features/app/mockConfig.ts` — per-endpoint method/path/mock map.
- `src/features/app/data.ts` — typed query hook and cents formatter.
- `src/features/app/shared.tsx` — loading/error/sample/read-only action components.
- `src/features/app/useCustomer.ts` — shared impersonation state and reason.
- `DESIGN.md` — customer ledger and responsive/read-only rules.
- `docs/customer-browser-proof.cjs` — reproducible pointer-driven browser proof.
- `docs/evidence-customer/*.png` — captured screenshots at the requested sizes.
- `docs/evidence-customer/results.json` and `default-mock.json` — executed assertions and request URLs.
- `docs/status-web.md` — this report.
- `dist/` — regenerated production build outputs.

The supplied `types.ts` and `mocks.ts` are unchanged. No shared admin screen implementation or owner calculation code was modified.

## Process cleanup

Port 5173 was held by existing `node.exe` PID 21332. The attempted Vite start exited with `Port 5173 is already in use`; no alternate port was used. The user explicitly authorized reuse after the served CustomerLayout source was confirmed to belong to this checkout. That pre-existing server was not started or stopped by this task.

All Edge browser instances started by the launch check and test harness were closed. All test harness/build/lint processes exited. No owned dev server, watcher, browser or harness remains running.
## Bank sync and transaction visibility · Phase 1A

Bank connections now display their saved linked account names. Customers can open the ordinary transaction history for a connection while a check is in progress, and the existing correction link still opens only the transactions that need attention. The new `bank_connection_id` filter validates connection ownership and includes activity from each account on that connection.

The sync button shows “Checking for new transactions…” while the page checks the connection. A new successful sync timestamp, a reconnect status, a rejected request and an unfinished check have separate messages. The last successful sync time remains visible. A successful timestamp refreshes the Review Queue, its badge, and the affected customer views. A timeout does not claim zero new transactions or a worker failure.

**Verification**

- Production build passed with `✓ built in 519ms`. Lint passed with `> oxlint` and no diagnostics.
- PHP syntax checks passed for all changed PHP files. The isolated Laravel proof passed with `PASS SQLite memory: simulated bank import, linked names, bank filter across accounts, pagination, corrections and owner isolation.` It used the real Laravel read routes and simulated Plaid responses. The full persistent MySQL PHPUnit suite was not run.
- `rtk proxy node docs/bank-browser-proof.cjs` exited 0. Final result: `PASS 1440: Link, bank names, sync progress and failure, bank activity, reconnect, CSV fallback, read-only and layout.` The same checks passed at 390 and 768 px. The proof also checks review badge refresh, opening history during a check, and the timeout without treating it as success. [Browser results](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-EmKgyM/results.json) · [Phone sync](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-EmKgyM/390-checking.png) · [Desktop bank history](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-EmKgyM/1440-bank-activity.png)
- Live Plaid activity in the owner’s workspace is unverified. No real sync or database test ran against the saved workspace. The test browsers closed, and the commands exited. The existing listeners on 5173 and 8000 were left in place.

**Manual check** — Open Bank connections, click **Sync transactions**, then click **View transactions** while it checks. Look for the bank filter and existing rows. After the check, click **Refresh transactions** if you stayed on the history page. A connection that has no saved account names displays **Linked bank**. Institution names, nicknames, and exact per-run import counts need the Phase 1B API and storage decision.

**Changed files**

- `src/features/app/BankConnectionsPage.jsx` shows progress and outcomes by bank and adds a bank history link.
- `src/features/app/bank-connections.css` styles the history link and wraps linked account labels.
- `src/features/app/bankConnectionLabel.js` shares the label and fallback with Transactions.
- `src/features/app/TransactionsPage.jsx` shows the bank filter, bank-specific empty state and refresh action.
- `docs/bank-browser-proof.cjs` verifies progress, history, completion, error, and timeout in the built app.
- `../api/app/Models/PlaidConnection.php` relates connections to their linked accounts.
- `../api/app/Http/Controllers/Api/PlaidConnectionController.php` returns linked account names scoped to the customer.
- `../api/app/Http/Requests/Api/TransactionIndexRequest.php` validates the bank history filter.
- `../api/app/Services/CustomerTransactions.php` applies the filter to customer-owned connections.
- `../api/tests/Feature/PlaidSandboxTest.php` covers the new list field, bank history, pagination and customer isolation.
- `../docs/user-app-endpoints.md` records the API changes.
- `docs/status-web.md` records this pass. The build regenerated `dist/`.

## Rasin AI label, merchant-rule form and bank layout

- `src/features/app/suggestions.js` labels queued suggestions “Waiting for Rasin AI.”
- `src/features/app/CreateMerchantRule.jsx` accepts a merchant name and category, validates the selection, and saves through the existing `POST /api/rules` route.
- `src/features/app/TransactionsPage.jsx` puts the rule form above transaction filters. The existing per-row rule action remains available.
- `src/features/app/history.css` gives the rule confirmation room below the button.
- `src/features/app/BankConnectionsPage.jsx` separates the bank details from the correction link and action row.
- `src/features/app/bank-connections.css` gives actions the full row and stacks bank details based on the card’s width.
- `src/features/app/funding.css` removes the redundant bank row breakpoint so the card controls its own layout.
- `docs/bank-browser-proof.cjs` verifies the queued label, merchant-rule save and duplicate handling, read-only controls, and long bank names.
- `docs/status-web.md` records this pass. The build regenerated `dist/`.

Build exited 0 with `✓ built in 543ms`. Lint exited 0 with `> oxlint` and no diagnostics. Intercepted browser checks passed at 390, 768 and 1440 px. The merchant rule passed at 390 and 1440 px, including the existing API’s duplicate error, dismissal, and focus return. Long bank names and actions fit at 390, 768, 1180 and 1440 px in light and dark. All owned Edge processes closed. The proof used fixture responses and ran without the live database. [Browser results](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-QI1NYn/results.json) · [Bank layout](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-QI1NYn/1180-long-bank-dark.png)

Manual check. In **Transactions**, open **Create merchant rule**, enter a merchant such as a recurring software vendor, and select a category. The rule suggests that category on future matching imports. Category confidence and recurring transaction conditions for auto-approval remain a separate posting policy decision. The current app requires approval for each transaction.

## Chart of Accounts follow-up · posting destinations

In **Review Queue**, check **Paid from** and **Record to**, then choose another bookkeeping category. Verify that the destination updates before approval. Open the bulk preview to check both paths, or press Escape to return to the bulk button. In **Transactions**, open **Posted to** to see the activity for the account that received the journal posting. Default activity from this link covers all dates.

- `../api/app/Http/Controllers/Api/CategoryController.php` matches each visible category to a unique active account using the existing resolver.
- `../api/app/Http/Resources/Api/CategoryResource.php` returns nullable `record_account_id` for category reads.
- `../api/app/Services/CustomerTransactions.php` reads the counter account from the actual journal posting for approved rows on the page.
- `../api/app/Http/Resources/Api/TransactionResource.php` returns nullable `posted_account_id` for history reads.
- `../docs/user-app-endpoints.md` documents the two read fields.
- `src/features/app/accountPaths.js` formats the category and full account path.
- `src/features/app/useAccountPaths.js` resolves account IDs from the customer account directory.
- `src/features/app/ReviewPage.jsx` shows source and destination and updates the path when a category changes.
- `src/features/app/ReviewDialogs.jsx` shows both paths for each purchase in the bulk preview.
- `src/features/app/review-ledger.css` wraps posting paths and aligns amounts with purchases.
- `src/features/app/TransactionsPage.jsx` links to the original posted account and names the active account filter.
- `src/features/app/history.css` keeps long posting paths readable in phone rows.
- `src/features/app/PurchaseRulesPage.jsx` shows the destination path for saved rules.
- `src/features/app/CreateMerchantRule.jsx` uses the same paths when choosing a rule category.

The existing approval routes still check posting eligibility. The API changes add read fields to category and transaction history responses. Archive visibility and guidance are the next milestone. Grouping-only accounts and actions that move money remain policy decisions for A’sem.

| Check | Observed result |
| --- | --- |
| Change the bank purchase category | `PATCH /api/review-queue/3/category` returned 200. The destination changed when the category was selected, and the save confirmation said the transaction was still pending. |
| Approve a bank purchase and bulk-approve a card purchase | `POST /api/review-queue/3/approve` and `POST /api/review-queue/approve-bulk` returned 200. Each purchase produced one two-line journal entry with the source and exact child account. |
| Follow the historical account link | `GET /api/transactions?ledger_account_id=22` returned 200 and included both April 2025 purchases with their original dates, amounts, source IDs, and stored destination IDs. Moves updated the breadcrumb and category remapping preserved the posted-account link. |
| Reject stale, repeated, and unmapped approvals | The three isolated approval attempts returned 409. The unmapped purchase stayed pending and created no journal entry. An approved history row with no journal showed an unavailable account and had no destination link. |

Browser verification passed 76 checks across 390, 768, and 1440 px using the existing frontend with requests routed through Laravel and disposable SQLite databases. The browser and all fixture processes closed. Build reported `✓ built in 2.08s`, lint exited 0 with no diagnostics, and all four PHP files passed syntax checks. The focused hierarchy and impersonation tests passed 6 tests and 71 assertions. An expanded test run passed 19 of 20 tests. Its failure is the existing single-day Review Queue filter in the SQLite harness. A direct reproduction returned zero pending rows for a purchase's exact date and one when the range ended the following day. Behavior on the configured MySQL database remains unverified.

## Create a subaccount from Review and archive manual accounts

In **Review Queue**, select the custom category you want or choose **Create a category**. For income and expenses, the form lets you pick a **Parent account** and previews the full destination. Saving selects the category for the pending transaction. Approval records the transaction in that account.

In **Chart of Accounts**, open the account’s row menu and choose **Archive account**. The confirmation shows the posted balance and date when available. Pending transactions and active direct subaccounts block archiving. **Show archived** reveals the account and its existing activity link. Use **Restore account** to make it active again. This applies to manual bank, credit card, and equity accounts. Archived accounts stay in ledger history and reported totals.

- `src/features/app/ReviewDialogs.jsx` adds the optional parent picker and destination preview.
- `src/features/app/ReviewPage.jsx` provides the account directory to the category dialog.
- `src/features/app/review-ledger.css` wraps the parent picker and long preview text.
- `src/features/app/AccountStatusDialog.jsx` guides archive and restore, including balance, pending-work, and subaccount states.
- `src/features/app/AccountsPage.jsx` filters archived accounts and preserves active children, paths, and account activity links.
- `src/features/app/AccountEditor.jsx` keeps manual account details and status actions in their respective dialogs.
- `src/features/app/accounts.css` styles the archive filter and its help text.
- `../api/app/Services/ManualAccounts.php` blocks archiving when an active direct subaccount exists.
- `../api/tests/Feature/AccountHierarchyTest.php` checks that the guard, archive, and restore preserve the hierarchy and journal.
- `../docs/user-app-endpoints.md` documents the archive guard.
- `../docs/chart-of-accounts-follow-up.md` records the MVP eligibility scope and correction policy still to decide.

| Check | Observed result |
| --- | --- |
| Create and post to a custom child from Review | The request to `POST /api/categories` included the parent ID and returned 201. `POST /api/review-queue/3/approve` returned 200. The journal debited the new child for 2,458 cents and credited Business Checking for the same amount. |
| Archive and restore | The status updates at `PATCH /api/accounts/21` both returned 200. The account hid and returned as expected. The archived account’s history still loaded with the posted purchase. Report totals and journal entries stayed the same. |
| Archive blockers and balance states | Direct attempts to archive a manual account with pending transactions or an active child returned 409. The dialog displayed the relevant action. The zero-balance archive succeeded. A synthetic missing posting showed the unavailable balance state. |

Build finished with `✓ built in 678ms`. Lint exited 0 with no diagnostics. The focused account hierarchy, impersonation, and custom category tests passed 9 tests and 92 assertions. Browser verification passed 90 checks at 390, 768, and 1440 px against Laravel backed by disposable SQLite. The temporary browser and fixtures closed after verification. Moving money and correcting an already posted destination remain separate approval decisions.

## Phase 4 · SMS sign-in

The browser reproduced a stale enrollment form after a successful confirmation. Profile now updates the signed-in customer’s SMS settings from the confirmation response. An expired enrollment goes back to the phone and current-password form. An expired login code goes back to the password form, keeps the email address, and focuses the password field. Profile shows separate messages for an enrolled customer with unavailable delivery and a customer who has yet to enroll.

| Check | Observed result |
| --- | --- |
| Enrollment | `POST /api/security/sms/start` returned 202. An expired confirmation returned 409 and brought back the send form. A new confirmation returned 200. Profile immediately showed the masked number on the same-page revisit and persisted after reload. |
| Sign-in | `POST /login` returned 202 and opened the masked challenge. `POST /login/sms-otp` went back to the password form on 409. A fresh simulated code returned 204 and opened the workspace. |
| Limits and reset | The isolated API suite verified send and check limits, expiry, replay, provider unavailability, and password reset. Reset invalidated the old challenge and the replacement password still required a fresh SMS challenge. |
| Lost phone | The link opened Contact with the **Sign-in help** topic. Live delivery and account recovery remain unverified pending an approved test recipient, a support destination, and a recovery policy. |

- `src/features/app/NotificationSettings.jsx` updates the customer-scoped SMS cache and guides users through an expired enrollment or unavailable delivery.
- `src/features/app/CustomerAuthPage.jsx` returns an expired sign-in to the password form while preserving the email address.
- `../api/tests/Feature/SmsOtpTest.php` verifies resend limits, code-check limits, and the password reset boundary.
- `../docs/rasin-seven-phase-plan.md` records the resumed sequence and launch blockers.

Build finished with `✓ built in 562ms`. Lint exited 0 with no diagnostics. `SmsOtpTest` passed 7 tests with 89 assertions. Browser verification passed 42 checks at 390, 768 and 1440 px through Laravel with disposable SQLite and a simulated sender. The temporary browser and PHP fixtures closed. Production delivery and the full MySQL test suite remain unverified. The next task is Help and Contact.

## MVP priority · Live customer impersonation paused

Admin user details no longer offer **View as user**. The start route returns `403` without resolving the requested customer. Older sessions receive a neutral bootstrap marker. The workspace does not mount customer pages in that state, and the API denies direct reads and writes. **Return to administration** uses the existing exit endpoint to restore the administrator’s session.

- `src/features/admin/UserDetailPage.jsx` removes the **View as user** action.
- `src/features/admin/AdminLayout.jsx` removes the former customer-session banner.
- `src/features/admin/api.js` removes the start request from the browser client.
- `src/features/admin/types.d.ts` removes the unused start response type.
- `src/features/app/CustomerLayout.jsx` shows a pause screen without mounting customer pages or loading review counts.
- `src/features/app/customer-shell.css` centers the pause screen on narrow and wide layouts.
- `src/features/app/client.js` recognizes the neutral bootstrap marker for an older session.
- `../api/app/Http/Controllers/Admin/ImpersonationController.php` rejects new sessions and keeps the legacy exit path.
- `../api/app/Http/Middleware/BlockWritesWhileImpersonating.php` blocks legacy customer data reads and writes.
- `../api/app/Http/Middleware/BlockSuspendedUser.php` lets older sessions reach the neutral bootstrap and exit even when the former target is suspended or closed.
- `../api/routes/api.php` returns a neutral session response with no customer identity or details.
- `../api/tests/Feature/ImpersonationTest.php` verifies blocked starts, blocked data access, neutral bootstrap, no audit side effects, and the exit path.
- `../api/tests/Feature/AccountingTest.php` updates the old-session posting boundary case.
- `../api/tests/Feature/FederalTaxPreviewTest.php` updates the old-session tax visibility case.
- `../api/tests/Feature/BillingCheckoutTest.php` preserves the Checkout block for old sessions.
- `../api/tests/Feature/BillingControllerTest.php` verifies that old sessions cannot read billing or access the portal or receipts.
- `../api/tests/Feature/CustomerDemoApiTest.php` verifies the old-session dashboard and write boundary.
- `../api/tests/Feature/LastActiveTest.php` keeps the no-activity-change assertion for older sessions.
- `../docs/user-app-endpoints.md` records the updated session contract.
- `../docs/rasin-seven-phase-plan.md` points to the revised priorities.
- `../docs/rasin-mvp-support-billing-design.md` records the support report, Sandbox billing, paid access, and redesign milestones.

Build finished with `✓ built in 879ms`. Lint exited 0 without diagnostics. The isolated API privacy runs passed 11 tests and 94 assertions. They verified direct `403` responses for the old start route and customer reads, plus `200` when restoring the administrator through the exit route. The browser passed 18 checks at 390 and 1440 px. It used real Laravel for admin sign-in and the denied start, and a simulated older-session response for rendering and navigation. The four inspected customer routes sent no customer-data requests in the paused state. Temporary Edge and SQLite fixtures closed. A broader SQLite run still showed a separate exact-date Transactions filter failure. The MySQL-only accounting and tax suites were syntax-checked and remain unverified here.

## Workspace problem reports

The workspace header has a **Report a problem** action on desktop and a flag button on phone. The form opens without leaving the current page. Customers can edit the prefilled reply email, enter what happened, and preview the report before sending. The preview includes the account, canonical page, capture time, browser, viewport, app version, and an optional recent error status. The report excludes automatic page contents, search terms, and raw responses. A confirmed send displays a numeric reference.

**Admin → Support reports** lists the issue, reply email, page, submission date, and status. Open a report number to see the complete submitted details. Staff can mark a report resolved and reopen it. Customers have no access to the inbox or other customers’ reports.

- `src/features/support/ReportProblem.jsx` implements the in-place report form, preview, retry, and reference.
- `src/features/support/ReportDetails.jsx` renders the same details in Preview and Admin.
- `src/features/support/reportContext.js` collects allowlisted page and recent error details for the preview.
- `src/features/support/report.css` styles the dialog, details, and responsive inbox.
- `src/features/app/CustomerLayout.jsx` places the report action in the shared customer header.
- `src/features/app/client.js` records the safe request metadata for eligible failures.
- `src/features/app/mockConfig.js` registers the live report submission route.
- `src/features/auth/AuthProvider.jsx` clears captured error metadata when the signed-in identity changes.
- `src/features/admin/SupportReportsPage.jsx` provides the inbox, report details, and status actions.
- `src/features/admin/AdminLayout.jsx` adds the Admin navigation item.
- `src/features/admin/api.js` calls the three Admin report endpoints.
- `src/features/admin/types.d.ts` documents the report response types.
- `src/App.jsx` registers the Admin routes.
- `../api/database/migrations/2026_12_28_000002_create_support_reports_table.php` adds report storage and retry uniqueness.
- `../api/app/Models/SupportReport.php` defines the report and its allowed context keys.
- `../api/app/Http/Requests/Api/CreateSupportReportRequest.php` validates submissions.
- `../api/app/Http/Requests/Admin/SupportReportRequest.php` validates inbox filters and report status changes.
- `../api/app/Http/Controllers/Api/SupportReportController.php` returns the customer’s report reference.
- `../api/app/Http/Controllers/Admin/AdminSupportReportController.php` serves protected inbox and report requests.
- `../api/app/Http/Resources/Admin/SupportReportResource.php` exposes report and reporter fields to Admin.
- `../api/app/Services/SupportReports.php` handles idempotent persistence and scoped audits.
- `../api/routes/api.php` registers authenticated customer and Admin routes.
- `../api/tests/Feature/SupportReportTest.php` covers access, validation, retries, status changes, and throttling.
- `../docs/user-app-endpoints.md` documents the request and response contract.

| Check | Observed result |
| --- | --- |
| Preview and send | From filtered Transactions, the browser preview showed the issue, page, edited contact, HTTP status, and reference. The query and raw error body were absent. Laravel saved the report with HTTP 201. |
| Retry after a lost acknowledgment | The fixture masked the successful acknowledgment with HTTP 503. Retrying sent the identical payload, received HTTP 200, and left one stored report. |
| Admin inbox | The list and detail routes returned HTTP 200 with the expected issue, contact, page, and diagnostic details. The status update returned HTTP 200 and the list showed Resolved. |

Build reported `✓ built in 708ms`. Lint exited 0 without diagnostics. Support and impersonation feature tests passed 8 tests and 109 assertions. Browser verification passed 39 checks at 390, 768, and 1440 px through Laravel with disposable SQLite. The temporary browser and fixtures closed. The saved MySQL workspace has not been migrated. Apply only `2026_12_28_000002_create_support_reports_table.php` there to enable submission and the Admin inbox.

In the follow-up check, pointer clicks at 390 and 1440 px submitted a report from Help after preview. Laravel returned `201` for submission and `200` for Admin list, detail, and status update. The Admin detail matched the preview for the issue, attempted action, reply email, customer, page, and captured context. The check used disposable SQLite. A separate schema metadata check confirmed that the local workspace is still missing the `support_reports` table.

## Workspace footer and two-plan Sandbox Checkout

The report action moved to the shared workspace footer. It still opens the preview from the current page, and closing the dialog returns focus to the footer button.

Public pricing and Profile → Billing show $25 USD monthly and $300 USD yearly. The customer sends the plan key and Laravel resolves it to the configured Sandbox Price. Checkout checks amount, currency, billing interval, and mode. Existing open Checkout sessions remain tied to their plan. Legacy subscriptions can still reconcile under their previous Price ID. The return page shows pending confirmation until a positive paid invoice has been recorded for the displayed subscription.

- `src/features/app/CustomerLayout.jsx` moves **Report a problem** to the workspace footer.
- `src/features/support/report.css` styles the footer and keeps the report label visible on phones.
- `src/features/app/BillingSection.jsx` shows both choices and the pending payment state.
- `src/features/app/support-pages.css` lays out the two plan choices.
- `src/features/app/types.d.ts` records the updated billing response.
- `src/features/public/Landing.jsx` displays the monthly and yearly prices.
- `src/features/public/PublicPages.jsx` updates the prices in the terms draft.
- `../api/config/rasin.php` reads the two new Sandbox Price IDs and the optional legacy ID.
- `../api/app/Services/Billing/BillingPlans.php` defines the catalog and recognizes recorded Price IDs.
- `../api/app/Services/Billing/StripeService.php` validates the selected price and reuses only a matching Checkout session.
- `../api/app/Services/Billing/StripeReconciler.php` accepts both new Price IDs and the configured legacy ID.
- `../api/app/Http/Requests/Api/BillingCheckoutRequest.php` validates the plan key.
- `../api/app/Http/Controllers/Api/BillingCheckoutController.php` forwards the selected plan to Stripe Checkout.
- `../api/app/Http/Controllers/Api/BillingController.php` returns the plan choices, readiness, and paid-invoice indicator.
- `../api/app/Http/Resources/Api/BillingResource.php` labels the recorded subscription and interval.
- `../api/tests/Feature/FakesStripe.php` defines the three simulated price mappings.
- `../api/tests/Feature/BillingCheckoutTest.php` covers both choices and duplicate Checkout protection.
- `../api/tests/Feature/BillingControllerTest.php` checks the legacy billing display.
- `../api/tests/Feature/StripeWebhookTest.php` checks yearly invoice confirmation.
- `../docs/stripe-sandbox.md` records setup and manual verification.
- `../docs/user-app-endpoints.md` records the two-plan billing contract.

Build reported `✓ built in 654ms`. Lint exited 0 without diagnostics. The focused Checkout, billing controller, and webhook suites passed 46 tests and 344 assertions. The browser passed 14 checks at 390 and 1440 px through disposable Laravel and simulated Stripe. Monthly and yearly Checkout requests each returned 200, and both returns stayed pending without a recorded payment. The temporary browser and fixtures closed. Actual Stripe Sandbox delivery, paid-access enforcement, and Admin revenue metrics remain open.

## Paid workspace access

Customers can browse after signup and after their paid period ends. A confirmed paid Stripe invoice unlocks imports, categorization and approvals, AI requests, and bookkeeping writes through its verified service period. Billing, support, profile changes, bank disconnect, and reads of existing records remain available. A failed renewal leaves the current paid period intact and does not extend it. The API enforces the same gate for direct requests and background jobs.

### Changed files

- `src/features/app/PaidWorkspace.jsx` refreshes access, shows the subscription notice, and relocks controls at expiration.
- `src/features/app/PaidAccessContext.js` shares paid access with workspace screens.
- `src/features/app/CustomerLayout.jsx` places the notice and access provider in the workspace shell.
- `src/features/app/useCustomer.js` combines the paid lock and the existing impersonation lock.
- `src/features/app/shared.jsx` keeps failed reads retryable while paid actions are locked.
- `src/features/app/ImportPage.jsx` labels and describes the locked CSV control.
- `src/features/app/funding.css` removes the active dropzone treatment and hover effect while uploads are locked.
- `src/features/app/BankConnectionsPage.jsx` keeps disconnect available and locks sync, repair, and new links.
- `src/features/app/MerchantRuleButton.jsx` disables suggestion-rule shortcuts while locked.
- `src/features/app/BillingSection.jsx` waits for verified paid access after Checkout.
- `src/features/app/client.js` refreshes access when a protected request is denied.
- `src/features/app/mockConfig.js` registers the real access endpoint.
- `src/features/app/types.d.ts` describes the access response.
- `src/features/app/customer-shell.css` styles the workspace notice.
- `../api/app/Http/Controllers/Api/PaidAccessController.php` returns the workspace access and check time.
- `../api/app/Http/Middleware/RequirePaidBookkeeping.php` enforces access for paid requests.
- `../api/app/Services/Billing/PaidAccess.php` checks owner, subscription, and confirmed invoice coverage.
- `../api/app/Services/Billing/StripeReconciler.php` records verified dates from Stripe and reconciles older paid invoices on signed redelivery.
- `../api/app/Models/StripeInvoice.php` exposes the verified coverage dates to Laravel.
- `../api/database/migrations/2026_12_28_000003_add_paid_coverage_to_stripe_invoices.php` stores and indexes coverage dates.
- `../api/app/Services/Banking/PlaidSync.php` checks access before contacting Plaid and before storing results.
- `../api/app/Jobs/SuggestWithGemini.php` checks access before requesting and storing a suggestion.
- `../api/app/Jobs/ApplyPurchaseRules.php` checks access before automatic approvals.
- `../api/routes/api.php` groups paid customer routes separately from browsing and account access.
- `../api/tests/Feature/PaidAccessTest.php` tests paid windows, account isolation, request denials, and background pauses.
- `../api/tests/Feature/StripeWebhookTest.php` verifies signed paid invoices and redelivery for older subscriptions.
- `../api/tests/Concerns/WithPaidBookkeeping.php` supplies the paid setup for existing tests covering unrelated bookkeeping behavior.
- `../api/tests/Feature/AccountHierarchyTest.php`, `AccountingTest.php`, `ConnectedWorkflowTest.php`, `CustomCategoryTest.php`, `CustomerDemoApiTest.php`, `CustomerFollowupApiTest.php`, `CustomerImportTest.php`, `FederalTaxPreviewTest.php`, `GeminiTest.php`, `PlaidSandboxTest.php`, and `PurchaseRulesTest.php` opt their existing fixtures into that setup.
- `../docs/user-app-endpoints.md` documents the access endpoint and protected routes.
- `../docs/stripe-sandbox.md` documents setup, earlier invoices, and manual payment and renewal checks.

### Verification

| Browser check at 390 and 1440 px | Captured response and rendered result |
| --- | --- |
| Signup and billing | `POST /register` → `201`; `GET /api/billing?page=1` → `200`. Signup opened Dashboard and the subscription link opened Billing. |
| Unpaid | `GET /api/paid-access` → `200`. Import and AI controls were disabled. Review Queue returned `200` and showed the pending purchase with its category picker disabled. |
| Confirmed coverage | `GET /api/paid-access` → `200`. The opened Review Queue unlocked without reloading, and CSV and AI controls became available. `POST /api/assistant/messages` → `201` and rendered a demo reply. |
| Expired coverage | `GET /api/paid-access` → `200`. The expiry message and locked controls appeared while the AI page stayed open. The earlier conversation and pending purchase stayed visible. |

Lint exited 0 without diagnostics. The production build reported `✓ built in 826ms`. Focused Laravel tests passed 59 tests and 535 assertions. The wider disposable SQLite run passed 31 of 33. The remaining checks were the same-day review-source filter in `GeminiTest` and a repeated fixture ID in `PlaidSandboxTest`. The temporary Edge session and both SQLite fixtures closed. Saved MySQL data was kept intact.

Apply the coverage migration before testing with a saved workspace. Live Stripe Sandbox payment and expiry are unverified. Use Profile → Billing, complete a test payment, and check Import, Review Queue, and AI Assistant before payment, after webhook delivery, and after the paid period ends.

## Automatic payment confirmation on Checkout return

- `src/features/app/BillingSection.jsx` removes the Sandbox label and pending screen, verifies the payment automatically, and offers a retry if verification fails.
- `src/features/app/CustomerLayout.jsx` passes the current Checkout return query to the workspace.
- `src/features/app/PaidWorkspace.jsx` keeps the subscribe banner off Billing during the Checkout return.
- `src/features/app/mockConfig.js` registers the confirmation endpoint.
- `src/features/app/types.d.ts` records the confirmation response.
- `../api/routes/api.php` registers the authenticated, rate-limited confirmation route.
- `../api/app/Http/Controllers/Api/BillingCheckoutController.php` returns the verified access result.
- `../api/app/Services/Billing/StripeReconciler.php` verifies the saved Checkout and reconciles the matching Stripe invoice using the existing webhook logic.
- `../api/tests/Feature/StripeWebhookTest.php` covers confirmation before a webhook, duplicate delivery, and unpaid or unrelated sessions.
- `../docs/user-app-endpoints.md` and `../docs/stripe-sandbox.md` document the new flow.

The production build reported `✓ built in 807ms` and lint exited 0 without diagnostics. The focused API suite passed 61 tests and 582 assertions. A real $25 monthly Sandbox Checkout returned to the 1440 px browser, where `POST /api/billing/checkout/confirm` returned `200` with `active: true`. The browser rendered the paid invoice and enabled imports. The disposable Laravel workspace recorded zero webhook deliveries, and its browser and SQLite fixture were closed. An unauthenticated call on the running local API returned `401`.

## Pay buttons and previously paid subscriptions

- `src/features/app/BillingSection.jsx` opens Stripe from **Pay monthly** or **Pay yearly** and automatically refreshes an existing subscription.
- `src/features/app/types.d.ts` describes both payment URL and existing subscription responses.
- `../api/app/Http/Controllers/Api/BillingCheckoutController.php` returns either result from the existing payment route.
- `../api/app/Services/Billing/StripeService.php` resumes or replaces an unpaid Stripe page and recovers a completed payment before offering another one.
- `../api/app/Services/Billing/StripeReconciler.php` verifies and records the matching Stripe subscription or invoice.
- `../api/tests/Feature/BillingCheckoutTest.php` covers recovery, switching plans, and a payment that completes during a switch.
- `../docs/user-app-endpoints.md` and `../docs/stripe-sandbox.md` document payment links, switching plans, and recovery.

Build reported `✓ built in 628ms`. Lint exited 0 without diagnostics. The focused API suite passed 63 tests and 618 assertions. In a disposable browser, both buttons returned HTTP `200` and opened the correct hosted Stripe page. Stripe recorded the unpaid $25 monthly page as expired and the $300 yearly page as open after the switch. The earlier paid subscription missing from the local workspace was synced from Stripe and verified as active with its paid invoice. The sync did not create another payment.

## MVP subscription reporting and billing lifecycle

- `src/features/admin/SubscriptionsPage.jsx` adds the payment month, payments received, and current monthly and yearly subscriber counts. The page shows unavailable when totals are missing.
- `src/features/admin/api.js` and `hooks.js` request the selected UTC month and handle a missing reporting route.
- `src/features/admin/mockConfig.js` switches the Subscriptions screen to the real endpoint.
- `src/features/admin/types.d.ts` defines the proposed report fields.
- `src/features/admin/styles/audit.css` lets the controls and total cards fit phones and desktops.
- `../docs/rasin-mvp-support-billing-design.md` records the proposed contract and defers refunds, credits, and taxes. The owner’s Admin endpoint is still required for actual figures.

Real Stripe Sandbox test clocks verified a successful renewal, a declined renewal, and cancellation at the end of the term. Stripe objects passed through locally signed requests to disposable Laravel. Rasin kept access through a scheduled cancellation, locked at the paid-period boundary, and restored access after a paid renewal. A declined renewal stayed locked.

Build reported `✓ built in 694ms`. Lint exited 0 without diagnostics. Browser checks at 390 and 1440 px verified the actual Laravel `404` fallback, rendered a stubbed API response, and selected another UTC month to verify the request and reported zero. The temporary browser and all SQLite fixtures closed.

## Admin subscriptions connected to Stripe records

- `../api/routes/api.php` registers `GET /api/admin/subscriptions` for admins.
- `../api/app/Http/Controllers/Admin/AdminSubscriptionsController.php` returns the paged list and report.
- `../api/app/Http/Requests/Admin/SubscriptionsIndexRequest.php` validates the UTC month and page.
- `../api/app/Http/Resources/Admin/SubscriptionResource.php` shapes the customer and plan fields.
- `../api/app/Services/Billing/SubscriptionReport.php` sums reconciled paid invoice amounts for the month and counts current paid subscribers by plan.
- `../api/app/Services/Billing/PaidAccess.php` shares its coverage query with Admin reporting.
- `../api/app/Models/StripeInvoice.php` shares the paid USD invoice filter.
- `../api/tests/Feature/AdminSubscriptionsTest.php` verifies Admin access, validation, UTC boundaries, expired coverage, and subscriber counts.
- `src/features/admin/api.js` and `hooks.js` send the month and page to the real API.
- `src/features/admin/SubscriptionsPage.jsx` displays the three report values and paginates the plan list.
- `src/features/admin/types.d.ts` describes paged results and missing plan prices.
- `../docs/rasin-mvp-support-billing-design.md` records the implemented contract.

The focused API suite passed 65 tests and 648 assertions. The local unauthenticated HTTP request returned `401`. Stripe Sandbox paid $25 monthly and $300 yearly test invoices. Disposable Laravel reconciled them through locally signed requests, and the Admin browser displayed $325 received and one active subscriber on each plan. The prior UTC month showed $0 with both current subscribers still counted. The browser passed at 1440 and 390 px and closed with its SQLite fixture. Lint exited 0 without diagnostics. Build reported `✓ built in 840ms`.

## Dollar-inspired landing page

- `src/assets/rasin-flag-watermark.webp` is the original stippled flag in dollar-green ink.
- `src/assets/rasin-dollar-watermark.webp` is the original engraved dollar seal.
- `src/features/public/Landing.jsx` places both artworks in decorative background layers and keeps the original book photograph ahead of the transaction demo.
- `src/features/public/public.css` adds warm paper, fine engraved borders, and the light and dark compositions.
- `DESIGN.md` records the foreground and watermark rules.

Build reported `✓ built in 584ms` and lint exited 0 without diagnostics. Browser checks passed at 390, 768, and 1440 px, including the desktop dark theme. The complete book photo fit in the initial 390 px view. The sample category could be changed with the keyboard and approved to produce a balanced entry. Pricing, FAQ, and sign-up navigation worked. Temporary browsers closed. The flag and seal were generated with the built-in image tool and exported as transparent WebP files.

## Dollar-green customer workspace and Admin

- `src/workspace-currency.css` shares the light and dark paper colors, navigation, and decorative dashboard headers. Higher contrast suppresses stippling.
- `src/main.jsx` loads the workspace styles.
- `src/features/app/CustomerLayout.jsx` scopes the palette to the customer workspace.
- `src/features/admin/AdminLayout.jsx` scopes the palette to Admin.
- `src/features/theme/Appearance.jsx` lets the phone toolbar hide the visible Appearance label while keeping its accessible name.
- `src/features/app/DashboardPage.jsx` styles the dashboard heading and new-customer import options.
- `src/features/app/books.css` separates totals, review, chart, and transaction details into solid panels.
- `src/features/admin/OverviewPage.jsx` highlights paying users and recurring revenue and links to Subscriptions.
- `src/features/admin/styles/shell-overview.css` spaces and aligns Admin metric cards across viewport sizes.
- `src/ledger.css` drops the superseded Admin overview strip styles.
- `DESIGN.md` records the shared workspace palette and legibility rules.

Build reported `✓ built in 871ms` and lint exited 0 without diagnostics. Edge checks passed on both dashboards at 390 and 1440 px in light mode and 768 px in dark mode. The 390 px customer cases also covered onboarding and higher contrast. Fixture GET requests to the dashboard, transactions, overview, and subscription routes returned 200. Pointer clicks pinned the exact chart amount, opened the signed monthly figures table, and opened the Admin subscription report. Figures, charts, and tables had solid surfaces. The temporary Edge browser closed after verification. The checks used synthetic data and made no database requests.

## Review Queue resolutions

Customers can apply one expense category to selected purchases from the same merchant and optionally save the category in Rules. Bulk approval checks posting eligibility before showing the count and rolls back the entire selection if a confirmed item changes. Confirmed duplicates and zero amounts appear under Excluded and in Transactions. Unresolved transactions can move to Needs reconciliation, where they remain available for review and still participate in financial readiness checks. A pending CSV transaction can change to its correct statement account before approval.

- `src/features/app/ReviewPage.jsx` manages review views, eligibility, and confirmed actions.
- `src/features/app/ReviewDialogs.jsx` lets the customer select matching purchases before saving a category.
- `src/features/app/ReviewResolutionActions.jsx` offers duplicate comparison, source correction and reversible resolution.
- `src/features/app/review-ledger.css` lays out review filters, source correction and merchant purchase selection.
- `src/features/app/CustomerLayout.jsx` refreshes the sidebar badge and customer data after a review action.
- `src/features/app/TransactionsPage.jsx` displays the recorded resolution in transaction history.
- `src/features/app/mockConfig.js` and `src/features/app/types.d.ts` wire the new mutation routes and response fields.
- The API's `CustomerReview` validates bulk approvals and matching purchases, and `ReviewResolution` resolves individual transactions. The review controller, routes, and resources expose these actions.
- The `Transaction` review scopes, `ReviewRevision`, and customer Dashboard and Import controllers use the saved resolution for review eligibility and counts. The additive migration stores the resolution and matching transaction reference.
- `PlaidSync`, purchase automation and AI suggestion jobs respect the saved resolution. The CSV importer recognizes a moved row when the original statement is uploaded again. Merchant suggestions use the transaction direction before using a saved category.
- `ReviewResolutionTest` covers the new paths. Existing Accounting, Customer Demo and Connected Workflow tests assert the all-or-nothing bulk contract. The Purchase Rules test checks the approval metadata by field. `docs/user-app-endpoints.md` records the endpoints.

The isolated Laravel browser fixture passed at 390 and 1440 px using real clicks. The recorded write requests returned `200` for group category saves, duplicate exclusion, bulk approval, source correction, individual approval, and reconciliation. Creating the optional merchant rule returned `201`. The active queue ended at zero in both runs, with five posted entries, one confirmed duplicate kept in history, and one item in reconciliation. The corrected withdrawal credited Business Checking and debited Owner’s equity. Edge and both in-memory databases closed. The local MySQL migration was applied and its two columns verified. The browser used synthetic data.

Production build reported `✓ built in 855ms` and lint exited 0 without diagnostics. The focused MySQL suite passed 16 tests and 265 assertions on `rasinmvp_test`. It covered approval conflicts, accounting validation, review resolutions, merchant rules and pending bank updates.

The full MySQL suite passed 216 of 221 tests. The remaining failures were the tax-preview impersonation check, two paused-impersonation checks, the support report detail check, and a Plaid multi-connection fixture that supplies the same item ID to three connections.

## Work directly in Needs reconciliation

Use **Move selected to reconciliation** on Pending, then open **Needs reconciliation**. Both lists can be filtered by the customer's statement accounts, with banks and cards grouped separately. In reconciliation, the category picker shows the linked income, expense or owner’s equity account. Customers can correct the source of an uploaded row, save a category, and approve it from the same view. If Rasin finds a corresponding posted entry, **Match to existing entry** links the statement line to it without another journal entry. Matching and exclusion remain reversible before a new posting.

QuickBooks and Xero separate categorizing a new entry from matching an existing one. GnuCash treats checking a whole statement and its balance as account reconciliation. This milestone applies the first distinction to Rasin’s transaction worklist. Recording new transfers, card repayments and genuine card-funded withdrawals still needs approved posting rules. [QuickBooks matching guide](https://quickbooks.intuit.com/learn-support/en-us/help-article/bank-transactions/match-transactions-quickbooks-online/L0MF3Fn6y_US_en_US) · [Xero reconciliation guide](https://central.xero.com/0/article/Reconcile-your-bank-account) · [GnuCash reconciliation guide](https://wiki.gnucash.org/docs/C/gnucash-manual/acct-reconcile.html)

- `src/features/app/ReviewPage.jsx` adds the statement-account filter and enables direct resolution actions.
- `src/features/app/ReviewDialogs.jsx` adds the bulk selection dialog.
- `src/features/app/ReviewResolutionActions.jsx` groups statement accounts and offers matching, source correction and return to Pending.
- `src/features/app/review-ledger.css` styles the account filter and bulk selection rows.
- `src/features/app/TransactionsPage.jsx` labels lines linked to an existing posting.
- `src/features/app/mockConfig.js` and `src/features/app/types.d.ts` connect the bulk endpoint and match fields.
- `ReviewQueueController`, the customer routes, and `ReviewItemResource` expose the account filter, match details and bulk move.
- `CustomerReview` supports direct categorization and approval while preserving the existing ledger posting checks.
- `ReviewResolution` confirms a match or moves selected rows in a single database transaction. `Transaction` excludes matched copies from the overlap candidates.
- `ReviewResolutionTest` exercises stale bulk selections, owner account filtering, owner withdrawals and matching without another posting. `docs/user-app-endpoints.md` records the contract.

The focused MySQL suite passed 18 tests and 307 assertions on `rasinmvp_test`. The full MySQL suite passed 218 of 223 tests and reported the same five failures as the previous run. The dedicated tests used transaction rollbacks. This milestone required no migration.

Build reported `✓ built in 626ms` and lint exited 0 without diagnostics. Edge passed 40 rendered checks at 390 px and 36 at 1440 px using isolated Laravel fixtures. Both runs bulk-moved four rows, filtered by account, changed an expense category, corrected a checking withdrawal and matched a copied statement line to an existing entry. Each write returned `200`. Both runs ended with zero active items, five postings, one matched line and a genuine card-funded withdrawal still in reconciliation. The checks confirmed readable selection rows and closed both fixtures and the temporary browser.

## Review Queue visual hierarchy

The phone baseline had four groups of controls before the first transaction. The redesigned screen selects a purchase with a usable category when one is available and brings category, account paths, and approval into the first view. **Needs attention** is the reconciliation list. A transaction waiting on a correction opens with the reason and action above its category. **Filters**, **Batch actions**, **Why this category?**, and **More transaction actions** open on demand. After sending a batch to Needs attention, focus moves to the link that opens that view.

- `src/features/app/ReviewPage.jsx` sets the starting transaction, places contextual actions, and clears receipts when another transaction is selected.
- `src/features/app/ReviewToolbar.jsx` hosts the view navigation, account and suggestion filters, and batch actions.
- `src/features/app/ReviewResolutionActions.jsx` presents the next step for account corrections, possible matches, and blocked items.
- `src/features/app/ReviewDialogs.jsx` carries the updated language into bulk selection.
- `src/features/app/review-ledger.css` styles the compact controls and transaction detail in both themes.
- `DESIGN.md` records the hierarchy and the mobile list pattern.

Build reported `✓ built in 849ms` and lint exited 0 without diagnostics. Edge passed 55 rendered checks at 390 px in dark mode, 55 at 768 px in light mode, and 50 at 1440 px in dark mode. The checks confirmed that the first approval and the relevant statement-account correction were visible without scrolling. Real interactions covered filters, batch selection, moving to Needs attention, correcting an owner withdrawal, saving a category, matching an existing entry, and bulk approval. Escape returned focus to Batch actions, and the batch receipt focused and opened Needs attention. Each synthetic ledger ended with five postings, one match, one unresolved card withdrawal and zero active items. The temporary Edge browser and all isolated Laravel fixtures closed.

## Move back to review

- `src/features/app/ReviewResolutionActions.jsx` places **Move back to review** directly on transactions in **Needs attention**. It only shows **More transaction actions** when there are other actions to offer.
- `src/features/app/ReviewPage.jsx` hides the save action for unchanged suggestions on blocked transactions.

Edge passed 14 targeted checks each at 390, 768, and 1440 px. The two move requests in each isolated fixture returned `200`, moved both items out of Needs attention, and created zero journal entries. The fit and placement were checked with More both absent and expanded. The temporary browser and fixtures closed. The production build reported `✓ built in 696ms` and lint exited 0 without diagnostics.

## Review Queue category suggestions

- `src/features/app/ReviewPage.jsx` removes the separate rejection action. A suggested category is selected for review regardless of confidence, and the customer can approve it or pick another category directly.
- `src/features/app/mockConfig.js` removes the unused customer UI request mapping for rejection.

Build reported `✓ built in 587ms` and lint exited 0 without diagnostics. Edge exercised a preselected 74% suggestion, approved a new category for it, approved a 97% suggestion as offered, and confirmed an untouched 88% suggestion stayed selected. The two approval requests returned `200` at 390, 768, and 1440 px. The isolated ledgers each contained two postings and zero rejections. The temporary browser and all fixtures closed.


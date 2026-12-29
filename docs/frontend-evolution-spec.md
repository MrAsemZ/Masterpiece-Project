# Rasin · Studio Ledger frontend specification

**Approved for implementation · December 12, 2026**  
[Implementation prompt](frontend-evolution-prompt.md) · [Current design](../rasinmvp-web/DESIGN.md) · [API contract](user-app-endpoints.md) · [Previous QA](roadmap-verification.md)

## 1. What the customer should experience

The customer opens Rasin between jobs. They should be able to see what needs attention, review one purchase, understand how it affected their books and carry on. The three questions each working screen should answer are **what happened, what needs my decision, and what happens if I continue?**

The first design test is a single purchase on a phone. In the saved 390 × 844 light-theme Review screenshot, two pending rows appear before the selected purchase. The approval button starts below the viewport. Show the purchase first, with a compact way to open the pending list. Keep the merchant, amount, proposed category, explanation and primary action together.

**First milestone.** At 390 × 844, default text size and comfortable density, the reference purchase and its full approval button fit without scrolling. At larger text sizes or with long content, allow natural scrolling. Never truncate a financial value or cover a control to meet the target.

### The signature interaction

1. The dashboard shows a pending purchase beside the period’s approved totals. Selecting **Open review queue** takes the customer to Review.
2. A fine evergreen rule marks the active purchase. The detail shows the signed amount, reason and category. Changing a category immediately marks the selection as unsaved.
3. A deliberate approval changes the button to **Approving…**. The purchase stays visible while the server responds. A second tap sends no other request.
4. After a confirmed success, a check and a short receipt identify the purchase. Focus moves to the next review heading or the cleared-queue heading. The receipt stays readable after the row leaves. A failed submission keeps the selection, explanation and retry path beside the action.
5. Returning to Dashboard shows refreshed server totals and queue count. If the refresh fails, identify the stale section and offer **Refresh books**. Never resubmit the approval to refresh a display.

## 2. Visual direction

The visitor experience is the most expressive part of Rasin. Let a visitor try a category decision, follow its effect through an interactive sample, explore chart data and choose whether to sign up. Use purposeful scroll reveals on the public journey. Keep all information accessible without animation.

Within the product, combine evergreen with teal gains, patterned coral losses, blue information and violet AI guidance. Distinguish data series using shape, labels and line styles. Amber indicates attention. Give visitors, customers and admins **Motion** choices of System, Full and Reduced. Default to System and apply changes across all routes.

**Calm, precise, warm.** Keep the cream paper, evergreen navigation, generous serif headings, aligned money and ruled columns. A ledger line can mark a selection, separate a statement or underline a confirmed total. Keep secondary tasks visually quiet. The public site can use photography and larger titles. The workspaces give the space to the records.

| Decision | Implementation guidance |
| --- | --- |
| Typography | Keep Georgia and the existing serif fallback for page and statement headings. Use the existing system sans stack for controls, labels, tables and chart annotations. Inter is only an optional local face. No font downloads. Use tabular figures throughout. |
| Type scale | Workspace page headings 40–48 px on desktop and 30–34 px on phones. Section headings 22–28 px. Body and table text 14–16 px. Supporting metadata 12–13 px. Use 16 px for phone inputs. Totals may shrink within that hierarchy, then stack. |
| Color | Reuse `--bg`, `--card`, `--surface-raised`, `--ledger-paper`, `--ledger-rule`, `--primary`, `--text` and `--muted`. Keep the existing light canvas `#FBF9F5` and dark canvas `#121B16`. Evergreen marks actions and selection. Reserve amber for attention, red for errors or suspension. Pair color with words, symbols or patterns. |
| Layout | Use the 4 px spacing scale. Aim for 16 px phone gutters, 24 px tablet and 24–32 px desktop. Use 16–24 px between related sections. Place comparable amounts in aligned columns. Reserve the accounting double underline for actual totals. |
| Surfaces | Group related items on one ruled surface. Keep the current 5 px working-card radius and 6 px controls. Use 8 px for dialogs. Popovers and dialogs receive stronger shadows. Status pills contain an icon and text. Avoid decorative floating panels. |
| Icons and images | Use the existing ledger mark, clothbound ledger photograph and Lucide icons. Use a small original inline ledger illustration for the first empty state. Give decorative art empty alt text or hide it from assistive technology. Reserve image dimensions. |
| Controls | Clear focus outlines, a visible pressed state, explicit verbs and one primary action per decision. Aim for 44 × 44 px phone actions. Keep independent targets at least 24 × 24 px or provide sufficient spacing. Preserve useful text labels at compact density. |

The implemented workspace uses serif titles and a 5 px working-card radius. See `DESIGN.md` for measured comfortable and compact cell padding by table.

### Layout by available space

| Width | Dashboard | Review | Navigation and tables |
| --- | --- | --- | --- |
| 320–640 px | Period, totals, review action, chart, recent activity, federal preview link. Stack totals when figures do not fit. | Pending count and list trigger, active purchase, suggestion, picker, actions. Keep bulk separate. | Header menu and Appearance, labelled row cards, full-screen audit changes with Before above After. |
| 641–900 px | Use two columns only when labels and amounts fit. Maintain the review action near totals. | Keep one decision surface until both panes fit. The list opens from a labelled control. | Keep header navigation. Allow local chart scrolling and compact tables with real headers. |
| Above 900 px | Fixed sidebar, one statement of totals, chart and queue side by side where space permits. | At sufficient content width, use a 300–360 px pending list and flexible detail pane. Maintain the single-pane fallback. | Keep active location, profile, help, appearance and account exit easy to find. |

At every size, keep actions reachable with a software keyboard, browser zoom and the read-only banner. Support System, Light and Dark, higher contrast, comfortable and compact density, and OS reduced motion. Keep the existing preference keys. Never hide page overflow to make a layout check pass.

## 3. Motion and feedback

Use CSS transitions and React state. Provide the new text and accessible state immediately. Motion may finish after the user starts the next action. Never make a mutation, focus change or navigation depend on an animation callback.

| Trigger | Visible response | Standard motion | Reduced motion |
| --- | --- | --- | --- |
| Hover, press or keyboard focus | Local color or border change, immediate focus outline | 150 ms ease-out, no scaling | Immediate |
| Select a purchase or chart month | Shift the active rule and show exact details | 160 ms ease-out, at most 4 px travel | Static rule and text |
| Approval confirmed | Check appears and receipt replaces busy state | 180 ms opacity and slight vertical settle | Instant confirmation |
| New chart series | Signed bars reveal from a common zero line. Exact labels remain stable. | 200 ms ease-out once per new series | Final geometry immediately |
| Open or close a menu or dialog | Anchor to the opener, preserve focus order | 160 ms ease-out in, 150 ms ease-in out | Immediate |
| Initial load | Stable content-sized placeholders with one accessible status | Delayed appearance after 200 ms, subtle 1.6 s shimmer for at most two cycles | Static placeholders |
| Sync or assistant request | Plain pending label while the request is outstanding | Optional quiet activity mark, never a fake percentage or simulated typing | Plain label |

Keep confirmed numbers readable from the first frame. No invented intermediate balances, decorative trend lines, autoplay carousels, confetti, ambient movement or fake processing steps. Background refreshes retain the last good content for the same customer and filters. A session switch clears private content immediately.

## 4. Screen specifications

### A. Customer dashboard, onboarding and accounts

- **New customer.** Lead with **Connect bank**, then **Upload a CSV**. Show the next step once a real import or sync exists. A connected bank with no rows, a sync in progress and a connection needing repair each get distinct copy. Use the last successful sync time when available.
- **Pending only.** Lead to review. Treat null totals as unavailable. An actual zero is a valid figure. Keep the approved period visible and label the account-wide review count independently.
- **Active customer.** Revenue, expenses and net profit form one statement. Use the API’s signed monthly values. Focus or hover reveals the month and amount. Tap or Enter pins the selection. Arrow keys move through months and Escape clears it. Keep an equivalent exact-value table. Plot gains upwards and losses downwards using pattern plus sign. Missing months stay missing.
- **Month detail.** Offer **View approved transactions** for the selected month via the existing `status=approved`, `from` and `to` URL filters, bounded by the report period and its UTC cutoff. Label this as transaction history. Do not suggest the filtered rows sum to net profit. Back returns to the same chart selection without putting amounts in the URL.
- **Chart of Accounts.** Keep count-by-type controls, search by name or code, and expandable groups. A selected type filters the directory. Keep group amounts from the API. A filtered subset shows a matching count. Account balances do not represent the bank’s available cash. Keep Add account disabled while the API exposes only GET.

### B. Import, review and transaction history

- **Bank and CSV.** Preserve linking, cancellation, pending sync, success, reconnect and failure. Leave CSV available throughout. Keep the chosen import account and file visible. Use the server’s actual batch counts and row issues. Describe uncertain outcomes and link to history before a retry. Preserve the batch filter on **View transactions**.
- **Review.** The pending-list button opens an accessible list on narrow screens. Selecting a purchase closes it and focuses its detail heading. Cancel returns focus to the opener. Keep one active transaction ID across refreshes and layouts. Distinguish a merchant or keyword rule, AI suggestion and missing suggestion using the source and reason actually supplied. Never infer the provider from confidence.
- **Late answers.** Preserve the existing bounded five-second suggestion refresh and manual retry. Pause automated refresh while saving or confirming. A late answer cannot overwrite a customer's unsaved choice, steal focus, reorder an open confirmation or issue a write. The enablement flag alone cannot prove a job is running.
- **Decisions.** Save category, confirm category settings, reject suggestion and approve transaction are separate actions. Unreviewed categories contribute no deductions. Even 100% confidence leaves a purchase pending. Keep ↑/↓, E and A when a transaction is focused. Ignore held keys, fields and open dialogs. Never offer customer approval Undo without a reversal endpoint.
- **Bulk review.** Show the eligible count on this page. Include only unchanged high-confidence suggestions, at most 100. Identify the merchant or description, amount and category in the confirmation. If the selection changes, require review again. Report confirmed approved and skipped counts from the returned IDs.
- **History.** Preserve search, status, account, batch, category, date range, sort, direction and page in the URL. Use server results. Make applied filters discoverable on phones, restore them on Back, and distinguish empty history from no matches. Keep merchant-rule creation explicit and explain its effect on future suggestions.

### C. Assistant and tax preview

- **Assistant.** Place a short capability statement and current provider next to the composer. Keep the first-approval requirement. Use editable examples such as “How do I review a software subscription?” Selecting a prompt fills the draft. Sending requires an explicit action. Keep a visible pending state, one complete reply per successful request and the provider on each historic reply. If the customer scrolls up, offer **Jump to latest** instead of moving them.
- **Privacy and recovery.** The assistant uses only the current question. Keep financial data, prior messages and selected transaction context out of the request. The assistant cannot quote the customer's books or perform actions. Retain the draft and prior conversation on an invalid response, offline failure, 422, 429 or 503. Remove any misleading balance-based example from frontend-only demo fixtures used in this pass.
- **Tax.** Keep assumptions and limitations visible before **Preview 2026 estimate**. Only that action may initially request `year=2026&scenario=single_business_2026`. Show the actual server breakdown, recorded payments and estimated remainder. Separate null estimates, placeholders, unsupported years and pending activity. Keep payment history usable if preview fails. A recorded payment is a record of a past payment. Never initiate a transfer or present a recommended payment.

### D. Supporting and administrative screens

| Area | Required behavior |
| --- | --- |
| Landing and About | Keep the ledger photograph and improve the sample receipt. Let a visitor choose a sample category, approve it and reset the demo. Keep **Sample data** beside the interaction. No authenticated writes. Preserve the approved price and sign-in-aware navigation. |
| Contact and legal | Preserve the configured email draft or honest copy-message fallback. Keep the draft status and approved legal text unchanged. No invented testimonials, provider promises or support addresses. |
| Login, signup and recovery | Preserve Sanctum, CSRF, OTP, reset and role routing. Keep errors beside fields, focus the first invalid control and never store credentials. Do not replace a failed session check with demo access. |
| Profile and Help | Group daily email, SMS, account details, password and billing with visible anchors. Distinguish saved preferences from delivery availability. Keep Checkout cancellation, pending confirmation, portal and receipt restrictions. Preserve the difference between a book expense and a deduction in Help. |
| Admin overview, accuracy and subscriptions | Keep real KPIs exact. No fabricated comparisons or sample trends on real values. Keep sample subscription figures explicitly labelled. Pair charts with counts and readable alternatives. |
| Users and detail | Retain View as the only row action, server status, URL filters and tabs. Show status beside the name and group mobile facts. Keep confirmed suspend and unsuspend, one current Undo per account and eligibility rules. Closed accounts have no write or impersonation controls. |
| Audit and impersonation | Preserve actor, user and date filters, ID copy and fallbacks, redaction, disabled unsupported sorting, change dialogs and focus return. Preserve admin shortcuts and settings. Keep the exact banner “Read-only: nothing you do here can change this user's data.” Browsing and Exit work. Customer mutations stay blocked. No admin delete or anonymize controls. |

## 5. Implementation map

Start from [App.jsx](../rasinmvp-web/src/App.jsx). The following are the 26 distinct screen targets. Route aliases and redirects get additional smoke checks. Source paths below are relative to `rasinmvp-web/src/`.

| Area | Routes | First files to inspect |
| --- | --- | --- |
| Public · 6 | `/`, `/about`, `/contact`, `/legal`, `/privacy`, `/terms` | `features/public/PublicSite.jsx`, `PublicPages.jsx`, `public.css` |
| Auth · 4 | `/login`, `/app/sign-up`, `/app/forgot-password`, `/app/reset-password` | `features/auth/Guards.jsx`, `AuthProvider.jsx`, `features/app/CustomerAuthPage.jsx` |
| Customer · 10 | `/app`, `/app/bank-connections`, `/app/import`, `/app/review`, `/app/transactions`, `/app/accounts`, `/app/tax-estimate`, `/app/assistant`, `/app/profile`, `/app/help` | `features/app/CustomerLayout.jsx`, `BooksOverview.jsx`, `ReviewPage.jsx`, the corresponding page files and their styles |
| Admin · 6 | `/admin`, `/admin/users`, `/admin/users/:id`, `/admin/audit-log`, `/admin/ai-accuracy`, `/admin/subscriptions` | `features/admin/AdminLayout.jsx`, page files, `ChangesDialog.jsx` and `styles/` |

Preserve `/workspace` role routing, the `/app/login` redirect, the `/app/tax` and `/app/chart-of-accounts` aliases and the fallback to the public home page for unknown URLs. Use a synthetic eligible customer ID for the detail route.

**Shared work.** Start with `index.css`, `ledger.css`, `components/ui/` and `features/theme/`. Reuse existing buttons, status badges, dialogs, toasts and state panels. Keep new styles scoped to their feature. Keep financial data in existing query responses. Use local component state for focus, selection and pending feedback. Avoid adding a second source of application state.

**First review package.** Demonstrate the three-screen flow on desktop and phone, in both themes, before extending the styling. Show the same purchase before approval, during a delayed response, after success and after a failed attempt. Include keyboard focus and the reduced-motion equivalent. This is an implementation checkpoint, with no extra approval round unless requested.

## 6. Acceptance checklist

The December 12 frontend run used isolated browser fixtures. The checklist below defines acceptance criteria. Native zoom, spoken screen-reader output and live integrations remain separate checks.

| ID | Exercise | Evidence required |
| --- | --- | --- |
| 01 | Capture all 26 screens at 390 × 844, 768 × 1024 and 1440 × 900 in light and dark | 156 named captures per complete pass, matching fixture and appearance settings, inspected contact sheets, route and console results. Verify the expected page content is visible before each capture. |
| 02 | Stress 320 px, 639/640/641 px, 900/901 px, zoom, long names and large negative values | Measure actual element bounds and reachability. No page clipping, overlap or hidden action. Local chart scrolling is accessible by keyboard. Record native zoom separately from CSS simulation. |
| 03 | Review the reference two-row fixture at 390 × 844 | Before-and-after image and bounding box of **Approve transaction**. At default text size the entire button is visible on initial load. Confirm real pointer activation and no accidental action when opening the list. |
| 04 | Delay an approval, double-click, then test success, offline, 409 and 422 | Capture one mutation per intentional action, no premature success or row removal, no automatic write retry, correct next focus and visible recovery. A failed read after a successful write offers a read retry. |
| 05 | Exercise saved, unreviewed, rejected, low, medium, high and delayed AI suggestions | Capture current selection before and after refresh. A 100% suggestion produces zero approval requests until user action. A 61% suggestion stays medium. Count changes reflect server responses. |
| 06 | Confirm a mixed bulk selection and cancel another | Capture eligible IDs, visible confirmation, confirmed counts and skipped rows. No mutated or unchecked items, duplicate POSTs or success on malformed results. |
| 07 | Test no activity, pending only, zero, gain, loss, missing month and long series | Compare chart, accessible table and detail against the fixture. Verify pointer, keyboard, tap, filter URL, UTC boundary, history Back and no unexpected tax request. |
| 08 | Test bank states, CSV issues, replay, merchant rules and filters | Record simulated versus connected results. Preserve account, batch, search, date and paging context. Never send a duplicate upload or imitate provider confirmation. |
| 09 | Exercise empty, demo, Gemini, mixed history, delayed, malformed and rejected replies | A chip sends no request. Explicit Send submits only the question. No draft loss on failure. A complete reply appears once. No automatic scroll away from earlier messages. |
| 10 | Test tax opt-in, pending block, unsupported year and payment refresh | Capture the first scenario request after the button, accessible assumptions, correct response mapping and separate payment history. No computed totals or fixed mock amounts. |
| 11 | Test guest, customer, admin, impersonated and expired sessions | Capture redirects, absence of prior customer data and blocked UI mutations. Exercise Exit, OTP, preferences and mocked billing return states. Mask all identifiers and secrets in evidence. |
| 12 | Exercise admin shortcuts, confirmations and audit dialog | Verify /, ?, g then o/u/a and Esc. Use pointer clicks for confirm and Undo. Check active element after close, redaction, 390 px stacked full-screen dialog and the 640 px card breakpoint. |
| 13 | Exercise theme, contrast, density, keyboard and motion preferences | Check persistence after reload, system theme changes, readable popovers, exact focus order and one announcement per result. Aim for AA contrast, 4.5 to 1 for normal text and 3 to 1 for large text and essential UI boundaries. Check a screen reader where available. |
| 14 | Compare loading and responsiveness against a fresh baseline | Run build and lint. Compare initial bundle and route sizes, five repeat navigations per key route, request counts and layout shifts under matching conditions. Keep route splitting. Investigate new warnings, stalled interactions, repeat writes or sustained polling. |

### Evidence and sign-off

Keep before and after artifacts in separate folders outside the repository. Name images by route, state, width and theme. Use fixtures for visual coverage and forced failures. Use only a verified isolated test backend for connected writes. Keep external services simulated. A mocked success demonstrates the interface only.

For each check record the build, browser, viewport, input, expected outcome, actual outcome, evidence link and verdict. A screenshot cannot establish persistence, request count, accessibility or focus return on its own. Report missing access as **UNVERIFIED**. Stop rollout for a wrong financial display, unauthorized write, lost decision, duplicate submission, inaccessible critical action or misleading provider state. Finish with a release recommendation and explicit remaining manual checks.

# Frontend connection audit

All 26 named screens rendered in a simulated API environment at 390, 768 and 1440 pixels in both light and dark modes. The table describes source wiring. Where evidence mentions a scenario, only the browser side was exercised. The [evidence index](14-evidence-index.md) maps screen names to captures.

| URL | Entry and main interaction | Destination or behavior | Remaining gap or check |
|---|---|---|---|
| / | [Landing.jsx:35](../../rasinmvp-web/src/features/public/Landing.jsx#L35) review sample, tour, signup, sign in | Local state and navigation | Keep sample activity isolated |
| /about | [PublicPages.jsx:28](../../rasinmvp-web/src/features/public/PublicPages.jsx#L28) | Static explanation and navigation | Review claims against actual provider modes |
| /contact | [PublicPages.jsx:5-23](../../rasinmvp-web/src/features/public/PublicPages.jsx#L5) | Build-time email opens mail client, otherwise copies draft | Copy mode observed. No server delivery or ticket |
| /legal | [PublicSite.jsx:1](../../rasinmvp-web/src/features/public/PublicSite.jsx#L1) | Public navigation | Owner review before launch |
| /privacy | [PublicPages.jsx:33](../../rasinmvp-web/src/features/public/PublicPages.jsx#L33) | Static disclosure | Confirm retention, providers and consent |
| /terms | [PublicPages.jsx:1](../../rasinmvp-web/src/features/public/PublicPages.jsx#L1) | Static information | Owner-approved terms required |
| /login | [LoginPage.jsx:1](../../rasinmvp-web/src/features/auth/LoginPage.jsx#L1) | Password, conditional SMS, session reload and redirect | Live cookies and lost phone recovery |
| /app/sign-up | [CustomerAuthPage.jsx:49](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx#L49) | Fortify registration with business name | Verify starter account, then import with a fresh customer |
| /app/forgot-password | [CustomerAuthPage.jsx:58](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx#L58) | Generic confirmation after request | Notification construction fails locally |
| /app/reset-password | [CustomerAuthPage.jsx:49-52](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx#L49) | Token and email from query, submit password | Missing backend link builder |
| /app | [DashboardPage.jsx:1](../../rasinmvp-web/src/features/app/DashboardPage.jsx#L1) and [BooksOverview.jsx:1](../../rasinmvp-web/src/features/app/BooksOverview.jsx#L1) | Summary, new/active states, onboarding, chart and period data | Tie nonzero series and totals to verified journals |
| /app/bank-connections | [BankConnectionsPage.jsx:104-134](../../rasinmvp-web/src/features/app/BankConnectionsPage.jsx#L104) | Link, exchange, manual refresh and status polling | No full repair or disconnect flow. Polling reads state |
| /app/import | [ImportPage.jsx:1](../../rasinmvp-web/src/features/app/ImportPage.jsx#L1) | Account selection, file, multipart, counts and issues | Replay and lost-response states simulated. Test real overlap |
| /app/review | [ReviewPage.jsx:90-102](../../rasinmvp-web/src/features/app/ReviewPage.jsx#L90) and [ReviewDialogs.jsx:1](../../rasinmvp-web/src/features/app/ReviewDialogs.jsx#L1) | Page through pending items, select, change, reject, approve, save rule, create category | Confirm stale-row behavior and counts across tabs |
| /app/transactions | [TransactionsPage.jsx:49-105](../../rasinmvp-web/src/features/app/TransactionsPage.jsx#L49) | Query, status, dates, category, sort and paging | Missing per-row bank exception detail |
| /app/accounts | [AccountsPage.jsx:91-107](../../rasinmvp-web/src/features/app/AccountsPage.jsx#L91) | Book balances, account groups and linked activity | Add account disabled. No matching POST route |
| /app/tax | [TaxPage.jsx:16](../../rasinmvp-web/src/features/app/TaxPage.jsx#L16) and [TaxPayments.jsx:1](../../rasinmvp-web/src/features/app/TaxPayments.jsx#L1) | Explicit scenario, year, payment list and creation | Default placeholder, pending or unsupported cases need clear states |
| /app/assistant | [AssistantPage.jsx:78-130](../../rasinmvp-web/src/features/app/AssistantPage.jsx#L78) | Question, history, examples and draft preservation | Demo selected, verify earlier history accessibility |
| /app/profile | [ProfilePage.jsx:57-85](../../rasinmvp-web/src/features/app/ProfilePage.jsx#L57) | Name, business name, password, preferences, SMS and billing | Email read-only. No completed closure flow |
| /app/help | [HelpPage.jsx:1](../../rasinmvp-web/src/features/app/HelpPage.jsx#L1) | Guidance and internal links | Verify escalation path with real support address |
| /admin | [OverviewPage.jsx:74-97](../../rasinmvp-web/src/features/admin/OverviewPage.jsx#L74) | Overview and supplement queries, sample-only trends | Paid totals use legacy scope |
| /admin/users | [UsersPage.jsx:1](../../rasinmvp-web/src/features/admin/UsersPage.jsx#L1) | URL filters, status, search, paging and View | Confirm plan filter against subscription authority |
| /admin/users/:id | [UserDetailPage.jsx:51-72](../../rasinmvp-web/src/features/admin/UserDetailPage.jsx#L51) | Tabs, status dialog, notifications, impersonation | Closed UI hides actions. Check backend parity and restore |
| /admin/audit-log | [AuditLogPage.jsx:58](../../rasinmvp-web/src/features/admin/AuditLogPage.jsx#L58) | Filters, user picker, view changes, copy ID | Sorting intentionally disabled pending API |
| /admin/ai-accuracy | [AccuracyPage.jsx:1](../../rasinmvp-web/src/features/admin/AccuracyPage.jsx#L1) | Aggregate and grouped agreement | Mixed sources cannot establish model accuracy |
| /admin/subscriptions | [SubscriptionsPage.jsx:1](../../rasinmvp-web/src/features/admin/SubscriptionsPage.jsx#L1) | Local sample via [admin/api.js:39-41](../../rasinmvp-web/src/features/admin/api.js#L39) | Owner endpoint absent |

## Controls beyond the page list

- [App.jsx:50-83](../../rasinmvp-web/src/App.jsx#L50) redirects /app/login, supports /app/tax-estimate and /app/chart-of-accounts, sends /workspace by identity and redirects unknown paths to /. The smoke run exercised these aliases.
- [CustomerLayout.jsx:42-73](../../rasinmvp-web/src/features/app/CustomerLayout.jsx#L42) coordinates admin redirection and exit from impersonation. Profile subviews use [NotificationSettings.jsx:1](../../rasinmvp-web/src/features/app/NotificationSettings.jsx#L1) and [BillingSection.jsx:20-51](../../rasinmvp-web/src/features/app/BillingSection.jsx#L20). A return URL triggers bounded refresh. It cannot confirm payment.
- [ReviewPage.jsx:154-166](../../rasinmvp-web/src/features/app/ReviewPage.jsx#L154) refreshes after decisions. Follow a change through sidebar, dashboard, category and transaction reads, including multiple tabs. A stale refresh recovery was simulated. A server-side race remains unverified.
- [ThemeProvider.jsx:1](../../rasinmvp-web/src/features/theme/ThemeProvider.jsx#L1) and [Appearance.jsx:1](../../rasinmvp-web/src/features/theme/Appearance.jsx#L1) handle presentation preferences. [SettingsPanel.jsx:1](../../rasinmvp-web/src/features/admin/SettingsPanel.jsx#L1) and [AdminLayout.jsx:1](../../rasinmvp-web/src/features/admin/AdminLayout.jsx#L1) provide admin controls. Treat appearance, density, motion and local shortcuts as client behavior. No account-level sync promise.
- [app/mockConfig.js:38](../../rasinmvp-web/src/features/app/mockConfig.js#L38) and [app/client.js:24-25](../../rasinmvp-web/src/features/app/client.js#L24) disable account creation before HTTP. [admin/mockConfig.js:5](../../rasinmvp-web/src/features/admin/mockConfig.js#L5) returns sample subscriptions. Neither should be counted as an active endpoint. Sample trends on overview require the sample flag.
- [app/client.js:36-42](../../rasinmvp-web/src/features/app/client.js#L36) handles field errors, expired sessions and service errors. Product and support fixtures exercised errors, empty data, offline drafts and retries. Validate a real 419, an expired session during a write and a delayed successful operation before offering retry. Do not infer accessibility conformance from width checks.

---

[Summary](00-executive-summary.md) · [Next · api connection matrix](03-api-connection-matrix.md) · [Evidence](14-evidence-index.md)


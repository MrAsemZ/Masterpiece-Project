# Connected workflow update

17 December 2026 · Follow-up to [the WAMP checks](15-connected-feature-checks.md)

## What changed

| Area | Files | Behavior |
|---|---|---|
| Approval | ReviewRevision.php, ReviewItemResource.php, ReviewQueueController.php, CustomerReview.php, ReviewPage.jsx | Compare the displayed revision under lock. A stale individual request conflicts. Bulk skips changed rows and names them for follow-up |
| Identity | FortifyServiceProvider.php, EnsureResetDelivery.php, bootstrap/app.php, UpdateUserProfileInformation.php | Build an encoded recovery link from the trusted frontend setting. Keep the alternate email field fixed. Prevent reset links going to a log transport |
| Import issues | CustomerCsvImporter.php, OverviewPage.jsx | Clean batches save a null error field. The screen ignores old empty issue arrays. The protected reporting query remains untouched |
| Accounts | Account.php, ManualAccounts.php, ManualAccountRequest.php, AccountController.php, AccountResource.php, AccountsPage.jsx, accounts.css | Add bank or credit card sources, rename, archive and restore manual accounts. Show source labels. No hard deletion or schema change |
| Activity and overlap | Transaction.php, TransactionResource.php, TransactionIndexRequest.php, CustomerTransactions.php, TransactionsPage.jsx | Drill into posted journal activity from either side. Show bank exceptions. Identify possible overlaps on different accounts for individual review |
| Bank | PlaidClient.php, PlaidConnectionController.php, PlaidWebhookController.php, PlaidSync.php, BankConnectionsPage.jsx, bank-connections.css | Same-Item repair, explicit disconnect, inactive-job checks, stale-sync guidance and links to changed activity |
| Scheduling and routing | config/rasin.php, routes/api.php, routes/console.php | Shared frontend origin, manual account and banking routes, optional scheduled bank catch-up |
| Chat and privacy | ChatController.php, AssistantPage.jsx, AuditLogger.php, AdminUserController.php | Load older messages by ID and exclude message text and metadata from audit values. Preserve existing administrator access to customer chat. Historical audit storage was not rewritten |
| Administration | BlockSuspendedUser.php, AdminAiAccuracyController.php, AccuracyPage.jsx, admin/types.d.ts | Permit authorized impersonation exit after target status changes. Restrict closed status mutations. Show suggestion source groups separately from overall agreement |
| Support | CustomerAuthPage.jsx, ProfilePage.jsx, PublicPages.jsx, BillingSection.jsx | Provide sign-in and closure request topics. Show billing unavailability without implying checkout succeeded. Contact can only prepare a draft or open an email client |
| Client contract | app/mockConfig.js, app/types.d.ts, [user-app-endpoints.md](../user-app-endpoints.md) | Enable manual account writes and describe review, history, bank and activity contracts |
| Tests | TestCase.php, AccountingTest.php, BatchOperationsTest.php, CustomerDemoApiTest.php, FederalTaxPreviewTest.php, PlaidSandboxTest.php, ConnectedWorkflowTest.php | Update approval request fixtures and exercise the added boundaries. No changes to calculation services |

## Verification on December 17

- The React production build completed in 3.25 seconds. `npm run lint` exited successfully with no diagnostics from oxlint.
- PHPUnit used the existing MySQL schema on `rasinmvp_test` with destructive commands disabled. The final line was `OK (181 tests, 4015 assertions)`.
- A local browser used the production React build and the Laravel HTTP kernel with Sanctum and CSRF. Registration and manual bank creation each returned 201. Rename, archive and restore each returned 200. The CSV upload returned 202 and approval returned 200. Software activity returned the approved −$100.00 expense. The archived bank retained its balance and disappeared from the import picker until restored.
- The two-tab test changed GitHub from Software to Office expense after opening bulk approval. Both $4.50 café purchases posted. GitHub stayed pending. Both affected category balances remained $0.00. The ledger contained only two entries with four lines. The clean import produced no recent import errors on the administrator screen.
- With a simulated Plaid client, linking returned 201, sync returned 202 and approval returned 200. The month drill-down showed the approved −$8.25 transaction. The test ledger contained one entry and two lines with matching 825-cent amounts. This tests the application with a simulated bank response. It does not demonstrate provider delivery.
- Fixture screens covered 26 routes at 390, 768 and 1440 pixels in light and dark themes. All 156 renders had zero reported horizontal overflow, clipping, unknown requests or browser errors. Sampled contrast checks found no failures. The size heuristic flagged small controls in 84 renders, including text links. Check touch spacing manually. These checks do not establish accessibility compliance.
- The test harness rolls back synthetic data. MySQL can advance test ID counters during rolled-back transactions. No migrations or development database writes were needed.

## Browser checks to repeat

1. Sign up and open Accounts. Add an unused code and a new manual bank. Rename it. Upload a CSV against that bank. A pending purchase must block archival. Approve the purchase and click its expense account. Confirm the activity page lists it.
2. Archive the new bank. Confirm that it disappears from Import but retains its balance. Restore it and check the picker again.
3. Open a bulk review dialog in A. Save a different category for one purchase in B. Confirm in A. Unchanged purchases may post, but the changed purchase must remain pending with neither category receiving a posting for it.
4. For two sources containing the same date, signed amount and matching merchant or description, check that possible overlaps stay out of bulk approval. These are candidates, not confirmed duplicates. Repeated purchases in the same source remain distinct. Do not approve both copies of the same economic event. No automatic cross-source merge or deletion is implemented.
5. Check recovery with a private test mail sink. The log-only transport deliberately returns an unavailable response. A working mailer must deliver a link to the React reset page. Never record the URL in evidence.
6. Check filters, keyboard focus and dark mode after each change. Observe role boundaries using an independent customer and an impersonating administrator.

## Provider activation and remaining work

The development environment was left intact. No account credentials, provider configuration, production modes or workers were enabled. The following are setup references for an approved session.

- **Bank** — PLAID_CLIENT_ID and PLAID_SANDBOX_SECRET enable the existing Sandbox client. Use PLAID_WEBHOOK_URL only for an approved reachable callback. The optional RASIN_PLAID_CATCH_UP switch schedules hourly checks for active connections still pending or connected with no successful sync in six hours. It defaults off and requires a scheduler and an asynchronous default worker. That fallback is not real-time. [Plaid update mode](https://plaid.com/docs/link/update-mode/) reauthorizes the same Item. [Item removal](https://plaid.com/docs/api/items/) is a provider action. Rehearse both with synthetic Sandbox data before relying on them.
- **AI** — GEMINI_API_KEY, GEMINI_MODEL and the independent RASIN_CATEGORIZER and RASIN_ASSISTANT switches control inference. The categorizer needs the gemini queue. Verify cost, consent, model terms, sensitive-input filtering and worker lag before external use. Confidence never authorizes a posting.
- **Recovery and notifications** — FRONTEND_URL must be the trusted React origin. Verify SMTP transport, sender and recipient restrictions. Daily summaries require RASIN_DAILY_DIGEST_ENABLED, an appropriate RASIN_DAILY_DIGEST_TIMEZONE, consent and a scheduler. Reconcile failed or interrupted delivery claims before considering resend. For OTP use TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN and TWILIO_VERIFY_SERVICE_SID. A recovery request is not an identity check or an OTP bypass.
- **Billing** — STRIPE_SECRET_KEY, STRIPE_PRICE_ID and STRIPE_WEBHOOK_SECRET must refer to the approved test setup. Verify event reconciliation and the portal with a controlled test account. Admin subscription data is still sampled. The owner must resolve entitlement policy, reporting and paid scope before a paying launch.
- **Support** — VITE_CONTACT_EMAIL must be a public support destination. Until configured, the contact page only copies the draft. No closure, account erasure or lost-phone credential reset occurs through this form.

The account chart remains grouped by type without stored parent relationships. The owner declined database changes. Historical corrections, rollups, posting reversals, tax calculations, protected metrics and production provider decisions remain with the owner. Load, disaster recovery, assisted accessibility testing, live webhook and delivery verification remain release checks.

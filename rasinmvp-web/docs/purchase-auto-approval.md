# Rules in Rasin

Open **Rules** in the customer sidebar. One list shows saved rules, what they match, what they do, and whether they are enabled or paused. You can start from **New rule** or choose **Create rule** beside a categorized transaction to carry over its merchant, category, and purchase amount.

| Action | Match | What Rasin does |
| --- | --- | --- |
| Suggest a category | Exact merchant name, or the full description when the transaction has no merchant | Suggests the chosen category in Review |
| Auto-approve by merchant and amount | Exact merchant and positive purchase amount in USD | Approves the purchase in the chosen reviewed expense category |
| Auto-approve by category and AI confidence | The chosen Rasin expense category and an AI confidence score at or above your threshold, from 85% to 100% | Approves the purchase in that category |

Merchant matching ignores case and repeated spaces. For AI rules, Rasin AI can confirm a built-in match for an eligible new purchase in the configured category. If the AI picks a different category, the built-in suggestion stays in Review. Saved merchant suggestions take priority over built-in and AI suggestions. An enabled exact-match approval takes priority over an AI confidence approval.

Auto-approval starts paused and pauses again when you edit its conditions. Enable applies to newly added purchases dated from the next UTC day. Existing transactions, possible duplicates, bank corrections, and customer edits stay out of automatic approval. Transactions labels approved purchases **Approved by rule**. The audit event records the rule ID and type. Existing rules keep their identity and history, and appear in the same editor. Review distinguishes **Saved merchant**, **Built-in match**, and **AI suggestion**.

The design uses a single list and action-specific fields, a summary of what will happen before enabling, and an immediate pause control. [QuickBooks bank rules](https://quickbooks.intuit.com/learn-support/en-us/help-article/banking/use-bank-rules-quickbooks-online/L1ZxZSVn5_US_en_US) · [Nielsen Norman Group on progressive disclosure](https://www.nngroup.com/articles/progressive-disclosure/) · [GOV.UK radios with conditional fields](https://design-system.service.gov.uk/components/radios/)

## Verify by hand

1. Open **Rules**, choose **New rule → Auto-approve by category and AI confidence**, select **Software & subscriptions**, and enter **85**. Save and check that the rule is paused.
2. Cancel once from **Enable rule**, then reopen it and confirm. Check the effective date. Edit the threshold and check that the rule returns to paused.
3. Create an exact-amount rule for a test merchant. In your sandbox, import purchases dated from its effective date with the exact amount and with a different amount. Compare their outcomes in Transactions and Review. Include a pair of duplicates to check they remain pending.
4. In Transactions, open **Create rule** on a categorized entry. Confirm that the merchant and category are filled in and that the suggestion rule can be paused from the shared page.
5. In Review, click **Approve high confidence**. It shows eligible suggestions labeled **High confidence**, including from later pages within the current filters. Confirm the amounts and categories, then check the approved and skipped counts. Possible duplicates, bank changes, zero amounts, and edited categories need individual attention.

If a queue worker is already running, reload it so it picks up the updated rule code. The existing worker setup runs the `default` and `gemini` queues. The second queue supplies AI suggestions. No database migration is needed.

## Verification

- Build completed with `✓ built in 496ms`. Lint exited 0 with no diagnostics. PHP syntax checks reported no errors for all 15 touched PHP files. The local PHP installation emitted an Xdebug log-path warning.
- The isolated Laravel run used SQLite in memory with bank and AI fixtures. It verified saved rule create, list, edit, pause and customer isolation. A Software purchase with a 97% AI fixture matched a 97% rule and posted once, while 96% and a disagreeing model result stayed pending. It also checked exact CSV and bank matching, cutoff dates, duplicates, corrections, and legacy edits.
- Pointer checks on the built app at 390 and 1440 px used intercepted HTTP. They verified one saved list, the custom threshold, explicit opt-in, editing back to paused, the exact amount in cents, the transaction shortcut, and read-only controls. [Requests and statuses](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-MrqlZn/results.json) · [Phone list](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-MrqlZn/390-rules.png) · [Desktop editor](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-MrqlZn/1440-custom-rule.png)
- Bank navigation regression checks covered 390, 768, and 1440 px. They verified the Rules link from bank history, duplicate rule feedback, Escape focus return, sync status, and the CSV fallback. Both harnesses closed their Edge browser and contexts. No local server or worker was started. [Bank regression results](C:/Users/Orange/AppData/Local/Temp/rasin-bank-proof-UTtWSD/results.json)
- Live Plaid and AI delivery and the full MySQL suite are unverified. The tests used no saved development database. The existing admin accuracy metric still uses the outcomes of approved suggestions and has no separate rule-approved cohort.

## Changed files

- `api/routes/api.php` adds merchant rule list and edit routes.
- `api/app/Http/Controllers/Api/RuleController.php` scopes merchant rule reads and writes to the customer.
- `api/app/Http/Controllers/Api/PurchaseRuleController.php` handles definition edits alongside enable and pause.
- `api/app/Http/Requests/Api/MerchantRuleRequest.php` validates suggestion rule fields.
- `api/app/Http/Requests/Api/PurchaseRuleRequest.php` validates exact and AI confidence definitions.
- `api/app/Http/Resources/Api/MerchantRuleResource.php` returns category details for saved suggestion rules.
- `api/app/Http/Resources/Api/PurchaseRuleResource.php` returns the configured threshold and effective date.
- `api/app/Http/Resources/Api/SuggestionResource.php` identifies where a suggestion came from.
- `api/app/Models/Rule.php` scopes suggestion rules and both generations of approval rules.
- `api/app/Services/Categorization/MerchantRules.php` edits and pauses saved merchant suggestions.
- `api/app/Services/Categorization/TransactionSuggestion.php` queues AI checks for eligible built-in matches.
- `api/app/Services/Import/CsvChunkWriter.php` marks newly ingested purchases for the same AI check.
- `api/app/Services/Review/PurchaseRules.php` saves configurable conditions and pauses edited approvals.
- `api/app/Services/Review/PurchaseAutoApproval.php` evaluates the saved threshold and exact match.
- `api/app/Jobs/SuggestWithGemini.php` records a matching AI confirmation while keeping disagreeing built-in proposals available.
- `docs/user-app-endpoints.md` documents the rule and suggestion API contract.
- `rasinmvp-web/DESIGN.md` documents the shared editor and confirmation pattern.
- `rasinmvp-web/src/App.jsx` routes the shared Rules page and redirects the earlier URL.
- `rasinmvp-web/src/features/app/CustomerLayout.jsx` exposes one Rules link.
- `rasinmvp-web/src/features/app/PurchaseRulesPage.jsx` combines saved rules and their controls.
- `rasinmvp-web/src/features/app/CreateMerchantRule.jsx` supplies the shared parameter editor.
- `rasinmvp-web/src/features/app/MerchantRuleButton.jsx` opens that editor from a transaction.
- `rasinmvp-web/src/features/app/purchase-rules.css` lays out the Rules list and editor on phone and desktop.
- `rasinmvp-web/src/features/app/TransactionsPage.jsx` shows approval and suggestion sources with links to the shared editor.
- `rasinmvp-web/src/features/app/ReviewPage.jsx` labels suggestion sources and clarifies the filters.
- `rasinmvp-web/src/features/app/suggestions.js` provides suggestion captions and Rasin AI status text.
- `rasinmvp-web/src/features/app/HelpPage.jsx` links the review walkthrough to Rules.
- `rasinmvp-web/src/features/app/AssistantPage.jsx` updates the example question about Rules.
- `rasinmvp-web/src/features/app/mockConfig.js` declares the real merchant rule API endpoints.
- `rasinmvp-web/src/features/app/types.d.ts` adds types for rule data and suggestion provenance.
- `rasinmvp-web/docs/purchase-rules-browser-proof.cjs` proves the shared flow with pointer interactions.
- `rasinmvp-web/docs/bank-browser-proof.cjs` follows the shared editor from bank history.
- `rasinmvp-web/docs/purchase-auto-approval.md` records operation, verification, and this file list.

## 85% threshold and bulk review follow-up

The old browser build offered a high-confidence bank correction as the only candidate on page one while eligible rows were on page two. An intermediate version added a filter shortcut. The current version uses the original **Approve high confidence** button for eligible suggestions throughout the current date and source filters. The confirmation shows the selected rows, amounts, categories, and scores. The API still checks the selected category and revision under lock. Posting integrity and account mapping conflicts can still stop a batch.

- `npm run build` finished with `✓ built in 551ms`. Lint exited 0 with no diagnostics. PHP syntax checks passed for all seven updated PHP files.
- The isolated Laravel SQLite API run accepted 85% and 100%, rejected 84% and 101%, and posted an 85% AI match once. Legacy Meals rules without a stored threshold kept 95%. Bulk posted the eligible 80% item and skipped a stale revision, a possible duplicate, a bank correction, and a zero amount. Repeating the request created no second entry. The full MySQL suite and the saved customer workspace remain unverified.
- Real pointer checks at 390 and 1440 px confirmed the filtered list, confirmation, Escape focus return, one approved and one skipped in the rendered receipt, and zero writes during read-only inspection. Intercepted API requests returned 200 for the filtered GET and POST. Both Edge runs closed their browsers and contexts. The API harness exited and used no local server or persistent database. [Request evidence](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-D12wcy/results.json) · [Phone confirmation](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-D12wcy/390-bulk-confirmation.png) · [Desktop receipt](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-D12wcy/1440-bulk-receipt.png)

### Files changed in this follow-up

- `api/app/Services/Review/PurchaseRules.php` separates the 85% minimum from the 95% default.
- `api/app/Http/Requests/Api/PurchaseRuleRequest.php` validates confidence against the new minimum.
- `api/app/Http/Resources/Api/PurchaseRuleResource.php` retains the 95% fallback for legacy rules.
- `api/app/Services/Review/PurchaseAutoApproval.php` matches the stored threshold with the legacy fallback.
- `api/app/Services/Review/CustomerReview.php` excludes bank changes and zero amounts from bulk before posting.
- `api/tests/Feature/PurchaseRulesTest.php` adds threshold boundary coverage.
- `api/tests/Feature/AccountingTest.php` covers bank corrections in a mixed batch.
- `rasinmvp-web/src/features/app/CreateMerchantRule.jsx` accepts 85% through 100% in the editor.
- `rasinmvp-web/src/features/app/ReviewPage.jsx` explains blocked rows and links to high-confidence suggestions.
- `rasinmvp-web/src/features/app/ReviewDialogs.jsx` includes confidence in the confirmation and focuses Cancel.
- `rasinmvp-web/src/features/app/review-ledger.css` lays out the expanded bulk controls.
- `rasinmvp-web/docs/purchase-rules-browser-proof.cjs` verifies both features with intercepted requests and screenshots.
- `docs/user-app-endpoints.md` updates threshold and batch eligibility documentation.
- `rasinmvp-web/docs/purchase-auto-approval.md` documents manual checks and results.

## Single-button bulk approval verification

- Build finished with `✓ built in 548ms`. Lint exited 0 without diagnostics. PHP syntax checks passed on the five relevant PHP files. The isolated Laravel API test found a high-confidence item beyond page one and excluded possible duplicates, bank changes, zero amounts, lower-confidence items, and a saved category override. Source and customer scope were verified. The stale item stayed pending, and repeating the request created no duplicate entry.
- At 390 and 1440 px, the only bulk button on page one included eligible high-confidence rows from page two without navigating. The intercepted POST contained those three confirmed IDs and the receipt displayed two approved and one skipped. Read-only mode sent zero writes. Both Edge contexts and browser processes closed. The saved customer workspace and full MySQL suite remain unverified. [Captured requests](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-wz1zeK/results.json) · [Phone confirmation](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-wz1zeK/390-bulk-confirmation.png)

### Files changed for the single button

- `api/app/Models/Transaction.php` shares the existing duplicate comparison between the list and bulk selection.
- `api/app/Http/Controllers/Api/ReviewQueueController.php` accepts the bulk eligibility filter.
- `api/app/Services/Review/CustomerReview.php` applies eligibility before paging the selection.
- `api/tests/Feature/AccountingTest.php` checks high-confidence selection and category overrides.
- `api/tests/Feature/ConnectedWorkflowTest.php` checks duplicate exclusion from selection.
- `rasinmvp-web/src/features/app/ReviewPage.jsx` loads eligible High confidence rows for the original action.
- `rasinmvp-web/src/features/app/CustomerLayout.jsx` refreshes that selection after a review change.
- `rasinmvp-web/src/features/app/review-ledger.css` returns the bulk area to a single action.
- `rasinmvp-web/docs/purchase-rules-browser-proof.cjs` verifies selection and approval across pages with one action.
- `rasinmvp-web/DESIGN.md` records the single-button behavior.
- `docs/user-app-endpoints.md` documents the selection filter.
- `rasinmvp-web/docs/purchase-auto-approval.md` records the updated workflow and results.

## Duplicate callout removal

Review now omits the transaction detail warning and **Compare transactions** link. The previous same-account bulk approval change was rolled back. The compact **Possible duplicate** status in the list and the existing eligibility checks remain available.

- Build finished with `✓ built in 554ms`. Lint passed without diagnostics. PHP syntax checks and the isolated API regression passed.
- Browser checks at 390 and 1440 px verified the warning and link were absent when a possible overlap was selected. The single bulk button still supplied the expected selection. Both test browser contexts and the browser closed. [Request evidence](C:/Users/Orange/AppData/Local/Temp/rasin-unified-rules-8To91H/results.json)

- `rasinmvp-web/src/features/app/ReviewPage.jsx` removes the duplicate callout and link.
- `rasinmvp-web/docs/purchase-rules-browser-proof.cjs` verifies the removal.
- `api/app/Models/Transaction.php` and `api/app/Services/Review/CustomerReview.php` restore the earlier bulk approval policy.
- `api/tests/Feature/ConnectedWorkflowTest.php` and `api/tests/Feature/BatchOperationsTest.php` restore the earlier test cases.
- `docs/user-app-endpoints.md` restores the prior API description.
- `rasinmvp-web/docs/purchase-auto-approval.md` records the change and checks.

## Plaid Sandbox review

In the local Sandbox app, overlapping Plaid bank rows can be categorized and included in **Approve high confidence**. Both sides of a match must have Plaid connection and transaction IDs for this exception. Manual confirmation still applies. The exception is scoped to the Sandbox host in local or test environments.

- The isolated Laravel API fixture reproduced 166 Sandbox transactions. It offered 14 eligible AI suggestions, approved exactly the 14 confirmed, and left 152 pending. Production app and provider modes excluded the matching rows. Replaying the same bank sync and CSV still added zero, and the same CSV on separate accounts still produced a possible overlap.
- Build finished with `✓ built in 553ms`. Lint and PHP syntax checks passed. Real pointer clicks at 390 and 1440 px replayed the isolated API results, displayed **Approve high confidence (14)**, and rendered **14 approved. 0 skipped.** Both Edge contexts and the browser closed. The saved workspace remains unverified. [Request and screenshot evidence](C:/Users/Orange/AppData/Local/Temp/rasin-sandbox-categories-il2gsh/results.json)

- `api/app/Models/Transaction.php` treats matching Sandbox bank rows as eligible for manual review in local or test environments.
- `api/config/rasin.php` centralizes the Sandbox host in the existing Plaid configuration.
- `api/app/Services/Banking/PlaidClient.php` uses that host for provider requests.
- `api/tests/Feature/ConnectedWorkflowTest.php` covers manual approval in Sandbox and overlap exclusion in production modes.
- `docs/plaid-sandbox.md` and `docs/user-app-endpoints.md` document the exception.
- `rasinmvp-web/docs/purchase-auto-approval.md` records the verification.

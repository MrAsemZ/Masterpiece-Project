# Rasin review workflow MVP

The customer brings in a statement, checks suggested categories in groups, and confirms the entries that should reach the books. Give refunds and other exceptions a task the customer can finish from Review.

## First implementation

- Enabled auto-approval applies to purchases newly received after activation, starting on the activation date in UTC. Exact merchant and amount matches are posted with the import or sync. AI category rules use the saved confidence threshold and can post in the same job that records the AI result. A purchase can be visible as awaiting AI until the score arrives. A completed match appears in Transactions. Suggestion-only rules still prefill a category in Review.
- The high-confidence preview keeps valid saved corrections and confirms the customer's chosen account. The merchant action gathers matching purchases across pages, lets the customer deselect rows and select an expense category, and posts the confirmed group together. Credits and possible overlaps stay outside the merchant group.
- Browser pointer checks at 390px and 1440px recorded the 24 airfare purchases and eight software purchases in two confirmations. The queue fell from 40 to eight. Both approval requests and the category update returned `200`. The fixture used an isolated Laravel database. The simulated bank and AI tests cover matching rules and below-threshold purchases. Live provider delivery and first-use timing are unverified.
- The queue-wide group overview in step 2 remains open.

### Implementation files

- `api/app/Services/Review/PurchaseRules.php` starts newly enabled rules on the activation date.
- `api/app/Services/Review/PurchaseAutoApproval.php` applies exact rules to eligible purchases during intake.
- `api/app/Services/Import/CustomerCsvImporter.php` runs the exact rules after all CSV rows are present.
- `api/app/Services/Import/CsvChunkWriter.php` no longer dispatches exact-rule jobs per chunk.
- `api/app/Services/Banking/PlaidSync.php` applies exact rules before the sync commits.
- `api/app/Services/Categorization/TransactionSuggestion.php` asks AI to confirm eligible built-in and saved merchant matches when an AI rule applies.
- `api/app/Services/Categorization/SuggestionProgress.php` exposes the pending AI check for those purchases.
- `api/app/Jobs/SuggestWithGemini.php` posts qualifying purchases with the saved result.
- `api/app/Services/Review/CustomerReview.php` includes corrected categories in the high-confidence preview and posts confirmed merchant groups.
- `api/app/Http/Controllers/Api/ReviewQueueController.php` validates merchant filters and the explicit group approval flag.
- `rasinmvp-web/src/features/app/ReviewPage.jsx` connects the review actions and reloads the queue after posting.
- `rasinmvp-web/src/features/app/ReviewDialogs.jsx` provides category and purchase selection for the merchant group.
- `rasinmvp-web/src/features/app/ReviewToolbar.jsx` puts high-confidence approval in the main toolbar.
- `rasinmvp-web/src/features/app/PurchaseRulesPage.jsx` explains same-day activation in the rule confirmation.
- `api/tests/Feature/AccountingTest.php` verifies the corrected category appears in the approval preview.
- `api/tests/Feature/ConnectedWorkflowTest.php` covers cross-page batch posting, stale requests and credits remaining in Review.
- `api/tests/Feature/PurchaseRulesTest.php` covers same-day intake, duplicate protection, the sync path and the AI threshold.
- `docs/review-workflow-plan.md` records the implementation and remaining scope.

## Vendor refunds

CSV import and Plaid sync record a full card refund when the statement identifies it as a refund and there is exactly one matching approved purchase. The purchase and credit must have the same customer, card, merchant and absolute amount in the same year. The refund uses the original expense account. The original purchase stays in the books.

In Review, choose the original purchase and select **Record refund** when more than one posted purchase is possible. The server checks the selection under lock. Partial credits, cross-year credits and credits with a duplicate or bank-change warning stay open. The previously posted purchase and existing cleanup decisions are preserved.

The transaction link migration was exercised with an in-memory test database. The owner then approved applying only `2026_12_31_000001_add_refund_of_transaction_id_to_transactions.php` to the local workspace. It was verified pending and applied. The migration history recorded one new entry, and user and transaction counts stayed the same. Existing pending refunds can now be matched from Review. The dedicated MySQL test schema was left as it was.

At 390px and 1440px, browser pointer checks showed the unclear refund's purchase picker and recorded the selected ticket with `PATCH /api/review-queue/5/resolution` returning `200` on the fixture. Both recorded credits appeared under Travel in Transactions. The partial refund stayed in Review. Both fixture processes and temporary Edge closed after the checks.

### Implementation files

- `api/database/migrations/2026_12_31_000001_add_refund_of_transaction_id_to_transactions.php` stores one full refund per original purchase.
- `api/app/Models/Transaction.php` exposes the original purchase relation and the Review match options.
- `api/app/Services/Accounting/VendorRefundLink.php` identifies refund credits and finds the original expense account.
- `api/app/Services/Accounting/LedgerAccountResolver.php` permits a verified refund to use its original expense account.
- `api/app/Services/Accounting/LedgerIntegrityService.php` checks the linked account during journal verification.
- `api/app/Services/Review/VendorRefunds.php` finds matches and records refunds through the existing posting service.
- `api/app/Services/Import/CustomerCsvImporter.php` checks incoming CSV credits after the full file is written.
- `api/app/Services/Banking/PlaidSync.php` checks newly posted bank-feed credits before committing the sync.
- `api/app/Services/Categorization/TransactionSuggestion.php` keeps identifiable refund credits out of ordinary categorization.
- `api/app/Services/Review/CustomerReview.php` attaches purchase options to refund rows.
- `api/app/Services/Review/ReviewResolution.php` handles the explicit refund decision from Review.
- `api/app/Http/Controllers/Api/ReviewQueueController.php` validates the original purchase ID on refund confirmation.
- `api/app/Http/Resources/Api/ReviewItemResource.php` returns the available refund matches.
- `api/app/Http/Resources/Api/TransactionResource.php` returns the original purchase ID on a recorded refund.
- `rasinmvp-web/src/features/app/ReviewPage.jsx` submits a refund choice and refreshes the queue.
- `rasinmvp-web/src/features/app/ReviewResolutionActions.jsx` renders the original purchase picker.
- `rasinmvp-web/src/features/app/TransactionsPage.jsx` labels recorded refunds.
- `rasinmvp-web/src/features/app/types.d.ts` describes the refund response fields.
- `api/tests/Feature/VendorRefundTest.php` verifies CSV, Plaid, ambiguous matches, repeated imports and journal entries.
- `api/tests/Feature/PlaidSandboxTest.php` uses distinct item IDs in the multi-connection fixture.
- `api/tests/Feature/SupportReportTest.php` checks the saved report context independent of MySQL JSON key order.
- `api/tests/Feature/ImpersonationTest.php` verifies the paused session with application debug disabled and the tax scenario selected.
- `api/tests/Feature/FederalTaxPreviewTest.php` clears the prior identity's test session before verifying the privacy block.

### Follow-up checks

The MySQL regression passed all 230 tests it ran, including the tax-preview and paused impersonation privacy checks, support reports, the Plaid fixture, SMS and daily email. The four tests that require the refund migration ran separately in memory. Signup email verification is implemented and exercised with simulated delivery. Live delivery needs Twilio and SMTP configuration. See [account verification and notification checks](customer-notifications.md).

## What the investigation found

The benchmark used the current Laravel API, synthetic records and an in-memory database. It measures the current workflow on a controlled set of 40 pending rows. The customer's saved workspace and live AI accuracy were outside this check.

| Synthetic input | Count | Current behavior |
| --- | ---: | --- |
| United Airlines card purchases | 24 | Twelve suggestions at 96% could be bulk approved. Posting the twelve suggestions at 74% through the current high-confidence batch returned `409`. |
| Software purchases from the same merchant | 8 | All eight started in the approval preview. Saving the customer’s chosen expense account dropped all eight from the preview. The API accepted the eight in a separate explicit batch using the current revisions and saved category. |
| United Airlines credits | 4 | All four were blocked with `422` when I tried to post them to Travel, even with synthetic 98% suggestions. They created zero entries. |
| Possible overlap across accounts | 2 | The queue flagged both rows for an individual decision. |
| Purchases with an unclear purpose | 2 | Both stayed in the queue without a category suggestion. |

The standard bulk preview began at **20 eligible**. It fell to **12** after saving the corrected software category. Approving those 12 from the preview left **28 pending**. The separate API test then approved the eight corrected items together and left **20 pending**. The visible merchant group was split across the 25-row pages, with nine United purchases on page one and 15 on page two.

Pointer checks at 390px and 1440px confirmed the starting count of 20 eligible items, the nine purchase choices in the United Airlines category dialog, and the posting blocker on the refund. The temporary browser and test processes were stopped after verification.

The application preselects a suggested category regardless of confidence. The bottleneck is the next step. The bulk preview currently requires a high-confidence suggestion that agrees with the saved category, and the merchant action saves a category only for selected purchases on the current page. A customer can correct several known purchases and still face a separate approval for each one in the UI. [Review selection in React](../rasinmvp-web/src/features/app/ReviewPage.jsx) · [Review eligibility and posting](../api/app/Services/Review/CustomerReview.php)

Descriptions that explicitly say refund go to manual review in the keyword categorizer. The current approval contract carries a category and revision. It has no link to the original purchase and rejects incoming amounts against an expense. The benchmark's 98% suggestions were injected to test that boundary. The three posted original tickets remained at a combined $1,260 in Travel after the failed approvals. [Categorizer](../api/app/Services/Categorization/KeywordCategorizer.php) · [Ledger rules](../api/app/Services/Accounting/LedgerAccountResolver.php)

## Build order

1. **Make valid corrections eligible for batch confirmation.** Use the customer’s saved category in the preview and show that category, account and amount in the confirmation. Recheck the selected category, eligibility and revisions at confirmation. A stale or changed row must stop the conflicting batch before posting. This is the smallest fix because the current API already posted the eight corrected high-confidence rows together in the benchmark.
2. **Put routine work first and group across pages.** Lead with **Ready to review** and its count. Use a scannable ledger list with aligned dates, accounts and amounts. Show the proposed category, count and a visible **Review batch** action for each group, with individual rows available on expansion. On phones, open a group before showing the row details. Group compatible purchases by normalized merchant and money direction. Let the customer choose a category, uncheck exceptions, and explicitly confirm the selected rows together regardless of AI score. Keep the existing checks on postings and the thresholds for unattended auto-approval rules. Remembering a category for future purchases is optional.
3. **Add a vendor refund workflow once the posting rules are approved.** Start with same-year refunds to the original card and a verifiable link to an approved purchase. Show both lines, the original category and the remaining expense, then offer **Record refund**. Confirm ownership, source account, amount and remaining refundable balance under lock. A full refund should become a separate linked entry, with the original purchase preserved. Show candidates when several purchases could match and keep a missing, conflicting or out-of-scope match in Needs attention with a specific reason. QuickBooks uses the original expense account for card refunds. Xero connects supplier refunds to an underlying credit record that can be matched to the statement. [QuickBooks vendor refunds](https://quickbooks.intuit.com/learn-support/en-us/help-article/vendor-credits/enter-refund-vendor/L2y1KARni_US_en_US) · [Xero supplier refunds](https://central.xero.com/0/article/Process-a-customer-or-supplier-refund?userregion=true)
4. **Run the same benchmark again.** Measure how many posting confirmations and individual decisions a customer needs. Test the list and batch flow on phone and desktop with someone unfamiliar with it. Verify accounts, posted entries and retries before expanding to partial refunds, different accounts or cross-year cases. Keep transfers, card repayments and customer refunds as separate posting decisions.

## Acceptance targets

Targets below are proposed release checks for this fixture.

| Measure | Current benchmark | Proposed target |
| --- | --- | --- |
| Rows shown in the high-confidence preview after eight category corrections | 12 of 40 | 20 of 40. All eight corrected and postable rows retain their selected category. |
| Same-merchant airfare available in the first category group | 9 of 24 on page one | All 24 selectable in one group, with separate credits kept out of the purchase group. |
| Routine purchases that can be approved through groups | 12 of 32 after the corrections in the normal workflow | 32 of 32 in at most two group confirmations. The test assigns Travel to the 24 tickets and Design Tools to the eight software purchases. |
| Individual decisions on the full benchmark | Time and click count unmeasured | At most eight rows need individual decisions after routine groups. Race and error recovery are measured separately. |
| Time to approve the routine groups | Unmeasured | Proposed median of two minutes or less from opening the queue on a fresh fixture. Record phone and desktop separately. |
| First action is discoverable | Unmeasured | In first-use trials, at least three of four people find a ready batch and start it within 10 seconds. |
| Correct category suggestions and coverage for 32 routine purchases | Unmeasured. The workload used injected scores. | In a separate run with preset scores removed, propose at least 29 of 32 purchases with the labelled category selected. Record which suggestions came from saved merchant rules, built-in rules or AI, and count no-match and incorrect suggestions separately. |
| Duplicate posting, ownership mistakes or unexpected writes | Zero postings on blocked refund attempts | Zero in retry, reimport, stale-selection and cross-customer checks. A group confirmation records only the rows the customer confirmed. |

For the category-quality run, use Travel and Software as the first-pass labels and test the custom destination separately after the customer saves a merchant rule. Include refunds, transfers and ambiguous credits as negative controls. None should enter the ready-to-post purchase groups. Report AI accuracy as correct AI suggestions divided by AI suggestions returned, with counts alongside the percentage.

## Expected posting values

These are independent fixtures in USD for owner approval. Balances refer to the change caused by the example, with both sides in the same accounting period.

| Case | Expected journal and visible result |
| --- | --- |
| $420 card purchase, then a matched $420 United Airlines refund | Purchase debits Travel and credits Card Payable by $420. Refund debits Card Payable and credits Travel by $420. Net Travel expense $0, net Card Payable change $0, revenue change $0. |
| $420 card purchase, then a matched $120 partial refund | The refund entry is $120 on both sides. Net Travel expense $300 and net Card Payable increase $300. Keep as a follow-up acceptance test if partial refunds are deferred. |
| Two $420 airfare purchases with distinct references and one $420 refund | Both purchases remain separate. With a verified refund link to one purchase, Travel expense and Card Payable each increase by $420 net. |
| $420 refund with two plausible $420 purchases and no reliable link | If the customer cannot identify the original purchase, the refund remains pending with zero new entries. |
| $450 credit against a $420 purchase, or a repeated $420 refund import after posting | An excessive credit stays open for review. Reimporting the same recorded credit creates zero additional entries. |

## Decisions

The owner approved automatic recording for clear full refunds to the original card. Partial and cross-year refunds remain follow-up decisions. A’sem owns the tax treatment.

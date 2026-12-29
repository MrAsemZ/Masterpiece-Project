# Chart of Accounts follow-up

This is the next build work while the remaining [delivery phases](rasin-seven-phase-plan.md) are paused. Use the existing account hierarchy as the baseline and verify changes on isolated data. Start with the account tree, then show posting destinations, then improve archive visibility and guidance. A’sem approves any change to what can receive a posting, how balances are calculated, or how transfers and corrections are recorded.

## 1. Make the chart read like a tree

GnuCash makes the account tree the main view. QuickBooks gives subaccounts an explicit parent and supports restricting posting to subaccounts. Use those patterns with Rasin’s ledger design. [GnuCash account tree](https://code.gnucash.org/website/docs/v5/C/gnucash-manual/gui-acct-tree.html) · [QuickBooks subaccounts](https://quickbooks.intuit.com/learn-support/en-us/help-article/chart-accounts/create-subaccounts-chart-accounts-quickbooks/L7NLrY7cd_US_en_US)

1. Make the tree the main content and keep the five account types as roots. Indent child rows, draw branch guides, and give accounts with children a labeled expand button. On phones, use shallow indentation and show the full path in account details so long names remain readable.
2. Put **Add account** above the tree. Give each eligible branch an **Add subaccount** action that preselects its parent and type. Put **Move account** in the row menu, show the resulting path before saving, and keep the moved account in view afterward.
3. Search by name or code and expand the ancestors of each match. Restore the previous expansion state when search clears. Let customers expand branches with the keyboard and return focus to the relevant row after closing a dialog.
4. Label existing figures as the amount posted directly to that account and show the period where it applies. If A’sem approves totals that include subaccounts, display a separately labeled value supplied by the API. Use the same account IDs when a branch moves so recorded history remains attached.

### Build order and acceptance

1. Replace the chart’s distribution panel with a full-width directory. Put account search and the type filter above the five groups. Keep the existing reporting period and use the existing account and group amounts from the API. When the ledger is unavailable, use the directory fallback with an explicit unavailable balance.
2. Render groups and branches as nested lists with labeled disclosure buttons. Keep expansion state by type and account ID. Search by code or name, show each match within its ancestor chain, and restore the prior view when the search clears. Show the path on nested rows and cap indentation on narrow screens.
3. Reuse the account editor for **Add account**, **Add subaccount**, and existing manual-account management. Add subaccount from an active account with its type and parent preselected. Use **Move account** for an existing row. Show the destination path, including the type for a top-level destination. Keep same-type, active-parent, ownership, and cycle checks on the existing server route.
4. After a move, open its destination branch and focus the moved row’s actions. After adding a child, open its parent and return focus to the parent’s actions. A successful row action may clear search to reveal the account. Cancel and Escape restore focus and preserve the current search and expansion.
5. In isolated fixtures, create and move **Vehicle Expenses › Fuel › F-150 Fuel**, compare account IDs and activity links, test the fallback with unavailable balances, and verify read-only impersonation. Check keyboard operation, long names, and light and dark layouts at 390, 768 and 1440 px. Finish the milestone when build, lint and the browser checks pass.

## 2. Show where a purchase will be recorded

Rasin already records a supported purchase against the bank or card it came from and the active account linked to the approved category. The account hierarchy lets customers organize those destinations. The follow-up makes the destination visible before approval and traceable afterward. [Rasin accounting guide](accounting-engine-explained.md)

1. In Review Queue, show **Paid from** with the bank or card and **Record to** with the proposed or selected account path. A gas purchase could show **Vehicle Expenses › Fuel › F-150 Fuel**. Choosing that category and approving the purchase records the expense in **F-150 Fuel**. Its ancestors identify where the account sits in the tree.
2. Use the same paths in the category picker, bulk approval preview, Transactions and Rules so similar names under different parents are easy to distinguish. After approval, let the customer open the destination’s activity from the transaction.
3. Reuse the existing category-to-account mapping. When the approved category cannot resolve to a single active account, keep the item in review and ask for an available destination. Ask A’sem whether grouping-only parents should be optional. Existing postable parents stay available until that decision is made.

### Build order and acceptance

1. Check which review and history responses carry the source account, selected category and recorded account ID. Reuse those fields where available. Propose a read-only API addition if a posted destination cannot be identified from the existing response.
2. Build the breadcrumb from account IDs and parent links. Use the same formatter for the current choice, the category picker and the bulk preview. Refresh the preview when the choice changes and label unavailable destinations clearly.
3. In transaction history, use the recorded destination for the account activity link. A suggested category remains a suggestion until the current approval rules actually post the transaction.
4. Verify one synthetic bank purchase and one card purchase through the normal approval route. Compare the source and expense account IDs, date and amount across review, approval, history and account activity. Recheck a retry, a stale selection, a moved account, and a missing mapping. Any change to posting eligibility requires A’sem’s approval before implementation.

Transaction history currently receives the source `account_id` and selected category. Use the existing category mapping for the review preview. For a history link, add a read-only destination from the stored journal lines after verifying that the entry and account are unique and customer-scoped. [Transaction resource](../api/app/Http/Resources/Api/TransactionResource.php)

## 3. Hide archived accounts and help customers resolve balances

QuickBooks keeps inactive history in reports and lets customers reveal and restore inactive accounts. It also documents an automatic adjustment when making certain accounts inactive with a balance. For Rasin, make archiving a visibility and availability change. Any money movement or bookkeeping correction should be an explicit, separate action. [QuickBooks inactive accounts](https://quickbooks.intuit.com/learn-support/en-us/help-article/list-management/delete-account-chart-accounts-quickbooks-online/L0KFpdIeu_US_en_US)

1. Hide archived accounts in the default chart and offer **Show archived** and **Restore**. Remove archived accounts from new selections where supported, while keeping their activity links and historical report figures. Show which accounts were included in historical figures when they are hidden from the tree.
2. Replace the status dropdown with a guided **Archive account** action. Before confirmation, show the available ledger balance and date or period, pending transactions, active subaccounts, and rules that point to the account. Link customers to the relevant review items, child accounts or rules. Require active children to be moved or archived explicitly before archiving a parent. If a balance is unavailable, show that state and follow the approved eligibility policy.
3. For a bank account with money the customer actually moved, guide them to record or match that transfer once an approved transfer workflow exists. For a credit card, provide the corresponding payment or reconciliation path when available. Have A’sem define which asset, liability, and equity balances block archiving and what the customer can do in each case.
4. For a custom income or expense account, preserve past postings. Treat retiring it from future use separately from reclassifying a past purchase. Define how its category, active rules and pending suggestions are handled together. The current archive action covers eligible manual accounts, so custom-category and connected-account lifecycles need separate policy and API review before they can use the same flow.

### Build order and acceptance

1. Add default archived filtering and a **Show archived** control. Keep any active children visible with enough path context to find them. Preserve the matching historical account and report links. Offer Restore only on account types that already support it.
2. Add a confirmation that names the account, shows the available posted balance and period, and explains each known blocker. Identify what the API can verify about pending transactions, active children and rules. Request any missing eligibility fields before exposing actions that depend on them.
3. Review balance restrictions, rules referencing the account, and transfers, repayments or corrections with A’sem before implementing a resolution that posts or moves money. Decide separate eligibility for connected accounts and category-backed accounts.
4. Verify visibility, restore, previous report figures and historical account links. Use isolated cases for a zero balance, a remaining or unavailable balance, an active child, pending review and a matching rule. Verify that archiving and restoring by themselves create no journal entry.

The MVP uses the existing manual account scope. The archive dialog shows the posted balance when available and checks pending transactions and active direct subaccounts. Category-backed and connected accounts keep their existing controls. Rules refer to categories, so the manual accounts eligible for this dialog have no category rule references. Handling transfers or changing the destination of a posted transaction still needs a separate correction workflow.

## Verification before release

| Check | Evidence required |
| --- | --- |
| Find and manage a nested account | Create, expand, search and move `Vehicle Expenses › Fuel › F-150 Fuel`. Verify paths, focus, and layout at 390, 768 and 1440 px in both themes. |
| Approve a purchase | Confirm the Review Queue preview matches the approved transaction. In isolated fixtures, verify one balanced journal entry against the source and exact child account, no direct postings to its ancestors for that purchase, and no extra entry on retry. Cover both bank and card sources and an unavailable destination. |
| Archive and restore | Check archived visibility, past activity links and historical figures before and after. Cover a zero balance, a remaining or unavailable balance, an active child, pending review, and a rule that targets the account. Verify archiving alone creates no journal entry. |
| Record an actual movement | If the approved transfer or payment workflow is in scope, verify the movement through that workflow and check that importing the corresponding statement lines adds no second movement. |

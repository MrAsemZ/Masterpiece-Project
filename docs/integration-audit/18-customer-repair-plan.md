# Customer repair plan

17 December 2026 · [Walkthrough and evidence](17-customer-walkthrough.md)

These changes are proposed. The audit did not alter application behavior. Keep the current schema, Plaid and Stripe sandbox settings, append-only records, customer isolation, and write blocking during impersonation. Never substitute zero for an unverified total. The owner retains posting, tax calculation and protected admin endpoint decisions.

## P0 — Restore access to books and explain failures

1. Capture the dashboard and chart response status and a safe error code for the affected workspace. Compare their date ranges. Under owner supervision identify which integrity invariant failed, starting with approved transactions missing a posting, multiple postings, mismatched dates or ownership, incorrect account mapping, changed bank activity and unbalanced lines. Report counts, not raw financial data. Do not infer a missing journal from the chart message alone.
2. In DashboardPage.jsx, BooksOverview.jsx, AccountsPage.jsx and client.js, preserve actionable errors and show independently available navigation, pending counts, source accounts and review actions. Use the existing scoped accounts list for nonfinancial details where available. Display a clear unavailable state for affected figures. Never reconstruct totals in React.
3. Have the owner decide how to reconcile confirmed discrepancies. Do not edit existing entries, silently repost transactions or bypass the integrity checks.

**Acceptance.** Reproduce clean, pending-only and inconsistent fixtures. A pending-only fixture still opens the dashboard. With inconsistent data the customer can locate help, review work and identify the blocker without seeing invented balances. Verify the affected browser session after owner-approved reconciliation.

## P0 — Make automatic categorization observable and recoverable

1. In ReviewPage.jsx and the Review and Transactions resources distinguish assigned, suggested, awaiting a model, no match, temporarily unavailable, manual review and possible duplicate. Only claim processing when it is actually known. Use the existing queue or short-lived cache for progress if reliable. Unknown state stays unknown.
2. Keep merchant rules first. Queue eligible unmatched rows after successful CSV or Plaid ingestion. Add a customer-scoped retry action separate from refreshing the list, with deduplication, a rate limit, bounded retries for transient provider failures and a final check under lock. Never retry a rejected, edited, already approved or ineligible row automatically. Avoid transmitting old purchases in bulk without explicit authorization.
3. Display the proposed category, source, reason and confidence together in Review and Transactions. Keep the final choice distinct. Explain bulk exclusions, including possible duplicates, changed selections and page scope. Preserve the current explicit approval requirement. Automatic posting would require a separate product and accounting decision.

**Acceptance.** Use new fictional CSV and simulated bank records. Include a rule match, unmatched travel purchase, ambiguous transfer, repeat import and cross-source overlap. Observe queued work, source and confidence, then reload the page. Confirm no posting before approval. Exercise timeout, quota failure, invalid response, concurrent edit, unauthorized retry and suspended or impersonated session. Confirm zero duplicate jobs or postings and no stale result overwrites a decision.

## P1 — Restore customer billing visibility

Separate the local status read in BillingController.php from checkout readiness. Show the last locally confirmed subscription state and invoice history when available. Show a distinct unknown or stale state when reconciliation is unavailable. Do not equate a missing row with an active or cancelled subscription. Keep checkout and webhook signature protections in place. Show a safe setup message to the operator without exposing credentials. Do not change admin subscription logic.

**Acceptance.** Verify Profile for no local record, active, past due, cancelled and unavailable states. With the webhook secret missing, status remains readable where known and unsafe actions remain disabled. With approved sandbox configuration, verify signed confirmation, repeated and out-of-order events, cancellation and portal return. The redirect alone cannot activate a plan.

## P1 — Keep the transaction and review lists stable

Use TanStack Query's previous-page data for compatible page-only changes in TransactionsPage.jsx and ReviewPage.jsx. Keep the shell, table, pager and focus mounted. Indicate loading inline with aria-busy and the requested page. Cancel superseded requests through data.js and client.js. Never reuse another customer's data. Reset incompatible filters and block actions against stale rows. Preserve URL state and recover after errors.

**Acceptance.** Repeat Next, Previous, Back, rapid clicks, filter and sort changes at 390, 768 and 1440 pixels under delayed and failed responses. Record row count, visible page, active element and browser document. Require no blank interval, duplicate action, stale response or jump to a different purchase.

## P1 — Simplify account creation and present a useful tree

In ManualAccountRequest.php, ManualAccounts.php and AccountsPage.jsx, default the code on the server using the customer lock, reserved ranges and existing uniqueness constraint. Include inactive accounts when checking collisions. Keep optional manual entry under advanced controls. Preserve every existing code and posting. Show expandable account-type branches with account leaves, origin, status and posted activity links. Custom stored parents remain out of scope without a schema decision.

**Acceptance.** Create a bank and a card by name and type alone in an isolated workspace. Verify two concurrent creates, a duplicate manual code, archive and restore, keyboard expansion, search and links to both sides of a posted purchase. Confirm a missing balance does not hide the account.

## P1 — Make tax prerequisites visible

Before a 2026 preview, explain the date range and show the count of pending purchases in that period using the same eligibility rule as the API. Link directly to the relevant rows. Distinguish pending review, incomplete books, unsupported scenario, provider outage and no approved activity. Preserve the owner-defined calculation and eligibility rules.

**Acceptance.** Exercise pending activity inside and outside the period, a valid approved fixture, inconsistent journals, no activity and an unsupported year. Verify the link opens the correct filtered set and a resolved blocker can be retried.

## Release gate

For every change repeat the original failing customer action first. Capture the visible before and after, sanitized request status, fixture type and whether an external provider or a simulation was used. Run frontend build and lint, isolated Laravel regression tests and a final browser walkthrough. Record unresolved checks individually. A successful synthetic test cannot close a failure in the user's workspace without a corresponding retest there.

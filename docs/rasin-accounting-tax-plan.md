# Rasin accounting and US tax design

**Decision proposal for A’sem · 11 December 2026 · Tax year 2026**  
Research and backend design only. No calculation has been switched on. This is a planning aid for one simple US business scenario. Have a US tax professional review it before customer release.

**Build the books first.** The customer's approval should produce a balanced journal entry. Use that same journal for the dashboard and the tax worksheet. The two screens can honestly show different profits. A qualifying $100 business meal can cost the business $100 while reducing estimated taxable business profit by only $50. The $50 is a deduction from income, never a $50 tax credit. [IRS Schedule C instructions, line 24b](https://www.irs.gov/instructions/i1040sc)

[Implementation prompt to send to the agent](rasin-accounting-tax-handoff.md) · [Project plan](../PROJECT_PLAN.md) · [Existing API contract](user-app-endpoints.md)

### The design in one minute

| Customer question | Source of the answer |
| --- | --- |
| Where did my money go? | Plaid or CSV → category suggestion → customer approval → journal |
| Did my business make money? | Posted income − full posted expenses = book profit |
| How much of that profit enters the tax estimate? | Posted income − eligible expenses = business profit for tax |
| How much federal tax might that produce? | Regular self-employment tax + progressive income tax under the stated assumptions |
| How much have I already paid? | Federal payment records for that tax year, counted once |
| What should I pay next quarter? | Leave unanswered until Rasin can verify the additional inputs in section 5C |

For a quick walkthrough, start with the US tax map in section 2 and the worked example in section 6. For implementation, read the journal rules in section 4, the worksheet in section 5 and the release boundaries in section 7.

## 1. What Rasin does today

This is a source review. I did not inspect customer records or run the application.

| Step | Current behavior | Where to look |
| --- | --- | --- |
| Import | CSV and Plaid supply signed cents. Plaid converts provider signs once, imports settled USD rows from supported accounts and flags changed or removed approved rows as `needs_attention`. | [PlaidSync](../api/app/Services/Banking/PlaidSync.php) and [CSV reader](../api/app/Services/Import/CsvTransactionReader.php) |
| Suggest | The customer's merchant rule takes precedence. A local keyword matcher tries next. The active provider binding supports rules. No live AI tax judgment exists. | [TransactionSuggestion](../api/app/Services/Categorization/TransactionSuggestion.php) and [bindings](../api/app/Providers/AppServiceProvider.php) |
| Approve | Both single and bulk approval lock rows, save the customer's final category and call `post()` inside the database transaction. That call currently does nothing. Existing approvals may have no journal. | [CustomerReview](../api/app/Services/Review/CustomerReview.php) and [placeholder](../api/app/Services/Accounting/PlaceholderApprovalPosting.php) |
| Report | Account lists exist. Dashboard totals are unavailable, chart figures fall back to zero, and estimate readiness is hardcoded false. | [Dashboard](../api/app/Http/Controllers/Api/DashboardController.php) and [chart](../api/app/Http/Controllers/Api/ChartOfAccountsController.php) |
| Tax | The estimator returns placeholder amounts. The controller returns a null estimate without approvals in the year. A separate endpoint saves a customer's record of a payment already made. It sends no money. | [Tax placeholder](../api/app/Services/Tax/PlaceholderTaxEstimator.php), [controller](../api/app/Http/Controllers/Api/TaxController.php) and [payments](../api/app/Http/Controllers/Api/TaxPaymentController.php) |

**Today's answer to “which taxes does Rasin calculate?” is none.** Real categorization, approvals and payment records can help organize the inputs. Zero placeholders say nothing about tax owed.

## 2. US taxes in plain English

Federal, state and local governments can tax different activities. A freelancer may have several obligations at once. This is a practical map for Rasin's audience, not an exhaustive list of US taxes.

| What someone encounters | What it means | Rasin's role |
| --- | --- | --- |
| Federal individual income tax | A sole proprietor generally calculates business profit on Schedule C. That flows into their individual return with other income, deductions and credits. The rates rise in bands. | First version estimates regular federal income tax under the narrow assumptions below. [IRS self-employed guide](https://www.irs.gov/businesses/small-businesses-self-employed/self-employed-individuals-tax-center) |
| Self-employment tax (SE) | The freelancer's Social Security and Medicare contributions on qualifying net earnings. SE can be due even if the standard deduction eliminates income tax. | First version calculates regular SE using Schedule SE. [IRS Schedule SE](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) |
| Federal estimated payments | A way to pay income tax, SE and other applicable tax during the year. Paying earlier reduces the outstanding balance. It creates no third tax. | Record completed payments now. Compare them with the scenario later. Defer installment advice. [IRS estimated taxes](https://www.irs.gov/businesses/small-businesses-self-employed/estimated-taxes) |
| State and local income, sales and property taxes | Depending on location, a person or business may be taxed on income, purchases or property. Sellers may have separate collection duties. | Future jurisdiction-specific work. No blanket state percentage. [USAGov state and local taxes](https://www.usa.gov/state-taxes) and [SBA sales tax overview](https://www.sba.gov/counseling/grow-your-business/) |
| Payroll, business entity and excise taxes | Employers have withholding and employment obligations. The business structure determines the return. Certain goods or activities have special taxes. | Payroll, partnerships, S corporations, C corporations and excise calculations are outside this version. [IRS business taxes](https://www.irs.gov/businesses/business-taxes) and [business structures](https://www.irs.gov/businesses/small-businesses-self-employed/business-structures) |
| Investment and other individual tax rules | Capital gains can use different rates. Some people also face alternative minimum tax or Additional Medicare Tax. Estate and gift taxes are separate topics. | Outside this version. [Capital gains](https://www.irs.gov/taxtopics/tc409), [AMT](https://www.irs.gov/taxtopics/tc556), [Additional Medicare](https://www.irs.gov/taxtopics/tc560) and [estate and gift taxes](https://www.irs.gov/businesses/small-businesses-self-employed/estate-and-gift-taxes) |

### The first supported scenario

Use the **2026 calendar year, USD, one US cash-basis service business, one single filer**. Assume a full-year US resident taxpayer, under 65, not blind or claimable as a dependent, eligible for the regular standard deduction and subject to ordinary SE rules. Cover a sole proprietor or an individually owned single-member LLC taxed the same way. An LLC name alone proves nothing about its election. [IRS single-member LLC guidance](https://www.irs.gov/businesses/small-businesses-self-employed/single-member-limited-liability-companies)

Model only this business. Assume no other income, wages, withholding, dependents, credits, itemized or additional deductions, prior losses, capital transactions, inventory, special SE methods or other taxes. Show the result **before the qualified business income deduction (QBI) and credits**. A real return can differ materially in either direction. Someone with a day job can already have used part of the Social Security limit and lower income tax bands.

The first result answers **“What would the regular federal taxes look like if my approved activity so far were the entire year's activity?”** It applies annual rules once. It does not predict future income. A January snapshot can seriously understate a full year. Never present this as a filing result, a payment due, a refund, or money already saved. The existing profile only specifies a tax year, single filing status and US federal jurisdiction. These are product assumptions, not verified personal facts.

## 3. What the AI should do

**Suggest a bookkeeping category, give a reason and let the customer decide.** A merchant match, even a saved one, cannot prove the business purpose, business-use portion or eligibility for a deduction. The model never writes an entry, chooses tax rates, sets a deductible percentage, marks a category reviewed, or records a payment. A bulk action still requires a customer decision and the same posting checks as an individual approval.

1. Keep the merchant rule first. Keep the local keyword matcher available. A future model may receive only date, description, merchant and signed amount under the project plan. Keep account IDs, identity, unrelated history and payment records out. No external call is needed for the accounting work.
2. Validate any suggestion against active system categories and the customer's own categories. Unknown or ambiguous transactions stay for review. Preserve the suggestion, reason, source and final category separately so accuracy still measures the customer's decision.
3. Transaction approval establishes the book entry. Category confirmation establishes the current percentage for a potential tax deduction. Neither verifies a receipt. An unreviewed expense always contributes **zero** to deductions, including one with a stale nonzero percentage. AI-created expenses start at 0% and unreviewed. Excluded kinds stay at zero. Approved income still counts, regardless of an expense percentage. [Category model](../api/app/Models/Category.php) and [confirmation](../api/app/Http/Controllers/Api/CategoryController.php)
4. A future assistant may explain the actual calculation and link back to contributing transactions, dates, percentages and missing evidence. It should report unavailable data as unavailable and leave all arithmetic to the backend.

### The 18 existing categories

These are **review prompts** for the [current seed list](../api/database/seeders/CategorySeeder.php). The mapping is for estimation and later reconciliation. Several names span more than one tax line. The [2026 Schedule C](https://www.irs.gov/pub/irs-pdf/f1040sc.pdf) and [instructions](https://www.irs.gov/instructions/i1040sc) determine which facts matter.

| Category | How to review it |
| --- | --- |
| Service income | Confirm actual client receipts. Use gross receipts, generally line 1. |
| Other business income | Distinguish business receipts from other income, transfers and loans. Lines 1 and 6 have different meanings. |
| Software & subscriptions | Current business subscriptions can be operating costs. Capitalized software requires separate review. |
| Advertising | Business promotion, generally line 8. |
| Contract labor | Independent contractor work, generally line 11. Worker classification and information reporting are separate. |
| Office expense | Routine office costs, generally line 18. Separate durable assets. |
| Rent / lease | Identify equipment versus other business property, lines 20a and 20b. Home office needs its own method. |
| Travel | Qualifying business travel, line 24a. Separate meals and personal portions. |
| Meals | Generally 50% for qualifying meals, line 24b. A coffee shop name alone is insufficient. Keep the purpose, business contact and receipt. Entertainment and exceptions require review. |
| Bank & processing fees | Confirm business fees and reconcile gross sales against net payouts. Avoid counting the same fee twice. |
| Insurance | Ordinary business coverage, generally line 15. Owner health coverage needs different treatment. |
| Utilities | Business utilities, line 25. Shared home or phone costs need allocation. |
| Supplies | Operating supplies, generally line 22. Separate inventory and equipment. |
| Education & training | Check purpose and connection to the existing business. Escalate uncertain cases. |
| Professional services | Business legal and accounting fees, generally line 17. Separate personal work. |
| Vehicle expense | Hold for mileage or actual-cost review and business-use evidence. The seeded 100% cannot establish eligibility. |
| Owner's draw | Movement of owner equity. No business profit or deduction effect. |
| Income tax payment | For the modeled owner's personal income taxes paid from the business, debit equity. Only a separate confirmed federal payment record offsets estimated tax. |

A $970 payout could represent $1,000 of client sales less a $30 processor fee. Verify the split against a settlement report or equivalent records. A later supported posting would debit bank $970 and fees $30, then credit sales $1,000. Never invent the fee, add both the payout and gross sale, or treat Rasin's own subscription billing as a customer's sales feed. [IRS Form 1099-K reconciliation](https://www.irs.gov/businesses/what-to-do-with-form-1099-k)

Keep receipts, invoices, business purposes and supporting records. A transaction description is a clue. It cannot establish every tax fact. The current review form cannot capture all of this evidence, so the first preview needs explicit assumptions. [IRS Publication 583, supporting documents](https://www.irs.gov/publications/p583)

## 4. How the books should work

Use [ApprovalPosting](../api/app/Services/Accounting/ApprovalPosting.php) for posting, dashboard and chart reads. Keep a shared journal reader and a separate expense treatment policy. The existing tables are sufficient for simple two-line entries. The [registration action](../api/app/Actions/Fortify/CreateNewUser.php) creates checking 1000, credit card 2000, equity 3000 and customer-specific accounts for coded system categories. Custom income and expense categories create their own accounts. Plaid uses additional accounts. [IRS Publication 583, double-entry records](https://www.irs.gov/publications/p583)

### Posting sequence

1. Reuse the transaction and row lock in `CustomerReview`. For any separate retry, acquire the same source lock before checking existing entries. Always reload the persisted source and final choice inside that lock. Scope the transaction, source account, counter-account, category and journal to the same customer. Public requests for another customer's IDs stay 404. Keep admin and impersonation restrictions.
2. Require a nonzero signed amount, an eligible source asset or liability and an active visible category. Resolve an income or expense counter-account by owner, category ID and matching type. Require exactly one active match. For the two known system exclusions use the owner's verified equity account 3000. Match the seeded exclusion identity explicitly, never a lookalike custom label. The schema has no stable exclusion code. Fail safely if identity or mapping is ambiguous.
3. Use `transacted_at` for `posted_at`, independent of import or approval date. Treat the bank date as a working cash-basis approximation. Flag year-end differences for review because income can become available before the bank posts it. [IRS Publication 334, constructive receipt](https://www.irs.gov/publications/p334)
4. A positive signed amount **debits the source**. A negative one **credits the source**. Put the opposite side on the counter-account. Use absolute integer cents. A credit increases a card liability and reduces bank cash. Never invert Plaid a second time. The category determines the economics. The sign determines the sides.
5. Append one entry linked to the transaction and exactly two different account lines for the simple case. Each line has one positive side and one zero side. Validate positive equal debit and credit totals before commit. Use observed Eloquent writes. A changed transaction, changed suggestion, new entry and two new lines ordinarily produce five model audit rows. Count only actual changes. Do not add a second manual log for any of them.
6. Any failed write rolls back status, suggestion, entry, lines and audit together. A repeat HTTP approval stays 409. For an internal posting retry, an identical complete entry is a no-op. A partial, different or duplicated entry is an integrity conflict. The schema permits multiple entries per transaction, so this protection relies on all writers using that same lock. No new index or migration is authorized.
7. For bulk approval lock source IDs in stable order. Preserve existing skipped IDs and threshold behavior. Skip known unsupported classifications before mutation. Fail and roll back the whole batch on unexpected write failures or damaged mappings. Keep a clear 422 for an unsupported single classification and 409 for conflicting state. Do not mark an unsupported transaction approved.

| Customer-confirmed event | Debit | Credit | Profit effect |
| --- | --- | --- | --- |
| Client pays into checking | Bank | Service income | Increases |
| Paid operating cost | Expense | Bank | Decreases by full cost |
| Business purchase on a card | Expense | Card liability | Decreases once |
| Owner withdrawal or personal estimated income tax from checking | Owner equity | Bank | None |
| Verified vendor refund for a current-year purchase, later matching feature | Bank or card liability | Original expense | Reverses cost and related deduction |
| Verified customer refund, later matching feature | Original income or returns | Bank | Reduces receipts |
| Matched payment from bank to business card, later transfer feature | Card liability | Bank | None |

**Keep unresolved cases pending.** The current approval payload contains a category ID, with no transfer pair, refund link, split or per-row business-use evidence. Never infer a transfer or refund solely from a sign or merchant. Defer opposite-direction income and expense rows, card repayments, internal transfers, loan principal, ambiguous combined payouts, asset purchases requiring capitalization and arbitrary custom exclusions until the right treatment is available. A future paired transfer must consume both feeds once. Cross-year recoveries need separate review. [IRS Publication 334, returns and recoveries](https://www.irs.gov/publications/p334)

The API can detect some mismatches, such as a positive credit assigned to an expense. It cannot distinguish every transfer from a client receipt. The first release depends on accurate customer choices. A later review screen should let the user identify exceptions directly, link both sides, and show why a transaction cannot yet be posted.

### Read once, reconcile everywhere

- Build one owner-scoped read model from journal lines, entries and accounts. Count distinct source transactions, never joined lines. Validate source ownership and approval, account ownership, entry date, amounts and mapping. Keep historical lines even for later inactive accounts. Reads create no rows.
- Calculate annual income as credits less debits and expenses as debits less credits. **Book profit = income − full book expenses.** Sum monthly profit in `YYYY-MM` order for the same calendar period. Emit zero for elapsed months without postings when there is activity. Omit future months. Use a fixed business date supplied to tests and one documented time zone across routes.
- For a completed year include January 1 through December 31. For an open year stop at the business date. Keep the existing full-year period labels. Assets use cumulative debits less credits through the cut-off. Liabilities and equity use cumulative credits less debits. Income and expense groups cover the selected year only. Without opening balances these balance-sheet accounts show recorded movements since tracking began. Never describe them as verified bank balances. Reconcile the full trial balance including cumulative earnings, without inventing closing entries.
- Group totals must equal their accounts. Dashboard revenue, expenses and monthly sums must reconcile with the chart. Tax uses the **income or expense side once**, never both sides. Changing a tax percentage must leave the book totals unchanged.
- **Handling history is a release requirement.** Approvals made while posting was a stub can lack entries. Check the complete requested history, including earlier years for cumulative balances. If coverage is incomplete or inconsistent, withhold affected totals. Never silently add raw approvals to posted lines or return a misleading zero. A future owner-approved repair would preview counts, validate mappings, post only missing entries under lock, reconcile and rerun with zero changes. Do not run it in this task.
- A Plaid correction marked `needs_attention` keeps the original posted lines intact. Hold affected estimates and identify the reconciliation issue. A later correction must append a linked reversal and replacement under a separate design. No edits to posted lines, automatic undo, or silent removal. Flag possible CSV and Plaid overlap for review. Fingerprints within one account cannot prove the same purchase was not imported elsewhere.

### Book expenses versus tax deductions

For a qualifying expense calculate the signed deduction from the **net posted expense for that category and tax year**, applying the approved percentage once. Group before rounding. Refunded costs, when supported, reduce the original category. An unreviewed or excluded category contributes zero regardless of stored percentage. Validate the range 0–100. Never apply a deductible percentage to income.

For this scenario assume ordinary, necessary, current business costs, business-only use and documentation for supported categories. Cap qualifying ordinary meals at 50% with no second 50% reduction. Use lower confirmed percentages when applicable. The percentage is the final eligible fraction of a book business expense, not a substitute for separating personal spending. Hold vehicle costs and known ambiguous cases for review. For missing eligibility facts, identify the assumption explicitly or withhold the estimate. A system category marked reviewed says nothing about a particular purchase. [Schedule C expense rules](https://www.irs.gov/instructions/i1040sc)

With today's schema, a later confirmation changes the **current estimate** for earlier posted expenses in that category, including previous open calculations. Journal lines never change. There are no historical tax-policy snapshots. Retain year-specific rule versions in code and plan snapshots before offering locked or filed years.

## 5. The 2026 federal worksheet

These are **scenario calculations**, using the regular method for a single filer. Keep a reviewed rule set for each supported tax year in ordinary PHP classes. Convert source dollars to cents exactly once. Never fetch new rates at request time or apply a nearby year's numbers. Links to IRS forms may later point to a newer edition. Record the year, source, revision and worksheet line in the implementation guide.

### A. From the books to taxes

| Step | Calculation | Why |
| --- | --- | --- |
| 1. Business profit for tax | `P = net business receipts − eligible expenses` | Preserve a signed loss. This is the simplified Schedule C result. The standard deduction belongs later. |
| 2. SE earnings | `E = round(max(0, P) × 9,235 / 10,000)` | The regular Schedule SE calculation starts with 92.35% of positive profit. |
| 3. Threshold | When `E < $400`, set regular SE and its adjustment to zero and skip to step 6. Otherwise use all of E for step 4. | Test annual net SE earnings once. Crossing the threshold makes the full base subject to the ordinary rules. |
| 4. Regular SE | Social Security = `round(min(E, $184,500) × 12.4%)`. Medicare = `round(E × 2.9%)`. Add the components. | With no wages only Social Security has this ceiling. Normal Medicare continues above it. |
| 5. Adjustment | `H = round(regular SE × 50%)` | Reduces income for income tax. It never reduces Schedule C profit, SE earnings or the actual SE charge. |
| 6. Taxable income before QBI | `T = max(0, P − H − $16,100)` | Use the ordinary single standard deduction once under the scenario assumptions. |
| 7. Regular income tax | Apply the table below to T, then round the combined tax. | Only the portion in a band gets that band's rate. |
| 8. Total in this model | `regular SE + regular income tax` | Before QBI, credits and other unmodeled items. |
| 9. Remaining in this model | `max(0, total − eligible recorded payments)` | An excess does not establish a refund. Keep the full recorded amount visible. |

Sources for steps 1–5 are [2026 Schedule C, line 31](https://www.irs.gov/pub/irs-pdf/f1040sc.pdf), [2026 Schedule SE, lines 4a–13](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) and the [SSA contribution base](https://www.ssa.gov/oact/cola/cbb.html). Steps 6–9 use [2026 Form 1040-ES, pages 2, 9, 10 and 12](https://www.irs.gov/pub/irs-pdf/f1040es.pdf). The payment balance is a product calculation.

**Upper boundary.** For this no-wage single scenario, if E exceeds $200,000, withhold the combined estimate as unsupported. A separate 0.9% Additional Medicare Tax can apply above that threshold. Future support needs wage coordination, a separate amount in the contract and no half-SE adjustment for that additional tax. Test the regular SE component independently even above this boundary. [IRS Topic 560](https://www.irs.gov/taxtopics/tc560)

### B. Single filer marginal rates

| Portion of 2026 taxable income in dollars | Rate |
| --- | ---: |
| First $12,400 | 10% |
| Above $12,400 through $50,400 | 12% |
| Above $50,400 through $105,700 | 22% |
| Above $105,700 through $201,775 | 24% |
| Above $201,775 through $256,225 | 32% |
| Above $256,225 through $640,600 | 35% |
| Above $640,600 | 37% |

Use the entire schedule for the rate function even though the first combined scenario covers a narrower range. [IRS Revenue Procedure 2025-32, section 4.01, table 3](https://www.irs.gov/pub/irs-drop/rp-25-32.pdf)

**Precision policy for the estimate.** Money is integer cents. Use integer ratios with checked limits. Round to the nearest cent with ties away from zero at each named round step, once per category for eligible expenses and once after summing the income tax bands. Guard sums, multiplication and absolute values against overflow before operating. Preserve JSON-safe integers. Never use binary floats for ledger or tax arithmetic. This is a reproducible product policy. Filing software and IRS whole-dollar tables can differ.

### C. Payments and dates

Count each applicable customer payment record once by `tax_year`, with `paid_on` through the calculation date. A January 2027 payment explicitly for 2026 belongs to 2026. A 2027 payment for 2027 does not. The payment date cut-off can be after December 31 even though the books stop on December 31. Never count a future-dated record as paid. Keep payment lists visible. Never double count an imported bank payment. The table has no jurisdiction, verification or link to a bank row. Only model records the customer identifies as federal payments for that year. Distinct identical amounts on the same day may be legitimate. Flag suspected duplicates for confirmation rather than silently merging them.

The ordinary 2026 dates for calendar-year individuals are **April 15, June 15, September 15, 2026 and January 15, 2027**. Exceptions and relief can change them. The general rule looks for both an expected balance of at least $1,000 after withholding and refundable credits, and withholding plus refundable credits below the smaller of 90% of current-year tax or 100% of qualifying prior-year tax. The prior return normally covers 12 months. For a single taxpayer with prior-year adjusted gross income **over** $150,000, the prior-year factor generally becomes 110%. Special rules include no prior liability, farming, fishing and uneven income. [2026 Form 1040-ES, pages 1 and 5](https://www.irs.gov/pub/irs-pdf/f1040es.pdf) and [IRS Publication 505](https://www.irs.gov/publications/p505)

**Keep `next_payment`, `next_tax_payment` and `tax_set_aside_cents` null.** Rasin cannot determine a required installment from approved business entries alone. Dividing the result by four can mislead. A payment target and cash actually reserved are different measures.

### D. QBI belongs in the next tax milestone

Eligible owners may get a qualified business income deduction. The basic calculation can be up to 20% and is subject to taxable-income limits and other adjustments. For 2026 a $400 minimum deduction may apply with at least $1,000 of qualifying active business income under the statutory rules. Material participation, business eligibility, losses, other income and limits matter. Never subtract a flat 20% of bank deposits or use QBI to reduce regular SE. Omitting QBI can materially overstate income tax for an eligible owner. Clearly label that omission. [26 USC §199A](https://uscode.house.gov/us/usc/119-118/t26/s199A/), [IRS 2026 changes](https://www.irs.gov/pub/irs-pdf/f1040es.pdf) and [Form 8995 instructions for the general mechanism](https://www.irs.gov/instructions/i8995)

## 6. Worked example and test fixture

**Synthetic 2026 example in USD.** Assume all six transactions are approved, posted to checking, all payments have occurred by the calculation date and all operating expenses meet the scenario assumptions. The meal total represents qualifying business meals. The bank tax payment and the manually recorded federal payment represent the same money.

| Source transaction | Signed amount | Book expense | Estimated deduction |
| --- | ---: | ---: | ---: |
| Client receipts | +$60,000 | — | — |
| Qualifying current operating expenses | −$9,500 | $9,500 | $9,500 |
| Qualifying meals | −$1,000 | $1,000 | $500 |
| Custom business expense awaiting category confirmation | −$500 | $500 | $0 |
| Owner's draw | −$2,000 | — | — |
| Personal federal estimated tax paid from checking | −$3,000 | — | — |
| **Totals** | **+$44,000** | **$11,000** | **$10,000** |

**Cash movement is $44,000. Book profit is $49,000. Business profit for tax is $50,000.** Cash also reflects the withdrawal and tax payment. The tax worksheet adds back the ineligible half of meals and the unreviewed expense. Each entry balances and the six entries total $76,000 of debits and $76,000 of credits.

| Calculation | Amount |
| --- | ---: |
| SE earnings from $50,000 × 92.35% | $46,175.00 |
| Social Security + Medicare | $5,725.70 + $1,339.08 |
| Regular SE | $7,064.78 |
| Deductible half of regular SE | $3,532.39 |
| Taxable income from $50,000 − $3,532.39 − $16,100 | $30,367.61 |
| Income tax from $12,400 × 10% plus $17,967.61 × 12% | $3,396.11 |
| **Estimated federal total before QBI and credits** | **$10,460.89** |
| One separately recorded payment | $3,000.00 |
| **Remaining in this scenario** | **$7,460.89** |

If the custom expense later qualifies and is confirmed at 100%, book profit stays $49,000 and the new tax profit becomes $49,500. A real estimate must be recomputed from the new tax profit. Never subtract $500 directly from tax.

## 7. Backend boundaries and delivery order

### First deliverable — reliable books

Replace the no-op implementation behind [ApprovalPosting](../api/app/Services/Accounting/ApprovalPosting.php). Reuse the two existing review routes and [AppServiceProvider](../api/app/Providers/AppServiceProvider.php). Separate posting, journal queries and tax eligibility into small services. Have dashboard and chart consume the same reporting period and journal checks. Use [the React response definitions](../rasinmvp-web/src/features/app/types.d.ts) as a read-only reference.

| Existing contract | Proposed semantics |
| --- | --- |
| `POST /api/review-queue/{transaction}/approve` and `POST /api/review-queue/approve-bulk` | Preserve successful JSON, customer isolation, final category, thresholds and skipped IDs. Add balanced posting atomically. |
| `GET /api/dashboard?year=2026` | Preserve onboarding, queue count and account-wide new/active state. For the selected year provide book totals and monthly series, or null totals and an empty series with no posted activity. A real zero is valid with activity. |
| `GET /api/chart-of-accounts?year=2026` | Return the real owner accounts, balances, group totals, revenue and full expenses. Leave `deductible_expenses_cents` null when no supported tax calculation is available. |
| `GET /api/tax-estimate?year=2026` | Preserve profile, payment list, `is_placeholder` and nullable estimate. Do not replace the default customer experience with an undisclosed scenario. |
| `GET /api/tax-payments` and `POST /api/tax-payments` | Preserve the record-only behavior. Do not create a payment from an imported transaction or a journal entry from a manual record. |

**Integrity errors.** For approved sources missing journal coverage, broken mappings or a flagged correction that the current screen cannot explain, propose a clear 409 on affected financial reads. Use the standard error format. Never let the chart's current zero fallback mask that problem. Unaffected payment history remains available. Keep pending items out of posted reports. Report the count pending and distinguish incomplete tax inputs from a genuine zero.

### Second deliverable — testable tax preview, separate release decision

Implement [TaxEstimator](../api/app/Services/Tax/TaxEstimator.php) with a pure 2026 calculator and a customer-scoped adapter. Reuse the journal reader and eligible expense policy. Keep one consistent snapshot of the payment list and the sum. Avoid two separate queries that can disagree during a payment write. Keep the existing signature. Select a scenario at the HTTP boundary, never by reading global request state inside the calculator.

**Proposed API option requiring owner approval.** Support `scenario=single_business_2026` on the three financial GET routes for an explicit preview. Keep default callers on normal books and the current labeled tax placeholder until the assumptions can be presented. The preview assumes the facts in sections 2–5, including that all recorded payments are confirmed federal amounts, approved operating costs are eligible as described and meals qualify. It verifies none of these facts. Never switch it on silently or put private tax data in a URL. If the contract extension is declined, test the real tax service directly and keep the public tax binding unchanged.

- Reject unknown scenarios or unsupported preview years with 422. Ordinary year selection for the books and payment history continues to work. Keep `estimate: null` when there is no approved business activity. Exclusion-only postings do not establish taxable activity. For preview conflicts such as unresolved review items in the period, `needs_attention`, incomplete postings, unsupported vehicle treatment, or earnings above the supported limit, return a clear reason and no personalized figure. Keep valid book reports available where only tax is blocked.
- For a computed preview, return `is_placeholder: false`. Use all covered approved source IDs in the period for `approved_transaction_count`, including the two equity movements in the example. Use tax profit for `net_business_profit_cents` and book profit for dashboard `net_profit_cents`. Populate all remaining monetary fields from section 5. Keep the chart's eligible expense amount identical to the worksheet. Only a usable estimate makes `onboarding.estimate_ready` true.
- Keep the estimated-tax form figures separate from the dashboard. Preview results are for explicit scenario requests and tests. Do not claim this implements filing, payment submission, an annual forecast or a safe-harbor check.
- Before customer release, get a tax professional's review and approval for the input flow and disclosures. The current [Help page](../rasinmvp-web/src/features/app/HelpPage.jsx) describes net profit using deductible costs and simplifies SE to one rate. The [Tax page](../rasinmvp-web/src/features/app/TaxPage.jsx) treats a missing result as first use and labels the balance “Still to pay”. Revise those in a separate frontend task. Provide an as-of date, assumptions, omitted items, incomplete review count and clear reasons for unavailable figures.

### Later work, in order

1. **Reconciliation and evidence.** Resolve CSV overlap, transfers, credit card payments, refunds, mixed use, vehicle method, receipts, processor splits, opening balances and prior approvals. Add reversible corrections, stable classification identifiers and historical snapshots only after the owner approves a data design.
2. **More accurate federal estimates.** Collect confirmed tax facts, payment type and tax year, then add QBI, W-2 income, wage coordination, Additional Medicare, withholding, filing statuses, dependents, credits, health insurance, retirement, home office, equipment, depreciation and loss handling. Validate each supported tax year independently.
3. **Payment planning.** Gather prior-year tax and adjusted gross income, projected full-year activity, timing of payments, withholding and refundable credits. Account for exceptions and uneven income. Show estimates, recorded payments and cash reserves separately.
4. **Wider coverage.** Add state-specific rules one jurisdiction at a time. Evaluate payroll, sales-tax collection, other business structures and filing integrations as separate products. Live AI can improve suggestions and explanations without changing any formula.

### Release evidence

Run the worked example as an integration test from approval through all three financial reads. Independently compare the tax math against official worksheets. Test at thresholds and across year boundaries, simulate concurrent and failed approvals, and prove that the same journal drives all reports. Confirm customer isolation, read-only impersonation and audit counts. The [handoff](rasin-accounting-tax-handoff.md) specifies the acceptance tests. No live database work, migration or customer rollout is part of this design.

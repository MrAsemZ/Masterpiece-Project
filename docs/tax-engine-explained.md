# Rasin tax engine explained

Milestone B implements an opt-in 2026 US federal scenario for a single filer. The six-transaction example shows the distinction between what the business earned, what this scenario treats as deductible, and what has already been recorded as paid.

## From a posting to an estimate

```mermaid
flowchart LR
    Approvals[Customer approvals] --> Journal[Posted journal]
    Journal --> Verify[Verify dates and ownership]
    Verify --> Income[Income lines]
    Verify --> Costs[Net expense by category]
    Costs --> Policy[Apply the reviewed percentage]
    Income --> Profit[Business profit for tax]
    Policy --> Profit
    Profit --> Tax[2026 federal calculator]
    Payments[Recorded payments for 2026] --> Tax
    Tax --> Preview[Explicit API preview]
```

| File | Purpose |
| --- | --- |
| [VerifiedLedgerReader.php](../api/app/Services/Accounting/VerifiedLedgerReader.php) | Checks coverage in both directions and yields accepted journal entries in batches. Book reports and the estimator use this reader. |
| [FederalTaxEstimator.php](../api/app/Services/Tax/FederalTaxEstimator.php) | Reads the customer's ledger, final category settings and payment records in one database transaction. Counts one source per posting and includes only the operating side in money totals. |
| [DeductibleExpensePolicy.php](../api/app/Services/Tax/DeductibleExpensePolicy.php) | Applies one approved percentage to the year's net expense in each category. |
| [FederalTaxCalculator2026.php](../api/app/Services/Tax/FederalTaxCalculator2026.php) | Calculates regular self-employment and income tax from integer inputs. |
| [TaxArithmetic.php](../api/app/Services/Tax/TaxArithmetic.php) | Guards exact cents and implements signed ratio rounding. |
| [FinancialReportRequest.php](../api/app/Http/Requests/Api/FinancialReportRequest.php) | Validates the explicit scenario and tax year on the three report endpoints. |

## What the scenario assumes

The scenario models one cash-basis service business for a full-year US resident single filer under 65. It assumes the filer qualifies for the regular single standard deduction, has no wages or other income, and has no withholding, dependents, credits, itemized deductions or special self-employment rules. Supported business costs are assumed to meet the applicable business-use and documentation rules. A category choice or AI suggestion does not verify eligibility.

The modeled total covers ordinary federal income tax and regular self-employment tax **before QBI and credits**. State and local taxes, AMT, Additional Medicare Tax, other deductions and installments need separate work. The code applies yearly rules to activity through the selected cut-off. It is a scenario, without an income forecast or a filing calculation. A US tax professional should review the eligibility assumptions and disclosure before a customer rollout.

## Book profit and tax profit

Book profit uses the whole expense. Tax profit in this scenario uses the eligible portion. The estimator groups the verified expense-side debit minus credit by the final category before rounding. The source account line represents the same movement. Counting it too would count each transaction twice.

An unreviewed category contributes zero to eligible expenses, even with a stale stored rate. The two system exclusions post to equity in Milestone A. They are neither income nor expense lines. Qualifying ordinary meals in this scenario use the lower of their reviewed percentage and 50%. The Meal policy identifies the global category by its existing system account code 5600. It holds vehicle expenses under global code 6300 for separate review. Unsupported movements that cannot be posted in Milestone A remain pending. [IRS Schedule C instructions, line 24b](https://www.irs.gov/instructions/i1040sc)

```php
$percent = $systemCode === '5600' ? min($percent, 50) : $percent;

return TaxArithmetic::fraction($netExpenseCents, $percent, 100);
```

Two one-cent meals net to two cents before applying 50%. Their combined deduction is one cent. Confirming an existing category can change the tax result for earlier approved expenses while the journal and book reports retain their original figures. Category settings are read at estimate time.

## The 2026 calculation

| Step | Calculation | Official reference |
| --- | --- | --- |
| Business profit for tax | Posted business receipts less eligible expenses. Preserve a negative profit as a loss. | [2026 Schedule C, line 31](https://www.irs.gov/pub/irs-pdf/f1040sc.pdf) |
| Net self-employment earnings | Multiply positive profit by 9,235 / 10,000 and round to cents. Use zero earnings for a loss. | [2026 Schedule SE, lines 4a–4c](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) |
| Threshold | Earnings below $400 yield zero regular SE tax. At $400, apply the rates to the applicable base. | [2026 Schedule SE, line 4c](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) |
| Social Security and regular Medicare | Round 12.4% of earnings capped at $184,500. Round 2.9% of all earnings. Add the two amounts. The scenario assumes zero wages. | [2026 Schedule SE, lines 7–12](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) · [SSA 2026 contribution base](https://www.ssa.gov/oact/cola/cbb.html) |
| Supported limit | Withhold the combined preview when modeled SE earnings exceed $200,000 under the no-wages scenario. | [IRS Additional Medicare Tax](https://www.irs.gov/taxtopics/tc560) |
| Half-SE adjustment | Round one half of regular SE tax. The adjustment reduces income for income tax. | [2026 Schedule SE, line 13](https://www.irs.gov/pub/irs-pdf/f1040sse.pdf) |
| Taxable income | Subtract the adjustment and the $16,100 single standard deduction from tax profit. Floor taxable income at zero. | [2026 Form 1040-ES, standard deduction and worksheet](https://www.irs.gov/pub/irs-pdf/f1040es.pdf) |
| Federal income tax | Apply each rate to its slice and round once after adding the slices. | [IRS Rev. Proc. 2025-32, section 4.01, Table 3](https://www.irs.gov/pub/irs-drop/rp-25-32.pdf) |
| Total and remainder | Add regular SE tax and federal income tax. Subtract eligible recorded payments and floor the remainder at zero. | Rasin scenario calculation |

| Single taxable income portion | Rate |
| --- | ---: |
| Through $12,400 | 10% |
| Above $12,400 through $50,400 | 12% |
| Above $50,400 through $105,700 | 22% |
| Above $105,700 through $201,775 | 24% |
| Above $201,775 through $256,225 | 32% |
| Above $256,225 through $640,600 | 35% |
| Above $640,600 | 37% |

The bracket calculator accumulates exact hundredths of a cent. Its loop advances to the next band only after using the current slice.

```php
$slice = $upper === null ? $remaining : min($remaining, $upper - $lower);
$hundredthsOfCent += $slice * $percent;
$remaining -= $slice;
```

The cents limit is 9,007,199,254,740,991, the largest exact JSON integer this application uses. TaxArithmetic bounds inputs before addition. Its fraction function splits the quotient and remainder before multiplying to avoid a large intermediate product. At the documented calculation steps it rounds to the nearest cent with ties away from zero. IRS filing worksheets using whole-dollar amounts or tax tables can produce different amounts.

## Six-transaction walkthrough

The integration test posts $60,000 of income, $9,500 of operating costs, $1,000 of qualifying meals, a $500 expense with an unreviewed category, a $2,000 owner's draw and a $3,000 personal federal tax payment. The last two movements post to equity. The same $3,000 is entered separately as a recorded tax payment.

| Result | Dollars | Cents |
| --- | ---: | ---: |
| Book expenses | $11,000.00 | 1,100,000 |
| Book profit | $49,000.00 | 4,900,000 |
| Eligible expenses, $9,500 plus $500 of meals | $10,000.00 | 1,000,000 |
| Business profit for tax | $50,000.00 | 5,000,000 |
| Net SE earnings | $46,175.00 | 4,617,500 |
| Social Security | $5,725.70 | 572,570 |
| Regular Medicare | $1,339.08 | 133,908 |
| Regular SE tax | $7,064.78 | 706,478 |
| Half-SE adjustment | $3,532.39 | 353,239 |
| Standard deduction | $16,100.00 | 1,610,000 |
| Taxable income | $30,367.61 | 3,036,761 |
| Federal income tax | $3,396.11 | 339,611 |
| Modeled total | $10,460.89 | 1,046,089 |
| Recorded payment credit | $3,000.00 | 300,000 |
| Remainder | $7,460.89 | 746,089 |

The income tax line is 10% of the first $12,400 plus 12% of the next $17,967.61. The tax payment line in the journal does not create a second $3,000 credit. Confirming the $500 expense at 100% increases eligible expenses to $10,500 and brings tax profit to $49,500. The modeled total falls to $10,334.47 and the remainder to $7,334.47. Book profit stays $49,000.

## Dates, payments and readiness

- Ledger activity runs from January 1 through December 31 or today in UTC, whichever comes earlier. Only verified operating activity can produce a result. An empty or equity-only period returns a null estimate. A loss or a genuine break-even period returns a calculated result.
- A pending item on or before the cut-off, missing or mismatched journal history, an unresolved feed correction, an unsupported vehicle cost or an amount outside the supported range stops the preview. Removed items that were never posted and future in-period items stay out of the calculation.
- Payments are loaded once by customer and assigned tax year. An eligible positive record dated on or before the estimate day counts once. For example, a January 2027 payment assigned to 2026 can count toward 2026. A future-dated record remains visible in history. Records with equal dates and amounts can be separate payments. The credited sum assumes the payments were made to the federal government and assigned correctly. A remainder of zero is not confirmation of a refund.

## API examples

Supply the query parameters on an authenticated request.

```text
GET /api/tax-estimate?year=2026&scenario=single_business_2026
GET /api/dashboard?year=2026&scenario=single_business_2026
GET /api/chart-of-accounts?year=2026&scenario=single_business_2026
```

| Request | Result |
| --- | --- |
| Tax Estimate preview | Existing response shape with is_placeholder false. An available estimate uses business profit for tax. |
| Dashboard preview | Same book profit and monthly figures. onboarding.estimate_ready indicates whether the scenario produced an estimate. |
| Chart of Accounts preview | Annual deductible_expenses_cents from the same tax policy as Tax Estimate. Existing recorded account movements still cover the applicable cumulative period. |
| Omitted scenario parameter | Existing Dashboard, Chart of Accounts and labeled Tax Estimate placeholder responses. |
| Invalid scenario or absent or unsupported preview year | 422 validation response. |
| Tax preview cannot be calculated | 409 with the reason. Call the ordinary book routes and standalone payment history independently. |

The payment advice fields stay null. Calculations are exposed only through the explicit scenario query. A frontend release still needs a way to show the assumptions, tax year and cut-off, unavailable states, omissions and the distinction between this remainder and a payment obligation.

## Updating tax-year rules

1. Review the exact IRS Schedule C, Schedule SE and Form 1040-ES for the new year, along with the IRS bracket publication and SSA wage base. Save the applicable publication year and line references in the guide.
2. Add a year-specific rule set and retest the full thresholds, rounding, bracket edges, loss and payment cases. Keep the 2026 rule class covered by the existing fixtures.
3. Recheck threshold interactions, category evidence, scope exclusions and worksheet differences with a US tax professional. Review the consent and disclosure flow before enabling another scenario.

## Verification

Set `$taxGuard` to the PHP guard block in the [Milestone A guide](accounting-engine-explained.md#reproducing-the-checks-without-resetting-the-test-schema). Run from `api/` with the existing `rasinmvp_test` schema and destructive commands blocked.

```powershell
rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $taxGuard -- --filter "FederalTaxCalculator2026Test|FederalTaxPreviewTest|AccountingTest|CustomerDemoApiTest|CustomerFollowupApiTest"
rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $taxGuard --
rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $taxGuard -- --exclude-filter "BillingCheckoutTest|StripeWebhookTest"
```

| Run | PHPUnit final line |
| --- | --- |
| Before changes, full suite | `Tests: 141, Assertions: 1156, Errors: 13, Failures: 1.` |
| After changes, focused tests | `OK (54 tests, 798 assertions)` |
| After changes, full suite | `Tests: 160, Assertions: 1377, Errors: 13, Failures: 1.` |
| Supplemental run excluding affected Stripe classes | `OK (137 tests, 1320 assertions)` |

The 14 problematic test methods match the baseline in `BillingCheckoutTest` and `StripeWebhookTest`. The test schema lacks the existing Stripe checkout and masked-card migration. No migration ran. The supplemental run shows the result for the remaining classes.

[Calculator tests](../api/tests/Unit/FederalTaxCalculator2026Test.php) cover official bracket anchors and nearby cents, the SE threshold, the Social Security cap, the preview’s supported limit and signed rounding. [Preview tests](../api/tests/Feature/FederalTaxPreviewTest.php) cover the worked example across all three endpoints, opt-in validation, payment ordering and a single payment read, history conflicts, customer scope and read-only impersonation.

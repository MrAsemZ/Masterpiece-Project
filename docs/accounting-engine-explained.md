# Rasin accounting engine explained

**Milestone A · December 11, 2026 · Laravel customer API**

Follow one $100 software payment from the review queue to the dashboard. The import records `−10000` cents against checking. After approval, Rasin debits the software expense $100 and credits checking $100. The journal balances. Profit falls $100. Move the purchase to a credit card and profit still falls $100, but checking stays unchanged and the card debt rises. That difference is the reason to keep two lines.

[Start with the posting code](../api/app/Services/Accounting/JournalPostingService.php) · [Read the reporting code](../api/app/Services/Accounting/LedgerReportService.php) · [Check the examples in PHPUnit](../api/tests/Feature/AccountingTest.php) · [Customer API](user-app-endpoints.md)

## 1. What accounting is

**Bookkeeping** records what happened to the business. **Accounting** also interprets those records. Here are the pieces you see in the code.

| Term | Meaning in Rasin |
| --- | --- |
| Transaction | An imported event with a date, a source account and a signed amount. It starts pending. |
| Category | The customer's final classification, such as Software & subscriptions. A suggestion supplies a candidate. |
| Account | A place in one customer's books where movements of the same kind accumulate. |
| Journal entry | The record of a posted event. It identifies the owner, source transaction and date. |
| Journal line | One account's side of that event. Debit is the left column and credit is the right. |
| Ledger | The posted lines organized by account. Rasin reads its journal tables directly. |
| Asset | A business resource such as cash in checking. |
| Liability | A debt such as the outstanding amount on a business card. |
| Equity | The owner's interest in the business after liabilities. |
| Income | Earnings such as payments for work performed. |
| Expense | A cost of operating the business. |
| Profit or loss | Income less expenses over a period. A negative result is a loss. |

**Assets = Liabilities + Equity.** A business with $1,000 in cash and $200 of debt has $800 in equity. Earning $100 increases equity through profit. Taking $100 out for personal use reduces equity through a withdrawal.

In Rasin the equity account contains **direct movements**. Earnings remain in income and expense accounts because there are no closing entries. To reconcile recorded movements over the entire history, include cumulative profit with direct equity. Adding only this year's profit to all-time equity would omit earlier earnings. See [IRS Publication 583 on double-entry records](https://www.irs.gov/publications/p583).

## 2. How an approval reaches the books

```mermaid
flowchart TD
    P[PlaidSync] --> T[Pending transaction]
    C[CustomerCsvImporter] --> T
    T --> S[TransactionSuggestion]
    S --> R[Customer picks final category]
    R --> Q[ReviewQueueController]
    Q --> A[CustomerReview locks the transaction]
    A --> L[LedgerApprovalPosting]
    L --> J[JournalPostingService]
    J --> M[LedgerAccountResolver]
    M --> E[Journal entry]
    E --> D[Debit line]
    E --> K[Credit line]
    D --> V[LedgerIntegrityService]
    K --> V
    V -->|Valid| B[Commit approval and journal]
    V -->|Conflict| X[Roll back]
    B --> F[LedgerReportService]
    F --> H[Dashboard]
    F --> G[Chart of accounts]
```

1. [PlaidSync](../api/app/Services/Banking/PlaidSync.php) normalizes the provider's amount sign. [CustomerCsvImporter](../api/app/Services/Import/CustomerCsvImporter.php) records CSV data and handles duplicate rows. Accounting consumes their signed integer cents.
2. [TransactionSuggestion](../api/app/Services/Categorization/TransactionSuggestion.php) stores a suggestion from a merchant rule or category matcher. A confidence score has no direct effect on money.
3. [ReviewQueueController](../api/app/Http/Controllers/Api/ReviewQueueController.php) validates the selection. [CustomerReview](../api/app/Services/Review/CustomerReview.php) locks the owner's transaction, checks eligibility and uses the final category. Changing a pending category alone posts nothing.
4. The [accounting binding](../api/app/Providers/AppServiceProvider.php) sends the approval through the services in chapter 6. A successful approval commits the journal and audit changes together.
5. [DashboardController](../api/app/Http/Controllers/Api/DashboardController.php) and [ChartOfAccountsController](../api/app/Http/Controllers/Api/ChartOfAccountsController.php) request figures when a customer opens a report. They never post or repair entries.

## 3. The existing database

```mermaid
erDiagram
    users ||--o{ accounts : owns
    users o|--o{ categories : owns_custom
    users ||--o{ transactions : imports
    users ||--o{ suggestions : owns
    users ||--o{ journal_entries : owns
    users o|--o{ audit_log : concerns
    categories o|--o{ accounts : classifies
    accounts ||--o{ transactions : source
    categories o|--o{ transactions : final_choice
    transactions ||--o{ suggestions : receives
    categories o|--o{ suggestions : proposed
    categories o|--o{ suggestions : approved
    transactions o|--o{ journal_entries : origin
    journal_entries ||--o{ journal_lines : contains
    accounts ||--o{ journal_lines : receives
```

The diagram shows what the [existing migrations](../api/database/migrations) permit. The accounting service imposes stricter rules on new approvals.

| Table | Important columns and meaning |
| --- | --- |
| `users` | `id` identifies the customer. Authenticated customer routes exclude administrators. |
| `accounts` | `user_id`, `code`, `type`, `category_id`, `is_active`. Codes are unique within a customer's chart. Category links can be empty for checking, cards and equity. |
| `categories` | A null `user_id` identifies a global category. `kind` describes income, expense or exclusion. Confirmation and deductible percentages belong to tax treatment. |
| `transactions` | `account_id` identifies the actual bank or card. `category_id` is the final choice. `transacted_at`, `amount_cents`, `status` and `bank_feed_state` govern eligibility and reporting. |
| `suggestions` | `transaction_id`, `suggested_category_id`, `approved_category_id`, `confidence` and `status` preserve the recommendation and the customer's decision separately. |
| `journal_entries` | `user_id`, `transaction_id`, `posted_at` and `description` describe the event once. The schema permits a null source and multiple entries for one source. Milestone A requires exactly one linked entry per posted transaction. |
| `journal_lines` | `journal_entry_id`, `account_id`, `debit_cents`, `credit_cents`. Every supported posting has two different accounts. Ownership follows the entry and the accounts. |
| `audit_log` | `subject_type` and `subject_id` identify a changed model. `user_id`, `actor`, `request_id`, old and new values explain the change. These are polymorphic references, separate from journal amounts. |

Separating the entry from its lines means a description and date are stored once. Each account then gets its own movement. The schema can represent more than two lines, but the current engine deliberately validates exactly two.

## 4. Accounting rules

| Type | Increase | Decrease | Example |
| --- | --- | --- | --- |
| Asset | Debit | Credit | Cash comes in on the debit side. |
| Liability | Credit | Debit | Buying on credit increases the amount owed. |
| Equity | Credit | Debit | A withdrawal debits the owner's interest. |
| Income | Credit | Debit | Earnings increase equity through profit. |
| Expense | Debit | Credit | Costs reduce equity through profit. |

A debit or credit describes a **side**. Its effect depends on account type. Asset increases are on the left of the accounting equation. Liability and equity increases are on the right. Income increases earnings, while an expense reduces them.

For a supported incoming transaction, debit the source and credit the counter-account. For a supported outgoing transaction, credit the source and debit the counter-account. Use the positive magnitude in the appropriate column. The other column must be zero. A transfer requires further identification because signs alone do not explain the movement.

[Registration](../api/app/Actions/Fortify/CreateNewUser.php) creates checking 1000, a business card 2000, equity 3000 and accounts linked to coded system categories. Additional bank feeds have their own account IDs. [Custom category creation](../api/app/Models/Category.php) links customer income and expense categories to their own accounts. Posting looks up the actual source by ID. The two recognized system exclusions use equity 3000. A custom exclusion cannot assume that treatment.

## 5. Worked examples

Every amount below is synthetic USD. Each row represents a separate entry on the date of the original transaction. The two posting columns are its complete journal lines. The last three columns show changes from that event alone.

| Entry and signed source movement | Final category | Debit | Credit | Revenue | Expenses | Profit |
| --- | --- | --- | --- | ---: | ---: | ---: |
| A · Checking +$1,000 | Service income | Checking $1,000 | Service income $1,000 | +$1,000 | $0 | +$1,000 |
| B · Checking −$100 | Software & subscriptions | Software $100 | Checking $100 | $0 | +$100 | −$100 |
| C · Checking −$45 | Supplies | Supplies $45 | Checking $45 | $0 | +$45 | −$45 |
| D · Checking −$80 | Advertising | Advertising $80 | Checking $80 | $0 | +$80 | −$80 |
| E · Card −$200 | Supplies | Supplies $200 | Card liability $200 | $0 | +$200 | −$200 |
| F · Checking −$500 | Owner's draw | Owner equity $500 | Checking $500 | $0 | $0 | $0 |
| G · Checking −$300 | Income tax payment | Owner equity $300 | Checking $300 | $0 | $0 | $0 |

A increases bank assets and earnings. B, C and D reduce cash and increase the corresponding costs. E increases card debt by $200 while leaving checking unchanged. F and G each reduce checking and equity by the same amount. G creates no entry in the separate payment tracker.

**Loss and month boundaries.** Suppose A and B occurred in January and C, D and E in February. January profit is $900. February has no revenue and a $325 loss. If F and G occur in March, March profit is zero even though cash falls by $800. Across all seven entries, profit is $575, checking movement is −$25, card debt increases $200 and direct equity falls $800. The movement equation reconciles as `−25 = 200 − 800 + 575`. A negative movement says nothing about the opening bank balance.

### The six-transaction integration test

All six transactions use checking. The automated test fixes the reporting date at May 20, 2026.

| Date | Transaction | Debit | Credit |
| --- | --- | --- | --- |
| Jan 5 | Client +$60,000 | Checking $60,000 | Service income $60,000 |
| Feb 10 | Operating costs −$9,500 | Software $9,500 | Checking $9,500 |
| Feb 21 | Meals −$1,000 | Meals $1,000 | Checking $1,000 |
| Apr 2 | Unreviewed category −$500 | Studio cost $500 | Checking $500 |
| Apr 3 | Withdrawal −$2,000 | Equity $2,000 | Checking $2,000 |
| Apr 4 | Personal federal payment −$3,000 | Equity $3,000 | Checking $3,000 |
| **6 entries, 12 lines** | | **$76,000** | **$76,000** |

**Revenue $60,000 − expenses $11,000 = profit $49,000.** The $5,000 reduction in direct equity explains why checking rises only $44,000. Monthly profits are $60,000, −$10,500, $0, −$500 and $0. Confirming the custom expense at 100% changes neither report.

## 6. Code walkthrough

All service paths below are relative to [api/app/Services/Accounting](../api/app/Services/Accounting). Follow one `POST /api/review-queue/{transaction}/approve` request with a selected `category_id`.

| File and caller | Input, responsibility and result |
| --- | --- |
| [Review/CustomerReview.php](../api/app/Services/Review/CustomerReview.php) from the review controller | `approve()` or `bulkApprove()` locks customer rows and checks their state. `approveTransaction()` updates the final category and suggestion, calls `post()` and returns the approved transaction. Existing entries on a pending item or a mismatched suggestion owner cause a conflict. |
| [AppServiceProvider.php](../api/app/Providers/AppServiceProvider.php) from Laravel | Binds [ApprovalPosting](../api/app/Services/Accounting/ApprovalPosting.php) to the real implementation. The old accounting placeholder is unbound. The tax binding is unchanged. |
| [LedgerApprovalPosting.php](../api/app/Services/Accounting/LedgerApprovalPosting.php) from review and report controllers | Routes `post(Transaction)` to the journal writer and `dashboard(User, year)` or `chartOfAccounts(User, year)` to the report reader. No second set of formulas. |
| [JournalPostingService.php](../api/app/Services/Accounting/JournalPostingService.php) from the adapter | Reloads the approved row under lock, resolves the final category, checks existing entries, invokes the resolver and creates the entry and lines. Calls integrity verification before returning. A correct retry writes nothing. |
| [LedgerAccountResolver.php](../api/app/Services/Accounting/LedgerAccountResolver.php) from writer and integrity checker | `resolve()` returns a source and counter-account. `unsupportedReason()` checks direction, zero and bank state. `matches()` validates a historical counter-account without demanding that it still be active. Missing or ambiguous mappings fail closed. |
| [UnsupportedPosting.php](../api/app/Services/Accounting/UnsupportedPosting.php) from the resolver | A specialized Laravel validation error. A single request gets 422. Bulk review catches only this kind of validation error and keeps the ID skipped. |
| [LedgerIntegrityService.php](../api/app/Services/Accounting/LedgerIntegrityService.php) from writer and reader | `verify()` compares persisted lines against the source and category. `requireMatch()` returns a 409 conflict on broken coverage. `checkAmount()` and `add()` guard exact cents and reject overflow. |
| [LedgerReportService.php](../api/app/Services/Accounting/LedgerReportService.php) from the adapter | `read()` checks coverage and aggregates lines. `dashboard()` returns totals and a monthly series or null. `chartOfAccounts()` returns balance and group maps, revenue, expenses and a null deduction field. |

### Three excerpts worth studying

In `JournalPostingService::post()`, `$source` is the locked transaction. The writer chooses the side for its source account.

```php
$debit = max(0, $source->amount_cents);
$credit = max(0, -$source->amount_cents);
```

For −10000 cents, the source debit is 0 and credit is 10000. The source can be a bank or a card. The ledger reverses the sides for the matching category account.

```php
$entry->lines()->createMany([
    ['account_id' => $bank->id, 'debit_cents' => $debit, 'credit_cents' => $credit],
    ['account_id' => $counter->id, 'debit_cents' => $credit, 'credit_cents' => $debit],
]);
```

The writer reloads and verifies the actual lines before the approval commits. A database error on either insert rolls back the approval and the other insert. The account types determine how reports interpret these movements.

The following lines in `LedgerReportService::read()` convert each line to a change in the account balance.

```php
$netDebit = $line->debit_cents - $line->credit_cents;
$movement = in_array($type, ['asset', 'expense'], true) ? $netDebit : -$netDebit;
```

For a $100 software purchase, the bank line adds −10000 to assets and the software line adds +10000 to expenses. Only the software line enters profit. Reading both as expenses would double the cost.

## 7. Financial calculations

| Quantity | Formula and period |
| --- | --- |
| Asset balance | All debits − all credits through the cut-off |
| Liability and direct equity balances | All credits − all debits through the cut-off, per account |
| Revenue | Income credits − income debits for the selected year |
| Expenses | Expense debits − expense credits for the selected year |
| Annual profit | Revenue − expenses |
| Monthly profit | Sum of credits − debits on income and expense lines for each month |
| Group total | Sum of the individual balances of accounts of that type |
| Trial balance | Total debit cents across all lines = total credit cents over the same history |

- **Dates.** The report uses `transacted_at` as `posted_at`. The cut-off is the earlier of December 31 and today in the application's UTC time zone. The response keeps the existing full-year period labels. A future year has no current-year operating activity. The chart may still show earlier recorded asset, liability and equity movements.
- **Empty versus zero.** No approved entries in the year gives null dashboard totals and an empty series. Pending transactions can still make the customer state active. Once there are postings, zero months appear from January through the cut-off month. A real break-even year has numeric totals. The chart shows accounts with zero recorded movements at zero.
- **Trial balance.** For every entry the checker requires two different accounts, the original magnitude and opposite sides. Thus each entry's two column sums match. The integration test also sums both columns independently and checks the accounting equation. A balanced entry could still use the wrong account. That is why the code checks ownership and category separately. The API does not expose a new trial balance endpoint.
- **Precision.** Amounts remain integer cents, including monthly and annual totals. The safe absolute limit is `9007199254740991` cents so JavaScript can represent the JSON amount exactly. Oversized movements or sums return 409. No decimal conversion or tax rounding occurs here.
- **Performance.** The reader loads the customer's chart, screens for orphan or wrongly dated entries and reads approved transactions in batches of 400. Categories, entries and lines are eager-loaded by batch. The test compares query counts with one posting and thirteen. Cumulative chart work still grows with the length of the history.

## 8. Financial safety

| Situation | Behavior |
| --- | --- |
| Two approvals arrive together | Both must lock the same source row. After a successful commit, repeating approval returns 409. An internal retry verifies a matching complete entry and exits without writing. This relies on every writer using the lock, since there is no unique source index. |
| A bulk selection includes an unsupported classification | A database savepoint rolls back that item's attempted changes. Its ID appears in `skipped_transaction_ids`. Other eligible items can post. An unexpected write failure rolls back the whole batch. |
| A category links to zero or multiple active accounts | Posting stops with a conflict. No account is invented. A foreign or unavailable customer resource returns 404 where the route checks ownership. |
| A posted bank item changes | Existing Plaid sync can mark it `needs_attention`. Its old lines survive and affected reports return 409 until reconciliation. |
| Past approvals have no journal | There is no automatic backfill. Affected reports return 409. A missing older entry can block a cumulative chart while a later annual dashboard remains valid. |
| A line has a wrong side, amount, owner or date | The integrity check stops the operation. No repairs occur on GET. |
| A user tries to write during impersonation | Existing middleware blocks the request. The customer-only routes also exclude admins and respect closed and suspended status. |

**Audit and immutability.** [AuditObserver](../api/app/Observers/AuditObserver.php) and [AuditLogger](../api/app/Services/AuditLogger.php) observe Eloquent writes. Changing a transaction and a suggestion, inserting an entry and inserting two lines normally gives five audit events. Without a changed suggestion there is one fewer. Reporting creates no accounting or audit writes. The existing authentication middleware can separately refresh last activity. MySQL triggers protect the journal and audit rows from updates and deletions.

**What stays pending.** Zero amounts, unsupported custom exclusions, opposite-direction refunds and incoming card payments do not get a guessed posting. The resolver also checks for explicit wording such as “internal transfer”, “credit card payment”, “loan principal”, “Stripe payout” and “mixed-use”. These checks only flag cases for review. They cannot identify every ambiguous transaction and can hold a legitimate payment whose description matches. The customer must still classify accurately. There is no matching or split workflow in this milestone.

### Historical recovery proposal, documentation only

1. Identify approved sources without exactly one valid entry and isolate the affected customer and reporting periods.
2. Preview the candidate dates, accounts, amounts and conflicts. Separate missing entries from damaged or duplicated entries.
3. Review all category links, signs, ownership, bank corrections and possible CSV overlaps.
4. Obtain explicit approval for a separate recovery tool. Lock and recheck each source. Append only verified missing entries. Leave damaged or duplicated history for separately reviewed corrections.
5. Reconcile debit and credit totals, operating results, account movements and audit history.
6. Repeat the preview and require zero additional writes on rerun. This release contains no repair command.

## 9. Accounting versus taxation

A qualifying $100 business meal is a $100 book expense. A tax rule can allow only a portion of that expense as a deduction. For example, many qualifying business meals face a 50% limit, subject to requirements and exceptions. [IRS Schedule C instructions, line 24b](https://www.irs.gov/instructions/i1040sc)

That distinction explains why a customer can approve a business expense before confirming its category's tax percentage. Later confirmation leaves the amount spent and the journal intact. Milestone B can read the same approved history and apply a separately reviewed policy. It must exclude unreviewed deductions.

For now `deductible_expenses_cents`, `tax_set_aside_cents` and `next_tax_payment` stay null. `estimate_ready` stays false. The existing tax placeholder remains in place. A bank movement classified as the owner's personal tax payment debits equity. It never creates a separate tax payment record or initiates payment.

## 10. Tests and verification

The main [AccountingTest](../api/tests/Feature/AccountingTest.php) uses the real container binding, registration action, seeded categories and customer routes. It freezes the application clock and rolls fixtures back after each test. The existing [Plaid test](../api/tests/Feature/PlaidSandboxTest.php) uses a simulated bank feed, posts against its actual connected account and checks that correction flags preserve the original lines.

| Test group | Evidence sought |
| --- | --- |
| Six transactions | The ledger, audit counts, bank movement, equity and operating totals agree. Reconfirming a category cannot change the books. |
| Card, overrides and bulk | A card purchase increases debt once. Choosing a different category preserves the original suggestion and confidence. Skipped and retried rows cannot double count. |
| Rollback and concurrency | Throw during the second line of the second bulk entry and verify no partial rows. A second MySQL connection attempts the same locked approval and reaches a lock timeout. A subsequent retry returns 409. This exercises contention with rollback-only fixtures. It does not simulate two independently committed production clients. |
| Dates, limits and reporting | Check leap day, January and December boundaries, future data, months without activity, break-even, losses, inactive accounts and large cents. Compare read query counts for one and thirteen postings. |
| Ownership and access | Try another customer's category, account, suggestion and transaction. Check customer-only routes, suspension, closure, read-only impersonation and audit counts. |
| Broken records | Deliberately construct isolated test fixtures with missing, duplicated, incomplete, unbalanced, orphaned or misclassified entries. Require financial reads to stop without creating or changing records. |

### Recorded results

Verified against the existing local `rasinmvp_test` schema using PHP 8.3.28 and PHPUnit 12.5.45. No schema reset was run.

| Run | PHPUnit final line |
| --- | --- |
| Before Milestone A, full suite | `Tests: 114, Assertions: 735, Errors: 13, Failures: 1.` |
| Accounting, CSV import, customer API and Plaid | `OK (40 tests, 656 assertions)` |
| After Milestone A, full suite | `Tests: 141, Assertions: 1156, Errors: 13, Failures: 1.` |
| Separate check excluding the two affected Stripe classes | `OK (118 tests, 1099 assertions)` |

The full suite remains red. The 14 affected method names match the baseline in `BillingCheckoutTest` and `StripeWebhookTest`. The test schema lacks `2026_12_11_000001_track_stripe_checkout_and_masked_card`. The errors report a missing `checkout_session_id` column. No migration was applied. The fourth run is supplemental evidence, not a replacement for the full run.

### Reproducing the checks without resetting the test schema

The project's normal `RefreshDatabase` trait can reset a schema when the test process starts. These runs used a guarded PHP process from `api/`. It reads the existing PHPUnit settings, checks the actual database, blocks destructive Laravel commands and tells the framework that the test tables already exist. It affects only this PHP process. The guard permits the one recorded Stripe mismatch for comparison. If it stops, investigate the reason without resetting anything.

PowerShell equivalent of the inline guard and commands used here, with one command per run. Run sequentially with no other PHPUnit sessions.

```powershell
$guard = @'
require "vendor/autoload.php";
foreach (simplexml_load_file("phpunit.xml")->php->env as $element) {
    $key=(string)$element["name"];
    $value=(string)$element["value"];
    $_ENV[$key]=$_SERVER[$key]=$value;
    putenv("$key=$value");
}
$_ENV["DB_URL"]=$_SERVER["DB_URL"]="";
putenv("DB_URL=");
$check = function($ok,$message){ if(!$ok){fwrite(STDERR, $message.PHP_EOL);exit(2);} };
$app = require "bootstrap/app.php";
$check(!$app->configurationIsCached(),"Blocked cached configuration");
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cfg=config("database.connections.mysql");
$check(app()->environment("testing") && config("database.default")==="mysql" && ($cfg["database"]??"")==="rasinmvp_test" && empty($cfg["url"]) && in_array($cfg["host"],["localhost","127.0.0.1"],true) && empty($cfg["read"]) && empty($cfg["write"]), "Blocked unsafe config");
try {
$db=Illuminate\Support\Facades\DB::connection();
$name=$db->selectOne("SELECT DATABASE() as db")->db;
$check($name==="rasinmvp_test","Unexpected connection");
echo "Verified test database: ".$name.PHP_EOL;
} catch(Throwable $e){echo "Cannot connect to isolated test database. ".$e->getCode().PHP_EOL; exit(3);}

$files = array_map(fn($f)=>basename($f, ".php"),glob("database/migrations/*.php"));
$missing=array_diff($files,$db->table("migrations")->pluck("migration")->all());
$check(!array_diff($missing,["2026_12_11_000001_track_stripe_checkout_and_masked_card"]),"Missing additional migrations");
if($missing)echo "Unapplied Stripe migration (unchanged)".PHP_EOL;
$check(count($db->select("show triggers"))===6, "Test triggers missing");
foreach(["users","accounts","categories","transactions","journal_entries","journal_lines","audit_log"] as $table) {
 $check(!$db->table($table)->exists(),"Test schema not clean");
}
Illuminate\Support\Facades\DB::disconnect();
$app->flush();
restore_exception_handler();restore_error_handler();
Illuminate\Support\Facades\DB::prohibitDestructiveCommands();
Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated=true;
echo "Using existing test schema with destructive commands prohibited.".PHP_EOL;
exit((new PHPUnit\TextUI\Application)->run(array_merge(["vendor/bin/phpunit","--do-not-cache-result","--colors=never"],array_slice($argv,1))));
'@

rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $guard -- --filter "AccountingTest|CustomerDemoApiTest|CustomerImportTest|CustomerFollowupApiTest|PlaidSandboxTest"
rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $guard --
rtk proxy php -d xdebug.mode=off -d display_errors=0 -r $guard -- --exclude-filter "BillingCheckoutTest|StripeWebhookTest"
```

### Manual checks for a disposable test customer

These are suggested browser checks. No browser or real customer database was used in this work.

1. In an isolated environment with no prior approvals, import one positive client receipt and one negative expense in the current year. Check that the review count rises and pending items contribute nothing.
2. Choose Service income for the deposit and Software & subscriptions for the cost. Approve once each. Compare the dashboard, chart and monthly profit. Retry an approval via the API and expect 409.
3. Import a card purchase on a separate credit card account. Confirm debt and expenses rise together while checking stays unchanged.
4. Approve a withdrawal. Confirm less checking and less direct equity with unchanged profit. Confirming a custom category's deduction percentage should also leave profit unchanged.
5. Review a recognizable transfer. A single attempt should return 422. A bulk selection should leave the item pending. Confirm that impersonation can read the chart and cannot post.

## 11. Limitations and future improvements

| Current boundary | Future work requiring a separate decision |
| --- | --- |
| Past approvals may lack journal entries | Reviewed historical recovery and bank reconciliation |
| One source and two lines | Paired bank transfers, card repayments, split settlements and explicit owner contributions |
| No original-purchase reference | Matched refunds, including separate handling for cross-year adjustments |
| Immutable posted history | Linked reversal and replacement entries for corrected bank records |
| No opening balance or close process | Verified opening balances, retained earnings and financial period closing |
| Imported description and one category | Receipt evidence, business-use allocations, equipment and depreciation |
| Cash timing follows the imported date | Review year-end timing differences, incomplete imports and overlaps between CSV and Plaid |
| Book figures only | Separately approved tax estimator, confirmed deductions and payment planning |

Use the [design guide](rasin-accounting-tax-plan.md) for the proposed sequence. The account movement totals are only as complete as the history that was imported, reviewed and posted.

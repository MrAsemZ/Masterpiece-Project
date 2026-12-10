# Customer endpoint comparison — 2026-11-30

Compared the root `docs/user-app-endpoints.md` and `docs/status-api.md`, `api/routes/api.php`, customer controllers/resources/requests and Fortify configuration with the web types/client. This table is a source comparison, **not** a runtime PASS claim. Runtime evidence is in `integration-notes.md`.

All customer `/api` routes below use Sanctum and customer middleware. Money fields remain integer cents. `Page<T>` means `data`, `current_page`, `last_page`, `per_page`, `total`; the API's `CustomerPage` matches that shape.

| Contract endpoint / request | Real route and response fields | Web type / mismatch and resolution | Default |
| --- | --- | --- | --- |
| `GET /api/user` | Route closure: `user{id,name,email,business_name,is_admin}`, nullable `impersonating{admin{id,name},read_only}` | `SessionResponse` matches; removed demo-session override | Real |
| `GET /api/dashboard?year` | `DashboardController`: `state`, `period`, `onboarding`, `pending_review_count`, nullable `totals`, `monthly_profit`, nullable `next_tax_payment` | `DashboardResponse` lacked `state`; added `'new'|'active'`. Screen now uses state, supports active/null totals | Real |
| `GET /api/accounts?importable=true` | `AccountResource`: `id,code,name,type,category_id,is_system,is_active,can_import` under `data` | `AccountsResponse`/`Account` match | Real |
| `POST /api/imports`, multipart `account_id,file` | 202 `{batch}` using `ImportBatchResource`; completes inline | `ImportBatchResponse` already matches; now invalidates caches for immediate completion, not only polled completion | Real |
| `GET /api/imports/{batch}` | 200 same `{batch}` shape, customer-scoped | `ImportBatchResponse` matches | Real |
| `GET /api/review-queue`, `confidence_band,page,per_page` | `CustomerPage<ReviewItemResource>` plus `counts{pending,low,medium,high}`, `updated_at` | `ReviewQueueResponse` matches; real bands low <50, medium 50–79, high >=80; Help corrected | Real |
| `GET /api/categories` | `CategoryResource[]` under `data` | `CategoriesResponse` matches | Real |
| `POST /api/categories`, `name,kind` | 201 `{category}`; starts unreviewed, 0% | Added named `CategoryResponse`; existing create form now real | Real |
| `PATCH /api/categories/{category}`, `is_reviewed:true`, optional `deductible_percentage` | 200 `{category}`; system categories 403; conflicting reconfirmation 409; only expense can have nonzero percentage | `CategoryResponse`; added confirmation dialog with explicit percentage and no computed deduction | Real |
| `PATCH /api/review-queue/{transaction}/category`, `category_id` | 200 `{transaction}`; remains pending | `ReviewActionResponse`; missing client action added, Save category persists it. Saved transaction category takes precedence over suggestion | Real |
| `POST /api/review-queue/{transaction}/approve`, `category_id` | 200 `{transaction}` approved | `ReviewActionResponse` matches; now real | Real |
| `POST /api/review-queue/{transaction}/reject`, `suggestion_id` | 200 `{transaction}` with null category, pending; suggestion rejected | `ReviewActionResponse`; missing client/action added, local selection cleared on rejection | Real |
| `POST /api/review-queue/approve-bulk`, distinct `transaction_ids`, optional `minimum_confidence` | 200 `approved_transaction_ids,skipped_transaction_ids`; 1–100 IDs; default threshold 80 | `BulkReviewResponse` matches; selection capped at 100, shows/approves unchanged high-confidence suggestions | Real |
| `GET /api/transactions` | `CustomerPage<TransactionResource>`; accepts `q,status,account_id,import_batch_id,category_id,from,to,sort,direction,page,per_page` | `Page<Transaction>` matches. Search/status/paging UI and URL parameters preserved | Real |
| `POST /api/rules`, `merchant,category_id` | 201 `{rule{id,merchant,category_id,is_active}}`; duplicate normalized merchant 409 | Added `MerchantRuleResponse`, client action and confirmed transaction-row merchant rule action | Real |
| `GET /api/tax-estimate?year` | `profile,payments,estimate,is_placeholder`; estimate null before an approval in the selected year | `TaxEstimateResponse` lacked `is_placeholder`; added required boolean and prominent Placeholder estimate notice | Real |
| `GET /api/tax-payments?year` | 200 `{data: TaxPaymentResource[]}`, newest first | Added `TaxPaymentsResponse`; payment list uses this route | Real |
| `POST /api/tax-payments`, `tax_year,paid_on,amount_cents` | 201 `{payment}`; positive integer cents | `TaxPaymentResponse` matches; added payment form and invalidation. Dollar input is converted to cents without calculating tax or totals | Real |
| `GET /api/assistant/messages`, `page,per_page` | `CustomerPage<AssistantMessageResource>` plus `available`; ID descending | `AssistantHistoryResponse` matches fields; reverse returned page for chronological display | Real |
| `POST /api/assistant/messages`, `question` | 201 `{messages:[user,assistant]}`; question <=2000; 409 before approval; 20/min throttle | `AssistantReplyResponse` matches; maxLength 2000; invalidate history; fixed order after reload | Real |
| `GET /api/chart-of-accounts?year` | `period,account_count,revenue_cents,expenses_cents,deductible_expenses_cents,groups[{type,total_cents,accounts:[AccountResource+balance_cents]}]` | `ChartOfAccountsResponse` matches. Added notice that current balances are placeholders | Real |
| `POST /api/accounts`, `code,name,type` | **No route**; API status says outside completed batches | `AccountResponse` remains proposed; Add account disabled with explanation; no fake account inserted into real chart | Mock/unavailable |
| `PATCH /api/profile`, `name,business_name` | 200 empty body; both fields required, max255; email ignored/not supported here | Old client used Fortify PUT and sent editable email. Now PATCH `/api/profile`, `ProfileUpdateRequest`, name/business only; email displayed read-only; reload session | Real |
| `PUT /user/password` | Fortify feature enabled; `current_password,password,password_confirmation`; 200 empty body | Existing password form/body matches; no mock | Real |
| `PUT /user/profile-information` | Existing Fortify name/email route remains enabled; not the customer business-profile route | No longer used for customer profile save. Email editing is not offered in that form | Not used |
| `GET /api/billing`, `page,per_page` | **No route** | `BillingResponse` remains proposed; isolated labeled sample billing data | Mock |
| `POST /api/billing/portal` | **No route** | `BillingPortalResponse` proposed; control disabled with explanation | Mock/unavailable |
| `GET /api/billing/invoices/{invoice}/receipt` | **No route** | Redirect contract proposed; receipt controls disabled | Mock/unavailable |
| `GET /sanctum/csrf-cookie` | Sanctum cookie bootstrap | Used before real mutation requests; no body exposed or persisted by proof | Real |
| `POST /register` | Fortify enabled; `name,business_name,email,password,password_confirmation`; creates customer and default accounts | Unified auth form sends matching fields; refreshes `SessionResponse` and routes to `/app` | Real |
| `POST /login` | Fortify enabled; `email,password`; cookie session | Single `/login` page for both roles, role-aware home redirect; `/app/login` is only a redirect alias | Real |
| `POST /logout` | Fortify session logout | AuthProvider always sends real logout; removed demo bypass | Real |
| `POST /forgot-password` | Fortify resetPasswords enabled; `email` | Existing form wired real; email delivery not verified in this pass | Real |
| `POST /reset-password` | Fortify resetPasswords enabled; `token,email,password,password_confirmation` | Existing reset form wired real; token issuance/link lifecycle not verified | Real |
| Help / CSV headers | Static; no API | Glossary retained except confidence thresholds corrected to real API bands | Static |

## Resource field detail

- `ImportBatch`: `id,account_id,original_filename,status,total_rows,imported_rows,skipped_rows,categorized_rows,pending_review_count,row_issues,failure_message`. Issues are `{line,description,reason}`; current resource always returns `failure_message:null`. Counts describe this batch, not the entire queue. The frontend matches these fields.
- `Transaction`: `id,account_id,description,merchant,amount_cents,category_id,status,transacted_at,category:{id,name}|null`. The frontend matches these fields. `merchant` is real and nullable.
- `ReviewItem`: `{transaction,suggestion:{id,category:{id,name}|null,confidence,confidence_band,reason}|null}`. Selected transaction category and suggested category are distinct; the web now respects the persisted selection.
- `Category`: `id,name,kind,created_by,is_reviewed,deductible_percentage`. `kind` is income/expense/excluded; percentage is a setting returned by the API, not calculated in the web.
- `TaxPayment`: `id,tax_year,amount_cents,paid_on`; frontend matches.
- `TaxEstimateResponse.profile`: `tax_year,filing_status:'single',jurisdiction:'US federal'`. Estimate fields: `approved_transaction_count,net_business_profit_cents,deductible_expenses_cents,self_employment_tax_cents,self_employment_tax_deduction_cents,standard_deduction_cents,taxable_income_cents,federal_income_tax_cents,total_tax_cents,recorded_payments_cents,remaining_tax_cents,next_payment`. Existing type matched the fields; top-level `is_placeholder` was missing.
- `AssistantMessage`: `id,role,content,created_at,source`; source nullable, otherwise `from,to,approved_transaction_count`. Placeholder responder currently returns null source. Frontend matches without inventing provenance.
- `DashboardResponse.onboarding`: `first_import,first_approval,estimate_ready`; API currently always sets estimate_ready false. Totals and payment dates remain null; the web displays unavailable states, never fabricates zero totals.

No `VITE_USE_MOCKS` setting is consulted by the customer client. Only routes absent from the API retain `mock:true` in the endpoint map.

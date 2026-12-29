# API connection matrix

The Laravel console booted and enumerated 62 registered method/path entries. GET represents the primary read verb. Registration is VERIFIED for this runtime. All HTTP behavior below is source-traced and UNVERIFIED against a live session. Optional arguments are summarized. Preserve the resource classes and actual validators as the contract when writing tests.

Customer means auth:sanctum plus EnsureCustomer. Admin means auth:sanctum plus ensure.admin. Signature means provider verification in the handler. Shared middleware is covered in [permissions](06-authentication-and-permissions.md). Client sources are [app/mockConfig.js:3-43](../../rasinmvp-web/src/features/app/mockConfig.js#L3), [admin/api.js:12-44](../../rasinmvp-web/src/features/admin/api.js#L12) and [AuthProvider.jsx:13-61](../../rasinmvp-web/src/features/auth/AuthProvider.jsx#L13).

| Method and path | Guard | Server entry and registration | Caller | Input → result | Boundary to test |
|---|---|---|---|---|---|
| `POST /login` | web, guest:web, throttle:login | AuthenticatedSessionController@store · [fortify/routes/routes.php:42](../../api/vendor/laravel/fortify/routes/routes.php#L42) | Login | credentials → session or SMS challenge | throttle and verify cookie |
| `POST /logout` | web, auth:web | AuthenticatedSessionController@destroy · [fortify/routes/routes.php:48](../../api/vendor/laravel/fortify/routes/routes.php#L48) | Auth | session → logout | suspended exception |
| `POST /forgot-password` | web, guest:web | PasswordResetLinkController@store · [fortify/routes/routes.php:64](../../api/vendor/laravel/fortify/routes/routes.php#L64) | Forgot | email → reset request | BROKEN notification |
| `POST /reset-password` | web, guest:web | NewPasswordController@store · [fortify/routes/routes.php:68](../../api/vendor/laravel/fortify/routes/routes.php#L68) | Reset | token, email, new password and confirmation → status | generated link missing |
| `POST /register` | web, guest:web | RegisteredUserController@store · [fortify/routes/routes.php:81](../../api/vendor/laravel/fortify/routes/routes.php#L81) | Sign up | identity, business, password → session | starter state |
| `PUT /user/profile-information` | web, auth:web | ProfileInformationController@update · [fortify/routes/routes.php:105](../../api/vendor/laravel/fortify/routes/routes.php#L105) | No direct client found | profile fields → Fortify action | alternate profile route |
| `PUT /user/password` | web, auth:web | PasswordController@update · [fortify/routes/routes.php:112](../../api/vendor/laravel/fortify/routes/routes.php#L112) | Profile | current and new password → status | validation |
| `GET /user/confirmed-password-status` | web, auth:web | ConfirmedPasswordStatusController@show · [fortify/routes/routes.php:124](../../api/vendor/laravel/fortify/routes/routes.php#L124) | No direct client found | session → confirmation state | framework |
| `POST /user/confirm-password` | web, auth:web | ConfirmablePasswordController@store · [fortify/routes/routes.php:128](../../api/vendor/laravel/fortify/routes/routes.php#L128) | No direct client found | password → confirmation | framework |
| `GET /sanctum/csrf-cookie` | web | CsrfCookieController@show · Framework | Auth | browser → CSRF cookie | same hostname |
| `GET /api/user` | api, auth:sanctum | Closure · [api/routes/api.php:33](../../api/routes/api.php#L33) | Auth and layouts | session → user and impersonation | role transition |
| `POST /api/bank-connections/plaid/webhook` | Signature | PlaidWebhookController · [api/routes/api.php:52](../../api/routes/api.php#L52) | Plaid | signed event → dispatch or ignore | callback unset |
| `GET /api/bank-connections` | Customer | PlaidConnectionController@index · [api/routes/api.php:55](../../api/routes/api.php#L55) | Banks | identity → connection summaries | last sync and exceptions |
| `POST /api/bank-connections/plaid/link-token` | Customer | PlaidConnectionController@linkToken · [api/routes/api.php:56](../../api/routes/api.php#L56) | Banks | identity → Link token and expiry | provider failure |
| `POST /api/bank-connections/plaid` | Customer | PlaidConnectionController@store · [api/routes/api.php:57](../../api/routes/api.php#L57) | Banks | public token → connection 201 or 200 | 422 invalid or 409 ownership |
| `POST /api/bank-connections/{connection}/sync` | Customer | PlaidConnectionController@sync · [api/routes/api.php:58](../../api/routes/api.php#L58) | Banks | connection ID → queued 202 | worker required |
| `GET /api/accounts` | Customer | AccountController@index · [api/routes/api.php:59](../../api/routes/api.php#L59) | Import | identity → eligible manual accounts | linked excluded |
| `POST /api/imports` | Customer | ImportController@store · [api/routes/api.php:60](../../api/routes/api.php#L60) | Import | file and account_id → batch 202 | processed in request |
| `GET /api/imports/{batch}` | Customer | ImportController@show · [api/routes/api.php:61](../../api/routes/api.php#L61) | Import | batch ID → batch with counts | foreign 404 |
| `GET /api/review-queue` | Customer | ReviewQueueController@index · [api/routes/api.php:62](../../api/routes/api.php#L62) | Review and sidebar | confidence_band, paging → rows, counts, updated_at, AI flag | pending changes |
| `POST /api/review-queue/approve-bulk` | Customer | ReviewQueueController@bulkApprove · [api/routes/api.php:63](../../api/routes/api.php#L63) | Review | transaction_ids, optional minimum_confidence (defaults to 80) → approved and skipped IDs | stale choice risk |
| `PATCH /api/review-queue/{transaction}/category` | Customer | ReviewQueueController@changeCategory · [api/routes/api.php:64](../../api/routes/api.php#L64) | Review | category_id → updated transaction | visibility |
| `POST /api/review-queue/{transaction}/approve` | Customer | ReviewQueueController@approve · [api/routes/api.php:65](../../api/routes/api.php#L65) | Review | category_id → approved transaction | 409 stale or unsupported |
| `POST /api/review-queue/{transaction}/reject` | Customer | ReviewQueueController@reject · [api/routes/api.php:66](../../api/routes/api.php#L66) | Review | suggestion_id → transaction | 409 reviewed |
| `GET /api/transactions` | Customer | TransactionController@index · [api/routes/api.php:67](../../api/routes/api.php#L67) | Transactions | q, status, category_id, account_id, import_batch_id, from, to, sort, direction, page, per_page → rows | feed flags missing |
| `GET /api/categories` | Customer | CategoryController@index · [api/routes/api.php:68](../../api/routes/api.php#L68) | Review and transactions | identity → visible categories | own and system |
| `POST /api/categories` | Customer | CategoryController@store · [api/routes/api.php:69](../../api/routes/api.php#L69) | Review | name, kind → category 201 | confirmation separate |
| `PATCH /api/categories/{category}` | Customer | CategoryController@update · [api/routes/api.php:70](../../api/routes/api.php#L70) | Review | is_reviewed, optional deductible_percentage → confirmed category | 403 system or 409 reconfirm |
| `GET /api/dashboard` | Customer | DashboardController · [api/routes/api.php:71](../../api/routes/api.php#L71) | Dashboard | year and optional scenario → state, period, onboarding, pending_review_count, totals, monthly_profit and null next_tax_payment | ledger integrity |
| `GET /api/tax-estimate` | Customer | TaxController · [api/routes/api.php:72](../../api/routes/api.php#L72) | Tax | year and optional scenario → estimate and payments | placeholder or explicit preview |
| `POST /api/rules` | Customer | RuleController@store · [api/routes/api.php:73](../../api/routes/api.php#L73) | Merchant rule | merchant and category_id → rule 201 | future matches |
| `GET /api/tax-payments` | Customer | TaxPaymentController@index · [api/routes/api.php:74](../../api/routes/api.php#L74) | Tax | year → payments | compare embedded list |
| `POST /api/tax-payments` | Customer | TaxPaymentController@store · [api/routes/api.php:75](../../api/routes/api.php#L75) | Tax | tax_year, paid_on, amount_cents → payment 201 | verify refresh |
| `GET /api/chart-of-accounts` | Customer | ChartOfAccountsController · [api/routes/api.php:76](../../api/routes/api.php#L76) | Accounts | report period → accounts and balances | ledger integrity |
| `GET /api/assistant/messages` | Customer | ChatController@index · [api/routes/api.php:77](../../api/routes/api.php#L77) | Assistant | page → history and mode | first page in UI |
| `POST /api/assistant/messages` | Customer | ChatController@store · [api/routes/api.php:78](../../api/routes/api.php#L78) | Assistant | question → message pair 201 | 409 before approval, 429 throttled |
| `PATCH /api/profile` | Customer | ProfileController@update · [api/routes/api.php:79](../../api/routes/api.php#L79) | Profile | name, business_name → user | refresh identity |
| `GET /api/notifications/daily-digest` | Customer | DailyDigestController@show · [api/routes/api.php:80](../../api/routes/api.php#L80) | Daily email | identity → preference and availability | unavailable |
| `PATCH /api/notifications/daily-digest` | Customer | DailyDigestController@update · [api/routes/api.php:81](../../api/routes/api.php#L81) | Daily email | enabled, timezone → preference | delivery separate |
| `GET /api/security/sms` | Customer | SmsSecurityController@show · [api/routes/api.php:82](../../api/routes/api.php#L82) | Profile | identity → masked status | unavailable |
| `POST /api/security/sms/start` | Customer | SmsSecurityController@start · [api/routes/api.php:83](../../api/routes/api.php#L83) | Profile | phone → challenge 202 | 409 enrolled or 429 |
| `POST /api/security/sms/confirm` | Customer | SmsSecurityController@confirm · [api/routes/api.php:84](../../api/routes/api.php#L84) | Profile | code → enrollment status | expiry and replay |
| `GET /api/billing` | Customer | BillingController · [api/routes/api.php:87](../../api/routes/api.php#L87) | Billing | page, per_page → subscription and invoices | schema unverified |
| `POST /api/billing/checkout` | Customer | BillingCheckoutController · [api/routes/api.php:88](../../api/routes/api.php#L88) | Billing | identity → checkout URL | configuration blocked |
| `POST /api/billing/portal` | Customer | BillingController@portal · [api/routes/api.php:89](../../api/routes/api.php#L89) | Billing | identity → portal URL 201 | existing customer |
| `GET /api/billing/invoices/{invoice}/receipt` | Customer | BillingController@receipt · [api/routes/api.php:90](../../api/routes/api.php#L90) | Billing | invoice ID → receipt redirect | ownership and impersonation |
| `POST /api/billing/webhook/stripe` | Signature | StripeWebhookController · [api/routes/api.php:94](../../api/routes/api.php#L94) | Stripe | signed raw event → reconciliation | secret missing |
| `GET /api/admin/overview` | Admin | AdminOverviewController · [api/routes/api.php:97](../../api/routes/api.php#L97) | Overview | admin → counts and activity | legacy paid scope |
| `GET /api/admin/overview-metrics` | Admin | AdminOverviewMetricsController · [api/routes/api.php:98](../../api/routes/api.php#L98) | Overview | admin → MRR, signups and agreement | owner protected |
| `GET /api/admin/users` | Admin | AdminUserController@index · [api/routes/api.php:99](../../api/routes/api.php#L99) | Users and picker | q, status, plan, page → customers | legacy paid filter |
| `GET /api/admin/users/{user}` | Admin | AdminUserController@show · [api/routes/api.php:100](../../api/routes/api.php#L100) | Detail | user ID and page → accounts, transactions, suggestions, journals, tax payments, chat and audit | bounded history |
| `POST /api/admin/users/{user}/suspend` | Admin | AdminUserController@suspend · [api/routes/api.php:101](../../api/routes/api.php#L101) | Detail | user ID → suspended customer | 422 no-op |
| `POST /api/admin/users/{user}/unsuspend` | Admin | AdminUserController@unsuspend · [api/routes/api.php:102](../../api/routes/api.php#L102) | Detail | user ID → restored customer | 422 no-op |
| `GET /api/admin/audit-log` | Admin | AdminAuditLogController@index · [api/routes/api.php:103](../../api/routes/api.php#L103) | Audit | user_id, q, actor, action, from, to, page, per_page → events | no sorting controls |
| `GET /api/admin/ai-accuracy` | Admin | AdminAiAccuracyController · [api/routes/api.php:104](../../api/routes/api.php#L104) | Accuracy | admin → aggregate and groups | denominator |
| `POST /api/admin/impersonate/{user}` | Admin | ImpersonationController@start · [api/routes/api.php:105](../../api/routes/api.php#L105) | Detail | customer ID → assumed identity | restricted targets |
| `DELETE /api/admin/impersonate` | Admin | ImpersonationController@stop · [api/routes/api.php:106](../../api/routes/api.php#L106) | Customer banner | current session → restored admin | stop exception |
| `GET /up` | Framework | HealthCheck · Framework | Infrastructure | framework health → response | no dependency proof |
| `GET //` | web | Closure · [api/routes/web.php:6](../../api/routes/web.php#L6) | Framework | root → web response | separate React entry |
| `POST /login/sms-otp` | web, guest:web | SmsLoginController · [api/routes/web.php:10](../../api/routes/web.php#L10) | Login | challenge code → session | expired or limited |
| `GET /storage/{path}` | Framework | Closure · Framework | Local filesystem | framework file handler | no product caller identified |
| `PUT /storage/{path}` | Framework | Closure · Framework | Local filesystem | framework upload handler | no product caller identified |

## Unmatched declarations

| Client declaration | Route inventory | Behavior | Next step |
|---|---|---|---|
| POST /api/accounts | Absent | [app/mockConfig.js:38](../../rasinmvp-web/src/features/app/mockConfig.js#L38), disabled Add account | Agree manual account contract and eligibility first |
| GET /api/admin/subscriptions | Absent | [admin/mockConfig.js:5](../../rasinmvp-web/src/features/admin/mockConfig.js#L5), local fixture | Owner selects subscription authority and implements endpoint |

The missing named GET password.reset is an internal notification dependency. POST /reset-password exists and cannot generate the form link. Webhooks, health, framework storage and confirmation helpers need no React caller by default.

Test 401 without a session, 403 for role or read-only conflicts, tenant-scoped 404s, 409 stale operations, 419 CSRF expiration, 422 validation, 429 throttling and safe provider errors where applicable. These are test targets. No HTTP status was inferred from route presence.

---

[Summary](00-executive-summary.md) · [Next · external integrations](04-external-integrations.md) · [Evidence](14-evidence-index.md)


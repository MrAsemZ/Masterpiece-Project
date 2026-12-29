# Environment and provider checklist

Presence and effective behavior only. No environment values, provider credentials, recipient addresses or customer identifiers are reproduced. Missing means absent or empty in the inspected local setup. SET is not proof of validity. Review [api/config/rasin.php:4-30](../../api/config/rasin.php#L4), [api/config/cors.php:20](../../api/config/cors.php#L20) and [lib/api.js:12](../../rasinmvp-web/src/lib/api.js#L12) before changing any setting.

| Area | Setting names | Observed state | Before enabling |
|---|---|---|---|
| API | APP_KEY, APP_ENV, APP_DEBUG, APP_URL | Set, local debug on, expected local API origin | Keep encryption key stable and disable debug outside local work |
| SPA | FRONTEND_URL, VITE_API_URL | Both match fixed local origins | Verify trusted reset URL and credentialed CORS |
| Cookies | SESSION_DRIVER, SESSION_DOMAIN, SANCTUM_STATEFUL_DOMAINS | Set, database sessions | Test cookie round trip on localhost and real expiry |
| Storage | DB_HOST, DB_DATABASE | Local development target configured. PDO unavailable | Verify service and schema separately. Tests only on rasinmvp_test |
| Workers | QUEUE_CONNECTION, CACHE_STORE | Database queue, cache setting present | Confirm queue tables and cache locks, worker health and separation |
| Admin bootstrap | ADMIN_EMAIL, ADMIN_PASSWORD | Present | Do not seed or expose credentials during checks |
| Bank | PLAID_CLIENT_ID, PLAID_SANDBOX_SECRET | Present | Verify account product access through separately authorized Sandbox tests |
| Bank events | PLAID_WEBHOOK_URL | Missing | Approved reachable callback for asynchronous events, or manual local refresh |
| Model | GEMINI_API_KEY, GEMINI_MODEL | Present, local syntactic check accepted | Confirm permitted data, model availability, cost and limits |
| Categorization | RASIN_CATEGORIZER | Present, model path inactive | Explicit selection and separate gemini queue consumer required |
| Assistant | RASIN_ASSISTANT | Missing, demo resolved | Independently select provider and verify source labels |
| Stripe | STRIPE_SECRET_KEY, STRIPE_PRICE_ID | Test and price formats recognized | Confirm same account, test price, portal and schema |
| Stripe events | STRIPE_WEBHOOK_SECRET | Missing | Use correct test destination’s signing secret through private configuration. No browser key needed |
| Mail | MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_FROM_ADDRESS | Present, effective transport logs | Test with isolated mail capture first. Log transport is unsuitable for secret-bearing mail |
| Mail credentials | MAIL_USERNAME, MAIL_PASSWORD, RESEND_API_KEY | Missing | Choose transport explicitly. The digest checks for SMTP, an API key alone cannot enable it |
| Summary | RASIN_DAILY_DIGEST_ENABLED, RASIN_DAILY_DIGEST_TIMEZONE | Missing, defaults disabled and UTC | Confirm preference timezone, consent, heartbeat and resend policy |
| SMS | TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_SERVICE_SID | Missing, availability false | Verify recovery policy with fake challenges first |
| Public contact | VITE_CONTACT_EMAIL | Missing, clipboard fallback | Only an approved public address belongs in the browser build |

The API environment example includes the model and Stripe families but omits setup names for Plaid, SMS, digest and some origin or cookie settings. Future documentation should use blank placeholders only. Never put private provider configuration into VITE variables.

## Database preflight

The development connection was unavailable before metadata could be read. The five Stripe-related migration files below are present on disk. Their application state is UNKNOWN.

- [api/database/migrations/2026_12_07_123955_create_stripe_customers_table.php:1](../../api/database/migrations/2026_12_07_123955_create_stripe_customers_table.php#L1)
- [api/database/migrations/2026_12_07_124002_create_stripe_subscriptions_table.php:1](../../api/database/migrations/2026_12_07_124002_create_stripe_subscriptions_table.php#L1)
- [api/database/migrations/2026_12_07_124006_create_stripe_invoices_table.php:1](../../api/database/migrations/2026_12_07_124006_create_stripe_invoices_table.php#L1)
- [api/database/migrations/2026_12_07_124033_create_stripe_webhook_events_table.php:1](../../api/database/migrations/2026_12_07_124033_create_stripe_webhook_events_table.php#L1)
- [api/database/migrations/2026_12_11_000001_track_stripe_checkout_and_masked_card.php:1](../../api/database/migrations/2026_12_11_000001_track_stripe_checkout_and_masked_card.php#L1)

1. Have the owner restore the local MySQL service. With separate authorization, compare metadata only for the approved database, including bank, notification, SMS, queue and ledger requirements. Do not run migrations or seeders as a diagnostic.
2. Inspect api/phpunit.xml lines 21–33 and the effective runtime. Confirm both configured and actual selected database are exclusively rasinmvp_test before any database test. Check for cached overrides and test traits that can refresh schema. Stop if isolation or mutation authorization is uncertain.
3. Use in-memory mail, isolated session and cache stores, fake outbound HTTP and synthetic users. Test the database queue separately from the synchronous suite configuration.
4. If drift is found, report filenames, effects, backup and rollback needs for owner approval. Never infer that a missing table should be created automatically.

## Activation order

Confirm identity and recovery first. Rehearse manual CSV and posting, then bank events, then optional model processing. Configure delivery and SMS only after recovery is proven. Verify billing events before enabling checkout. Restart only authorized processes after configuration changes and confirm effective flags without revealing values.

---

[Summary](00-executive-summary.md) · [Next · implementation roadmap](12-implementation-roadmap.md) · [Evidence](14-evidence-index.md)


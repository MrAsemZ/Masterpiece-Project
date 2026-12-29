# External integrations

Configuration checks ran locally. No provider account, payment, webhook delivery, SMS, AI prompt or outbound email was exercised. The cost guidance below uses public documentation as a planning reference. Check actual account eligibility, region, discounts and current terms before enabling spend.

## Plaid · PARTIAL

[BankConnectionsPage.jsx:104-134](../../rasinmvp-web/src/features/app/BankConnectionsPage.jsx#L104) requests Link and posts its public result. [PlaidClient.php:10-53](../../api/app/Services/Banking/PlaidClient.php#L10) targets Sandbox. [PlaidConnectionController.php:17-81](../../api/app/Http/Controllers/Api/PlaidConnectionController.php#L17) exchanges the token, scopes the Item, records the encrypted credential and enqueues sync on creation or manual refresh. [PlaidWebhookSignature.php:11-56](../../api/app/Services/Banking/PlaidWebhookSignature.php#L11) checks the signed body and time with a cached verification key. [PlaidWebhookController.php:15-35](../../api/app/Http/Controllers/Api/PlaidWebhookController.php#L15) accepts the relevant sync notification. The notification tells Rasin to fetch changes.

The two Sandbox credential settings are present. The inbound route is `POST /api/bank-connections/plaid/webhook`. The handler dispatches for TRANSACTIONS with SYNC_UPDATES_AVAILABLE when the Item is known. The callback URL is absent. A local worker can process already queued work, but starting a worker creates no bank event. Without a tunnel, use manual Sandbox refresh or propose a bounded scheduled catch-up with the existing cursor service. For deployment, configure an approved reachable HTTPS callback, verify existing Items are enrolled and test delivery. Include delayed pages, duplicate delivery, provider downtime and ITEM_LOGIN_REQUIRED. [Plaid webhooks](https://plaid.com/docs/api/webhooks/) and [transaction updates](https://plaid.com/docs/transactions/transactions-data/) explain why arrival is asynchronous.

## Stripe · CONFIGURATION REQUIRED

[StripeService.php:37-74](../../api/app/Services/Billing/StripeService.php#L37) rejects the current setup before checkout. The test secret and price identifier have plausible formats. The signing secret is absent. Remote price, account match and portal configuration are unverified. The code checks an active test $19.99 USD monthly price. Hosted redirect needs no React publishable key here.

[StripeService.php:90-159](../../api/app/Services/Billing/StripeService.php#L90) uses idempotency, subscription checks and session reuse. [StripeWebhookController.php:18-35](../../api/app/Http/Controllers/Api/StripeWebhookController.php#L18) validates signed events and excludes live mode. [StripeReconciler.php:19-155](../../api/app/Services/Billing/StripeReconciler.php#L19) processes event IDs within a customer lock and refreshes provider state. [BillingSection.jsx:20-51](../../rasinmvp-web/src/features/app/BillingSection.jsx#L20) polls after return. The return URL alone must never grant access. The inbound route is `POST /api/billing/webhook/stripe`. The reconciler handles customer.updated, checkout.session.completed, customer.subscription events for created, updated, deleted, paused and resumed, and invoice events for created, finalized, paid, payment_succeeded, payment_failed, marked_uncollectible and voided. Confirm schema first, then use a test listener in an approved session, complete checkout and compare local state with invoice, receipt, portal, cancellation and admin reporting. Simulate duplicates, reverse order and missing callbacks. Reconcile existing subscriptions before changing any access decision. See [Stripe testing](https://docs.stripe.com/testing) and [webhook forwarding](https://docs.stripe.com/webhooks).

## Gemini · INACTIVE

Two independent switches control inference. [TransactionSuggestion.php:22-71](../../api/app/Services/Categorization/TransactionSuggestion.php#L22) selects merchant and keyword matches first. Only eligible unmatched rows are sent to the gemini queue after commit. [SuggestWithGemini.php:16-69](../../api/app/Jobs/SuggestWithGemini.php#L16) rechecks user, pending state, saved choice and input snapshot. [GeminiCategorizer.php:27-77](../../api/app/Services/Categorization/GeminiCategorizer.php#L27) restricts transaction input to date, description, merchant and amount and checks the selected active system category. No model-created category or approval follows. [GeminiClient.php:28-73](../../api/app/Services/Gemini/GeminiClient.php#L28) has bounded timeouts. A key and model passed local checks, but the queue condition returned false.

[ChatController.php:15-46](../../api/app/Http/Controllers/Api/ChatController.php#L15) requires prior approval and stores the question and response. [AppServiceProvider.php:47-54](../../api/app/Providers/AppServiceProvider.php#L47) resolved the demo assistant. Model chat is question-based. No evidence shows it can query complete books or edit records. Run fake success, invalid response, outage, privacy and delayed-answer tests first. Then, with authorization, try one synthetic uncategorized row and a separate synthetic question. Record model attribution, never payloads. Review [Gemini data terms](https://ai.google.dev/gemini-api/terms) before sending any financial or identifying information. Unpaid service data may be used for improvement and human review under applicable terms.

## Email, contact and SMS · BLOCKED locally

- Password email fails during URL generation independently of SMTP. Configure a trusted SPA destination and verify construction in memory first. Never persist reset links in logs.
- [DailyDigestSender.php:18-45](../../api/app/Services/Notifications/DailyDigestSender.php#L18) requires the global switch and SMTP transport. A log mailer cannot deliver it. Configure a verified sender, bounce monitoring and an isolated test sink before enabling. Contact uses the visitor’s clipboard or mail client and bypasses Laravel.
- [TwilioSmsVerification.php:11-57](../../api/app/Services/Auth/TwilioSmsVerification.php#L11) uses Verify with server credentials. It returned unavailable. Enrollment and login share throttled session challenges. Establish a lost-phone recovery path before enrolling real users. Use a fake first, then only approved test recipients.

## What can be free?

| Service | Development option | Production decision |
|---|---|---|
| Bank | Sandbox synthetic accounts | [Plaid billing](https://plaid.com/docs/account/billing/) describes a limited Trial for eligible teams, including up to ten production Items for qualifying new US or Canadian teams. Check [product pricing](https://plaid.com/pricing/) and dashboard eligibility |
| Billing | [Stripe test mode](https://docs.stripe.com/testing) | [US domestic card pricing](https://stripe.com/pricing) lists 2.9% + $0.30 and [Billing pay-as-you-go](https://stripe.com/billing/pricing) lists 0.7% of billing volume. Verify applicable terms |
| Categorization | Existing local rules and fake HTTP responses | [Gemini pricing](https://ai.google.dev/gemini-api/docs/pricing) varies by model and quota. Plan for data handling and a spend limit |
| Mail | In-memory transport, no delivery | [Resend](https://resend.com/pricing) is one possible SMTP provider with a published free limit of 3,000 per month and 100 per day. No selection or account verification made |
| OTP | Fake Verify responses | [Twilio trial](https://www.twilio.com/docs/usage/tutorials/how-to-use-your-free-trial-account) has restrictions. [US Verify pricing](https://www.twilio.com/en-us/verify/pricing) lists $0.05 per successful verification plus $0.0083 per SMS |
| Infrastructure | Local development | Host, TLS, queue supervision, database backups, monitoring and support remain unpriced |

A zero-provider-cost rehearsal can use synthetic CSV, rules, a demo assistant and fake mail, SMS and payment responses. No production budget or permanent free availability is established.

---

[Summary](00-executive-summary.md) · [Next · accounting and tax data flow](05-accounting-and-tax-data-flow.md) · [Evidence](14-evidence-index.md)


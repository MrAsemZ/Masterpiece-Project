# Rasin customer billing in Stripe Sandbox

The customer opens Profile → Billing, uses Stripe-hosted Checkout and returns to Rasin. Stripe sends a signed notification to Laravel. Rasin checks Stripe’s current records before displaying a plan or an invoice. A return URL alone never activates a subscription. The admin paying filter and admin subscription pages stay separate.

## Local setup

1. Use the same Stripe Sandbox for the API key, two recurring prices, CLI login and [customer portal settings](https://docs.stripe.com/customer-management/integrate-customer-portal). Enable payment method updates and cancellation there. Create active licensed USD Stripe Prices for $25 per month and $300 per year. Both charge for one unit.
2. Keep `STRIPE_SECRET_KEY`, `STRIPE_MONTHLY_PRICE_ID`, `STRIPE_YEARLY_PRICE_ID`, and `STRIPE_WEBHOOK_SECRET` in `api/.env`. Keep `STRIPE_PRICE_ID` set to the optional legacy $19.99 monthly Price ID if older subscriptions need reconciliation. All configured Price IDs must be distinct. Hosted Checkout needs no front-end Stripe key. Keep the return origin at `http://localhost:5173`.
3. With the owner's approval, check migration status and apply the pending Stripe migrations to the local development database. The four December 7 files create customers, subscriptions, invoices and delivery records. The December 11 file adds the unique customer mapping, current Checkout session and masked card fields. `2026_12_28_000003_add_paid_coverage_to_stripe_invoices.php` adds verified service dates for paid access. No reset or seeding is needed.
4. [Install the Stripe CLI](https://docs.stripe.com/cli/install) if it is missing. Open a new terminal and run the following commands. Choose the Sandbox when signing in.

```powershell
stripe login
stripe listen --all-snapshot --forward-to http://localhost:8000/api/billing/webhook/stripe
```

5. Set `STRIPE_WEBHOOK_SECRET` locally using the signing secret shown by [this listener](https://docs.stripe.com/cli/listen). Keep it out of chat and screenshots. Keep the listener running during the test. Start or restart Laravel on `http://localhost:8000` and the web app on `http://localhost:5173`. If either port is busy, identify its owner before continuing.
6. Sign in as a customer at [Profile → Billing](http://localhost:5173/app/profile#billing) and select Monthly or Yearly. Use only Stripe [test payment methods](https://docs.stripe.com/testing). Close the listener and local servers when finished.

## Manual checks

- Leave the Stripe payment page, then click the same plan to reopen it. Select the other plan to replace the unpaid page and open Stripe at the new price. If the earlier payment completed, Rasin shows that subscription instead of starting another one.
- Complete a test payment. When Checkout returns, Rasin verifies the saved session and its invoice directly with Stripe. Check for an active plan, a next charge date, and a paid invoice with **View receipt**. Check the CLI separately for signed delivery, which also handles customers who close Checkout before returning and payments for renewals.
- Before payment, open Import, Review Queue and AI Assistant to confirm their actions are locked and existing records remain visible. After Stripe confirms a paid invoice, reopen those pages. For expiry and renewal, use a disposable Sandbox account and the [Stripe billing simulation tools](https://docs.stripe.com/billing/testing/test-clocks). Confirm actions lock when the paid period ends and unlock after a successful renewal. Jobs skipped while locked do not replay automatically.
- Open **Manage billing**. Update the payment method, then schedule cancellation. Refresh after delivery and verify the masked card and the plan end date. An ended plan can subscribe again.
- A second customer cannot read the first customer's invoice. Admin and older impersonation sessions cannot open customer billing.
- If Billing cannot verify a payment, check that the session is paid in the same Sandbox and the Stripe migrations are applied. For a webhook delivery issue, confirm the listener targets this API and Laravel loaded its current signing secret. A generic CLI sample event lacks the customer mapping and subscription metadata from Rasin Checkout.
- For an invoice recorded before the coverage migration, resend the original signed `invoice.paid` or `invoice.payment_succeeded` event through Stripe if it is still available. Laravel retrieves and verifies the Stripe invoice again. A paid invoice without verified service dates cannot grant access.

## Code map

- `api/app/Services/Billing/StripeService.php` checks the plan, creates or reuses Checkout and portal sessions, and checks receipt destinations. An interrupted Checkout request reuses its attempt key. A provider-side error can be cached under that key under [Stripe's idempotency rules](https://docs.stripe.com/api/idempotent_requests).
- `api/app/Http/Controllers/Api/StripeWebhookController.php` verifies the original signed body. `api/app/Services/Billing/StripeReconciler.php` locks the customer, retrieves current Stripe state, checks ownership and price, and commits the event marker with the changes. Failed lookups can be retried. It stores neither the raw delivery nor hosted payment links.
- `rasinmvp-web/src/features/app/BillingSection.jsx` confirms payment on Checkout return, refreshes billing and paid access, and offers a retry if verification is unavailable. The response contract is in [user-app-endpoints.md](user-app-endpoints.md).

## Files changed in this billing pass

| File | Change |
| --- | --- |
| `api/config/rasin.php` | Read the local return origin. |
| `api/routes/api.php` | Restrict receipt identifiers to Stripe invoice IDs. |
| `api/database/migrations/2026_12_11_000001_track_stripe_checkout_and_masked_card.php` | Keep one mapping per customer, track Checkout and store masked card details. |
| `api/app/Models/User.php` | Treat unfinished subscriptions as existing subscriptions. |
| `api/app/Models/StripeCustomer.php` | Persist the Checkout session ID. |
| `api/app/Models/StripeSubscription.php` | Define terminal states and masked card fields. |
| `api/app/Models/StripeWebhookEvent.php` | Limit delivery tracking to event metadata and completion time. |
| `api/app/Http/Requests/Api/BillingIndexRequest.php` | Validate invoice pagination. |
| `api/app/Http/Requests/Api/BillingReceiptRequest.php` | Block receipts during impersonation. |
| `api/app/Http/Resources/Api/BillingResource.php` | Shape plan, renewal, cancellation, card and invoice data. |
| `api/app/Http/Controllers/Api/BillingController.php` | Scope plans, portal and receipts to the customer. |
| `api/app/Http/Controllers/Api/BillingCheckoutController.php` | Return the verified Checkout URL. |
| `api/app/Http/Controllers/Api/StripeWebhookController.php` | Verify signatures and reject live events. |
| `api/app/Services/Billing/BillingFailure.php` | Return safe customer-facing errors. |
| `api/app/Services/Billing/StripeService.php` | Verify pricing and handle Checkout, portal and receipts. |
| `api/app/Services/Billing/StripeReconciler.php` | Process signed events against current Stripe state and audit changes. |
| `api/tests/Feature/FakesStripe.php` | Simulate HTTP responses beneath the Stripe SDK. |
| `api/tests/Feature/BillingCheckoutTest.php` | Exercise price validation, interruptions, retries and session reuse. |
| `api/tests/Feature/BillingControllerTest.php` | Check pagination, isolation, portal requests and receipt destinations. |
| `api/tests/Feature/StripeWebhookTest.php` | Exercise signed deliveries, failures, ordering and updates. |
| `rasinmvp-web/src/features/app/ProfilePage.jsx` | Render the separate billing section. |
| `rasinmvp-web/src/features/app/BillingSection.jsx` | Handle Checkout returns, refresh, portal, invoice pages and receipts. |
| `rasinmvp-web/src/features/app/types.d.ts` | Document Checkout, additional statuses and scheduled end. |
| `rasinmvp-web/src/features/app/mocks.js` | Match the scheduled end field in sample responses. |
| `docs/user-app-endpoints.md` | Document the five billing endpoints and errors. |
| `docs/stripe-sandbox.md` | Record setup, manual checks and the change list. |
| `docs/rasin-project-brief.md` | Update progress and remaining integration work. |
| `PROJECT_PLAN.md` | Update Status and Roadmap. |

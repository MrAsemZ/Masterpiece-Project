# Account verification, daily email, SMS sign-in, and appearance

Customers can opt in to a daily email summary in **Profile → Daily email** and select their time zone. The email reports counts of new transactions, AI and rule suggestions, accepted suggestions, and categories changed before approval. It contains no amounts, merchant names, or transaction descriptions. Days without activity are skipped.

## Email setup

Keep `RASIN_DAILY_DIGEST_ENABLED` off until SMTP is ready. Set Laravel’s `MAIL_MAILER` to `smtp`, supply the server details, credentials, and sender address in the API environment, then enable the digest flag. Set `RASIN_DAILY_DIGEST_TIMEZONE` if you want a different default from UTC. The customer’s saved time zone takes precedence.

Run the Laravel scheduler in the deployed environment. The `rasin:digest` command checks every five minutes and sends for the completed local day from 00:05 through 01:04. A delivery claim prevents repeated sends for the same customer/date even if the command runs again. Failed or interrupted send attempts are recorded and do not retry automatically.

## Account email verification

When SMTP is available, signup sends a verification email. The link expires after 60 minutes by default and requires the customer to be signed in to the matching account. If it opens in a browser without a session, sign in there and reopen it. **Profile → Account details** shows the verified status. Select **Send verification email** to request another link. Customers can use their workspace while their email is still unverified. [Laravel email verification](https://laravel.com/docs/13.x/verification)

Verification uses the existing `email_verified_at` field. Set `APP_URL` to the public API origin and `FRONTEND_URL` to the site origin. On a local setup those origins are `http://localhost:8000` and `http://localhost:5173` respectively. Account links use the SMTP transport and do not use the daily digest flag. Registration stays available when SMTP is off. In that case Profile reports that verification email is unavailable.

Local checks used a fake mailbox to verify the signed link, expiry, account checks and resend limit. The local API later sent one real verification email through Gmail SMTP using an isolated test identity. The message appeared in the inbox, and the owner confirmed receipt. For a live account check, register with a mailbox you control and open the link in the same browser to confirm the result in Profile.

### Account verification changes

- `api/app/Services/Auth/AccountEmailDelivery.php` sends the verification notification when delivery is available.
- `api/app/Models/User.php` enables Laravel’s normal signup verification notification.
- `api/app/Providers/FortifyServiceProvider.php` generates signed links using the configured API origin.
- `api/app/Http/Requests/Auth/VerifyAccountEmailRequest.php` checks the signature and matching session.
- `api/app/Http/Controllers/Auth/AccountEmailVerificationController.php` confirms and resends verification.
- `api/routes/web.php` registers the link handler.
- `api/routes/api.php` exposes the verified state and resend action in the authenticated customer workspace.
- `rasinmvp-web/src/features/app/ProfilePage.jsx` shows the verified state and resend feedback.
- `rasinmvp-web/src/features/app/CustomerAuthPage.jsx` explains how to open a link after signing in.
- `rasinmvp-web/src/features/app/mockConfig.js` connects the Profile action to the live API.
- `rasinmvp-web/src/features/app/types.d.ts` describes the two session fields.
- `api/tests/Feature/AccountEmailVerificationTest.php` exercises signup, ownership, expiry, resend limits and unavailable delivery.
- `docs/review-workflow-plan.md` records the refund migration and regression results.

## SMS setup

Set `RASIN_SMS_PROVIDER=infobip` and supply `INFOBIP_BASE_URL`, `INFOBIP_API_KEY`, `INFOBIP_2FA_APPLICATION_ID`, and `INFOBIP_2FA_MESSAGE_ID` in the API environment. Configure a six-digit SMS template and a five-minute PIN lifetime. Use `INFOBIP_SMS_SENDER` if the account requires an explicit sender. The Infobip trial sends only to verified recipients. [Infobip 2FA API](https://www.infobip.com/docs/2fa-service/using-2fa-api)

Existing Twilio installations use the default `twilio` provider with `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, and `TWILIO_VERIFY_SERVICE_SID`. Changing providers requires a fresh code when a challenge is pending. [Twilio Verify API](https://www.twilio.com/docs/verify/api)

In **Profile → SMS sign-in**, enter your phone number with its country code and your current password. Enter the code in Rasin. After enrollment, a fresh sign-in requires a new code before the customer session opens. An unavailable provider does not bypass this requirement.

The local API uses the Infobip trial. The owner confirmed receipt of a real code sent through Rasin’s Infobip adapter. The isolated API tests confirmed enrollment, sign-in, incorrect-code handling, and provider failures with simulated responses. Entering a real code through the Rasin screens remains unverified.

## Appearance check

Use **Theme** in the customer navigation or on the sign-in screen. **System** follows the device setting and updates when it changes. **Light** and **Dark** override the device and persist on the browser after reload. The admin settings menu uses the same preference.

Without provider keys, you can still save and reload the email preference and test all three theme choices. Profile reports that live SMS and email delivery are unavailable. Browser tests simulate both providers and never send messages.

## Verification

- Local `rasinmvp`: both additive migrations were installed previously. Gmail SMTP delivery and Infobip SMS receipt were confirmed separately.
- PHPUnit on `rasinmvp_test`: 71 passed, 592 assertions. Tests use fake mail and Twilio responses.
- Frontend build: `✓ built in 307ms`. Lint exited 0 with an existing unused-import warning in `AdminLayout.jsx`.
- Edge fixtures passed at 390px and 1440px for saving email preferences, SMS enrollment and sign-in, read-only controls, app and admin themes, persistence, and OS preference changes. Edge and the test harness exited. No server, scheduler, or queue worker was started.

## API entry points

- `GET /api/notifications/daily-digest` and `PATCH /api/notifications/daily-digest` read and save `enabled` and `timezone`.
- `GET /api/security/sms` returns availability, enrollment, and a masked phone.
- `POST /api/security/sms/start` takes the phone and current password. `POST /api/security/sms/confirm` takes the code.
- `POST /login` returns an SMS challenge for enrolled customers. `POST /login/sms-otp` completes it.

## Changed areas

- `api/routes/api.php`, `api/routes/web.php`, and `api/routes/console.php`: profile, sign-in, and scheduled digest entry points.
- `api/config/rasin.php`: provider settings and digest flag.
- `api/database/migrations/2026_12_03_000002_create_daily_digest_tables.php` and `2026_12_03_000003_add_sms_otp_to_users.php`: delivery state, preferences, and verified phone fields.
- `api/app/Http/Controllers/Api/DailyDigestController.php`, `UpdateDailyDigestRequest.php`, and `DailyDigestPreferenceResource.php`: digest preference API.
- `api/app/Models/DailyDigestPreference.php`, `DailyDigestDelivery.php`, `app/Services/Notifications/DailyDigestSender.php`, and `app/Mail/DailyDigestMail.php`: delivery claims and counts-only email.
- `api/app/Http/Controllers/Api/SmsSecurityController.php`, `app/Http/Controllers/Auth/SmsLoginController.php`, `StartSmsEnrollmentRequest.php`, and `VerifySmsCodeRequest.php`: enrollment and OTP responses.
- `api/app/Http/Middleware/ChallengeSmsLogin.php`, `app/Providers/FortifyServiceProvider.php`, `app/Services/Auth/SmsChallenges.php`, and `TwilioSmsVerification.php`: password challenge, provider calls, and retry limits.
- `api/app/Models/User.php` and `app/Observers/AuditObserver.php`: encrypted phone and audit redaction.
- `api/tests/Feature/DailyDigestTest.php` and `SmsOtpTest.php`: feature verification.
- `rasinmvp-web/src/features/app/NotificationSettings.jsx`, `ProfilePage.jsx`, `CustomerAuthPage.jsx`, `mockConfig.js`, `dashboard-auth.css`, and `support-pages.css`: profile and sign-in controls.
- `rasinmvp-web/src/main.jsx`, `src/index.css`, and `src/features/theme/`: shared theme preference and tokens.
- `rasinmvp-web/src/features/app/CustomerLayout.jsx`, `customer-shell.css`, `import-review.css`, `src/features/admin/SettingsPanel.jsx`, and `styles/shell-overview.css`: customer and admin themed surfaces.
- `rasinmvp-web/docs/notification-browser-proof.cjs`: browser fixture harness.
- `PROJECT_PLAN.md`, `rasinmvp-web/DESIGN.md`, and this guide: roadmap, theme decisions, and setup.

# Authentication and permissions

The browser uses Sanctum cookies and Fortify. [lib/api.js:11-24](../../rasinmvp-web/src/lib/api.js#L11), [AuthProvider.jsx:13-61](../../rasinmvp-web/src/features/auth/AuthProvider.jsx#L13) and [Guards.jsx:1](../../rasinmvp-web/src/features/auth/Guards.jsx#L1) coordinate CSRF, current identity and redirects. [api/bootstrap/app.php:19-35](../../api/bootstrap/app.php#L19) attaches stateful API handling, suspended-account restrictions and impersonation guards to the applicable groups. Server behavior remains unverified over HTTP.

| Actor | Intended rights and evidence | Required real-session proof |
|---|---|---|
| Visitor | Public pages, registration, login, reset. auth:sanctum protects /api/user | No customer or admin data before authentication |
| Active customer | [EnsureCustomer.php:13](../../api/app/Http/Middleware/EnsureCustomer.php#L13) excludes admins. Controllers scope IDs by owner | Two browsers, own records visible and foreign batch, transaction, category, connection and receipt inaccessible |
| Suspended | [BlockSuspendedUser.php:22-46](../../api/app/Http/Middleware/BlockSuspendedUser.php#L22) rejects sign-in and protected requests. Logout is an intentional exception | Existing session cannot write, logout clears the session |
| Closed | Closed check precedes logout exception. [ImpersonationController.php:16-56](../../api/app/Http/Controllers/Admin/ImpersonationController.php#L16) restricts targets | Confirm closed target returns 403 and cannot be suspended through direct action |
| Admin | [EnsureAdmin.php:19-29](../../api/app/Http/Middleware/EnsureAdmin.php#L19) and routes protect operational reads and status actions | Excluded from customer operations and protected totals |
| Impersonating | [BlockWritesWhileImpersonating.php:21-46](../../api/app/Http/Middleware/BlockWritesWhileImpersonating.php#L21) admits reads, exit and special logout handling. [app/client.js:24](../../rasinmvp-web/src/features/app/client.js#L24) also blocks customer writes | Attempt real form and direct authenticated mutation with valid CSRF. Expect rejection, no side effects, admin pages inaccessible |
| Provider | Webhooks rely on signature verification, independent of a login | Synthetic signed event, changed body, replay and unrelated event |

## Recovery failure reproduced

A synthetic unsaved user was passed to the normal framework reset notification and the mail builder was invoked without sending. It threw **Symfony Component Routing RouteNotFoundException**. The registered route collection lacks password.reset. [fortify.php:134](../../api/config/fortify.php#L134) disables views and [fortify/routes/routes.php:59-61](../../api/vendor/laravel/fortify/routes/routes.php#L59) conditionally registers that GET. The framework notification in api/vendor/laravel/framework/src/Illuminate/Auth/Notifications/ResetPassword.php:90-96 needs a URL. [CustomerAuthPage.jsx:49-52](../../rasinmvp-web/src/features/app/CustomerAuthPage.jsx#L49) expects the token and email in a query on /app/reset-password.

Proposed fix in the app provider only. Build the destination from the trusted configured frontend origin and encode both parameters individually. Keep the existing broker and POST validation. Never log tokens, embed them in diagnostics, or construct links from a request host. Prove encoded email, trusted destination, generic request response, expiry, wrong identity, reuse rejection and successful sign-in. A mail fake alone can miss a link-construction exception.

## Session, audit and privacy checks

- Login OTP is customer-specific. [SmsChallenges.php:14-96](../../api/app/Services/Auth/SmsChallenges.php#L14) separates enrollment and login, encrypts the phone in the session and limits sends and verification. [SmsLoginController.php:16-24](../../api/app/Http/Controllers/Auth/SmsLoginController.php#L16) regenerates session state. Verify expiry, replay, failed attempts and a customer suspended during a challenge. No complete replacement or recovery flow was found.
- During impersonation the special POST logout handler restores the administrator and returns 204. Confirm this is the intended user-facing result and test refresh in a second tab. Test exit after the target is suspended or closed. Guard ordering may block exit. [TrackLastActive.php:12-26](../../api/app/Http/Middleware/TrackLastActive.php#L12) should skip impersonation and throttle ordinary updates to five minutes without an audit event.
- [AdminUserController.php:70-89](../../api/app/Http/Controllers/Admin/AdminUserController.php#L70) locks customer records and rejects repeated status operations. [User.php:59-66](../../api/app/Models/User.php#L59) filters admins out. No explicit closed-state check appears in this mutation. UI visibility alone cannot enforce the policy.
- [AppServiceProvider.php:61-125](../../api/app/Providers/AppServiceProvider.php#L61) registers observers and defined authentication events. [AuditObserver.php:19-39](../../api/app/Observers/AuditObserver.php#L19) includes bulk creations. [AuditObserver.php:97-102](../../api/app/Observers/AuditObserver.php#L97) and [AuditLogger.php:130-139](../../api/app/Services/AuditLogger.php#L130) exclude specific fields and secret-like keys. A single approval may change several audited entities. Check one event per intended change, no duplicates, no events for blocked writes or impersonation transitions, and append-only trigger enforcement.
- [ChatController.php:39-44](../../api/app/Http/Controllers/Api/ChatController.php#L39) stores free text in content. ChatMessage is observed. The key filter does not remove arbitrary sensitive text inside content or transaction descriptions. There is a second path independent of auditing. [AdminUserController.php](../../api/app/Http/Controllers/Admin/AdminUserController.php#L55) includes up to 100 recent chat messages in the detail payload, and [UserDetailPage.jsx](../../rasinmvp-web/src/features/admin/UserDetailPage.jsx#L106) renders the content in the Chat tab. Confirm authorized use, disclosure and retention for each path separately. Verify with a synthetic marker. Do not include real content in reports.

---

[Summary](00-executive-summary.md) · [Next · background processing](07-background-processing.md) · [Evidence](14-evidence-index.md)


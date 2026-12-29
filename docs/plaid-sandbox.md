# Plaid Sandbox backend

Plaid is the primary bank feed in the roadmap. This slice adds a Laravel Sandbox adapter and keeps the React app in JavaScript. The existing review queue receives posted USD transactions from checking, savings, and card feeds. Merchant rules take precedence over the local keyword categorizer. A’sem will wire the real AI and Stripe integrations.

| Method and path | Purpose |
| --- | --- |
| `POST /api/bank-connections/plaid/link-token` | Create a temporary Link token for the authenticated customer. Returns `{link_token, expiration}`. |
| `POST /api/bank-connections/plaid` | Exchange a `public_token` on the server, store the connection, and queue its initial sync. Returns `{connection}`. |
| `GET /api/bank-connections` | List the customer's connection summaries. Each summary has `id`, `status`, `last_synced_at`, `needs_attention_count`, `catch_up_configured` and `webhook_configured`. These flags describe configuration only. |
| `POST /api/bank-connections/{connection}/sync` | Queue another sync for the customer's connection. Returns `202 {queued: true}`. |
| `POST /api/bank-connections/plaid/webhook` | Check Plaid's ES256 signature, timestamp, and exact body hash before queuing a sync. |

The backend is pinned to Sandbox. It reads `PLAID_CLIENT_ID`, `PLAID_SANDBOX_SECRET`, and optional `PLAID_WEBHOOK_URL` from environment configuration. Keep the Sandbox secret and access token server-side. A configured webhook URL must be reachable from Plaid. A Laravel queue consumer is needed when using the database queue. The additive migration must be installed on the database used for live Sandbox testing.

Syncs persist the cursor after all pages are applied. Pagination restarts from the original cursor if Plaid reports a mid-sync mutation. A repeated provider transaction ID updates the same Rasin row. Bank-pending transactions wait until they post. Removed unapproved rows leave the review queue. Changes to approved rows produce a needs-attention flag without changing amounts or posting entries. CSV stays available for manual accounts. Reconciliation of overlapping CSV history and relinked bank accounts is a follow-up.

In a local or test app connected to Plaid Sandbox, matching Sandbox bank rows can go through manual category review and bulk confirmation. CSV overlaps and automatic approval rules still use their duplicate checks. The normal checks apply when the app or provider is in production mode.

The customer frontend starts at `/app/bank-connections`, with entry points from the dashboard and CSV import. It uses Plaid’s official JavaScript Link script on demand, then sends the temporary token to the existing API client. The customer can view status, check for available updates, or switch to CSV. Sync fetches updates already available from Plaid. It does not force the bank to refresh.

Automatic bank updates and automatic category suggestions are separate. If the webhook and scheduled catch-up are both off, the UI offers manual sync. With `RASIN_PLAID_CATCH_UP=true`, a running Laravel scheduler checks hourly for active connected or pending items whose last sync is missing or at least six hours old. The default queue performs the sync. Eligible new rows go to the Gemini queue after commit. The last-sync timestamp shows when Rasin pulled the feed.

## Live Sandbox check

The additive migration is installed on the local `rasinmvp` database. To run a live smoke check, configure Sandbox credentials server-side, use the regular API at `http://localhost:8000` and web app at `http://localhost:5173`, and run a queue worker if the API uses the database queue. Use a Plaid Sandbox institution in Link. For live webhook delivery, configure a reachable HTTPS webhook URL pointing at the endpoint above.

From the customer app, connect the Sandbox institution, check that the initial sync updates the last-sync time, and confirm that posted transactions appear for review. Then use Sync now and verify that repeated checks do not create duplicates. An existing connection or a manual sync alone cannot verify unattended delivery.

Start reading at `api/routes/api.php`, `api/app/Services/Banking/PlaidSync.php`, and `api/tests/Feature/PlaidSandboxTest.php`. The tests use HTTP fixtures and locally generated webhook signatures. Real Plaid Link and webhook delivery need a Sandbox connection to verify.

# Current architecture

The browser loads a React JavaScript application. [App.jsx:50-83](../../rasinmvp-web/src/App.jsx#L50) defines public, workspace, customer and admin routes. The two clients share credentialed HTTP in [lib/api.js:11](../../rasinmvp-web/src/lib/api.js#L11). [AuthProvider.jsx:13-61](../../rasinmvp-web/src/features/auth/AuthProvider.jsx#L13) loads identity, customer reads and writes use [app/client.js:8-42](../../rasinmvp-web/src/features/app/client.js#L8) and administrators use [admin/api.js:12-44](../../rasinmvp-web/src/features/admin/api.js#L12). A mock flag has different semantics in each client.

## Current paths

```mermaid
flowchart TD
  V[Visitor] --> P[Public pages and local sample]
  P --> R[React router and guards]
  R --> F[Fortify login and Sanctum session]
  F --> C[Customer API]
  F --> A[Admin API]
  C --> I[CSV import]
  C --> L[Plaid Sandbox exchange]
  L --> Q[Default queue]
  W[Signed Plaid callback] -. URL unset .-> Q
  Q --> Y[Cursor sync]
  I --> S[Rules and pending suggestions]
  Y --> S
  S -. disabled .-> G[Gemini queue]
  S --> U[Customer review]
  U --> J[Approval and journal in one transaction]
  J --> D[Verified ledger reports]
  D --> T[Explicit federal preview]
  C --> H[Demo assistant]
  C -. blocked .-> B[Test Stripe checkout]
  B --> X[Signed events and separate Stripe records]
  A --> Z[Legacy paid field and audit data]
  R --> M[Sample admin subscriptions]
  N[Digest schedule] -. disabled .-> E[Mail]
```

Solid lines indicate code paths. They do not establish successful runtime delivery. Laravel registered 62 route entries, including 47 under /api. See the [route inventory](03-api-connection-matrix.md).

## Boundaries and persistence

| Domain | Input and authority | Storage and return path |
|---|---|---|
| Session | Cookie, CSRF, server identity, effective user during impersonation | Users and sessions → /api/user → guards, navigation and read-only banner |
| Banking | Link token → public token exchange → encrypted provider credential | Plaid connections and account mappings → active cursor → connection list and status poll |
| Import | Customer-owned manual account and CSV or provider transaction ID | Import batches, transactions, suggestions and rules → queue, counts and transactions |
| Books | Customer approval → locked row → posting service | Journal entries and lines → verified reads → dashboard, chart of accounts and preview |
| Tax | Scenario, year and recorded payments | Read-only estimate plus payment history → tax screen |
| Chat | Explicit question after approval | Stored user and responder pair → history and local transcript |
| Billing | Signed test events and provider reconciliation | Separate customer, subscription, invoice and event records → customer profile |
| Admin | Admin guard and scoped queries | Users, suggestions and audit log → resources → React queries. Paid reporting uses a different authority |
| Operations | Database queue, cache locks and scheduler | Jobs, failed jobs, digest preferences and delivery claims → operator follow-up |

Migrations describe intended storage. The database was unavailable for inspection. An installed migration file, a service binding and a rendered fixture are three different kinds of evidence.

## Intended connections

```mermaid
flowchart LR
  A[Bank event or scheduled catch-up] --> B[One cursor sync per connection]
  B --> C[Deduplicate and resolve changes]
  C --> D[Rules then optional model]
  D --> E[Customer confirms exact reviewed values]
  E --> F[Owner ledger and supported estimates]
  F --> G[Refresh all affected views]
  H[Test checkout] --> I[Verified events and recovery]
  I --> J[Shared subscription policy]
  J --> K[Customer access and admin reporting]
  L[Trusted React reset link] --> M[Transactional email and recovery]
  N[Workers and scheduler] --> O[Health checks and actionable failures]
```

Keep approval explicit. Use one source of subscription truth after the owner selects it. Ensure a failed provider leaves manual work available. Capture the provider state, local persistence and refreshed UI separately for each proof.

## Where documentation drifts

The earlier project brief at [rasin-project-brief.md:68](../../docs/rasin-project-brief.md#L68) and historical milestones should be read alongside [AppServiceProvider.php:45-55](../../api/app/Providers/AppServiceProvider.php#L45) and [TaxController.php:14-28](../../api/app/Http/Controllers/Api/TaxController.php#L14). The posting binding is real, the default tax binding is a placeholder and the preview branches explicitly. The original 12-table status is historical. The migration inventory now includes bank, SMS, digest and billing changes. Historical test totals and manual bank results have not been carried forward as present-day passes.

---

[Summary](00-executive-summary.md) · [Next · frontend connection audit](02-frontend-connection-audit.md) · [Evidence](14-evidence-index.md)


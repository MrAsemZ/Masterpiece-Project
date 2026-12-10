# Integration notes for the API session — 2026-11-30

All changes in this pass are inside `rasinmvp-web`. API files were read only. No git commands, packages, migrations, database test suites, deletion, or server starts were used. The user explicitly requested real UI registration/import data; those records are retained.

## API-side work / gaps

1. **Owner calculations/posting remain placeholders.** Approval returns approved status, but the current `PlaceholderApprovalPosting` does not post a ledger entry. Dashboard totals are null; chart balances are placeholder zeros. The web must not supply these calculations. Tax has `is_placeholder:true` and is clearly labeled.
2. **Chart needs a machine-readable placeholder flag.** Unlike tax, chart has no `is_placeholder`. The web currently shows the placeholder notice based on the documented current implementation. Add a flag so it can stop showing that notice when real accounting is enabled.
3. **Missing proposed routes:** `POST /api/accounts`, `GET /api/billing`, `POST /api/billing/portal`, `GET /api/billing/invoices/{invoice}/receipt`. These are the only customer endpoint map entries still marked mocked. Account creation and billing mutations/downloads stay disabled; billing figures are explicitly Sample data.
4. **Profile email is separate.** `PATCH /api/profile` accepts name/business name only. The customer profile form now sends exactly those fields and displays email read-only. Fortify email update remains a separate existing contract, not silently included in profile saves.
5. **Assistant remains a demo responder.** Real POST/history persistence works, but the current API reply is a local placeholder with null source, not a model-generated financial answer. The web displays the returned content and does not invent provenance.
6. **Legacy glossary numerical examples need owner review.** The requested old Help definitions still contain tax examples; current tax output is expressly placeholder. The confidence definition was updated to the actual API bands (low <50, medium 50–79, high 80–100).
7. Password reset email/link lifecycle and real admin sign-in were not exercised. The owner will verify impersonation by hand, as requested.

The required real customer demo path has no unresolved failing HTTP response after registration. Financial readiness is still blocked by the intentional owner placeholders above, not by frontend calculations.

## Endpoint comparison and fixes

[Full contract / API route-resource / frontend type table](integration-endpoints.md).

- Real APIs are the default without an environment flag; removed simulated sessions and old mock financial mutation paths.
- Added dashboard state and tax placeholder fields; immediate completed imports now refresh the queue badge.
- Wired category save/reject/confirmation, tax payment list/create, and merchant rules. Saved categories take precedence over AI suggestions.
- Profile now PATCHes `/api/profile`; unified `/login` renders one implementation for both roles, with `/app/login` redirecting there.
- Assistant pages display chronological messages after reload and honor the 2000-character limit. Current account creation is disabled rather than creating fake accounts beside real data.

## Real API evidence

No route interception or API stubs were used. Buttons were activated with real `page.mouse.click` coordinates; fields were filled and the native select used keyboard navigation after clicking Edit category. Uploads used the file-input API with the [created CSV](evidence-integration/integration-purchases.csv). Requests went to `http://localhost:8000`; web ran at `http://localhost:5173`.

| Width | Result | Verified flow | Evidence |
| --- | --- | --- | --- |
| 390 | PASS | Register 201; import 202 with 2 purchases/1 invalid row; re-import 202 with 0 new/2 duplicates; suggestions; category PATCH 200; approve 200; bulk 200; badge 0; 2 approved transactions; placeholder tax; assistant 201 and persisted chronology; profile PATCH 200 and reload; real customer login 200 | [Requests/assertions](evidence-integration/results-1796048543022.json), [row error](evidence-integration/1796048543022-390-import-row-error.png), [deduplication](evidence-integration/1796048543022-390-reimport-deduplicated.png), [tax](evidence-integration/1796048543022-390-tax-placeholder.png), [profile](evidence-integration/1796048543022-390-profile-saved.png) |
| 1440 | PASS | Same full real flow, active dashboard/null-total state and Chart of Accounts; no page errors or page-level horizontal overflow on captured screens | [Requests/assertions](evidence-integration/results-1796048543022.json), [review](evidence-integration/1796048543022-1440-review-suggestions.png), [cleared queue](evidence-integration/1796048543022-1440-review-cleared.png), [transactions](evidence-integration/1796048543022-1440-transactions.png), [assistant](evidence-integration/1796048543022-1440-assistant.png) |

The import status GET was also checked against the same real session as a supplemental read (marked in the request log), since the API completes imports inline and no polling GET is needed in the UI. Screenshots were visually inspected for phone tax and desktop review. No contrast or assistive-technology certification is claimed.

Retained customers:

| Email | Run |
| --- | --- |
| `test+1796048462746@example.com` | Initial 390 run stopped because the proof clicked while the save button was still busy; retained imports and category change |
| `test+1796048504549@example.com` | Next 390 run found the assistant history-order bug; retained imports, approvals and conversation |
| `test+1796048543412@example.com` | Final 390 full PASS |
| `test+1796048544462@example.com` | Final 1440 full PASS |

Passwords were random, memory-only, and discarded when the browser proof ended. No credentials, cookies, CSRF values or authorization headers were written to evidence. No records were deleted.

Final browser output (`rtk proxy node docs/real-api-proof.cjs`, exit 0):

```text
PASS 390: real register/import/deduplicate/review/approve/bulk/transactions/tax/assistant/profile/login; test+1796048543412@example.com
PASS 1440: real register/import/deduplicate/review/approve/bulk/transactions/tax/assistant/profile/login; test+1796048544462@example.com
Closed all owned browser contexts and Edge process.
```

## Manual checks / not claimed passing

- Owner: real admin login and role redirect; start/exit impersonation and all read-only actions.
- Newly wired category create/confirmation/rejection, merchant rule POST and tax payment POST compile but were not included in the requested real-write proof; **UNVERIFIED end to end**. Tax payment amounts are records only and do not send money.
- Email reset delivery/link handling, password update, large pagination/filter combinations, and full keyboard/screen-reader review remain **UNVERIFIED**.
- Billing and bank-account creation await API routes. Dashboard/chart/tax accounting outputs await owner calculations. No frontend replacement calculations were added.

## Cleanup

Reused the already-running owner servers: port 5173, node PID 21332 (reuse previously authorized), and port 8000, PID 24644. Neither was started or stopped by this task. Browser contexts and Edge instances started by the final real proof were closed in `finally`; build/lint/harness commands exited. No dev server or watcher was started. A process inspection after all runs found no Edge process with the Playwright `remote-debugging-pipe` launch argument, including after the early harness failure. No owned browser remains running.

## Final checks and changed files

`rtk proxy npm run build`: exit 0; `✓ 2387 modules transformed.`; final line `✓ built in 304ms`.

`rtk proxy npm run lint`: exit 0; final output `> oxlint`, no warnings/errors.

- `src/App.tsx` — unified login route and compatibility redirect.
- `src/features/auth/LoginPage.tsx` — removed duplicate admin form; delegates to shared auth screen.
- `src/features/auth/AuthProvider.tsx` — real session/logout only; no demo bypass.
- `src/features/app/CustomerAuthPage.tsx` — auth links point to unified login.
- `src/features/app/CustomerLayout.tsx` — unauthenticated/logout navigation points to unified login.
- `src/features/app/mockConfig.ts` — all implemented routes real; new category/review/payment/rule keys.
- `src/features/app/client.ts` — real requests, API validation messages and isolated missing-route fallbacks.
- `src/features/app/types.ts` — dashboard state, placeholder flag and category/profile/payment/rule types.
- `src/features/app/mocks.ts` — existing fixtures aligned with added required type fields.
- `src/features/app/DashboardPage.tsx` — active state independent of null monetary totals.
- `src/features/app/ImportPage.tsx` — refresh after inline completed import.
- `src/features/app/ReviewPage.tsx` — persisted category priority/save, reject, category confirmation and bulk limit.
- `src/features/app/TransactionsPage.tsx` — merchant rule action per categorized row.
- `src/features/app/MerchantRuleButton.tsx` — confirmed merchant rule POST dialog.
- `src/features/app/TaxPage.tsx` — clear placeholder notice and payment component.
- `src/features/app/TaxPayments.tsx` — real payment list/create and cents input conversion.
- `src/features/app/AssistantPage.tsx` — chronological history, length limit and cache refresh.
- `src/features/app/ProfilePage.tsx` — required business name; email read-only for PATCH contract.
- `src/features/app/AccountsPage.tsx` — current placeholder notice and unavailable-create state.
- `src/features/app/HelpPage.tsx` — confidence bands match the API.
- `docs/integration-update.cjs` — idempotent source-edit helper retained for review.
- `docs/real-api-proof.cjs` — real pointer proof; intentionally creates and retains test customers/data.
- `docs/evidence-integration/` — CSV, screenshots and sanitized URL/status/assertion records, including earlier failures.
- `docs/integration-endpoints.md` — complete comparison table and resource fields.
- `docs/integration-notes.md` — API handoff, proof and limitations.
- `docs/status-web.md` — current integration summary above historical build report.
- `dist/` — regenerated production output.

No `api/`, root docs, PROJECT_PLAN.md, dependency, agent or configuration files were changed. The existing endpoint mock map was updated as requested. No new monetary aggregate or tax calculations were added.

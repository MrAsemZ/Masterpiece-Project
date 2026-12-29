# End-to-end journeys

No journey has a complete live pass. Each row gives the intended outcome, what the investigation established, the first missing connection and an acceptance test for an approved isolated environment. References E1–E8 are in the [evidence index](14-evidence-index.md).

| Journey | Expected result | Evidence and first gap | Action and release proof |
|---|---|---|---|
| 1 · Visitor → registration → workspace → plan | Create business, receive a starter workspace and see accurate billing options | E2, E6, E7. Routing simulated. Real session and starter data blocked by MySQL. No entitlement gate located | M0 and M7. Register A, reload, verify correct initial account and test the owner’s access policy before and after payment |
| 2 · Link → automatic sync → review | New bank data becomes pending once | E2, E3, E7. Simulated Link and refresh. No callback URL or observed worker | M5. Connect a synthetic Item, process first and later deltas, repeat the callback, verify one copy and cursor progress |
| 3 · CSV → pending → replay | Valid rows retained, errors explained, same-day repetitions preserved | E7 multipart and replay exercises use simulated counts. Overlap with connected accounts unresolved | M0 and M3. Replay a four-row fixture with two identical rows, then a partially overlapping file and a separate bank copy. Compare rows and batches |
| 4 · Suggestion → approval → books → tax | Correct choice, one entry and refreshed eligible totals | E4, E7. Confidence boundaries and dialog behavior checked. No real write or stale snapshot verification | M2–M4. Pause at confirmation, edit elsewhere, require reconfirmation, approve once and reconcile journal, dashboard and explicit preview |
| 5 · Subscribe → invoice → portal → admin | Verified subscription controls expected access and reports | E3. Local signing configuration fails. Paid field disconnected and admin sample remains | M7. Test completion, delayed event, duplicate, payment failure, cancellation and renewal. Compare customer and admin state after each |
| 6 · Daily summaries | Opted-in customer receives one accurate local-day message | E3. Availability false. Scheduler execution unverified | M6. Use fake time and SMTP sink. Cover midnight, time-zone transition, inactivity, opt-out, two invocations and partial delivery failure |
| 7 · SMS enrollment → login → recovery | Password plus second factor, safe recovery | E3 and E7. Unavailable provider and simulated states. Phone loss flow missing | M1 and M6. Fake challenge, test expiry, replay and throttling, then prove owner-approved recovery without bypass |
| 8 · Assistant and learning | Ask after first approval, identify source, preserve a decision | E3 and E7. Demo binding. Gemini fixture cannot establish live inference | M5. Exercise merchant rule, keyword, unmatched and provider failure separately. Verify explicit question, stored pair and tenant separation |
| 9 · Admin → status → impersonation → return | Scoped reads, blocked writes and restored admin | E2 and E7. Dialog, undo, focus and navigation simulated. No live enforcement proof | M0 and M2. Two real sessions, compare before and after for blocked requests and status no-ops. Repeat after target suspension |
| 10 · Failure → recovery | No lost access, duplicate financial changes or hidden broken reports | E4. Reset notification fails. Approved bank change may block reports without a clear transaction | M1 and M3. Generate a synthetic reset link in memory, test expiry and reuse. Simulate a corrected bank item and follow it to owner-approved resolution |

## Evidence required to close a journey

Use two synthetic customers and a separate administrator. Record the initial state, sanitized method and path, HTTP status, changed entity counts, final displayed result after reload and the same check from the second tenant. For asynchronous work, capture the queued, processed and refreshed states separately. Never store raw headers, reset URLs, codes, answers, bank payloads or credentials. Mark partial evidence by layer and record anything skipped.

---

[Summary](00-executive-summary.md) · [Next · product gaps](09-product-gaps.md) · [Evidence](14-evidence-index.md)


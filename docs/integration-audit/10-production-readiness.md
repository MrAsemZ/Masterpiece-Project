# Production readiness

## Decision by use case

| Use case | Decision | Conditions |
|---|---|---|
| Local frontend review | GO with fixtures | Use synthetic data, identify sampled operations and keep provider calls intercepted |
| Live local product demo | HOLD | Establish MySQL and isolated sessions, verify starter accounts and one real CSV-to-book flow |
| Private beta | NO-GO today | Close financial, privacy, account recovery and tenant isolation gates. Disable and disclose any unready optional service |
| Paying customers | NO-GO | Demonstrate subscription truth, permitted access, receipts, cancellation, support and owner-approved scope |
| Production | NO-GO | Requires deployment architecture, approved production integrations, verified backups, operational ownership and launch review |

These decisions apply to the observed local snapshot. A missing local worker does not prove the state of a remote deployment. No deployment was examined. Sandbox guards must stay intact until a separately reviewed production design exists.

## Release checklist

- [ ] **Database and restore** — Confirm actual schema, indexes, audit triggers and required seed categories. Rehearse backup restore in a separate owner-approved environment. Document restore point, duration and checksums without exposing records.
- [ ] **Identity** — Test real cookie login, expiry, reset, logout, profile policy, SMS loss and account state transitions with two synthetic customers and one admin. Prevent private data surviving a user switch.
- [ ] **Financial correctness** — Resolve F03–F05, reconcile the [book examples](05-accounting-and-tax-data-flow.md), demonstrate unsupported cases and obtain owner acceptance for the federal preview.
- [ ] **Data boundaries** — Verify permission checks, redaction of free text, secret handling, billing receipt ownership and provider data minimization. Agree retention, incident and account-closure procedures.
- [ ] **Provider reliability** — Demonstrate signed delivery, replay, ordering, timeouts and disabled settings. Reconcile payment and bank changes before retry. Distinguish queued, pending and confirmed states in the UI.
- [ ] **Deployment** — Require HTTPS, correct trusted origins, secure cookie policy, debug disabled, per-environment credentials, protected logs, shared cache when required and a rollback rehearsal. Local debug is enabled.
- [ ] **Operations** — Name the responder for dead workers, stale jobs, missing callbacks, failed mail, high provider usage and ledger exceptions. Monitor timestamps, error rates and queue depth. A healthy /up alone is insufficient.
- [ ] **UX and claim review** — Recheck visible samples, provider outages, no-data and error behavior. Test actual keyboard and screen reader output, touch targets, contrast, native zoom, reduced motion and dark mode. Review legal and support copy with the owner.
- [ ] **Commercial scope** — Agree billing entitlement, tax limitations, recovery, cancellation and the launch feature set. Test that promotional claims match enabled capabilities.

## Performance and failure rehearsal

No load generator was run. Use approved isolated data only. Set budgets with the owner before measuring. Increase concurrency gradually and stop on inconsistencies, sustained errors or resource saturation. Keep providers faked and record sample size, machine, data volume, warm versus cold state, median and tail latency, peak memory, query count, failure rate and queue age.

| Test | Exercise | Invariant and measurement |
|---|---|---|
| PERF-01 | New versus long-history dashboard and chart | Same signed totals, verified reads, bounded memory and query growth |
| PERF-02 | CSV containing errors, valid repeats and replay | Stable batch counts, no duplicate journals, request duration and peak memory |
| PERF-03 | Concurrent review tabs and overlapping bulk selections | Exactly one posting per confirmed source, lock time and conflict rates |
| PERF-04 | Multi-page bank sync with duplicate and delayed callbacks | Cursor monotonicity under retries, queue lag and time to pending view |
| PERF-05 | Model timeouts and backlog while bank jobs continue | Independent queues, no late override and manual review remains usable |
| PERF-06 | Admin queries, digest window, webhook retries and browser refresh under load | Stable pagination, statement agreement, no duplicate sends or charges |

A failed financial invariant stops the rehearsal. Preserve sanitized evidence, isolate the affected workflow and ask the owner before any repair. A successful build alone cannot clear a gate.

---

[Summary](00-executive-summary.md) · [Next · environment and provider checklist](11-environment-and-provider-checklist.md) · [Evidence](14-evidence-index.md)


# Rasin integration audit

**WAMP follow-up** — [See the connected feature checks and screenshots](15-connected-feature-checks.md) for the subsequent React → Laravel → MySQL run. It supersedes the initial database blocker for the tested journeys below and confirms the stale bulk approval defect. The original baseline follows.

16 December 2026 · React client and Laravel API · local development snapshot

**Decision** — Use the current UI for a clearly labelled demonstration with fixtures. Hold real customer onboarding and charges. The first break we can reproduce without a database is password recovery. The most important financial question is whether a customer can approve a transaction that changed since they reviewed it.

## What is connected?

| Area | Implementation and connection | Evidence today | Main release gate | Priority |
|---|---|---|---|---|
| Public and onboarding | React pages, Fortify signup, shared login | Fixture render, registered routes | Recovery fails, no delivery | P0 |
| Bank | Sandbox Link, exchange, queued sync, verified callback handler | Code and configuration | No callback configured or scheduled catch-up | P1 |
| CSV | Multipart import, batch errors, duplicate checks | Browser fixtures | Real replay and overlapping bank history | P0 |
| Suggestions | Rules first, optional Gemini job | Queue eligibility false | Enable explicitly and run named worker | P1 |
| Review and books | Explicit confirmation, transactional posting, verified reads | Posting binding and UI fixtures | Changed-row risk and bank exceptions | P0 |
| Tax | Placeholder default, explicit 2026 federal preview | Binding and simulated views | Reconcile restricted case with ledger | P1 |
| Assistant | Demo responder selected | Resolved locally | Privacy and provider validation | P1 |
| Billing | Hosted test checkout, reconciliation, receipts | Configuration check fails | Signature secret, schema, access policy | P0 |
| Admin | Customer operations wired, subscriptions sampled | Routes and simulated UI | Paid scope disconnected from new billing data | P0 |
| Mail and SMS | Opt-in digest, Verify challenge | Both availability checks false | Delivery, recovery and scheduler | P1 |
| Operations | Database queue and sessions | Database probe blocked | Prove schema and test isolation | P0 |

## Twenty practical answers

1. **Can a visitor sign up?** React posts to a registered Fortify endpoint. Real user creation and session cookies remain unverified.
2. **Can they recover access?** Constructing the notification threw RouteNotFoundException before delivery. React already has a reset page.
3. **Can they contact Rasin?** This build offers copy-to-clipboard. No message reaches support automatically.
4. **Can they connect a bank?** Sandbox code and key presence exist. Exchange and persisted accounts were not tested today.
5. **Will new transactions appear automatically?** Initial and manual sync enqueue work. This setup lacks a configured inbound Plaid callback and an independent catch-up schedule.
6. **Does CSV work without Plaid?** It has a separate import path. The UI exercised multipart data against fixtures. Replaying against MySQL remains open.
7. **What categorizes a purchase now?** Merchant rules, then keywords. Unmatched rows stay open.
8. **Does a high confidence score approve it?** No automatic approval path was found. Even a 100% rule needs a customer decision. Bulk approval requires an explicit request.
9. **Does the AI learn?** Saving a merchant rule affects future matches. Agreement is measured. No model training pipeline was found.
10. **Is the assistant live?** The container selected a placeholder. Its switch is independent of categorization.
11. **Are books real?** Laravel resolves the ledger implementation. A live balanced journal was not produced in this audit.
12. **Do charts read those books?** Report code reads verified entries. The rendered chart checks used fixtures.
13. **Is tax calculated?** Only an explicit supported preview selects the federal calculator. The default binding is a placeholder.
14. **Can customers pay today?** The local Stripe configuration guard rejected the current setup. No charge was attempted.
15. **Will a subscription unlock access?** Customer middleware checks identity and role. A subscription gate was not found.
16. **Will admin know who paid?** The legacy paid filter and the separate Stripe record set can disagree. Subscriptions still use sample data.
17. **Do daily emails go out?** The feature is unavailable locally. Delivery also requires opt-in, a suitable mailer and a running scheduler.
18. **Does SMS protect sign-in?** Enrollment and challenges exist. The configured provider is unavailable.
19. **Is customer isolation proven?** Guards and scoped queries exist. This run provides no live multi-tenant proof.
20. **What blocks an honest launch claim?** No database-backed end-to-end run, a reproduced recovery defect, financial review risks, and incomplete provider and billing operations.

## Recommended order

1. Restore local MySQL availability under owner control and prove test isolation. Inspect schema drift without applying it.
2. Repair the reset URL and capture a synthetic message in memory.
3. Prove that approval matches the exact reviewed row even across tabs.
4. Exercise CSV and bank overlap, corrections, removals and ledger recovery.
5. Confirm the supported ledger and tax examples with the owner.
6. Prove sandbox sync, retries, missed events and reconnection.
7. Exercise optional model fallback and assistant separately with synthetic data.
8. Establish delivery and account recovery before enabling notifications and SMS.
9. Reconcile Stripe test lifecycle, paid access policy and owner-controlled reporting.
10. Run an isolated full rehearsal, operational recovery and release review.

Start with **M0** in the [roadmap](12-implementation-roadmap.md). The first code change proposed is **M1**, a small password recovery fix. No implementation is authorized by this audit.

## Reading guide

- [01 · current architecture](01-current-architecture.md)
- [02 · frontend connection audit](02-frontend-connection-audit.md)
- [03 · api connection matrix](03-api-connection-matrix.md)
- [04 · external integrations](04-external-integrations.md)
- [05 · accounting and tax data flow](05-accounting-and-tax-data-flow.md)
- [06 · authentication and permissions](06-authentication-and-permissions.md)
- [07 · background processing](07-background-processing.md)
- [08 · end to end journeys](08-end-to-end-journeys.md)
- [09 · product gaps](09-product-gaps.md)
- [10 · production readiness](10-production-readiness.md)
- [11 · environment and provider checklist](11-environment-and-provider-checklist.md)
- [12 · implementation roadmap](12-implementation-roadmap.md)
- [13 · implementation prompts](13-implementation-prompts.md)
- [14 · evidence index](14-evidence-index.md)

---

[Next · current architecture](01-current-architecture.md) · [Evidence](14-evidence-index.md)


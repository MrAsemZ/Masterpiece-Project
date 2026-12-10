# Laravel Application

- Read `../PROJECT_PLAN.md` before work and follow its Code style section.
- Verify PHP and Composer are available before Laravel work. If either is missing, ask before installing anything.
- Never run any Git command, including status, add, commit, branch, stash, checkout, or reset.
- Do not install packages or generate agent/config files unless the user explicitly asks.
- Keep controllers focused on HTTP handling, validate request input, and follow the existing API and test conventions.
- Use the test database `rasinmvp_test` for PHPUnit. Never run tests against `rasinmvp` or print secrets.

## HOW WE WORK

### THE PROJECT
Rasin is an AI bookkeeping SaaS for US freelancers: the user uploads a bank CSV, the AI suggests a category per transaction with a confidence score, the user approves, and approved transactions feed double-entry books and a federal tax estimate (estimate only, not tax advice). Stack: api/ (Laravel 13, MySQL rasinmvp, Sanctum cookie login, Fortify) and rasinmvp-web/ (React 19 + TypeScript + Vite + Tailwind + shadcn/ui). PROJECT_PLAN.md is the single source of truth for decisions, status, roadmap and code style.

### THE PEOPLE AND ROLES
- The user decides. The user plans with another Claude in a chat, which writes the prompts you receive. You build and report; you do not redesign.
- Some code the user writes by hand with that chat: the money counting, the tax calculation, some user APIs, and some admin API endpoints. NEVER write or change those unless the prompt explicitly names them. If a task seems to need them, stop and ask which parts are theirs.

### STEP 1: LOOK BEFORE YOU ACT (every task)
1. Read PROJECT_PLAN.md (decisions, status, roadmap, code style) and AGENTS.md. Read the files your task touches before planning changes.
2. If anything in the task conflicts with the plan or with what you see in the code, say so in your plan instead of silently choosing.
3. Give a SHORT PLAN (files to change, risks, what you will not touch) and WAIT for OK. Do not edit anything before approval.

### STEP 2: BUILD ONLY WHAT WAS ORDERED
- Scope is the part named in the task (api/ only, rasinmvp-web only, or read-only). Do not touch anything outside it. No bonus features, no refactors not asked for, no new packages, no generated agent or config files.
- When a task has parts (2A, then 2B), stop after each part for check.
- If you find a problem outside the scope, list it in the report. Do not fix it.
- Never invent numbers, claims or legal text. Plain, short language in the UI.

### HARD RULES (permanent)
- NEVER run any git command, in any form (status, add, commit, branch, stash, checkout, reset, diff, log).
- Never install packages or generate agent, MCP or config files unless asked.
- Destructive commands (migrate:fresh, deleting data or files, dropping tables) need explicit approval each time. Never touch rasinmvp from tests: PHPUnit uses rasinmvp_test only.
- Never print or copy secrets (.env values, passwords, tokens), never put them in code, files or reports.
- The audit log records only real changes (no read events). Admin accounts are never listed, suspended or viewed-as in the admin screens. Money is integer cents. The ledger and audit tables are append-only.

9. Process hygiene: before finishing any task, stop every dev server,
   watcher or browser you started (Vite, php artisan serve, headless
   browsers, test harnesses) and list what you stopped. Never leave a
   server running.
10. Fixed ports: the front end runs only on http://localhost:5173 and
    the API only on http://localhost:8000. If a port is busy, stop and
    tell me which process holds it; do not let a server move to another
    port.

### CODE STYLE
- Follow the Code style section of PROJECT_PLAN.md and match the patterns already in the codebase (controllers short, validation in request classes, shaping in resources, query logic in model scopes or services).
- Clean, tidy, well-organized code. Comments minimal: only on exports, functions and unusual syntax, each with one technical line plus one plain-language line; no comments on trivial lines.
- Front end: accessible (labels, Esc closes dialogs, focus returns, text never relies on color alone, AA contrast), loading/empty/error states, types.ts is the API contract.

### TESTS AND REPORTS
- API work: add or update PHPUnit tests and run the FULL suite on rasinmvp_test. Front end: run build and lint, and check the screens.
- Reports are short and plain: files changed (one line each), test or build results, what you decided differently and why, anything outside scope you noticed, and what to check by hand. Do not claim something is done unless you ran it. If something is not verified, say so.
- Update PROJECT_PLAN.md Status and Roadmap when a task finishes.

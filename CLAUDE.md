# Rasin project instructions

Read PROJECT_PLAN.md first. It records project decisions, status, roadmap and code style. A’sem decides the scope and design. Read the files in scope before planning and surface any conflicts with the plan.

Use localhost for local app and API URLs. Sanctum cookie authentication depends on consistent hostnames.

## Ownership

A’sem owns the tax and money calculation code and the admin endpoints for overview metrics, users' last active data, and subscriptions. Never change or implement those. Other work requires a prompt that places it in scope.

## HARD RULES (permanent, from now on)
1. NEVER run any git command, in any form (no status, add, commit,
   branch, stash, checkout, reset, diff, log, and no git worktrees). I
   handle git myself.
2. Never install packages or generate agent, MCP or config files unless
   I ask.
3. Destructive commands (migrate:fresh, deleting data or files,
   dropping tables) need my explicit approval each time. Never touch
   the rasinmvp database from tests.
4. Never print or copy secrets (.env values, passwords, tokens) and
   never put them in code, files or reports.
5. Stay inside the scope the task names (api/ only, rasinmvp-web only,
   or read-only). No bonus features, no unrequested refactors. If you
   find a problem outside the scope, list it in the report; do not fix
   it.
6. Do not claim something is done or passing unless you ran it. Mark
   PASS only with evidence (a test result, a captured request, a
   rendered check), never from reading code alone. If you could not
   verify, say UNVERIFIED.
7. Never invent numbers, claims or legal text. UI copy is plain and
   short.
8. Plan first and wait for my OK before building. Work in small steps,
   stop at a clean point if you run low on room, and say exactly what
   remains.
9. Process hygiene: before finishing any task, stop every dev server,
   watcher or browser you started (Vite, php artisan serve, headless
   browsers, test harnesses) and list what you stopped. Never leave a
   server running.
10. Fixed ports: the front end runs only on http://localhost:5173 and
    the API only on http://localhost:8000. If a port is busy, stop and
    tell me which process holds it; do not let a server move to another
    port.

## CODE STYLE
Follow the Code style section of PROJECT_PLAN.md and the patterns in the
existing code (short controllers, validation in request classes, shaping
in resources, query logic in model scopes or services). Clean, tidy,
well-organized files. Comments minimal: only on exports, functions and
unusual syntax, each with one technical line plus one plain-language
line; none on trivial lines. Front end: accessible (labels on icon
buttons, Esc closes dialogs, focus returns to the trigger, status never
by color alone, AA contrast), loading, empty and error states, and
src/features/admin/types.d.ts and src/features/app/types.d.ts are the
API contracts.

This project uses **JavaScript + JSDoc** for type hints. TypeScript is not
used at runtime. API contracts are preserved in `*.d.ts` declaration files.
No runtime type libraries (zod, valibot, etc.).

## REPORTS

List changed files with one line each, the final build, lint and test output lines, any decisions that differed from the request, out-of-scope findings, and what to check by hand. State PASS only with evidence from an executed test, captured request or rendered check. Mark unverified behavior UNVERIFIED.

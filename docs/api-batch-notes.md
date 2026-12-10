# API batch notes

## 1. Last active

- What it does: Shows the last authenticated API activity in the admin users list and detail.
- How it works: The middleware updates the nullable timestamp only when it is missing or older than five minutes. It skips impersonation and uses a direct update that writes no audit row.
- Read first: `api/app/Http/Middleware/TrackLastActive.php`

## 2. Closed customer impersonation

- What it does: Returns 403 when an admin tries to view as a closed customer.
- How it works: The controller checks the customer's closed timestamp before changing the session.
- Read first: `api/app/Http/Controllers/Admin/ImpersonationController.php`

## 3. Repeated suspension changes

- What it does: Returns 422 when the customer is already in the requested suspension state.
- How it works: The controller locks the customer row, validates the current state, and logs only a successful state change.
- Read first: `api/app/Http/Controllers/Admin/AdminUserController.php`

## 4. AI category default

- What it does: Starts AI-created expense and excluded categories at 0% deductible and unreviewed.
- How it works: The creator ignores AI-supplied percentages and the model enforces the default on creation. Unreviewed categories never count as deductions.
- Read first: `api/app/Services/CustomCategoryCreator.php`

## 5. Part A tests

- What it does: Checks timestamp throttling, impersonation, repeated suspension requests, audit behavior, and AI category defaults.
- How it works: PHPUnit controls time and checks responses and database rows on `rasinmvp_test`.
- Read first: `api/tests/Feature/LastActiveTest.php`

## 6. Admin overview metrics

- What it does: Returns customer MRR in cents, signups over seven days, and AI accuracy with approval counts.
- How it works: The service counts paying customers using the same rule as the plan filter, multiplies by 1,999 cents, and shares the existing accuracy formula. The resource keeps the required trend fields with empty series.
- Read first: `api/app/Services/AdminOverviewMetrics.php`

## 7. Real overview data in React

- What it does: Switches the Overview metrics from fixtures to the live endpoint.
- How it works: The existing API wrapper uses the live path when the overview mock flag is false.
- Read first: `rasinmvp-web/src/features/admin/mockConfig.ts`

## 8. Local database reset and seed

- What it does: Recreates the `rasinmvp` schema and restores the system categories and admin account. The approved reset completed with 18 system categories, one admin, and zero customers.
- How it works: After explicit owner approval, confirm the database target, run `migrate:fresh`, and then run `CategorySeeder` and `AdminSeeder` in that order.
- Read first: `api/database/migrations/0001_01_01_000000_create_users_table.php`

## 9. Study notes

- What it does: Maps each batch item to its behavior and the first file to read.
- How it works: Start with the entry point listed for the item and follow its calls into the model, service, or resource.
- Read first: `docs/api-batch-notes.md`

## 10. Project status

- What it does: Records implementation and test status, and tracks the database reset separately.
- How it works: The project plan marks verified work complete and lists the local reset as pending until approved and run.
- Read first: `PROJECT_PLAN.md`

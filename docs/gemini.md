# Rasin’s optional Gemini integration

Rasin starts with local suggestions and a demo assistant. The two switches are independent. Adding a key alone enables neither feature.

## Before enabling

**Use a local workspace with synthetic data only.** The categorizer sends eligible transactions for every customer in that workspace. Google's [Gemini API terms for unpaid services](https://ai.google.dev/gemini-api/terms#unpaid-services) prohibit sensitive, personal or confidential input and describe how submitted content may be used. An automated filter cannot establish that a bank description or a question is safe. Leave both switches off for real data pending the owner's privacy, provider and billing review.

In the API's private environment, set `GEMINI_API_KEY` locally. Keep it out of browser settings, screenshots, logs and source files. Choose a model supported by the connected project. [Google lists Gemini 3.5 Flash-Lite](https://ai.google.dev/gemini-api/docs/models/gemini-3.5-flash-lite) under the identifier shown here. Check quota and billing in that project before proceeding.

```dotenv
GEMINI_MODEL=gemini-3.5-flash-lite
RASIN_CATEGORIZER=gemini
RASIN_ASSISTANT=gemini
QUEUE_CONNECTION=database
```

Reload Laravel configuration and restart the local API and queue workers after changing those settings. Run `php artisan queue:work --queue=default,gemini` from `api/` for local testing. If the default queue already has a worker, a separate `php artisan queue:work --queue=gemini` is sufficient. Stop any workers you start after testing. A synchronous queue skips model suggestions. Assistant messages use the API directly.

To disable, use `RASIN_CATEGORIZER=rule` and `RASIN_ASSISTANT=demo`, then reload the API and restart workers. Jobs check the switch at execution. Already queued jobs may run if the feature is enabled again before the queue drains.

## What happens to an import

1. [TransactionSuggestion](../api/app/Services/Categorization/TransactionSuggestion.php) applies the customer's exact merchant rule first. [KeywordCategorizer](../api/app/Services/Categorization/KeywordCategorizer.php) marks ambiguous movements such as settlements, refunds, payouts, reimbursements, personal spending, capital equipment and transfers for manual review. An incidental merchant keyword cannot give those rows a high score. A keyword hit with a conflicting payment direction also stays in manual review. Other local matches keep their categories.
2. CSV and Plaid schedule only remaining unmatched rows after commit. CSV queues jobs in groups. Each job contains the local owner and transaction IDs. Each eligible row can consume one model request, so start with a small file. Queue failure leaves the original suggestion in place.
3. [SuggestWithGemini](../api/app/Jobs/SuggestWithGemini.php) checks the active owner, pending transaction, bank feed and current suggestion. [GeminiCategorizer](../api/app/Services/Categorization/GeminiCategorizer.php) sends date, description, merchant and signed amount in cents. The schema lists active system category names. The request excludes customer identifiers, bank credentials, account data, custom categories and other transactions.
4. [GeminiClient](../api/app/Services/Gemini/GeminiClient.php) uses Google's [generateContent API](https://ai.google.dev/api/generate-content) with a server-side header, disabled redirects and a ten-second timeout. It rejects obvious identifiers and credential patterns. Truncated, blocked, malformed and unsuccessful responses leave the row for manual review. The updated worker can attempt a transient failure up to three times, with delays of 15 and 60 seconds. Restart long-running workers to load changed job code.
5. A valid [structured response](https://ai.google.dev/gemini-api/docs/structured-output) needs an allowed category name, an integer confidence from 0 through 100 and a short plain reason. Rasin locks and rechecks the transaction and suggestion before saving. A competing customer edit, review or bank change takes precedence. A successful update records `source=ai` and the model ID on the existing suggestion. Rule rows retain `source=rule`.

**Even a score of 100 leaves the transaction pending.** Confidence is a suggestion, never permission to post. The customer must explicitly approve. The worker never changes the transaction, creates a category, writes a journal entry or calculates tax.

## Assistant behavior

The history endpoint reports `provider` as `demo` or `gemini`. The customer still needs an approved transaction to ask a question. [GeminiAssistantResponder](../api/app/Services/Assistant/GeminiAssistantResponder.php) sends only the current question with general product instructions. It has no tools, conversation history, financial totals or transaction access. The answer's financial `source` remains null. Treat responses as unverified general help.

The API rejects detected identifiers and credentials with HTTP 422 in Gemini mode. A failed provider request returns HTTP 503. Neither failure saves a partial chat. Successful replies and questions are saved together after the HTTP call.

## How to check

[GeminiTest](../api/tests/Feature/GeminiTest.php) uses a generated dummy key, fake queues and fake HTTP under the test environment. It covers opt-in, payload boundaries, rollback, stale responses, malformed answers, provider failures, manual review and chat privacy. These checks do not measure a live model's accuracy or availability.

For a synthetic local check, import a new train ticket from a fictional rail company, a GitHub purchase and a vendor refund. Confirm the ticket remains pending while the worker runs. Use the Review source filters to separate saved AI suggestions, rule matches and rows without a proposed category across all pages. Counts follow the selected date range. The pending total includes all three groups. A row without a suggestion may be waiting, manual, rejected, or have no saved result. Opening a filter never submits data to the model.

The queue polls every five seconds while a visible row is queued, running, retrying or delayed. After 90 seconds in an active state, the current worker reports a delay. Duplicate requests stay blocked until a result, a failure or expiry of the ten-minute progress record. A terminal job failure appears as unavailable. Older workers must be restarted to pick up job changes. Check for updates reads the existing result. Ask Gemini for this transaction requests a new job for an eligible unmatched purchase. A missing progress record means the job state is unknown. The GitHub purchase should keep its local rule, and the refund should require manual review. Ask a general question about navigating Review and verify no financial source is shown.

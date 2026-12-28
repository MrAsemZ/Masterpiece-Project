const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const { chromium } = require('C:/Users/Orange/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const evidence = path.join(__dirname, 'evidence-integration');
fs.mkdirSync(evidence, { recursive: true });
const records = [];
const run = Date.now();
const csv = 'date,description,merchant,amount\n2026-11-30,Adobe software subscription,Adobe,-24.99\n2026-11-30,Adobe software subscription,Adobe,-24.99\ninvalid-date,Invalid row,Adobe,-5.00\n';
const csvPath = path.join(evidence, 'integration-purchases.csv');
fs.writeFileSync(csvPath, csv);

async function main() {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  try {
    for (const width of [390, 1440]) {
      const record = { width, email: `test+${run + width}@example.com`, result: 'RUNNING', assertions: [], requests: [], screenshots: [] };
      records.push(record);
      const save = () => fs.writeFileSync(path.join(evidence, `results-${run}.json`), JSON.stringify(records, null, 2));
      save();
      const context = await browser.newContext({ viewport: { width, height: 1000 } });
      const page = await context.newPage();
      page.setDefaultTimeout(15000);
      const pageErrors = [];
      page.on('pageerror', error => pageErrors.push(error.message));
      page.on('response', response => {
        if (response.url().startsWith('http://localhost:8000/')) record.requests.push({ method: response.request().method(), url: response.url(), status: response.status() });
      });
      async function click(locator) {
        await locator.waitFor({ state: 'visible' }); await locator.scrollIntoViewIfNeeded();
        await locator.click({ trial: true });
        const box = await locator.boundingBox(); assert.ok(box);
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
      }
      async function shot(name) {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${name}: no horizontal overflow`);
        const file = `${run}-${width}-${name}.png`;
        await page.screenshot({ path: path.join(evidence, file), fullPage: true });
        record.screenshots.push(file); save();
      }
      const responseFor = (method, pathname) => { const pending = page.waitForResponse(response => response.request().method() === method && new URL(response.url()).pathname === pathname); pending.catch(() => {}); return pending; };
      async function nav(name) { await click(page.getByRole('navigation', { name: 'Customer navigation', exact: true }).getByRole('link', { name, exact: true })); }
      try {
        await page.goto('http://localhost:5173/app/sign-up');
        await page.getByLabel('Name', { exact: true }).fill('Integration Customer');
        await page.getByLabel('Business name', { exact: true }).fill(`Integration Studio ${width}`);
        await page.getByLabel('Email', { exact: true }).fill(record.email);
        await shot('registration');
        const password = crypto.randomBytes(24).toString('base64url');
        await page.getByLabel('Password', { exact: true }).fill(password);
        await page.getByLabel('Confirm password', { exact: true }).fill(password);
        const registration = responseFor('POST', '/register');
        await click(page.getByRole('button', { name: 'Create account', exact: true }));
        const registered = await registration; assert.equal(registered.status(), 201, 'Real registration');
        await page.getByRole('heading', { name: 'Getting started', exact: true }).waitFor();
        record.assertions.push('Real registration 201; customer route /app and new-user checklist'); save();
        await shot('dashboard-new');
        await nav('Import');
        await page.getByLabel('Statement account', { exact: true }).selectOption({ index: 1 });
        await page.getByLabel('Statement file').setInputFiles(csvPath);
        const firstImport = responseFor('POST', '/api/imports');
        await click(page.getByRole('button', { name: 'Upload and categorize', exact: true }));
        const first = await firstImport; assert.equal(first.status(), 202);
        const firstBatch = (await first.json()).batch;
        assert.equal(firstBatch.status, 'completed'); assert.equal(firstBatch.imported_rows, 2); assert.equal(firstBatch.skipped_rows, 1); assert.equal(firstBatch.total_rows, 3);
        assert.equal(firstBatch.row_issues.length, 1); assert.equal(firstBatch.row_issues[0].line, 4);
        record.firstImport = firstBatch;
        await page.getByText(new RegExp(`Line 4:`)).waitFor();
        await page.getByRole('navigation', { name: 'Customer navigation' }).getByLabel('2 waiting').waitFor();
        await shot('import-row-error');
        const completedRead = await context.request.get(`http://localhost:8000/api/imports/${firstBatch.id}`, { headers: { Accept: 'application/json', Origin: 'http://localhost:5173', Referer: 'http://localhost:5173/' } });
        record.requests.push({ method: 'GET', url: completedRead.url(), status: completedRead.status(), supplemental: true });
        assert.equal(completedRead.status(), 200); assert.equal((await completedRead.json()).batch.imported_rows, 2);
        await click(page.getByRole('button', { name: 'Import another file', exact: true }));
        await page.getByLabel('Statement file').setInputFiles(csvPath);
        const repeatImport = responseFor('POST', '/api/imports');
        await click(page.getByRole('button', { name: 'Upload and categorize', exact: true }));
        const repeat = await repeatImport; assert.equal(repeat.status(), 202);
        const repeatBatch = (await repeat.json()).batch;
        assert.equal(repeatBatch.imported_rows, 0); assert.equal(repeatBatch.skipped_rows, 3);
        assert.equal(repeatBatch.row_issues.filter(item => item.reason.includes('Duplicate')).length, 2);
        record.repeatImport = repeatBatch;
        await page.getByText('Duplicate transaction.', { exact: false }).first().waitFor(); await shot('reimport-deduplicated');
        record.assertions.push('Two identical same-day purchases retained; invalid line 4 shown; re-import adds zero rows and reports two duplicates'); save();
        const queueResponse = responseFor('GET', '/api/review-queue');
        await click(page.getByRole('link', { name: 'Review transactions', exact: true }));
        const review = await queueResponse; assert.equal(review.status(), 200);
        const queue = await review.json(); assert.equal(queue.counts.pending, 2); assert.equal(queue.data.length, 2);
        assert.ok(queue.data.every(item => item.suggestion?.category && item.suggestion.confidence_band === 'high'));
        record.reviewIds = queue.data.map(item => item.transaction.id);
        await page.getByRole('article').first().waitFor(); await shot('review-suggestions');
        const row = page.getByRole('article').first();
        const transactionId = queue.data[0].transaction.id;
        await click(row.getByRole('button', { name: 'Edit category', exact: true }));
        await row.getByRole('combobox').press('Home');
        await row.getByRole('combobox').press('ArrowDown');
        await row.getByRole('combobox').press('Enter');
        const selectedCategory = Number(await row.getByRole('combobox').inputValue()); assert.notEqual(selectedCategory, queue.data[0].suggestion.category.id);
        const categoryResponse = responseFor('PATCH', `/api/review-queue/${transactionId}/category`);
        await click(row.getByRole('button', { name: 'Save category', exact: true }));
        const categorySaved = await categoryResponse; assert.equal(categorySaved.status(), 200); assert.equal((await categorySaved.json()).transaction.category_id, selectedCategory);
        await page.getByText('Category saved. Transaction is still waiting for approval.', { exact: true }).waitFor();
        const approvalResponse = responseFor('POST', `/api/review-queue/${transactionId}/approve`);
        await click(row.getByRole('button', { name: 'Approve', exact: true }));
        const singleApproval = await approvalResponse; assert.equal(singleApproval.status(), 200); assert.equal((await singleApproval.json()).transaction.status, 'approved');
        await page.getByRole('button', { name: 'Approve high confidence (1)', exact: true }).waitFor();
        await click(page.getByRole('button', { name: 'Approve high confidence (1)', exact: true }));
        const bulkResponse = responseFor('POST', '/api/review-queue/approve-bulk');
        await click(page.getByRole('button', { name: 'Confirm approval', exact: true }));
        const bulk = await bulkResponse; assert.equal(bulk.status(), 200);
        const bulkBody = await bulk.json(); assert.equal(bulkBody.approved_transaction_ids.length, 1); assert.equal(bulkBody.skipped_transaction_ids.length, 0);
        await page.getByRole('heading', { name: 'Nothing to review yet', exact: true }).waitFor();
        await page.getByRole('navigation', { name: 'Customer navigation' }).getByLabel('0 waiting').waitFor();
        await shot('review-cleared');
        record.assertions.push('Real suggestions rendered; PATCH category persisted; one approval and one bulk approval; queue and badge clear'); save();
        const transactionResponse = responseFor('GET', '/api/transactions');
        await nav('Transactions');
        const transactions = await transactionResponse; assert.equal(transactions.status(), 200);
        const transactionBody = await transactions.json(); assert.equal(transactionBody.total, 2); assert.ok(transactionBody.data.every(item => item.status === 'approved' && item.amount_cents === -2499));
        await page.getByRole('table').waitFor(); assert.equal(await page.getByText('-$24.99', { exact: true }).count(), 2); await shot('transactions');
        const taxResponse = responseFor('GET', '/api/tax-estimate');
        await nav('Tax Estimate');
        const tax = await taxResponse; assert.equal(tax.status(), 200); assert.equal((await tax.json()).is_placeholder, true);
        await page.getByRole('heading', { name: 'Placeholder estimate', exact: true }).waitFor();
        assert.ok(await page.getByText('Estimate only. Not tax advice.', { exact: true }).isVisible()); await shot('tax-placeholder');
        record.assertions.push('Transactions total remains two approved purchases; dollars rendered from cents; placeholder tax notice and disclaimer visible'); save();
        await nav('AI Assistant');
        await page.getByLabel('Your question', { exact: true }).fill('What can you tell me about these imported purchases?');
        const assistantResponse = responseFor('POST', '/api/assistant/messages');
        await click(page.getByRole('button', { name: 'Send question', exact: true }));
        const assistant = await assistantResponse; assert.equal(assistant.status(), 201);
        const messages = (await assistant.json()).messages; assert.equal(messages.length, 2); assert.equal(messages[1].role, 'assistant');
        await page.getByText(messages[1].content, { exact: true }).waitFor(); await shot('assistant');
        const assistantHistory = responseFor('GET', '/api/assistant/messages'); await page.reload(); await assistantHistory;
        await page.getByText(messages[1].content, { exact: true }).waitFor();
        assert.deepEqual(await page.locator('.support-message > strong').allTextContents(), ['You', 'Rasin']);
        await click(page.getByRole('navigation', { name: 'Account and help' }).getByRole('link', { name: 'Profile', exact: true }));
        await page.getByLabel('Full name', { exact: true }).fill(`Integration Updated ${width}`);
        await page.getByLabel('Business name', { exact: true }).fill(`Updated Studio ${width}`);
        const profileResponse = responseFor('PATCH', '/api/profile');
        await click(page.getByRole('button', { name: 'Save changes', exact: true }));
        const profile = await profileResponse; assert.equal(profile.status(), 200);
        await page.getByText('Account details saved.', { exact: true }).waitFor();
        await page.reload(); assert.equal(await page.getByLabel('Business name', { exact: true }).inputValue(), `Updated Studio ${width}`); await shot('profile-saved');
        record.assertions.push('Assistant message 201, persisted and chronological after reload; PATCH profile 200, name/business persisted after reload'); save();
        await nav('Chart of Accounts'); await page.getByText('Business Checking', { exact: true }).waitFor(); await shot('accounts');
        await nav('Dashboard'); await page.getByRole('heading', { name: 'Totals are not available yet', exact: true }).waitFor(); await shot('dashboard-active');
        await click(page.getByRole('button', { name: 'Log out', exact: true })); await page.waitForURL('**/login');
        await page.getByLabel('Email', { exact: true }).fill(record.email); await page.getByLabel('Password', { exact: true }).fill(password);
        const loginResponse = responseFor('POST', '/login'); await click(page.getByRole('button', { name: 'Log in', exact: true })); assert.equal((await loginResponse).status(), 200);
        await page.waitForURL('**/app'); await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
        await page.goto('http://localhost:5173/app/login'); await page.waitForURL('**/login');
        record.assertions.push('Active dashboard honors state with null totals; real logout/login routes customer to /app; old /app/login redirects to unified /login');
        assert.deepEqual(pageErrors, []); record.result = 'PASS'; save();
        console.log(`PASS ${width}: real register/import/deduplicate/review/approve/bulk/transactions/tax/assistant/profile/login; ${record.email}`);
      } catch (error) {
        record.result = 'FAIL'; record.error = error.message; save();
        await page.screenshot({ path: path.join(evidence, `${run}-${width}-failure.png`), fullPage: true });
        throw error;
      } finally { await context.close(); }
    }
  } finally { await browser.close(); console.log('Closed all owned browser contexts and Edge process.'); }
}
main().catch(error => { console.error(error.message); process.exitCode = 1; });

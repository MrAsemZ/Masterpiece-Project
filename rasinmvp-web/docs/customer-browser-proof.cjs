const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { chromium } = require('C:/Users/Orange/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root = path.resolve(__dirname, '..');
const fixture = require(path.join(root, 'src/features/app/mocks.ts'));
const evidence = path.join(__dirname, 'evidence-customer');
fs.mkdirSync(evidence, { recursive: true });
const records = [];
const clone = value => structuredClone(value);

async function main() {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  try {
    for (const width of [390, 768, 1440]) {
      const context = await browser.newContext({ viewport: { width, height: 1000 } });
      const page = await context.newPage();
      page.setDefaultTimeout(12000);
      const requests = [];
      const assertions = [];
      let session = null;
      let imported = false;
      let approved = false;
      let queue = clone(fixture.sampleReviewQueue);
      let categories = clone(fixture.sampleCategories);
      let failDashboard = false;
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route('**/src/features/app/mockConfig.ts*', async route => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replaceAll('mock: true', 'mock: false') });
      });
      await page.route('http://localhost:8000/**', async route => {
        const request = route.request();
        const url = new URL(request.url());
        const method = request.method();
        requests.push(`${method} ${url.href}`);
        const json = (body, status = 200) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
        const body = () => request.postDataJSON();
        if (url.pathname === '/sanctum/csrf-cookie') return route.fulfill({ status: 204 });
        if (url.pathname === '/api/user') return session ? json(session) : json({ message: 'Unauthenticated.' }, 401);
        if (url.pathname === '/register') {
          const values = body(); assert.ok(values.business_name);
          session = clone(fixture.sampleSession);
          session.user.name = values.name; session.user.business_name = values.business_name; session.user.email = values.email;
          return json({});
        }
        if (url.pathname === '/login') { session = clone(fixture.sampleSession); return json({}); }
        if (url.pathname === '/logout') { session = null; return json({}); }
        if (url.pathname === '/forgot-password' || url.pathname === '/reset-password') return json({});
        if (url.pathname === '/api/dashboard') return failDashboard ? json({ message: 'Test unavailable' }, 503) : json(approved ? { ...fixture.sampleDashboard, pending_review_count: queue.counts.pending } : { ...fixture.newCustomerDashboard, pending_review_count: imported ? queue.counts.pending : 0 });
        if (url.pathname === '/api/accounts') return json(fixture.sampleAccounts);
        if (url.pathname === '/api/categories' && method === 'GET') return json(categories);
        if (url.pathname === '/api/categories' && method === 'POST') { const category = { ...fixture.sampleCategories.data[2], id: 99, name: body().name, created_by: 'user' }; categories.data.push(category); return json({ category }, 201); }
        if (url.pathname === '/api/imports' && method === 'POST') { assert.ok(request.headers()['content-type'].includes('multipart/form-data')); imported = true; return json(fixture.sampleImportProcessing, 202); }
        if (url.pathname === '/api/imports/71') return json(fixture.sampleImportComplete);
        if (url.pathname === '/api/review-queue') return json(imported ? queue : fixture.emptyReviewQueue);
        const remove = ids => {
          queue.data = queue.data.filter(item => !ids.includes(item.transaction.id));
          queue.total = queue.data.length; queue.counts.pending = queue.total;
          for (const band of ['high', 'medium', 'low']) queue.counts[band] = queue.data.filter(item => item.suggestion.confidence_band === band).length;
          approved = true;
        };
        if (url.pathname === '/api/review-queue/552/approve') { assert.equal(body().category_id, 3); const transaction = { ...fixture.sampleReviewQueue.data[1].transaction, category_id: 3, category: fixture.sampleCategories.data[1], status: 'approved' }; remove([552]); return json({ transaction }); }
        if (url.pathname === '/api/review-queue/approve-bulk') { assert.deepEqual(body().transaction_ids, [551]); remove([551]); return json({ approved_transaction_ids: [551], skipped_transaction_ids: [] }); }
        if (url.pathname === '/api/tax-estimate') return json(approved ? fixture.sampleTaxEstimate : fixture.emptyTaxEstimate);
        if (url.pathname === '/api/transactions') return json(imported ? { ...fixture.sampleTransactions, last_page: 1, total: 3 } : fixture.emptyTransactions);
        if (url.pathname === '/api/chart-of-accounts') return json(fixture.sampleChartOfAccounts);
        if (url.pathname === '/api/billing') return json(fixture.sampleBilling);
        if (url.pathname === '/api/assistant/messages') return json(fixture.sampleAssistantHistory);
        return json({ message: `Unstubbed ${method} ${url.pathname}` }, 501);
      });
      async function click(locator) {
        await locator.waitFor({ state: 'visible' }); await locator.scrollIntoViewIfNeeded();
        const box = await locator.boundingBox(); assert.ok(box);
        await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
      }
      async function shot(name) {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${name}: no horizontal overflow`);
        await page.screenshot({ path: path.join(evidence, `${width}-${name}.png`), fullPage: true });
        assertions.push(`${name}: visible and no horizontal overflow`);
      }
      async function nav(name) { await click(page.getByRole('navigation', { name: 'Customer navigation', exact: true }).getByRole('link', { name, exact: true })); }
      await page.goto('http://localhost:5173/app/sign-up');
      await page.getByRole('heading', { name: 'Create an account' }).waitFor();
      await page.getByLabel('Name', { exact: true }).fill('Demo Customer');
      await page.getByLabel('Business name', { exact: true }).fill('Demo Studio');
      await page.getByLabel('Email', { exact: true }).fill('demo@example.test');
      assert.ok(await page.getByText("Rasin currently estimates federal tax for single filers. State income tax isn't included yet.").isVisible());
      await shot('signup');
      const password = crypto.randomBytes(18).toString('base64url');
      await page.getByLabel('Password', { exact: true }).fill(password);
      await page.getByLabel('Confirm password', { exact: true }).fill(password);
      await click(page.getByRole('button', { name: 'Create account', exact: true }));
      await page.getByRole('heading', { name: 'Getting started' }).waitFor();
      await shot('dashboard-new');
      await nav('Import');
      await page.getByLabel('Statement account', { exact: true }).selectOption({ index: 1 });
      await page.getByLabel('Statement file').setInputFiles({ name: 'demo.csv', mimeType: 'text/csv', buffer: Buffer.from('date,description,amount\n2026-10-14,Layout app monthly subscription,-24.99\n') });
      await click(page.getByRole('button', { name: 'Upload and categorize' }));
      await page.getByRole('heading', { name: 'Categorizing your transactions…' }).waitFor();
      assertions.push('processing state rendered');
      await page.getByRole('heading', { name: 'Import complete' }).waitFor();
      await shot('import-done');
      await click(page.getByRole('link', { name: 'Review transactions', exact: true }));
      await page.getByRole('heading', { name: 'Neighborhood Print Shop' }).waitFor();
      await shot('review');
      const low = page.getByRole('article', { name: 'Review Proof copies batch 3' });
      await click(low.getByRole('button', { name: 'Edit category', exact: true }));
      await low.getByRole('combobox').press('End');
      await page.getByRole('dialog').waitFor();
      await page.keyboard.press('Escape');
      await page.getByRole('dialog').waitFor({ state: 'hidden' });
      await page.waitForFunction(() => document.activeElement?.id === 'category-552');
      await low.getByRole('combobox').press('End');
      await page.getByRole('dialog').getByLabel('Category name').fill('Demo category');
      await shot('create-category');
      await click(page.getByRole('button', { name: 'Create category', exact: true }));
      await page.getByRole('dialog').waitFor({ state: 'hidden' });
      assert.equal(await low.getByRole('combobox').inputValue(), '99');
      await low.getByRole('combobox').press('Home');
      await low.getByRole('combobox').press('ArrowDown');
      await low.getByRole('combobox').press('ArrowDown');
      await low.getByRole('combobox').press('Enter');
      await click(low.getByRole('button', { name: 'Approve', exact: true }));
      await page.getByText('Transaction approved.', { exact: true }).waitFor();
      await low.waitFor({ state: 'detached' });
      const bulk = page.getByRole('button', { name: 'Approve high confidence (1)', exact: true });
      await click(bulk);
      await page.getByRole('dialog').waitFor();
      await page.keyboard.press('Escape');
      await page.getByRole('dialog').waitFor({ state: 'hidden' });
      await page.waitForFunction(() => document.activeElement?.tagName === 'BUTTON' && document.activeElement?.textContent?.includes('Approve high confidence'));
      assert.ok(await bulk.evaluate(element => document.activeElement === element), 'bulk focus returned');
      await click(bulk); await click(page.getByRole('button', { name: 'Confirm approval', exact: true }));
      await page.getByRole('heading', { name: 'Nothing to review yet' }).waitFor();
      await shot('review-empty');
      assertions.push('single approve sent changed category 3; bulk sent only high-confidence ID 551; Escape restored focus');
      await nav('Tax Estimate');
      await page.getByRole('heading', { name: 'Your estimate breakdown' }).waitFor();
      assert.ok(await page.getByText('Estimate only. Not tax advice.', { exact: true }).isVisible());
      assert.ok(await page.getByText('$4,739.00', { exact: true }).isVisible());
      await shot('tax');
      await nav('Dashboard'); await page.getByRole('heading', { name: 'Monthly net profit' }).waitFor(); await shot('dashboard-active');
      for (const [name, heading] of [['Transactions', 'Transactions'], ['AI Assistant', 'AI Assistant'], ['Chart of Accounts', 'Chart of Accounts']]) { await nav(name); await page.getByRole('heading', { name: heading, exact: true }).waitFor(); await shot(name.toLowerCase().replaceAll(' ', '-')); }
      await click(page.getByRole('navigation', { name: 'Account and help' }).getByRole('link', { name: 'Profile' }));
      await page.getByRole('heading', { name: 'Billing', exact: true }).waitFor(); await shot('profile');
      await click(page.getByRole('navigation', { name: 'Account and help' }).getByRole('link', { name: 'Help' }));
      await page.getByRole('heading', { name: 'Words we use' }).waitFor(); await shot('help');
      failDashboard = true;
      await page.goto('http://localhost:5173/app');
      await page.getByText('Could not load this page', { exact: true }).waitFor(); await shot('dashboard-error');
      failDashboard = false;
      await click(page.getByRole('button', { name: 'Try again', exact: true }));
      await page.getByRole('heading', { name: 'Monthly net profit' }).waitFor();
      assertions.push('category creation returned ID 99; create dialog Escape restored focus; dashboard error retry recovered');
      session.impersonating = { admin: { id: 1, name: 'Demo Admin' }, read_only: true };
      imported = true; queue = clone(fixture.sampleReviewQueue);
      await page.goto('http://localhost:5173/app/review');
      await page.getByText('Viewing as Demo Customer, read-only.', { exact: true }).waitFor();
      await page.getByRole('heading', { name: 'Neighborhood Print Shop' }).waitFor();
      assert.ok(await page.getByRole('button', { name: 'Approve', exact: true }).first().isDisabled());
      assert.ok(await page.getByRole('button', { name: 'Approve high confidence (1)' }).isDisabled());
      const writesBefore = requests.filter(item => /^(POST|PUT|PATCH|DELETE)/.test(item)).length;
      await click(page.getByRole('button', { name: 'Approve', exact: true }).first());
      await page.getByRole('article').first().focus(); await page.keyboard.press('a');
      await shot('impersonation-review');
      for (const [name, button] of [['Import', 'Upload and categorize'], ['AI Assistant', 'Send question'], ['Chart of Accounts', 'Add account']]) { await nav(name); await page.getByRole('button', { name: button, exact: true }).waitFor(); assert.ok(await page.getByRole('button', { name: button, exact: true }).isDisabled()); }
      await click(page.getByRole('navigation', { name: 'Account and help' }).getByRole('link', { name: 'Profile' }));
      assert.ok(await page.getByRole('button', { name: 'Save changes', exact: true }).isDisabled());
      assert.ok(await page.getByRole('button', { name: 'Update password', exact: true }).isDisabled());
      assert.equal(requests.filter(item => /^(POST|PUT|PATCH|DELETE)/.test(item)).length, writesBefore);
      assertions.push('impersonation blocked pointer and keyboard writes; import/chat/accounts/profile/password disabled; zero write requests');
      await shot('impersonation-profile');
      assert.deepEqual(errors, []);
      records.push({ width, result: 'PASS', assertions, requests: [...new Set(requests)], screenshots: fs.readdirSync(evidence).filter(name => name.startsWith(`${width}-`)) });
      fs.writeFileSync(path.join(evidence, 'results.json'), JSON.stringify(records, null, 2));
      await context.close();
      console.log(`PASS ${width}: signup, upload, single/bulk approval, category change, tax, responsive screenshots, impersonation; no page errors`);
    }
    const demo = await browser.newContext({ viewport: { width: 390, height: 1000 } });
    const demoPage = await demo.newPage();
    await demoPage.route('http://localhost:8000/**', route => route.fulfill({ status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) }));
    await demoPage.goto('http://localhost:5173/app/login');
    await demoPage.getByText('Sample data · Changes here affect this demo only.').waitFor();
    await demoPage.getByLabel('Email', { exact: true }).fill('demo@example.test');
    await demoPage.getByLabel('Password', { exact: true }).fill(crypto.randomBytes(18).toString('base64url'));
    const login = await demoPage.getByRole('button', { name: 'Log in', exact: true }).boundingBox();
    await demoPage.mouse.click(login.x + login.width / 2, login.y + login.height / 2);
    await demoPage.getByRole('heading', { name: 'Monthly net profit' }).waitFor();
    await demoPage.screenshot({ path: path.join(evidence, '390-default-mock-dashboard.png'), fullPage: true });
    fs.writeFileSync(path.join(evidence, 'default-mock.json'), JSON.stringify({ result: 'PASS', assertion: 'Default per-endpoint mock login and labeled active dashboard rendered without live API access.' }, null, 2));
    console.log('PASS default mock: pointer login and labeled active dashboard without live API');
    await demo.close();
  } finally { await browser.close(); }
}
main().catch(error => { console.error(error); process.exitCode = 1; });

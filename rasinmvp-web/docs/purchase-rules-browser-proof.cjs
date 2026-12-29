const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');

function playwright() {
  try {
    return require('playwright');
  } catch (error) {
    if (error.code !== 'MODULE_NOT_FOUND') throw error;
    return require('C:/Users/Orange/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
  }
}

const web = 'http://localhost:5173';
const api = 'http://localhost:8000';
const dist = path.resolve(__dirname, '..', 'dist');
const mime = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' };
const meals = { id: 7, name: 'Meals', kind: 'expense', is_reviewed: true, created_by: 'system', is_active: true };
const software = { ...meals, id: 9, name: 'Software & subscriptions' };
const pageData = { data: [], current_page: 1, last_page: 1, total: 0, per_page: 25 };
const transaction = { id: 34, category_id: 7, category: meals, amount_cents: -900, merchant: 'Studio Cafe',
  description: 'Lunch at Studio Cafe', status: 'approved', transacted_at: '2026-12-28' };

async function setup(browser, width, readOnly = false) {
  const context = await browser.newContext({ viewport: { width, height: 900 }, colorScheme: width === 390 ? 'dark' : 'light', serviceWorkers: 'block' });
  const requests = [];
  const errors = [];
  const merchantRules = [{ id: 1, merchant: 'Saved Books', category_id: 9, category: software, is_active: true }];
  const approvals = [{ id: 2, kind: 'recurring', enabled: false, category: meals, merchant: 'Legacy Cafe', amount_cents: 800 }];
  const reviewRows = [
    [50, 'Possible duplicate', 95, { possible_overlap: true }],
    [51, 'Changed by bank', 99, { needs_attention: true }],
    [52, 'Needs category review', 79, {}],
    [53, 'Another lower score', 75, {}],
    [54, 'Eligible purchase', 88, {}],
    [55, 'Changed after confirmation', 92, {}],
    [56, 'Later high score', 94, {}],
  ].map(([id, description, confidence, flags]) => ({
    transaction: { ...transaction, id, merchant: null, description, category_id: null, category: null, status: 'pending', needs_attention: !!flags.needs_attention },
    suggestion: { id, source: 'ai', origin: 'ai', category: meals, confidence, confidence_band: confidence >= 80 ? 'high' : 'medium' },
    possible_overlap: !!flags.possible_overlap,
    revision: String(id).padStart(64, '0'),
    suggestion_state: 'suggested',
  }));
  let nextId = 3;
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  page.on('pageerror', error => errors.push(error.message));
  await context.route('**/*', async route => {
    const request = route.request();
    const method = request.method();
    const url = new URL(request.url());
    if (url.origin === web) {
      const ext = path.extname(url.pathname);
      const file = path.resolve(dist, ext ? '.' + url.pathname : 'index.html');
      if (!file.startsWith(dist + path.sep)) return route.abort();
      try { return route.fulfill({ contentType: mime[ext || '.html'], body: await fs.readFile(file) }); }
      catch { return route.fulfill({ status: 404 }); }
    }
    if (url.origin !== api) return route.abort();
    const headers = {
      'access-control-allow-origin': web,
      'access-control-allow-credentials': 'true',
      'access-control-allow-methods': 'GET,POST,PATCH,OPTIONS',
      'access-control-allow-headers': request.headers()['access-control-request-headers'] || 'content-type',
    };
    function json(body, status = 200) {
      if (/^\/api\/(rules|purchase-rules|review-queue)(\/|$)/.test(url.pathname)) {
        requests.push({ method, url: url.href, status, body: request.postDataJSON() });
      }
      return route.fulfill({ headers, status, json: body });
    }
    if (method === 'OPTIONS' || url.pathname === '/sanctum/csrf-cookie') return route.fulfill({ headers, status: 204 });
    if (url.pathname === '/api/user') return json({
      user: { id: 2, name: 'Sample customer', is_admin: false },
      impersonating: readOnly ? { admin: { id: 7, name: 'Sample admin' }, read_only: true } : null,
    });
    if (url.pathname === '/api/review-queue') {
      const current = Number(url.searchParams.get('page') || 1);
      const high = reviewRows.filter(item => item.suggestion.confidence_band === 'high');
      const preview = url.searchParams.get('bulk_eligible') === '1';
      const rows = preview ? high.filter(item => !item.possible_overlap && !item.transaction.needs_attention && !item.transaction.category_id) : reviewRows;
      const perPage = preview ? Number(url.searchParams.get('per_page')) : 4;
      return json({ ...pageData, data: rows.slice((current - 1) * perPage, current * perPage), total: rows.length,
        current_page: current, last_page: Math.max(1, Math.ceil(rows.length / perPage)), per_page: perPage,
        counts: { pending: reviewRows.length, high: high.length }, source_counts: { ai: reviewRows.length, rule: 0, none: 0 } });
    }
    if (url.pathname === '/api/review-queue/approve-bulk' && method === 'POST') {
      const { transaction_ids, expected } = request.postDataJSON();
      if (transaction_ids.join(',') !== '54,55,56' ||
          !transaction_ids.every(id => expected[id]?.revision === String(id).padStart(64, '0') && expected[id].category_id === meals.id)) {
        return json({ message: 'Unexpected bulk confirmation.' }, 422);
      }
      reviewRows.splice(reviewRows.findIndex(item => item.transaction.id === 54), 1);
      reviewRows.splice(reviewRows.findIndex(item => item.transaction.id === 56), 1);
      const changed = reviewRows.find(item => item.transaction.id === 55);
      changed.transaction.category_id = software.id;
      changed.transaction.category = software;
      changed.revision = 'b'.repeat(64);
      return json({ approved_transaction_ids: [54, 56], skipped_transaction_ids: [55] });
    }
    if (url.pathname === '/api/categories') return json({ data: [meals, software] });
    if (url.pathname === '/api/accounts' || /^\/api\/bank-connections/.test(url.pathname)) return json(pageData);
    if (url.pathname === '/api/transactions') return json({ ...pageData, data: [transaction], total: 1 });
    const [, resource, identifier] = /^\/api\/(rules|purchase-rules)(?:\/(\d+))?$/.exec(url.pathname) ?? [];
    if (!resource) return json({ message: 'Fixture endpoint not supported.' }, 404);
    const suggests = resource === 'rules';
    const list = suggests ? merchantRules : approvals;
    if (method === 'GET') return json({ data: list });
    const body = request.postDataJSON();
    const category = [meals, software].find(value => value.id === body.category_id);
    if (method === 'POST') {
      const rule = { ...body, id: nextId++, category, ...(suggests ? { is_active: true } : { enabled: false }) };
      list.push(rule);
      return json({ rule }, 201);
    }
    const rule = list.find(item => item.id === Number(identifier));
    if (!rule) return json({ message: 'Rule missing.' }, 404);
    if (typeof body.enabled === 'boolean') {
      Object.assign(rule, suggests ? { is_active: body.enabled } : { enabled: body.enabled, first_purchase_date: body.enabled ? '2026-12-28' : null });
    } else {
      Object.assign(rule, body, { category }, suggests ? {} : { enabled: false, first_purchase_date: null });
    }
    return json({ rule });
  });
  return { context, page, requests, errors };
}

const writesFrom = requests => requests.filter(entry => entry.method !== 'GET');

async function flow(browser, directory, width) {
  const { context, page, requests, errors } = await setup(browser, width);
  try {
    await page.goto(web + '/app/purchase-rules');
    await page.waitForURL(web + '/app/rules');
    const match = name => page.locator('.purchase-rule-card').filter({ has: page.getByRole('heading', { name }) });
    await match('Saved Books').getByText('Category suggestion', { exact: true }).waitFor();
    const legacy = match('Legacy Cafe · exactly $8.00');
    await legacy.getByText('Paused', { exact: true }).waitFor();
    await page.getByRole('button', { name: 'New rule' }).click();
    const form = page.getByRole('dialog');
    await form.getByLabel('What should Rasin do?').selectOption('ai_category');
    await form.getByLabel('Expense category', { exact: true }).selectOption('9');
    const threshold = form.getByRole('spinbutton', { name: 'Minimum AI confidence (%)' });
    await threshold.fill('84');
    assert.equal(await threshold.evaluate(node => node.validity.rangeUnderflow), true);
    await threshold.fill('101');
    assert.equal(await threshold.evaluate(node => node.validity.rangeOverflow), true);
    await threshold.fill('85');
    const editor = width + '-custom-rule.png';
    await form.screenshot({ path: path.join(directory, editor), animations: 'disabled' });
    await form.getByRole('button', { name: 'Save as paused' }).click();
    const custom = match('Software & subscriptions · 85% AI confidence or higher');
    await custom.getByText('Paused', { exact: true }).waitFor();
    assert.deepEqual(writesFrom(requests)[0].body, { kind: 'ai_category', category_id: 9, minimum_confidence: 85 });
    await custom.getByRole('button', { name: 'Enable rule' }).click();
    const dialog = page.getByRole('alertdialog');
    await dialog.getByText(/next UTC day/).waitFor();
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.activeElement?.textContent === 'Enable rule');
    assert.equal(writesFrom(requests).length, 1);
    await custom.getByRole('button', { name: 'Enable rule' }).click();
    const confirmation = width + '-enable-rule.png';
    await dialog.screenshot({ path: path.join(directory, confirmation), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Enable auto-approval' }).click();
    await custom.getByText('Enabled', { exact: true }).waitFor();
    await custom.getByText(/2026-12-28/).waitFor();
    await custom.getByRole('button', { name: 'Edit rule' }).click();
    await form.getByRole('spinbutton', { name: 'Minimum AI confidence (%)' }).fill('98');
    await form.getByRole('button', { name: 'Save as paused' }).click();
    await match('Software & subscriptions · 98% AI confidence or higher').getByText('Paused', { exact: true }).waitFor();
    assert.deepEqual(writesFrom(requests)[2].body, { kind: 'ai_category', category_id: 9, minimum_confidence: 98 });
    await legacy.getByRole('button', { name: 'Edit rule' }).click();
    await form.getByLabel('Exact purchase amount (USD)', { exact: true }).fill('19.99');
    await form.getByRole('button', { name: 'Save as paused' }).click();
    await match('Legacy Cafe · exactly $19.99').getByText('Paused', { exact: true }).waitFor();
    assert.deepEqual(writesFrom(requests)[3].body, { kind: 'exact', merchant: 'Legacy Cafe', amount_cents: 1999, category_id: 7 });
    await match('Saved Books').getByRole('button', { name: 'Pause rule' }).click();
    await match('Saved Books').getByText('Paused', { exact: true }).waitFor();
    await page.goto(web + '/app/transactions');
    await page.getByRole('link', { name: 'Create rule', exact: true }).click();
    await form.waitFor();
    assert.equal(await form.getByRole('textbox', { name: 'Merchant name' }).inputValue(), 'Studio Cafe');
    assert.equal(await form.getByLabel('Category', { exact: true }).inputValue(), '7');
    await form.getByRole('button', { name: 'Save rule', exact: true }).click();
    await match('Studio Cafe').getByText('Enabled', { exact: true }).waitFor();
    assert.deepEqual(writesFrom(requests)[5].body, { merchant: 'Studio Cafe', category_id: 7 });
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
    assert.deepEqual(errors, []);
    const list = width + '-rules.png';
    await page.screenshot({ path: path.join(directory, list), fullPage: true });
    return { width, requests, screenshots: [editor, confirmation, list] };
  } finally {
    await context.close();
  }
}

async function bulkFlow(browser, directory, width) {
  const { context, page, requests, errors } = await setup(browser, width);
  try {
    await page.goto(web + '/app/review');
    const batch = page.getByRole('complementary', { name: 'Bulk approval' });
    await batch.getByText(/Possible duplicates need individual review/).waitFor();
    assert.equal(await page.getByText(/Check for a duplicate before approving/).count(), 0);
    assert.equal(await page.getByRole('link', { name: 'Compare transactions' }).count(), 0);
    await page.getByText('95% · high confidence', { exact: true }).waitFor();
    assert.equal(await batch.getByRole('button').count(), 1);
    await page.locator('.review-inbox .ir-pagination').getByText('Page 1 of 2', { exact: true }).waitFor({ state: 'attached' });
    const bulk = batch.getByRole('button', { name: 'Approve high confidence (3)', exact: true });
    await bulk.click();
    const dialog = page.getByRole('dialog', { name: 'Approve high-confidence suggestions?' });
    await dialog.getByText('Eligible purchase', { exact: true }).waitFor();
    await dialog.getByText('Changed after confirmation', { exact: true }).waitFor();
    assert.equal(await dialog.getByRole('listitem').count(), 3);
    assert.equal(await dialog.getByText('Changed by bank', { exact: true }).count(), 0);
    assert.equal(await dialog.getByText('Possible duplicate', { exact: true }).count(), 0);
    assert.equal(await dialog.getByText('Needs category review', { exact: true }).count(), 0);
    await dialog.getByText('Later high score', { exact: true }).waitFor();
    await page.waitForFunction(() => document.activeElement?.textContent === 'Cancel');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.activeElement?.textContent === 'Approve high confidence (3)');
    assert.deepEqual(writesFrom(requests), []);
    await bulk.click();
    const confirmation = width + '-bulk-confirmation.png';
    await dialog.screenshot({ path: path.join(directory, confirmation), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Confirm approval' }).click();
    await page.getByText(/2 approved\. 1 skipped\. Review again: Changed after confirmation/).waitFor();
    await batch.getByRole('button', { name: 'Approve high confidence (0)', exact: true }).waitFor();
    assert.equal(page.url(), web + '/app/review');
    const writes = writesFrom(requests);
    assert.equal(writes.length, 1);
    assert.deepEqual(writes[0].body.transaction_ids, [54, 55, 56]);
    assert.equal(writes[0].status, 200);
    assert.ok(requests.some(entry => new URL(entry.url).searchParams.get('bulk_eligible') === '1'));
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
    assert.deepEqual(errors, []);
    const receipt = width + '-bulk-receipt.png';
    await page.screenshot({ path: path.join(directory, receipt), fullPage: true });
    return { width, feature: 'bulk review', requests, screenshots: [confirmation, receipt] };
  } finally {
    await context.close();
  }
}

async function main() {
  const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'rasin-unified-rules-'));
  const browser = await playwright().chromium.launch({ channel: 'msedge', headless: true });
  try {
    const evidence = [];
    for (const width of [390, 1440]) {
      evidence.push(await flow(browser, directory, width));
      evidence.push(await bulkFlow(browser, directory, width));
      console.log('PASS ' + width + ': 85% rule saved, one bulk button finds eligible high-confidence rows across pages, Escape returns focus, confirmed request reports two approved and one skipped.');
    }
    const { context, page, requests } = await setup(browser, 390, true);
    try {
      await page.goto(web + '/app/rules');
      const enable = page.getByRole('button', { name: 'Enable rule', exact: true });
      await enable.waitFor();
      assert.equal(await enable.isDisabled(), true);
      assert.equal(await page.getByRole('button', { name: 'New rule' }).isDisabled(), true);
      for (const button of await page.getByRole('button', { name: 'Edit rule' }).all()) assert.equal(await button.isDisabled(), true);
      await page.goto(web + '/app/review');
      const bulk = page.getByRole('button', { name: 'Approve high confidence (3)', exact: true });
      await bulk.waitFor();
      assert.equal(await bulk.isDisabled(), true);
      assert.deepEqual(writesFrom(requests), []);
      evidence.push({ width: 390, readOnly: true, requests });
    } finally {
      await context.close();
    }
    console.log('PASS read-only: new, edit, enable and bulk approval disabled with no writes.');
    await fs.writeFile(path.join(directory, 'results.json'), JSON.stringify(evidence, null, 2));
    console.log('Evidence: ' + directory);
  } finally {
    await browser.close();
    console.log('Closed owned Edge browser and contexts.');
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });

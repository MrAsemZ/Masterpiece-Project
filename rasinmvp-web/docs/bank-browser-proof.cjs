const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');

const dist = path.resolve(__dirname, '..', 'dist');
const webOrigin = 'http://localhost:5173';
const apiOrigin = 'http://localhost:8000';
const sdkUrl = 'https://cdn.plaid.com/link/v2/stable/link-initialize.js';
const bankPath = '/app/bank-connections';
const initialSync = '2026-12-01T12:30:00.000000Z';
const nextSync = '2026-12-02T13:45:00.000000Z';

const account = {
  id: 1, name: 'Checking', code: '1000', type: 'asset', category_id: null,
  is_system: true, is_active: true, can_import: true,
};
const connection = { id: 41, status: 'pending', last_synced_at: null, needs_attention_count: 0 };
const dashboard = {
  state: 'new', period: { from: '2026-01-01', to: '2026-12-31' },
  onboarding: { first_import: false, first_approval: false, estimate_ready: false },
  pending_review_count: 0, totals: null, monthly_profit: [], next_tax_payment: null,
};
const queue = {
  data: [], current_page: 1, last_page: 1, per_page: 25, total: 0,
  counts: { pending: 0, low: 0, medium: 0, high: 0 }, updated_at: null,
};
const assetTypes = {
  '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.svg': 'image/svg+xml',
  '.png': 'image/png', '.woff2': 'font/woff2', '.ico': 'image/x-icon',
};

function fakeSdk() {
  globalThis.__bankFixture = { decision: 'cancel', opens: 0, destroys: 0 };
  globalThis.Plaid = {
    create(options) {
      if (options.token !== 'link-sandbox-fixture') throw Error('Unexpected fixture Link token.');
      return {
        open() {
          globalThis.__bankFixture.opens += 1;
          setTimeout(() => {
            if (globalThis.__bankFixture.decision === 'cancel') {
              options.onExit(null);
            } else {
              options.onSuccess('public-sandbox-fixture');
              options.onSuccess('public-sandbox-fixture');
            }
          }, 0);
        },
        destroy() { globalThis.__bankFixture.destroys += 1; },
      };
    },
  };
}

function playwright() {
  try {
    return require('playwright');
  } catch (error) {
    if (error.code !== 'MODULE_NOT_FOUND') throw error;
    return require('C:/Users/Orange/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
  }
}

async function serveApp(route, pathname) {
  const relative = path.extname(pathname) ? pathname.slice(1) : 'index.html';
  const file = path.resolve(dist, relative);
  if (!file.startsWith(dist + path.sep)) return route.fulfill({ status: 404 });
  try {
    return await route.fulfill({
      status: 200,
      contentType: assetTypes[path.extname(file)] ?? 'application/octet-stream',
      body: await fs.readFile(file),
    });
  } catch (error) {
    if (error.code === 'ENOENT') return route.fulfill({ status: 404 });
    throw error;
  }
}

async function makePage(browser, width, readOnly = false) {
  const context = await browser.newContext({
    viewport: { width, height: width === 390 ? 844 : 980 },
    serviceWorkers: 'block',
  });
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  const state = {
    sdkRequests: 0, exchangeBodyMatched: false, connections: [],
    listUnavailable: !readOnly, tokenUnavailable: !readOnly,
  };
  const requests = [];
  const pageErrors = [];
  const unexpected = [];
  if (readOnly) state.connections = [{ ...connection, status: 'connected', last_synced_at: initialSync }];
  page.on('pageerror', error => pageErrors.push(error.name));

  await context.route('**/*', async route => {
    const request = route.request();
    const url = new URL(request.url());
    const method = request.method();
    const endpoint = method + ' ' + url.pathname;
    if (url.origin === webOrigin) return serveApp(route, url.pathname);
    if (request.url() === sdkUrl) {
      state.sdkRequests += 1;
      return route.fulfill({ status: 200, contentType: 'application/javascript', body: '(' + fakeSdk.toString() + ')();' });
    }
    if (url.origin !== apiOrigin) {
      unexpected.push(url.origin);
      return route.abort();
    }

    const headers = {
      'access-control-allow-origin': webOrigin, 'access-control-allow-credentials': 'true',
      'access-control-allow-methods': 'GET, POST, OPTIONS',
      'access-control-allow-headers': request.headers()['access-control-request-headers'] ?? 'content-type, x-xsrf-token',
    };
    const json = (body, status = 200) => route.fulfill({ headers, status, json: body });
    if (method === 'OPTIONS') return route.fulfill({ headers, status: 204 });
    requests.push(endpoint);

    switch (endpoint) {
      case 'GET /api/user':
        return json({
          user: { id: 7, name: 'Avery', business_name: 'Avery Studio', is_admin: false },
          impersonating: readOnly ? { admin: { id: 9, name: 'Support' }, read_only: true } : null,
        });
      case 'GET /api/dashboard': return json(dashboard);
      case 'GET /api/review-queue': return json(queue);
      case 'GET /api/accounts': return json({ data: [account] });
      case 'GET /sanctum/csrf-cookie': return route.fulfill({ headers, status: 204 });
      case 'GET /api/bank-connections':
        return state.listUnavailable ? json({ message: 'Fixture feed unavailable.' }, 503) : json({ data: state.connections });
      case 'POST /api/bank-connections/plaid/link-token':
        if (state.tokenUnavailable) return json({ message: 'Plaid Sandbox is unavailable.' }, 503);
        return json({ link_token: 'link-sandbox-fixture', expiration: '2026-12-03T10:00:00Z' });
      case 'POST /api/bank-connections/plaid':
        state.exchangeBodyMatched = request.postDataJSON()?.public_token === 'public-sandbox-fixture';
        if (!state.exchangeBodyMatched) return json({ message: 'Fixture Link exchange rejected.' }, 422);
        state.connections = [{ ...connection }];
        return json({ connection }, 201);
      case 'POST /api/bank-connections/41/sync': return json({ queued: true }, 202);
      default:
        unexpected.push(endpoint);
        return json({ message: 'Unknown fixture endpoint.' }, 404);
    }
  });

  return { context, page, state, requests, pageErrors, unexpected };
}

async function screenshot(page, directory, name, width) {
  const shell = await page.locator('.customer-sidebar').evaluate(sidebar => {
    const style = getComputedStyle(sidebar);
    return { display: style.display, position: style.position };
  });
  assert.deepEqual(shell, { display: 'flex', position: width > 900 ? 'fixed' : 'static' }, 'Customer shell stylesheet is missing.');
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'Bank page overflows horizontally.');
  const file = width + '-' + name + '.png';
  await page.screenshot({ path: path.join(directory, file), fullPage: true });
  return file;
}

async function customerFlow(browser, directory, width) {
  const { context, page, state, requests, pageErrors, unexpected } = await makePage(browser, width);
  try {
    await page.goto(webOrigin + '/app');
    await page.getByRole('heading', { name: 'Getting started' }).waitFor();
    const onboarding = page.locator('main').getByRole('link', { name: 'Connect bank', exact: true });
    const csvFromOnboarding = page.locator('main').getByRole('link', { name: 'Upload a CSV', exact: true });
    assert.equal(await onboarding.getAttribute('href'), bankPath);
    assert.equal(await csvFromOnboarding.getAttribute('href'), '/app/import');
    await onboarding.click();
    await page.waitForURL(webOrigin + bankPath);
    await page.getByRole('heading', { name: 'Bank connections', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Try again' }).waitFor();
    state.listUnavailable = false;
    await page.getByRole('button', { name: 'Try again' }).click();
    const connect = page.getByRole('button', { name: 'Connect bank', exact: true });
    await connect.waitFor();
    assert.equal(state.sdkRequests, 0, 'Plaid SDK loaded before the customer clicked.');

    await connect.click();
    await page.getByRole('alert').filter({ hasText: 'Plaid is unavailable right now. Try again or upload a CSV.' }).waitFor();
    assert.equal(state.sdkRequests, 0, 'A failed link-token request should not load the provider SDK.');
    assert.equal(requests.filter(entry => entry === 'POST /api/bank-connections/plaid').length, 0);
    state.tokenUnavailable = false;

    await connect.click();
    await page.getByText('Bank connection canceled.', { exact: true }).waitFor();
    assert.equal(requests.filter(entry => entry === 'POST /api/bank-connections/plaid').length, 0);

    await page.evaluate(() => { globalThis.__bankFixture.decision = 'success'; });
    await connect.click();
    await page.getByText('Waiting for first sync', { exact: true }).waitFor();
    const pending = await screenshot(page, directory, 'pending', width);
    assert.equal(state.exchangeBodyMatched, true, 'Link exchange did not receive the expected fixture payload.');
    assert.equal(requests.filter(entry => entry === 'POST /api/bank-connections/plaid').length, 1, 'Duplicate success callbacks triggered extra exchanges.');
    assert.equal(state.sdkRequests, 1, 'A repeat Link attempt downloaded the SDK again.');

    state.connections = [{ ...connection, status: 'connected', last_synced_at: initialSync, needs_attention_count: 2 }];
    await page.getByText('Connected', { exact: true }).waitFor();
    await page.locator('time[datetime="' + initialSync + '"]').waitFor();
    await page.getByText('Transactions synced.', { exact: true }).waitFor();
    await page.getByText(/2 .*need(s)? attention/i).waitFor();
    assert.equal(await page.getByRole('link', { name: 'Review transactions', exact: true }).getAttribute('href'), '/app/review');
    const connected = await screenshot(page, directory, 'connected', width);

    const response = page.waitForResponse(item => new URL(item.url()).pathname === '/api/bank-connections/41/sync' && item.request().method() === 'POST');
    await page.getByRole('button', { name: 'Sync transactions for Bank connection 41', exact: true }).click();
    assert.equal((await response).status(), 202);
    state.connections = [{ ...state.connections[0], last_synced_at: nextSync }];
    await page.locator('time[datetime="' + nextSync + '"]').waitFor();
    await page.getByText('Transactions synced.', { exact: true }).waitFor();

    state.connections = [{ ...state.connections[0], status: 'reconnect_required' }];
    await page.reload();
    await page.getByText('Reconnect needed', { exact: true }).waitFor();
    assert.equal(await page.getByRole('button', { name: 'Sync transactions for Bank connection 41', exact: true }).count(), 0);
    const reconnect = await screenshot(page, directory, 'reconnect', width);
    await page.getByRole('link', { name: 'Upload a CSV', exact: true }).click();
    await page.waitForURL(webOrigin + '/app/import');
    await page.getByRole('heading', { name: 'Import transactions', exact: true }).waitFor();
    assert.deepEqual(pageErrors, []);
    assert.deepEqual(unexpected, []);
    return { width, requests, sdkRequests: state.sdkRequests, screenshots: [pending, connected, reconnect] };
  } finally {
    await context.close();
  }
}

async function readOnlyFlow(browser, directory, width) {
  const { context, page, state, requests, pageErrors, unexpected } = await makePage(browser, width, true);
  try {
    await page.goto(webOrigin + bankPath);
    await page.getByText("Read-only: nothing you do here can change this user's data.", { exact: true }).waitFor();
    await page.getByText('Connected', { exact: true }).waitFor();
    const connect = page.getByRole('button', { name: 'Connect bank', exact: true });
    const sync = page.getByRole('button', { name: 'Sync transactions for Bank connection 41', exact: true });
    assert.equal(await connect.isDisabled(), true);
    assert.equal(await sync.isDisabled(), true);
    await connect.click({ force: true });
    await sync.click({ force: true });
    await page.waitForTimeout(100);
    assert.equal(state.sdkRequests, 0);
    assert.deepEqual(requests.filter(entry => entry.startsWith('POST ')), []);
    assert.deepEqual(pageErrors, []);
    assert.deepEqual(unexpected, []);
    return { width, requests, sdkRequests: state.sdkRequests, screenshots: [await screenshot(page, directory, 'read-only', width)] };
  } finally {
    await context.close();
  }
}

async function main() {
  await fs.access(path.join(dist, 'index.html'));
  const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'rasin-bank-proof-'));
  const { chromium } = playwright();
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const evidence = [];
  try {
    for (const width of [390, 768, 1440]) {
      evidence.push({ customer: await customerFlow(browser, directory, width), readOnly: await readOnlyFlow(browser, directory, width) });
      console.log('PASS ' + width + ': list retry, Link cancel and exchange, sync, CSV fallback, read-only and layout.');
    }
    await fs.writeFile(path.join(directory, 'results.json'), JSON.stringify(evidence, null, 2) + '\n');
    console.log('Evidence: ' + directory);
  } finally {
    await browser.close();
    console.log('Closed owned Edge browser and contexts.');
  }
}

main().catch(error => {
  console.error(error);
  process.exitCode = 1;
});

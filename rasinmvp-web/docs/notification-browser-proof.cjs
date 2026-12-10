const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');

const web = 'http://localhost:5173';
const api = 'http://localhost:8000';
const dist = path.resolve(__dirname, '..', 'dist');
const widths = [390, 1440];
const types = { '.html': 'text/html', '.js': 'application/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' };
const user = { id: 5, name: 'Avery Chen', business_name: 'Avery Studio', email: 'fixture@example.test', is_admin: false };
const dashboard = {
  state: 'new', period: { from: '2026-01-01', to: '2026-12-31' },
  onboarding: { first_import: false, first_approval: false, estimate_ready: false },
  pending_review_count: 0, totals: null, monthly_profit: [], next_tax_payment: null,
};

function getBrowser() {
  try {
    return require('playwright').chromium;
  } catch (error) {
    if (error.code !== 'MODULE_NOT_FOUND') throw error;
    return require('C:/Users/Orange/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright').chromium;
  }
}

async function serveAsset(route, pathname) {
  const file = path.resolve(dist, path.extname(pathname) ? pathname.slice(1) : 'index.html');
  if (!file.startsWith(dist + path.sep)) return route.fulfill({ status: 404 });
  try {
    return await route.fulfill({ body: await fs.readFile(file), contentType: types[path.extname(file)] ?? 'application/octet-stream' });
  } catch (error) {
    if (error.code !== 'ENOENT') throw error;
    return route.fulfill({ status: 404 });
  }
}

function contrast(foreground, surface) {
  const brightness = text => (text.match(/[\d.]+/g) ?? []).slice(0, 3)
    .map(value => Number(value) / 255)
    .map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
    .reduce((total, value, index) => total + value * [0.2126, 0.7152, 0.0722][index], 0);
  const values = [brightness(foreground), brightness(surface)].sort((left, right) => right - left);
  return (values[0] + 0.05) / (values[1] + 0.05);
}

async function run(browser, width, directory) {
  const context = await browser.newContext({ viewport: { width, height: 900 }, colorScheme: 'light', serviceWorkers: 'block' });
  const page = await context.newPage();
  page.setDefaultTimeout(8000);
  const requests = [];
  const unexpected = [];
  const errors = [];
  page.on('pageerror', error => errors.push(error.name));
  let authenticated = true;
  let readOnly = false;
  let admin = false;
  let challenge = false;
  let digest = { enabled: false, timezone: 'UTC', delivery_available: false };
  let sms = { available: true, enrolled: false, masked_phone: null };
  let started = false;
  await context.route('**/*', async route => {
    const request = route.request();
    const url = new URL(request.url());
    const method = request.method();
    if (url.origin === web) return serveAsset(route, url.pathname);
    if (url.origin !== api) {
      unexpected.push(url.origin);
      return route.abort();
    }
    const headers = {
      'access-control-allow-origin': web, 'access-control-allow-credentials': 'true',
      'access-control-allow-methods': 'GET, POST, PATCH, OPTIONS',
      'access-control-allow-headers': request.headers()['access-control-request-headers'] ?? 'content-type, x-xsrf-token',
    };
    const json = (body, status = 200) => route.fulfill({ headers, status, json: body });
    const noContent = () => route.fulfill({ headers, status: 204 });
    if (method === 'OPTIONS') return noContent();

    const endpoint = method + ' ' + url.pathname;
    requests.push(endpoint);
    switch (endpoint) {
      case 'GET /api/user':
        return authenticated ? json({ user: { ...user, is_admin: admin }, impersonating: readOnly ? { admin: { id: 9, name: 'Support' }, read_only: true } : null })
          : json({ message: 'Unauthenticated.' }, 401);
      case 'GET /api/dashboard': return json(dashboard);
      case 'GET /api/bank-connections': return json({ data: [] });
      case 'GET /api/review-queue': return json({ data: [], counts: { pending: 0 } });
      case 'GET /api/admin/overview':
        return json({ users: 1, paying_users: 0, suspended_users: 0, transactions: 0, suggestions_pending: 0, audit_events: 0, latest_signups: [], recent_import_errors: [] });
      case 'GET /api/admin/overview-metrics':
        return json({ mrr_cents: 0, signups_this_week: 0, ai_accuracy_percentage: 0, accuracy_approved: 0, accuracy_total: 0, trends: {} });
      case 'GET /api/tax-estimate': return json({ profile: { tax_year: 2026, filing_status: 'single', jurisdiction: 'US federal' }, payments: [], estimate: null, is_placeholder: true });
      case 'GET /api/notifications/daily-digest': return json(digest);
      case 'PATCH /api/notifications/daily-digest': {
        const data = request.postDataJSON();
        assert.equal(data.timezone, 'America/New_York');
        digest = { ...digest, enabled: data.enabled, timezone: data.timezone };
        return json(digest);
      }
      case 'GET /api/security/sms': return json(sms);
      case 'POST /api/security/sms/start': {
        const data = request.postDataJSON();
        assert.equal(Boolean(data.phone?.startsWith('+1') && data.current_password), true);
        started = true;
        return json({ sent: true }, 202);
      }
      case 'POST /api/security/sms/confirm':
        assert.ok(started && request.postDataJSON()?.code?.length === 6);
        sms = { available: true, enrolled: true, masked_phone: '••••4567' };
        return json(sms);
      case 'GET /sanctum/csrf-cookie': return noContent();
      case 'POST /login':
        challenge = true;
        return json({ otp_required: true, masked_phone: sms.masked_phone }, 202);
      case 'POST /login/sms-otp':
        if (!challenge || request.postDataJSON()?.code === '000000') return json({ message: 'The verification code is incorrect.' }, 422);
        authenticated = true;
        challenge = false;
        return noContent();
      case 'POST /logout':
        authenticated = false;
        return noContent();
      default:
        unexpected.push(endpoint);
        return json({ message: 'Fixture route missing.' }, 404);
    }
  });

  try {
    await page.goto(web + '/app/profile');
    await page.getByRole('heading', { name: 'Daily email summary' }).waitFor();
    await page.getByLabel('Email me a daily summary').check();
    await page.getByLabel('Summary time zone').selectOption('America/New_York');
    await page.getByRole('button', { name: 'Save email preferences' }).click();
    await page.getByText('Email preferences saved.').waitFor();
    assert.equal(digest.enabled, true);

    const smsForm = page.locator('#sms-sign-in');
    await smsForm.getByLabel('Mobile number').fill('+15550104567');
    await smsForm.getByLabel('Current password').fill('synthetic-fixture-password');
    await smsForm.getByRole('button', { name: 'Send code' }).click();
    const enrollmentCode = smsForm.getByLabel('Verification code');
    await enrollmentCode.waitFor();
    assert.equal(await enrollmentCode.evaluate(element => element === document.activeElement), true);
    await enrollmentCode.fill('123456');
    await smsForm.getByRole('button', { name: 'Verify phone' }).click();
    await smsForm.getByText('SMS sign-in is on for ••••4567.').waitFor();

    const appearance = page.getByLabel('Theme', { exact: true });
    await appearance.selectOption('dark');
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'dark');
    const dark = await page.locator('#daily-summary').evaluate(panel => {
      const input = panel.querySelector('select');
      return {
        accent: getComputedStyle(panel.querySelector('button')).color,
        button: getComputedStyle(panel.querySelector('button')).backgroundColor,
        foreground: getComputedStyle(input).color,
        surface: getComputedStyle(input).backgroundColor,
        widthFits: document.documentElement.scrollWidth <= innerWidth,
      };
    });
    assert.ok(contrast(dark.foreground, dark.surface) >= 4.5);
    assert.ok(contrast(dark.accent, dark.button) >= 4.5);
    assert.equal(dark.widthFits, true);
    await page.reload();
    await page.getByText('SMS sign-in is on for ••••4567.').waitFor();
    assert.equal(await appearance.inputValue(), 'dark');
    assert.equal(await page.getByLabel('Email me a daily summary').isChecked(), true);
    assert.equal(await page.getByLabel('Summary time zone').inputValue(), 'America/New_York');
    await page.locator('main').screenshot({ path: path.join(directory, width + '-profile-dark.png') });

    await appearance.selectOption('system');
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'light');
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'dark');
    await appearance.selectOption('light');
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'light');
    await page.locator('main').screenshot({ path: path.join(directory, width + '-profile-light.png') });
    await appearance.selectOption('dark');

    authenticated = false;
    await page.goto(web + '/login');
    await page.getByLabel('Email', { exact: true }).fill(user.email);
    await page.getByLabel('Password', { exact: true }).fill('synthetic-fixture-password');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    const code = page.getByLabel('Verification code');
    await code.waitFor();
    assert.equal(await code.evaluate(element => element === document.activeElement), true);
    await code.fill('000000');
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await page.getByText('The verification code is incorrect.').waitFor();
    assert.equal(authenticated, false);
    await page.locator('.customer-auth-card').screenshot({ path: path.join(directory, width + '-sms-login.png') });
    await code.fill('123456');
    await page.getByRole('button', { name: 'Verify and sign in' }).click();
    await page.waitForURL(web + '/app');
    await page.getByRole('heading', { name: 'Getting started' }).waitFor();

    readOnly = true;
    await page.goto(web + '/app/profile');
    await page.getByText("Read-only: nothing you do here can change this user's data.", { exact: true }).waitFor();
    assert.equal(await page.getByRole('button', { name: 'Save email preferences' }).isDisabled(), true);
    assert.equal(await page.getByLabel('Email me a daily summary').isDisabled(), true);

    readOnly = false;
    admin = true;
    await page.goto(web + '/admin');
    await page.getByRole('heading', { name: 'Overview', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Admin settings', exact: true }).click();
    await page.getByLabel('Theme', { exact: true }).selectOption('light');
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'light');
    await page.getByLabel('Theme', { exact: true }).selectOption('dark');
    await page.waitForFunction(() => getComputedStyle(document.documentElement).colorScheme === 'dark');
    await page.screenshot({ path: path.join(directory, width + '-admin-theme.png') });
    assert.deepEqual(errors, []);
    assert.deepEqual(unexpected, []);
    return { width, requests, darkInputContrast: contrast(dark.foreground, dark.surface), darkButtonContrast: contrast(dark.accent, dark.button) };
  } finally {
    await context.close();
  }
}

async function main() {
  const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'rasin-notifications-proof-'));
  const browser = await getBrowser().launch({ channel: 'msedge', headless: true });
  try {
    const results = [];
    for (const width of widths) {
      results.push(await run(browser, width, directory));
      console.log('PASS ' + width + ': digest preferences, SMS enrollment and challenge, theme persistence and system changes, read-only controls.');
    }
    await fs.writeFile(path.join(directory, 'results.json'), JSON.stringify(results, null, 2));
    console.log('Evidence: ' + directory);
  } finally {
    await browser.close();
    console.log('Closed owned Edge browser and contexts.');
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });

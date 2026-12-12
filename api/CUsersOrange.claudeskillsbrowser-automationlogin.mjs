export default async function run(page, ui) {
  // Wait for form to load
  await page.waitForSelector('input[type="email"]', { timeout: 10000 });
  await page.waitForSelector('input[type="password"]', { timeout: 10000 });
  await page.waitForSelector('button:has-text("Log in")', { timeout: 10000 });
  
  // Fill login form using page.locator directly
  await page.locator('input[type="email"]').fill('test@example.com');
  await page.locator('input[type="password"]').fill('password123');
  await page.locator('button:has-text("Log in")').click();
  await page.waitForURL('**/app/**', { timeout: 10000 });
  return { loggedIn: true };
}

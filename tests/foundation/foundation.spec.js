import { test, expect } from '@playwright/test';

test('FND-BROWSER-01 real React → Laravel → MySQL and forecast connections', async ({ page }, testInfo) => {
  const apiResponse = page.waitForResponse(response => response.url().endsWith('/api/v1/health'));
  const forecastResponse = page.waitForResponse(response => response.url().endsWith('/api/v1/forecast/health'));
  await page.goto('/');
  const api = await apiResponse;
  const forecast = await forecastResponse;
  expect(api.status()).toBe(200);
  expect(await api.json()).toEqual({ data: { service: 'blood-bank-api', status: 'ok', database: 'ok' } });
  expect(forecast.status()).toBe(200);
  expect(await forecast.json()).toEqual({ data: { service: 'forecast-stub', status: 'ok', schema_version: 'foundation-v1' } });
  const status = page.getByRole('region', { name: 'Connection status' });
  await expect(status.getByText('Connected', { exact: true })).toHaveCount(2);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await testInfo.attach('foundation-real-connections', {
    body: JSON.stringify({ api: await api.json(), forecast: await forecast.json() }, null, 2),
    contentType: 'application/json',
  });
  await page.screenshot({ path: testInfo.outputPath('overview-desktop.png'), fullPage: true });
});

test('FND-BROWSER-02 visible loading state (simulated slow transport)', async ({ page }) => {
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  await page.route('**/api/v1/**', async route => {
    await gate;
    await route.continue();
  });
  await page.goto('/');
  const status = page.getByRole('region', { name: 'Connection status' });
  await expect(status.getByText('Checking connection…', { exact: true })).toHaveCount(2);
  release();
  await expect(status.getByText('Connected', { exact: true })).toHaveCount(2);
});

test('FND-BROWSER-03 errors are distinct and retry recovers (simulated failure, then real transport)', async ({ page }) => {
  await page.route('**/api/v1/**', route => route.fulfill({
    status: 503,
    contentType: 'application/json',
    body: JSON.stringify({ error: { code: 'DEPENDENCY_UNAVAILABLE', message: 'Test dependency failure', fields: {} }, request_id: 'browser-simulation' }),
  }));
  await page.goto('/');
  const status = page.getByRole('region', { name: 'Connection status' });
  await expect(status.getByText('Connection unavailable', { exact: true })).toHaveCount(2);
  await page.unroute('**/api/v1/**');
  await status.getByRole('button', { name: 'Check connections' }).click();
  await expect(status.getByText('Connected', { exact: true })).toHaveCount(2);
});

test('FND-BROWSER-04 sign-in is labeled and unknown credentials create no authority', async ({ page, request }) => {
  await page.goto('/sign-in');
  const email = page.getByLabel('Work email', { exact: true });
  const password = page.getByLabel('Password', { exact: true });
  await expect(email).toHaveAttribute('type', 'email');
  await expect(password).toHaveAttribute('type', 'password');
  await email.fill('foundation@example.test');
  await password.fill('synthetic-test-value');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  const session = await request.get('/api/v1/session');
  expect(session.status()).toBe(401);
  await expect(page).toHaveURL(/\/sign-in$/);
});

test('FND-BROWSER-05 workspace navigation remains an unauthenticated preview', async ({ page, request }) => {
  await page.goto('/');
  await page.getByRole('link', { name: 'Workspaces', exact: true }).click();
  const preview = page.locator('a[href^="/workspaces/"]').first();
  await expect(preview).toBeVisible();
  await preview.click();
  await expect(page).toHaveURL(/\/workspaces\//);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  expect((await request.get('/api/v1/session')).status()).toBe(401);
});

test('FND-BROWSER-06 sign-in fields support keyboard focus order', async ({ page }) => {
  await page.goto('/sign-in');
  const email = page.getByLabel('Work email', { exact: true });
  const password = page.getByLabel('Password', { exact: true });
  await email.focus();
  await expect(email).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(password).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(page.getByRole('button', { name: 'Sign in', exact: true })).toBeFocused();
});

test('FND-BROWSER-07 mobile overview has no horizontal overflow', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto('/');
  await expect(page.getByRole('region', { name: 'Connection status' }).getByText('Connected', { exact: true })).toHaveCount(2);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  const dimensions = await page.evaluate(() => ({ content: document.documentElement.scrollWidth, viewport: window.innerWidth }));
  expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport);
  await page.screenshot({ path: testInfo.outputPath('overview-mobile.png'), fullPage: true });
});

test('FND-BROWSER-08 skip link moves keyboard focus to main content', async ({ page }) => {
  await page.goto('/');
  await page.keyboard.press('Tab');
  const skip = page.getByRole('link', { name: 'Skip to content', exact: true });
  await expect(skip).toBeFocused();
  await expect(skip).toBeVisible();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('main')).toBeFocused();
});

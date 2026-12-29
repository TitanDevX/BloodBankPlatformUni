import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const password = 'Access-test-only-!782';
let fixture;
function bridge(action) {
  return JSON.parse(execFileSync('php', ['tests/access/fixture.php', action], { cwd: root, encoding: 'utf8' }));
}
function snapshot() { return bridge('snapshot'); }
async function login(page, name = 'admin') {
  await page.goto('/sign-in');
  await page.getByLabel('Work email', { exact: true }).fill(fixture.accounts[name].email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(/\/workspace$/);
}
async function mutate(page, method, endpoint, data) {
  await page.request.get('/api/v1/csrf-cookie');
  const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
  return page.request.fetch(`/api/v1${endpoint}`, { method, data, headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie.value), Accept: 'application/json' } });
}
async function organizationForm(page, hospital = false) {
  await page.goto('/organizations');
  if (hospital) await page.getByRole('button', { name: 'Hospitals', exact: true }).click();
  const form = page.locator('form');
  await form.getByLabel(hospital ? 'Hospital name' : 'Bank name', { exact: true }).fill(hospital ? 'Browser Hospital H' : 'Browser Bank A');
  await form.getByLabel('Address', { exact: true }).fill('Synthetic browser test address');
  await form.getByLabel('Latitude', { exact: true }).fill('33.51');
  await form.getByLabel('Longitude', { exact: true }).fill('36.29');
  await form.getByLabel('Contact email (optional)', { exact: true }).fill('contact@example.test');
  return form;
}
async function newStaffForm(page, email = 'browser.new@example.test') {
  await page.goto('/staff');
  await page.getByRole('button', { name: 'Add staff', exact: true }).click();
  const form = page.locator('form');
  await form.getByLabel('Full name', { exact: true }).fill('Browser new staff');
  await form.getByLabel('Work email', { exact: true }).fill(email);
  await form.getByLabel('Initial password', { exact: true }).fill(password);
  await form.getByLabel('Role', { exact: true }).selectOption(String(fixture.roles.receptionist));
  return form;
}

test.beforeEach(() => { fixture = bridge('reset'); });

test('TC-001 register a blood bank through UI and persist no staff', async ({ page }) => {
  await login(page);
  const before = snapshot();
  const form = await organizationForm(page);
  await form.getByRole('button', { name: 'Register blood bank', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Blood bank registered' })).toBeVisible();
  const after = snapshot();
  expect(after.banks.some((b) => b.display_name === 'Browser Bank A' && b.address === 'Synthetic browser test address')).toBeTruthy();
  expect(after.accounts).toEqual(before.accounts);
});

test('TC-002 missing bank name focuses correction and creates no bank', async ({ page }) => {
  await login(page);
  const before = snapshot();
  const form = await organizationForm(page);
  await form.getByLabel('Bank name', { exact: true }).clear();
  await form.getByRole('button', { name: 'Register blood bank', exact: true }).click();
  await expect(form.getByLabel('Bank name', { exact: true })).toBeFocused();
  expect(await form.getByLabel('Bank name', { exact: true }).evaluate((element) => element.validity.valueMissing)).toBeTruthy();
  expect(snapshot().banks).toEqual(before.banks);
});

test('TC-003 hospital registration persists without granting assignment', async ({ page }) => {
  await login(page);
  const before = snapshot();
  const form = await organizationForm(page, true);
  await form.getByRole('button', { name: 'Register hospital', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Hospital registered' })).toBeVisible();
  const after = snapshot();
  expect(after.hospitals.some((h) => h.display_name === 'Browser Hospital H')).toBeTruthy();
  expect(after.assignments).toEqual(before.assignments);
});

test('TC-004 missing hospital location requests correction without write', async ({ page }) => {
  await login(page);
  const before = snapshot();
  const form = await organizationForm(page, true);
  await form.getByLabel('Address', { exact: true }).clear();
  await form.getByRole('button', { name: 'Register hospital', exact: true }).click();
  await expect(form.getByLabel('Address', { exact: true })).toBeFocused();
  expect(snapshot().hospitals).toEqual(before.hospitals);
});

test('TC-005 staff list displays known account and assignment without mutation', async ({ page }) => {
  await login(page);
  const before = snapshot();
  await page.goto('/staff');
  await expect(page.getByRole('heading', { name: 'Access target', exact: true })).toBeVisible();
  const card = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Access target', exact: true }) });
  await expect(card).toContainText('Receptionist');
  await expect(card).toContainText('Synthetic blood_banks A');
  expect(snapshot().assignments).toEqual(before.assignments);
});

test('TC-006 simulated staff retrieval failure is an error rather than empty list', async ({ page }) => {
  await login(page);
  const before = snapshot();
  await page.route('**/api/v1/staff?*', (route) => route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ error: { code: 'RETRIEVAL_UNAVAILABLE', message: 'Staff accounts could not be loaded.', fields: {} }, request_id: 'simulated-case-006' }) }));
  await page.goto('/staff');
  await expect(page.getByRole('alert')).toContainText('could not be loaded');
  await expect(page.getByText('No staff accounts in this scope.')).toHaveCount(0);
  expect(snapshot().accounts).toEqual(before.accounts);
});

test('TC-007 compatible role update is saved and existing target session sees current role', async ({ page, browser }) => {
  const targetContext = await browser.newContext();
  const targetPage = await targetContext.newPage();
  await login(targetPage, 'target');
  await login(page);
  await page.goto('/staff');
  await page.getByRole('button', { name: 'Update Access target', exact: true }).click();
  const form = page.locator('form');
  await form.getByLabel('Role', { exact: true }).selectOption(String(fixture.roles.collection_staff));
  await form.getByRole('button', { name: 'Save changes', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Staff account updated' })).toBeVisible();
  const after = snapshot();
  expect(after.assignments.find((a) => a.id === fixture.accounts.target.assignment).removed_at).not.toBeNull();
  const current = await (await targetPage.request.get('/api/v1/session')).json();
  expect(current.data.assignments.some((a) => a.role.code === 'collection_staff')).toBeTruthy();
  expect(current.data.assignments.some((a) => a.id === fixture.accounts.target.assignment)).toBeFalsy();
  await targetContext.close();
});

test('TC-008 incompatible role payload is rejected by real server with UI explanation', async ({ page }) => {
  await login(page);
  const before = snapshot();
  await page.goto('/staff');
  await page.getByRole('button', { name: 'Update Access target', exact: true }).click();
  // Preserve the original BankA organization while supplying the incompatible hospital role.
  // This adversarial client-input interception does not mock the server response.
  await page.route(`**/api/v1/staff/${fixture.accounts.target.id}`, (route) => route.continue({ postData: JSON.stringify({ ...route.request().postDataJSON(), role_id: fixture.roles.hospital_staff }) }));
  await page.getByRole('button', { name: 'Save changes', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  expect(snapshot().assignments).toEqual(before.assignments);
});

test('TC-009 bank HRM registers staff in its own bank', async ({ page }) => {
  await login(page, 'hrm');
  const form = await newStaffForm(page);
  await form.getByRole('button', { name: 'Create staff account', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Staff account and assignment created' })).toBeVisible();
  const after = snapshot();
  const account = after.accounts.find((a) => a.email === 'browser.new@example.test');
  expect(account).toBeTruthy();
  expect(after.assignments.some((a) => a.staff_account_id === account.id && a.blood_bank_id === 1 && a.role_id === fixture.roles.receptionist)).toBeTruthy();
});

test('TC-010 duplicate login identifier explains conflict and creates no account or assignment', async ({ page }) => {
  await login(page, 'hrm');
  const before = snapshot();
  const form = await newStaffForm(page, fixture.accounts.target.email);
  await form.getByRole('button', { name: 'Create staff account', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  expect(snapshot().accounts).toEqual(before.accounts);
  expect(snapshot().assignments).toEqual(before.assignments);
});

test('TC-011 active credentials open authorized workspace without browser credential storage', async ({ page }) => {
  await login(page);
  await expect(page.getByRole('link', { name: 'Staff', exact: true })).toBeVisible();
  const result = await (await page.request.get('/api/v1/session')).json();
  expect(result.data.user.id).toBe(fixture.accounts.admin.id);
  expect(result.data.permissions).toContain('organizations.manage');
  expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
});

test('TC-012 incorrect password denies sign-in and protected staff access', async ({ page }) => {
  await page.goto('/sign-in');
  await page.getByLabel('Work email', { exact: true }).fill(fixture.accounts.admin.email);
  await page.getByLabel('Password', { exact: true }).fill('incorrect-password');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  expect((await page.request.get('/api/v1/session')).status()).toBe(401);
  expect((await page.request.get('/api/v1/staff')).status()).toBe(401);
});

test('TC-013 confirmed assignment removal preserves history and stops current access', async ({ page, browser }) => {
  const targetContext = await browser.newContext();
  const targetPage = await targetContext.newPage();
  await login(targetPage, 'target');
  await login(page, 'hrm');
  const before = snapshot();
  await page.goto('/staff');
  await page.getByRole('button', { name: 'Remove assignment for Access target, Receptionist', exact: true }).click();
  await page.getByRole('button', { name: 'Confirm removal', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Assignment removed' })).toBeVisible();
  const after = snapshot();
  expect(after.accounts).toEqual(before.accounts);
  expect(after.donations).toBe(before.donations);
  const assignment = after.assignments.find((a) => a.id === fixture.accounts.target.assignment);
  expect(assignment.removed_at).not.toBeNull();
  const current = await (await targetPage.request.get('/api/v1/session')).json();
  expect(current.data.assignments).toEqual([]);
  expect(current.data.permissions).toEqual([]);
  await targetContext.close();
});

test('TC-014 out-of-bank removal attempt denies with explanation and preserves assignments', async ({ page }) => {
  await login(page, 'hrm');
  const before = snapshot();
  await page.goto('/staff');
  // Substitute the foreign ID at the actual request boundary, as a direct-object-access attempt.
  await page.route(`**/api/v1/assignments/${fixture.accounts.target.assignment}`, (route) => route.continue({ url: route.request().url().replace(String(fixture.accounts.target.assignment), String(fixture.accounts.foreign.assignment)) }));
  await page.getByRole('button', { name: 'Remove assignment for Access target, Receptionist', exact: true }).click();
  await page.getByRole('button', { name: 'Confirm removal', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  expect(snapshot().assignments).toEqual(before.assignments);
});

test('SUP-ACCESS last-bank-admin protection survives concurrent removal requests', async ({ page, browser }) => {
  await login(page);
  const other = await browser.newContext();
  const secondPage = await other.newPage();
  await login(secondPage, 'admin2');
  const responses = await Promise.all([
    mutate(page, 'DELETE', `/assignments/${fixture.accounts.bankadmin.assignment}`),
    mutate(secondPage, 'DELETE', `/assignments/${fixture.accounts.bankadmin2.assignment}`),
  ]);
  expect(responses.map((r) => r.status()).sort()).toEqual([200, 409]);
  const state = snapshot();
  const active = new Set(state.accounts.filter((a) => a.active).map((a) => a.id));
  const remaining = state.assignments.filter((a) => a.blood_bank_id === 1 && a.role_id === fixture.roles.bank_administrator && !a.removed_at && active.has(a.staff_account_id));
  expect(remaining).toHaveLength(1);
  await other.close();
});

test('SUP-ACCESS browser endpoint enforces CSRF rather than testing-environment bypass', async ({ page }) => {
  const denied = await page.request.post('/api/v1/login', { data: { email: fixture.accounts.admin.email, password } });
  expect(denied.status()).toBe(419);
  expect((await page.request.get('/api/v1/session')).status()).toBe(401);
  await login(page);
  expect((await page.request.get('/api/v1/session')).status()).toBe(200);
});

test('SUP-ACCESS contact update after assignment removal does not reinstate access', async ({ page }) => {
  await login(page);
  expect((await mutate(page, 'DELETE', `/assignments/${fixture.accounts.target.assignment}`)).status()).toBe(200);
  await page.goto('/staff');
  await page.getByRole('button', { name: 'Update Access target', exact: true }).click();
  const form = page.locator('form');
  await expect(form.getByLabel('Role', { exact: true })).toHaveValue('');
  await form.getByLabel('Full name', { exact: true }).fill('Updated removed staff');
  await form.getByRole('button', { name: 'Save changes', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Staff account updated' })).toBeVisible();
  const after = snapshot();
  expect(after.accounts.find((a) => a.id === fixture.accounts.target.id).name).toBe('Updated removed staff');
  expect(after.assignments.filter((a) => a.staff_account_id === fixture.accounts.target.id && !a.removed_at)).toEqual([]);
});

test('SUP-ACCESS mobile staff page remains readable without horizontal overflow', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await login(page, 'hrm');
  await page.goto('/staff');
  await expect(page.getByRole('heading', { name: 'Staff accounts', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Access target', exact: true })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
  await page.screenshot({ path: testInfo.outputPath('staff-mobile.png'), fullPage: true });
});

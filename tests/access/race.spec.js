import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const password = 'Access-test-only-!782';
function bridge(action) {
  return JSON.parse(execFileSync('php', ['tests/access/fixture.php', action], { cwd: root, encoding: 'utf8' }));
}
async function login(page, email) {
  await page.goto('/sign-in');
  await page.getByLabel('Work email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(/\/workspace$/);
}
async function mutate(page, method, endpoint, data) {
  await page.request.get('/api/v1/csrf-cookie');
  const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
  return page.request.fetch(`/api/v1${endpoint}`, { method, data, headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie.value), Accept: 'application/json' } });
}

for (const mode of ['deactivate', 'replace-role']) {
  test(`SUP-ACCESS concurrent ${mode} and removal retain an active bank administrator`, async ({ page, browser }) => {
    const fixture = bridge('reset');
    await login(page, fixture.accounts.admin.email);
    const other = await browser.newContext();
    const secondPage = await other.newPage();
    await login(secondPage, fixture.accounts.admin2.email);
    const target = fixture.accounts.bankadmin;
    const payload = mode === 'deactivate' ? { active: false } : {
      assignment_id: target.assignment, role_id: fixture.roles.receptionist, blood_bank_id: 1,
    };
    const responses = await Promise.all([
      mutate(page, 'PATCH', `/staff/${target.id}`, payload),
      mutate(secondPage, 'DELETE', `/assignments/${fixture.accounts.bankadmin2.assignment}`),
    ]);
    expect(responses.map((response) => response.status()).sort()).toEqual([200, 409]);
    const after = bridge('snapshot');
    const activeAccounts = new Set(after.accounts.filter((account) => account.active).map((account) => account.id));
    const activeAdministrators = after.assignments.filter((assignment) => assignment.blood_bank_id === 1
      && assignment.role_id === fixture.roles.bank_administrator && !assignment.removed_at && activeAccounts.has(assignment.staff_account_id));
    expect(activeAdministrators).toHaveLength(1);
    await other.close();
  });
}

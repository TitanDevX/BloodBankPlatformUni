import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const password = 'Intake-browser-test-only-!628';
let fixture;
function bridge(action) { return JSON.parse(execFileSync('php', ['tests/intake/fixture.php', action], { cwd: root, encoding: 'utf8' })); }
function snapshot() { return bridge('snapshot'); }
async function login(page, name = 'reception') {
  await page.goto('/sign-in');
  await page.getByLabel('Work email', { exact: true }).fill(fixture.accounts[name].email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(/\/workspace$/);
}
async function mutate(page, method, endpoint, data) {
  await page.request.get('/api/v1/csrf-cookie');
  const cookie = (await page.context().cookies()).find(item => item.name === 'XSRF-TOKEN');
  return page.request.fetch(`/api/v1${endpoint}`, { method, data,
    headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie.value), Accept: 'application/json' } });
}
async function find(page, query = 'P5-ID-KNOWN') {
  await page.goto('/donors');
  await page.getByLabel('Search donor profiles', { exact: true }).fill(query);
  await page.getByRole('button', { name: 'Search', exact: true }).click();
}
async function openDonor(page, query = 'P5-ID-KNOWN') {
  await find(page, query);
  await page.getByRole('button', { name: /^View donor/ }).click();
  await expect(page.getByRole('heading', { name: query === 'P5-ID-QUEUED' ? 'Queued donor' : query === 'P5-ID-NEWATTEMPT' ? 'Ready donor' : 'Known donor', exact: true })).toBeVisible();
}
async function donorForm(page, values = {}) {
  await page.getByLabel('Full name', { exact: true }).fill(values.full_name ?? 'New synthetic donor');
  await page.getByLabel('Date of birth', { exact: true }).fill('1991-04-05');
  await page.getByLabel('National ID', { exact: true }).fill(values.national_id ?? 'P5-ID-NEW');
  await page.getByLabel('Phone', { exact: true }).fill(values.phone ?? '+963 444 555 666');
  await page.getByLabel('Address', { exact: true }).fill('Synthetic new address');
}
async function assessmentForm(page) {
  for (const [label, value] of [['Weight (kg)', '70'], ['Hemoglobin (g/dL)', '14'], ['Systolic blood pressure (mmHg)', '120'],
    ['Diastolic blood pressure (mmHg)', '80'], ['Pulse (beats/min)', '72'], ['Temperature (°C)', '36.8']]) {
    await page.getByLabel(label, { exact: true }).fill(value);
  }
  await page.getByLabel('Assessment notes', { exact: true }).fill('Synthetic manual assessment');
}
test.beforeEach(() => { fixture = bridge('reset'); });

test('TC-015 exact identifying search displays correct donor without writes', async ({ page }) => {
  await login(page); const before = snapshot();
  await find(page);
  await expect(page.getByRole('heading', { name: 'Known donor', exact: true })).toBeVisible();
  expect(snapshot()).toEqual(before);
});
test('TC-016 malformed search criterion explains correction without writes', async ({ page }) => {
  await login(page); const before = snapshot(); await page.goto('/donors');
  await page.getByLabel('Search donor profiles', { exact: true }).fill('x');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await expect(page.getByLabel('Search donor profiles', { exact: true })).toBeFocused();
  expect(await page.getByLabel('Search donor profiles', { exact: true }).evaluate(input => input.validity.tooShort)).toBeTruthy();
  expect(snapshot()).toEqual(before);
});
test('TC-017 valid donor registration saves identity only', async ({ page }) => {
  await login(page); const before = snapshot(); await page.goto('/donors');
  await page.getByRole('button', { name: 'Register donor', exact: true }).click(); await donorForm(page);
  await page.getByRole('button', { name: 'Save donor', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'New synthetic donor', exact: true })).toBeVisible();
  const after = snapshot(); expect(after.donors.length).toBe(before.donors.length + 1);
  expect(after.attempts).toEqual(before.attempts); expect(after.assessments).toEqual(before.assessments); expect(after.units).toEqual(before.units);
});
test('TC-018 existing national ID offers same profile without overwriting', async ({ page }) => {
  await login(page); const before = snapshot(); await page.goto('/donors');
  await page.getByRole('button', { name: 'Register donor', exact: true }).click(); await donorForm(page, { national_id: 'P5-ID-KNOWN' });
  await page.getByRole('button', { name: 'Save donor', exact: true }).click();
  await expect(page.getByText(/An existing profile was found/)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Known donor', exact: true })).toBeVisible();
  expect(snapshot()).toEqual(before);
});
test('TC-019 contact edit preserves attempts and clinical history', async ({ page }) => {
  await login(page); await openDonor(page); const before = snapshot();
  await page.getByRole('button', { name: 'Edit donor profile', exact: true }).click();
  await page.getByLabel('Phone', { exact: true }).fill('+963 777 888 999'); await page.getByRole('button', { name: 'Save donor', exact: true }).click();
  await expect(page.getByText('+963 777 888 999', { exact: true })).toBeVisible();
  const after = snapshot(); expect(after.attempts).toEqual(before.attempts); expect(after.assessments).toEqual(before.assessments); expect(after.labs).toEqual(before.labs);
  expect(after.donors.find(row => row.id === fixture.donors.known).phone).toBe('+963 777 888 999');
});
test('TC-020 malformed contact change rejected without altering history', async ({ page }) => {
  await login(page); await openDonor(page); const before = snapshot();
  await page.getByRole('button', { name: 'Edit donor profile', exact: true }).click();
  await page.getByLabel('Phone', { exact: true }).fill('bad-contact'); await page.getByRole('button', { name: 'Save donor', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible(); expect(snapshot()).toEqual(before);
});
test('TC-021 confirmed donor gets one Pending attempt and no collection', async ({ page }) => {
  await login(page); await openDonor(page, 'P5-ID-NEWATTEMPT'); const before = snapshot();
  await expect(page.getByRole('button', { name: 'Register donation attempt', exact: true })).toBeDisabled();
  await page.getByLabel('I have confirmed this donor’s identity').check();
  await page.getByRole('button', { name: 'Register donation attempt', exact: true }).click();
  await expect(page).toHaveURL(/\/attempts\/\d+$/); await expect(page.getByText('Pending', { exact: true })).toBeVisible();
  const after = snapshot(); expect(after.attempts.length).toBe(before.attempts.length + 1); expect(after.assessments).toEqual(before.assessments); expect(after.units).toEqual(before.units);
  const created = after.attempts.find(row => row.donor_profile_id === fixture.donors.newattempt);
  expect(created.status).toBe('Pending'); expect(created.blood_bank_id).toBe(fixture.bank); expect(created.donation_reference).toBeTruthy();
});
test('TC-022 same-bank queued attempt opens unchanged and is not duplicated', async ({ page }) => {
  await login(page); await openDonor(page, 'P5-ID-QUEUED'); const before = snapshot();
  await page.getByLabel('I have confirmed this donor’s identity').check(); await page.getByRole('button', { name: 'Register donation attempt', exact: true }).click();
  await expect(page).toHaveURL(new RegExp(`/attempts/${fixture.attempts.queued}$`));
  await expect(page.getByText(/already has an active visit/)).toBeVisible(); expect(snapshot()).toEqual(before);
});
test('TC-023 physical printer completion is blocked without actual equipment', async () => {
  test.skip(true, 'Physical printer/scanner unavailable: browser invocation/SVG checks are supplemental, not original printed-ticket acceptance.');
});
test('TC-024 explicitly simulated printer failure leaves queue usable', async ({ page }) => {
  await page.addInitScript(() => { window.print = () => { throw new Error('Explicit simulated printer unavailable'); }; });
  await login(page); const before = snapshot(); await page.goto(`/attempts/${fixture.attempts.queued}/ticket`);
  await page.getByRole('button', { name: 'Print ticket', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText(/Printing could not be started/);
  await page.getByRole('link', { name: '← Donation queues', exact: true }).click();
  await expect(page.getByRole('link', { name: /Open attempt P5-A-QUEUED/ })).toBeVisible(); expect(snapshot()).toEqual(before);
});
test('TC-025 manual eligibility saves assessment and collection queue without ticket', async ({ page }) => {
  await login(page, 'screener'); await page.goto('/attempts');
  await page.getByRole('link', { name: /Open attempt P5-A-QUEUED/ }).click();
  await expect(page.getByRole('heading', { name: 'Queued donor', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Record eligibility decision', exact: true }).click(); await assessmentForm(page);
  await page.getByRole('button', { name: 'Save eligibility decision', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Recorded eligibility decision', exact: true })).toBeVisible();
  await page.getByRole('link', { name: '← Donation queues', exact: true }).click();
  await page.getByRole('button', { name: 'Collection queue', exact: true }).click();
  await expect(page.getByRole('link', { name: /Open attempt P5-A-QUEUED/ })).toBeVisible();
  const after = snapshot(); expect(after.attempts.find(row => row.id === fixture.attempts.queued).status).toBe('Eligible');
  expect(after.assessments.find(row => row.donation_id === fixture.attempts.queued).final_decision).toBe('Eligible');
  expect(after.units.some(row => row.donation_id === fixture.attempts.queued)).toBeFalsy();
});
test('TC-026 missing deferral reason rejects decision and preserves queue', async ({ page }) => {
  await login(page, 'screener'); await page.goto(`/attempts/${fixture.attempts.queued}`);
  await page.getByRole('button', { name: 'Record eligibility decision', exact: true }).click(); await assessmentForm(page);
  await page.getByLabel('Decision', { exact: true }).selectOption('Deferred'); await page.getByLabel('Deferral type', { exact: true }).selectOption('permanent');
  const before = snapshot(); await page.getByRole('button', { name: 'Save eligibility decision', exact: true }).click();
  await expect(page.getByLabel('Deferral reason', { exact: true })).toBeFocused(); expect(snapshot()).toEqual(before);
});
test('SUP-INTAKE QR ticket and browser print are read-only, not physical completion', async ({ page }) => {
  await page.addInitScript(() => { window.intakePrintCalls = 0; window.print = () => { window.intakePrintCalls++; }; });
  await login(page); const before = snapshot(); await page.goto(`/attempts/${fixture.attempts.queued}/ticket`);
  const qr = page.getByRole('img', { name: 'QR code for P5-A-QUEUED', exact: true });
  await expect(qr).toBeVisible(); await expect(qr.locator('path')).toHaveAttribute('d', /^M/);
  await expect(page.getByText('P5-A-QUEUED', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Print ticket', exact: true }).click();
  await expect(page.getByText(/Print dialog requested/)).toBeVisible(); expect(await page.evaluate(() => window.intakePrintCalls)).toBe(1); expect(snapshot()).toEqual(before);
});
test('SUP-INTAKE another bank active attempt reveals no reference and creates nothing', async ({ page }) => {
  await login(page); await find(page, 'P5-ID-FOREIGN'); await page.getByRole('button', { name: /^View donor/ }).click();
  await expect(page.getByText('No previous visits at your bank.', { exact: true })).toBeVisible();
  await page.getByLabel('I have confirmed this donor’s identity').check(); const before = snapshot();
  await page.getByRole('button', { name: 'Register donation attempt', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible(); await expect(page.getByRole('alert')).not.toContainText('P5-A-FOREIGN'); expect(snapshot()).toEqual(before);
});
test('SUP-INTAKE multiple name matches require explicit donor selection', async ({ page }) => {
  await login(page); await find(page, 'Shared Name'); await expect(page.getByRole('button', { name: /^View donor/ })).toHaveCount(2);
  await expect(page.getByText(/Several profiles match/)).toBeVisible(); await expect(page.getByRole('button', { name: 'Register donation attempt', exact: true })).toHaveCount(0);
});
test('SUP-INTAKE concurrent duplicate donor registrations produce one exact national ID', async ({ browser }) => {
  const contexts = await Promise.all([browser.newContext(), browser.newContext()]);
  const pages = await Promise.all(contexts.map(context => context.newPage()));
  await login(pages[0]); await login(pages[1], 'reception2');
  const input = { full_name: 'Concurrent donor', date_of_birth: '1990-01-01', national_id: 'P5-CONCURRENT-ID', phone: '+963111222333', address: 'Synthetic address' };
  const responses = await Promise.all(pages.map(page => mutate(page, 'POST', '/donors', input)));
  expect(responses.map(response => response.status()).sort()).toEqual([200, 201]);
  const bodies = await Promise.all(responses.map(response => response.json())); expect(bodies[0].data.donor.id).toBe(bodies[1].data.donor.id);
  expect(snapshot().donors.filter(row => row.national_id === input.national_id)).toHaveLength(1);
  await Promise.all(contexts.map(context => context.close()));
});
test('SUP-INTAKE concurrent registrations commit only one active attempt', async ({ browser }) => {
  const contexts = await Promise.all([browser.newContext(), browser.newContext()]); const pages = await Promise.all(contexts.map(context => context.newPage()));
  await login(pages[0]); await login(pages[1], 'reception2');
  const responses = await Promise.all(pages.map(page => mutate(page, 'POST', `/donors/${fixture.donors.race}/attempts`, {})));
  expect(responses.map(response => response.status()).sort()).toEqual([200, 201]);
  const bodies = await Promise.all(responses.map(response => response.json())); expect(bodies[0].data.attempt.id).toBe(bodies[1].data.attempt.id);
  expect(snapshot().attempts.filter(row => row.donor_profile_id === fixture.donors.race)).toHaveLength(1);
  await Promise.all(contexts.map(context => context.close()));
});
test('SUP-INTAKE conflicting concurrent assessments cannot overwrite first decision', async ({ browser }) => {
  const contexts = await Promise.all([browser.newContext(), browser.newContext()]); const pages = await Promise.all(contexts.map(context => context.newPage()));
  await login(pages[0], 'screener'); await login(pages[1], 'screener2');
  const fields = { answers: { notes: 'Concurrent synthetic assessment' }, weight_kg: 70, hemoglobin_g_dl: 14, systolic_bp_mmhg: 120, diastolic_bp_mmhg: 80, pulse_bpm: 72, temperature_c: 36.8 };
  const decisions = [{ ...fields, final_decision: 'Eligible' }, { ...fields, final_decision: 'Deferred', deferral_type: 'permanent', deferral_reason: 'Synthetic manual reason' }];
  const responses = await Promise.all(pages.map((page, index) => mutate(page, 'POST', `/attempts/${fixture.attempts.queued}/assessment`, decisions[index])));
  expect(responses.map(response => response.status()).sort()).toEqual([200, 409]);
  const after = snapshot(); const rows = after.assessments.filter(row => row.donation_id === fixture.attempts.queued); expect(rows).toHaveLength(1);
  expect(after.attempts.find(row => row.id === fixture.attempts.queued).status).toBe(rows[0].final_decision === 'Eligible' ? 'Eligible' : 'assessment_deferred');
  await Promise.all(contexts.map(context => context.close()));
});
test('SUP-INTAKE concurrent profile edit and attempt registration both commit safely', async ({ browser }) => {
  const contexts = await Promise.all([browser.newContext(), browser.newContext()]);
  const pages = await Promise.all(contexts.map(context => context.newPage()));
  await Promise.all(pages.map(page => login(page)));
  const before = snapshot();
  const donor = before.donors.find(row => row.id === fixture.donors.race);
  const responses = await Promise.all([
    mutate(pages[0], 'PATCH', `/donors/${donor.id}`, {
      full_name: donor.full_name, date_of_birth: donor.date_of_birth.slice(0, 10),
      national_id: donor.national_id, phone: '+963999777666', address: donor.address,
    }),
    mutate(pages[1], 'POST', `/donors/${donor.id}/attempts`, {}),
  ]);
  expect(responses.map(response => response.status())).toEqual([200, 201]);
  const after = snapshot();
  expect(after.donors.find(row => row.id === donor.id).phone).toBe('+963999777666');
  expect(after.attempts.filter(row => row.donor_profile_id === donor.id)).toHaveLength(1);
  await Promise.all(contexts.map(context => context.close()));
});
test('SUP-INTAKE mobile donor page has no horizontal overflow', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 375, height: 812 }); await login(page); await find(page);
  await expect(page.getByRole('heading', { name: 'Known donor', exact: true })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
  await page.screenshot({ path: testInfo.outputPath('donors-mobile.png'), fullPage: true });
});

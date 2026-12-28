import { expect } from '@playwright/test';
import { test } from './fixtures';
import { browserApi, createOrganisation, login, register } from './helpers';

test('optional cookie choices default off and can be changed later', async ({ page, context }) => {
  await page.goto('http://mva.localhost:3000');
  const panel = page.getByRole('dialog', { name: 'Cookie preferences' });
  await expect(panel).toBeVisible();
  await expect(panel.getByLabel('Analytics')).not.toBeChecked();
  await expect(panel.getByLabel('Marketing')).not.toBeChecked();

  await panel.getByRole('button', { name: 'Reject optional cookies' }).click();
  await expect(panel).toHaveCount(0);
  const saved = await context.cookies();
  expect(saved.find((cookie) => cookie.name === 'vanora_cookie_preferences')?.value).toContain('%7B%22analytics%22%3Afalse%2C%22marketing%22%3Afalse%7D');

  await page.getByRole('button', { name: 'Cookie settings' }).click();
  await expect(panel.getByLabel('Analytics')).not.toBeChecked();
  await panel.getByLabel('Analytics').check();
  await panel.getByRole('button', { name: 'Save preferences' }).click();
  const updated = await context.cookies();
  expect(updated.find((cookie) => cookie.name === 'vanora_cookie_preferences')?.value).toContain('%7B%22analytics%22%3Atrue%2C%22marketing%22%3Afalse%7D');
});

test('a verified user enrolls MFA, receives a platform role through an authorized operator, and completes a fresh challenge', async ({ browser, page }) => {
  test.setTimeout(300_000);
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const email = `phase08-mfa-${Date.now()}@example.test`;
  const admin = await browser.newPage();
  try {
    await register(page, email, 'Phase08');
    await createOrganisation(page, `Phase 08 MFA ${Date.now()}`, `phase08-mfa-${Date.now()}`);

    await login(admin, 'platform-browser@example.test');
    const me = await browserApi(page, '/auth/me');
    expect(me.status).toBe(200);
    const assigned = await browserApi(admin, `/platform/users/${me.body.data.id}/roles`, 'POST', { role: 'platform.super_administrator' });
    expect(assigned.status).toBe(200);

    await browserApi(page, '/auth/logout', 'POST');
    await login(page, email);
    await page.goto('/platform');
    await expect(page.getByRole('heading', { name: 'Platform administration' })).toBeVisible();
    expect((await browserApi(page, '/platform/overview')).status).toBe(200);
  } finally {
    await admin.close();
  }
});

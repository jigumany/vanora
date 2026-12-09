import { expect } from '@playwright/test';
import { test } from './fixtures';

test('browser registration, cookie login, CSRF enforcement and logout', async ({ page, context }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const email = `browser-${Date.now()}@example.test`;
  const password = 'Vanora browser test password 2026!';
  await page.goto('/register');
  await page.getByLabel('First name').fill('Browser');
  await page.getByLabel('Last name').fill('Verification');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.getByRole('status')).toContainText('Account created');
  await page.goto('/login');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { name: 'Welcome, Browser' })).toBeVisible();
  await expect(page.getByRole('status')).toContainText('Verify your email');
  let verificationUrl = '';
  await expect.poll(async () => {
    const result = await page.request.get(`http://mailpit:8025/api/v1/search?query=${encodeURIComponent(`to:${email}`)}`);
    const inbox = await result.json();
    for (const message of inbox.messages ?? []) {
      const details = await (await page.request.get(`http://mailpit:8025/api/v1/message/${message.ID}`)).json();
      const text = `${details.Text ?? ''} ${details.HTML ?? ''}`.replaceAll('&amp;', '&');
      verificationUrl = text.match(/http:\/\/localhost:8000\/api\/v1\/auth\/email\/verify\/[^\s<>"\)]+/)?.[0] ?? '';
      if (verificationUrl) return true;
    }
    return false;
  }).toBe(true);
  await page.goto(verificationUrl);
  await expect(page.getByRole('heading', { name: 'Create an organisation' })).toBeVisible();
  await page.getByLabel('Organisation name').fill('Browser Transport');
  await page.getByLabel('Unique URL slug').fill(`browser-${Date.now()}`);
  await page.getByRole('button', { name: 'Create organisation', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Organisation profile' })).toBeVisible();
  await page.getByRole('button', { name: 'Leave organisation' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'The organisation must retain an active owner.' })).toBeVisible();
  const cookies = await context.cookies('http://localhost:8000');
  expect(cookies.some((cookie) => cookie.httpOnly && cookie.name !== 'XSRF-TOKEN')).toBe(true);
  expect(await page.evaluate(() => Object.keys(localStorage))).toEqual([]);
  const csrfStatus = await page.evaluate(async () => (await fetch('http://localhost:8000/api/v1/auth/logout', {
    method: 'POST', credentials: 'include', headers: { Accept: 'application/json' },
  })).status);
  expect(csrfStatus).toBe(419);
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Welcome, Browser' })).toBeVisible();
  await page.getByRole('button', { name: 'Sign out' }).click();
  await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  await page.goto('/app');
  await expect(page.getByRole('status')).toContainText('session has expired');
});

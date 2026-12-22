import { mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { chromium, expect } from '@playwright/test';

const browser = await chromium.launch({ headless: true });
const artifacts = resolve(process.cwd(), '../../verification-artifacts/local-demo');
mkdirSync(artifacts, { recursive: true });

async function signIn(account) {
  const context = await browser.newContext();
  try {
    const page = await context.newPage();
    await page.goto('http://localhost:3000/login');
    await page.getByLabel('Email', { exact: true }).fill(account.email);
    await page.getByLabel('Password', { exact: true }).fill(account.password);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    if (account.mfa) {
      await expect(page).toHaveURL(/\/mfa$/);
      const enrollment = page.getByRole('button', { name: 'Set up authenticator' });
      const challenge = page.getByLabel(/Authenticator or recovery code|Six-digit authenticator code/);
      if (await enrollment.isVisible().catch(() => false)) {
        await expect(enrollment).toBeVisible();
      } else {
        await expect(challenge).toBeVisible();
      }
      await page.screenshot({ path: resolve(artifacts, `${account.slug}-mfa-gate.png`) });
      console.log(`${account.role}: authenticated; privileged MFA enrollment/challenge is required.`);
    } else {
      await expect(page.getByRole('heading', { name: /^Welcome,/ })).toBeVisible();
      await page.goto(`http://localhost:3000${account.path}`);
      await expect(page.getByRole('heading', { name: account.heading })).toBeVisible();
      console.log(`${account.role}: authenticated and role workspace loaded.`);
    }

    const logoutStatus = await page.evaluate(async () => {
      const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
      if (!token) return 0;
      const response = await fetch('http://localhost:8000/api/v1/auth/logout', {
        method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) },
      });
      return response.status;
    });
    if (logoutStatus !== 204) throw new Error(`${account.role}: sign-out failed with HTTP ${logoutStatus}.`);
  } finally {
    await context.close();
  }
}

try {
  const site = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
  await site.goto('http://mva.localhost:3000/');
  await expect(site.getByRole('heading', { name: /A demonstration moving and delivery service/ })).toBeVisible();
  await site.screenshot({ path: resolve(artifacts, 'mva-demo-desktop.png'), fullPage: true });
  await site.setViewportSize({ width: 390, height: 844 });
  await site.screenshot({ path: resolve(artifacts, 'mva-demo-mobile.png'), fullPage: true });
  await site.close();

  const root = resolve(process.cwd(), '../..');
  const apiEnv = parseEnv(resolve(root, 'apps/api/.env'));
  const localEnv = parseEnv(resolve(root, '.env'));
  const accounts = [
    { role: 'platform administrator', slug: 'platform-admin', email: apiEnv.VANORA_SUPER_ADMIN_EMAIL, password: apiEnv.VANORA_SUPER_ADMIN_PASSWORD, mfa: true },
    { role: 'organisation owner', slug: 'organisation-owner', email: localEnv.VANORA_DEMO_OWNER_EMAIL || 'owner@manwithavan.test', password: localEnv.VANORA_DEMO_OWNER_PASSWORD, mfa: true },
    { role: 'driver', slug: 'driver', email: localEnv.VANORA_DEMO_DRIVER_EMAIL || 'driver@manwithavan.test', password: localEnv.VANORA_DEMO_DRIVER_PASSWORD, mfa: false, path: '/driver/jobs', heading: 'My assigned jobs' },
    { role: 'customer', slug: 'customer', email: localEnv.VANORA_DEMO_CUSTOMER_EMAIL || 'customer@manwithavan.test', password: localEnv.VANORA_DEMO_CUSTOMER_PASSWORD, mfa: false, path: '/bookings', heading: 'Your quotations' },
  ];
  for (const account of accounts) {
    if (!account.email || !account.password) throw new Error(`Missing local ${account.role} credentials.`);
    await signIn(account);
  }
  console.log(`Local browser login checks passed for ${accounts.length} demo accounts. Screenshots: ${artifacts}`);
} finally {
  await browser.close();
}

function parseEnv(path) {
  let text;
  try { text = readFileSync(path, 'utf8'); } catch { return {}; }
  return Object.fromEntries(text.split(/\r?\n/).flatMap((line) => {
    const match = line.match(/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/);
    if (!match) return [];
    const value = match[2].replace(/\s+#.*$/, '').replace(/^(['"])(.*)\1$/, '$2');
    return [[match[1], value]];
  }));
}

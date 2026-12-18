import { test as base } from '@playwright/test';

export const test = base.extend({
  browser: [async ({ playwright }, provideBrowser) => {
    const browser = process.env.E2E_CDP_URL
      ? await playwright.chromium.connectOverCDP(process.env.E2E_CDP_URL, { headers: { Host: 'localhost:' + new URL(process.env.E2E_CDP_URL).port }, timeout: 60_000 })
      : await playwright.chromium.launch({ timeout: 300_000 });
    try { await provideBrowser(browser); } finally { await browser.close(); }
  }, { scope: 'worker', timeout: 360_000 }],
});

test.beforeEach(async ({ page }) => {
  await page.bringToFront();
  page.on('pageerror', (error) => console.error('Browser exception:', error.message));
  page.on('requestfailed', (request) => {
    console.error('Request failed:', new URL(request.url()).pathname, request.failure()?.errorText);
  });
});

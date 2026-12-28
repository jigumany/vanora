import { expect } from '@playwright/test';
import { test } from './fixtures';
import { createOrganisation, register } from './helpers';

type Rect = { x: number; y: number; width: number; height: number } | null;
type LayoutSample = { shell: Rect; sidebar: Rect; header: Rect; search: Rect; notifications: Rect; profile: Rect; contentMounted: boolean };

test('CRM shell remains mounted and aligned through route changes and browser history', async ({ page }, testInfo) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const run = Date.now();
  await register(page, `crm-navigation-${run}@example.test`, 'Navigation');
  await createOrganisation(page, `Navigation ${run}`, `navigation-${run}`);
  await expect(page.getByRole('heading', { name: 'Overview', exact: true })).toBeVisible();
  await page.setViewportSize({ width: 1440, height: 720 });

  const shell = page.locator('.vanora-crm');
  const shellElement = await shell.elementHandle();
  if (!shellElement) throw new Error('CRM shell was not mounted after sign-in.');
  const navigation = page.getByRole('navigation', { name: 'Company workspace' });
  const routes = ['Quotations', 'Customers', 'Invoices', 'Bookings & dispatch', 'Availability', 'Drivers', 'Vehicles', 'Inbox', 'Services & areas', 'Pricing', 'Website & media', 'Company settings', 'Overview'];
  let reference: LayoutSample | null = null;
  const geometryTrace: Array<{ route: string; samples: LayoutSample[] }> = [];

  for (const label of [...routes, ...[...routes].reverse()]) {
    const current = await page.evaluate((): LayoutSample => {
      const rect = (selector: string): Rect => {
        const element = document.querySelector(selector);
        if (!element) return null;
        const bounds = element.getBoundingClientRect();
        return { x: bounds.x, y: bounds.y, width: bounds.width, height: bounds.height };
      };
      return { shell: rect('.vanora-crm'), sidebar: rect('.vanora-crm .side'), header: rect('.vanora-crm .top'), search: rect('.vanora-crm .search-top'), notifications: rect('.vanora-crm .top details:first-of-type > summary'), profile: rect('.vanora-crm .top details:last-of-type > summary'), contentMounted: Boolean(document.querySelector('#workspace-main > .crm-route-transition')) };
    });
    reference ??= current;
    await page.evaluate(() => {
      const browserWindow = window as Window & { __crmLayoutSamples?: LayoutSample[] };
      const samples: LayoutSample[] = [];
      browserWindow.__crmLayoutSamples = samples;
      const started = performance.now();
      const rect = (selector: string): Rect => {
        const element = document.querySelector(selector);
        if (!element) return null;
        const bounds = element.getBoundingClientRect();
        return { x: bounds.x, y: bounds.y, width: bounds.width, height: bounds.height };
      };
      const capture = () => {
        samples.push({
          shell: rect('.vanora-crm'), sidebar: rect('.vanora-crm .side'), header: rect('.vanora-crm .top'),
          search: rect('.vanora-crm .search-top'), notifications: rect('.vanora-crm .top details:first-of-type > summary'),
          profile: rect('.vanora-crm .top details:last-of-type > summary'),
          contentMounted: Boolean(document.querySelector('#workspace-main > .crm-route-transition')),
        });
        if (performance.now() - started < 500) requestAnimationFrame(capture);
      };
      requestAnimationFrame(capture);
    });
    const item = navigation.getByRole('link', { name: label, exact: true });
    await item.click();
    await expect(item).toHaveAttribute('aria-current', 'page');
    await page.waitForTimeout(180);
    const samples = await page.evaluate(() => (window as Window & { __crmLayoutSamples?: LayoutSample[] }).__crmLayoutSamples ?? []);
    geometryTrace.push({ route: label, samples });
    expect(samples.length, `${label}: transition was sampled`).toBeGreaterThan(2);
    expect(samples.every(sample => sample.contentMounted), `${label}: workspace content was mounted throughout`).toBe(true);
    expect(await shellElement.evaluate(element => element.isConnected), `${label}: shell DOM node stayed connected`).toBe(true);

    for (const sample of samples) {
      for (const key of ['shell', 'sidebar', 'header', 'search', 'notifications', 'profile'] as const) {
        const expected = reference?.[key];
        const actual = sample[key];
        expect(actual, `${label}: ${key} remained visible`).not.toBeNull();
        if (expected && actual) {
          expect(Math.abs(actual.x - expected.x), `${label}: ${key} x`).toBeLessThanOrEqual(1);
          expect(Math.abs(actual.y - expected.y), `${label}: ${key} y`).toBeLessThanOrEqual(1);
          expect(Math.abs(actual.width - expected.width), `${label}: ${key} width`).toBeLessThanOrEqual(1);
          expect(Math.abs(actual.height - expected.height), `${label}: ${key} height`).toBeLessThanOrEqual(1);
        }
      }
    }
  }

  await navigation.getByRole('link', { name: 'Overview', exact: true }).click();
  await expect(page).toHaveURL(/\/app$/);
  const workspace = page.locator('#workspace-main');
  await workspace.evaluate(element => {
    const spacer = document.createElement('div');
    spacer.dataset.testid = 'scroll-restoration-space';
    spacer.style.height = '720px';
    element.append(spacer);
  });
  await workspace.evaluate(element => {
    // Set a stable history-restoration position without sampling the smooth
    // scroll animation halfway through its movement.
    element.style.scrollBehavior = 'auto';
    element.scrollTop = 180;
    element.style.removeProperty('scroll-behavior');
  });
  await expect.poll(() => workspace.evaluate(element => element.scrollTop)).toBe(180);
  const savedScroll = await workspace.evaluate(element => element.scrollTop);
  await navigation.getByRole('link', { name: 'Customers', exact: true }).click();
  await expect(page).toHaveURL(/\/app\/customers$/);
  await expect.poll(() => workspace.evaluate(element => element.scrollTop)).toBe(0);
  await page.goBack();
  await expect(page).toHaveURL(/\/app$/);
  await expect.poll(() => workspace.evaluate(element => element.scrollTop), { timeout: 5000 }).toBe(savedScroll);
  await workspace.locator('[data-testid="scroll-restoration-space"]').evaluate(element => element.remove());

  for (const width of [1920, 1440, 1024, 768, 390]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${width}px: no horizontal overflow`).toBe(true);
  }
  await page.getByRole('button', { name: 'Toggle sidebar' }).click();
  await navigation.getByRole('link', { name: 'Availability', exact: true }).click();
  await expect(page).toHaveURL(/\/app\/availability$/);
  await page.emulateMedia({ reducedMotion: 'reduce' });
  expect(await page.locator('.crm-route-transition').evaluate(element => getComputedStyle(element).animationName)).toBe('none');
  await testInfo.attach('crm-navigation-geometry.json', {
    body: JSON.stringify({ viewport: { width: 1440, height: 720 }, maximumAllowedDeltaCssPixels: 1, transitions: geometryTrace }, null, 2),
    contentType: 'application/json',
  });
});

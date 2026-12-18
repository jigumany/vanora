import { expect } from '@playwright/test';
import { test } from './fixtures';

const contrast = (foreground: string, background: string): number => {
  const luminance = (color: string): number => {
    const channels = color.match(/[\d.]+/g)?.slice(0, 3).map(Number) ?? [];
    const linear = channels.map((value) => {
      const channel = value / 255;
      return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
  };
  const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
  return (values[0] + 0.05) / (values[1] + 0.05);
};

test('approved Man with a Van website stays responsive and readable across supported viewports', async ({ page }, testInfo) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const websiteUrl = 'http://mva.localhost:3000';
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(websiteUrl);

  await expect(page.getByRole('heading', { name: /A smooth move starts here/ })).toBeVisible();
  await expect(page.locator('.mva-wordmark').first()).toContainText('VANORA PREVIEW LOGISTICS');
  await expect(page.locator('script[type="application/ld+json"]')).toHaveCount(0);
  await page.goto(`${websiteUrl}/robots.txt`);
  await expect(page.locator('body')).toContainText('Disallow: /');
  await page.goto(`${websiteUrl}/sitemap.xml`);
  await expect(page.locator('body')).not.toContainText('mva.localhost');
  await page.goto(websiteUrl);
  await expect(page.getByRole('link', { name: 'Get a quote' }).first()).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Careful home moves' })).toBeVisible();
  const mascot = page.getByRole('img', { name: 'Original Man with a Van illustrated mover giving a thumbs up beside a van' });
  await expect(mascot).toBeVisible();
  await expect.poll(() => mascot.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);

  await page.goto(`${websiteUrl}/areas`);
  await expect(page.getByRole('heading', { name: 'Configured service areas' })).toBeVisible();
  await expect(page.getByText('Preston', { exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Area details →' }).click();
  await expect(page.getByRole('heading', { name: 'Moving services in Preston' })).toBeVisible();
  await expect(page.getByText(/provider’s configured coverage for this service area/)).toBeVisible();
  await page.goto(websiteUrl);

  await page.getByLabel('Collection postcode').fill('pr1 2ab');
  await page.getByLabel('Delivery postcode').fill('PR1 8QF');
  await page.getByRole('button', { name: 'Get my quote' }).click();
  await expect(page).toHaveURL(/\/quote\?/);
  await expect(page.getByLabel('Collection postcode')).toHaveValue('PR1 2AB');
  await expect(page.getByLabel('Delivery postcode')).toHaveValue('PR1 8QF');
  await expect(page.getByRole('status').filter({ hasText: 'match configured coverage' })).toBeVisible();
  await page.goto(websiteUrl);

  await page.getByRole('link', { name: 'My account' }).first().click();
  await expect(page.getByRole('heading', { name: 'Your quotations' })).toBeVisible();
  await expect(page.getByText('Sign in to view quotations linked to your customer account.')).toBeVisible();
  await page.goto(websiteUrl);

  const measured = await page.evaluate(() => {
    const backgroundFor = (element: Element): string => {
      let current: Element | null = element;
      while (current) {
        const background = getComputedStyle(current).backgroundColor;
        if (!background.includes('rgba(0, 0, 0, 0)') && !background.endsWith(', 0)')) return background;
        current = current.parentElement;
      }
      return getComputedStyle(document.documentElement).backgroundColor;
    };
    return ['.mva-hero h1', '.mva-hero h1 em', '.mva-hero .mva-lead', '.mva-quick-quote label', '.mva-quick-quote button', '.mva-service-card h3', '.mva-service-card p', '.mva-footer a']
      .flatMap((selector) => Array.from(document.querySelectorAll(selector)).slice(0, 1).map((element) => ({ selector, foreground: getComputedStyle(element).color, background: backgroundFor(element) })));
  });
  expect(measured.length).toBeGreaterThanOrEqual(7);
  for (const colorPair of measured) {
    expect(contrast(colorPair.foreground, colorPair.background), `${colorPair.selector}: ${colorPair.foreground} on ${colorPair.background}`).toBeGreaterThanOrEqual(4.5);
  }

  for (const width of [360, 390, 768, 1024, 1440, 1920]) {
    await page.setViewportSize({ width, height: 900 });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
    expect(overflow, `horizontal overflow at ${width}px`).toBe(false);
    await expect(page.getByRole('heading', { name: /A smooth move starts here/ })).toBeVisible();
    await expect(page.locator('.mva-quick-quote input').first()).toBeVisible();
  }

  await page.emulateMedia({ colorScheme: 'light' });
  await expect(page.getByRole('heading', { name: 'Careful home moves' })).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('phase-07-desktop.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByText('Menu', { exact: true }).click();
  const mobileNavigation = page.getByRole('navigation', { name: 'Mobile navigation' });
  await expect(mobileNavigation.getByRole('link', { name: 'Services' })).toBeVisible();
  await mobileNavigation.getByRole('link', { name: 'Services' }).click();
  await expect(page).toHaveURL(/#services$/);
  await page.emulateMedia({ colorScheme: 'dark' });
  await expect(page.getByRole('heading', { name: /A smooth move starts here/ })).toBeVisible();
  const darkHero = await page.evaluate(() => {
    const foreground = getComputedStyle(document.querySelector('.mva-hero h1 em')!).color;
    const background = getComputedStyle(document.querySelector('.mva-hero')!).backgroundColor;
    return { foreground, background };
  });
  expect(contrast(darkHero.foreground, darkHero.background), 'dark preference hero accent contrast').toBeGreaterThanOrEqual(4.5);
  await page.screenshot({ path: testInfo.outputPath('phase-07-mobile-dark-preference.png'), fullPage: true });
  await page.keyboard.press('Tab');
  expect(await page.evaluate(() => getComputedStyle(document.activeElement!).outlineStyle)).not.toBe('none');
});

test('Journey 7 — public website host resolution keeps tenant branding and content isolated', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await page.goto('http://mva.localhost:3000');
  await expect(page.getByRole('heading', { name: 'Careful home moves' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Moves made easy in the North.' })).toHaveCount(0);
  await page.goto('http://north.mva.localhost:3000');
  await expect(page.getByRole('heading', { name: 'Moves made easy in the North.' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Careful home moves' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Northside student moves' })).toBeVisible();
  await expect(page.getByText('Careful home moves', { exact: true })).toHaveCount(0);
});

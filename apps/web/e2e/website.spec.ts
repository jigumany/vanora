import { expect } from '@playwright/test';
import { test } from './fixtures';
import { rejectOptionalCookies } from './helpers';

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
  await rejectOptionalCookies(page);

  await expect(page.getByRole('heading', { name: /Moving sorted\. No faff\./ })).toBeVisible();
  await expect(page.locator('.mva-wordmark').first()).toHaveAttribute('aria-label', 'MAN WITH A VAN home');
  await expect(page.getByRole('link', { name: 'Reviews' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Customer stories. From real moves.' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Real feedback, as it comes in.' })).toBeVisible();
  await expect(page.locator('body')).not.toContainText(/example dates|not reserved|real customer feedback belongs here|registration details concealed|rear tail lift|open load space/i);
  await expect(page.getByRole('heading', { name: 'Moving help for home and business' })).toBeVisible();
  await expect(page.locator('script[type="application/ld+json"]')).toHaveCount(0);
  await page.goto(`${websiteUrl}/robots.txt`);
  await expect(page.locator('body')).toContainText('Disallow: /');
  await page.goto(`${websiteUrl}/sitemap.xml`);
  await expect(page.locator('body')).not.toContainText('mva.localhost');
  await page.goto(websiteUrl);
  const serviceQuoteButton = page.getByRole('button', { name: 'Get a quote' }).first();
  await expect(serviceQuoteButton).toBeVisible();
  await serviceQuoteButton.click();
  const serviceQuotation = page.getByRole('dialog', { name: 'Your quotation' });
  await expect(serviceQuotation).toBeVisible();
  await expect(serviceQuotation.getByRole('heading', { name: 'Where are we moving you?' })).toBeVisible();
  await expect(serviceQuotation.getByLabel('What kind of move?')).not.toHaveValue('');
  await serviceQuotation.getByRole('button', { name: 'Close dialog' }).click();
  const mascot = page.getByRole('img', { name: 'Illustrated mover giving a thumbs up beside a van' });
  await expect(mascot).toBeVisible();
  await expect.poll(() => mascot.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);

  await page.setViewportSize({ width: 390, height: 844 });
  const fleetShowcase = page.locator('.mva-fleet-showcase');
  await expect(fleetShowcase).toBeVisible();
  const mobileFleetLayout = await fleetShowcase.evaluate((card) => {
    const cardRect = card.getBoundingClientRect();
    const photoRect = card.querySelector('img')!.getBoundingClientRect();
    const copyRect = card.querySelector('.mva-fleet-copy')!.getBoundingClientRect();
    return { cardWidth: cardRect.width, photoWidth: photoRect.width, copyWidth: copyRect.width, copyTop: copyRect.top, photoBottom: photoRect.bottom, documentWidth: document.documentElement.scrollWidth, viewportWidth: window.innerWidth };
  });
  expect(mobileFleetLayout.photoWidth).toBeGreaterThan(mobileFleetLayout.cardWidth - 4);
  expect(mobileFleetLayout.copyWidth).toBeGreaterThan(mobileFleetLayout.cardWidth - 4);
  expect(mobileFleetLayout.copyTop).toBeGreaterThanOrEqual(mobileFleetLayout.photoBottom - 1);
  expect(mobileFleetLayout.documentWidth).toBeLessThanOrEqual(mobileFleetLayout.viewportWidth);
  const mobileBar = page.locator('.mva-mobile-bar');
  const mobileContact = mobileBar.getByRole('button', { name: 'Contact us' });
  const mobileQuote = mobileBar.getByRole('button', { name: 'Get a quote' });
  await expect(mobileContact).toBeVisible();
  await expect(mobileQuote).toBeVisible();
  await expect.poll(() => mobileContact.evaluate((button: HTMLButtonElement) => getComputedStyle(button).borderTopColor)).toBe('rgb(24, 0, 255)');
  await expect.poll(() => mobileQuote.evaluate((button: HTMLButtonElement) => getComputedStyle(button).backgroundColor)).toBe('rgb(204, 255, 0)');
  const mobileActionWidths = await Promise.all([mobileContact, mobileQuote].map(button => button.evaluate(element => element.getBoundingClientRect().width)));
  expect(Math.abs(mobileActionWidths[0] - mobileActionWidths[1])).toBeLessThanOrEqual(1);
  await page.setViewportSize({ width: 1440, height: 1000 });

  await page.goto(`${websiteUrl}/areas`);
  await expect(page.getByRole('heading', { name: 'Areas we serve' })).toBeVisible();
  await expect(page.getByText('Preston', { exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Area details →' }).click();
  await expect(page.getByRole('heading', { name: 'Man with a van in Preston' })).toBeVisible();
  await expect(page.getByText(/configured .* coverage for this named area/)).toBeVisible();
  await page.goto(websiteUrl);

  const quickQuote = page.locator('.mva-quick-quote');
  await quickQuote.getByLabel('Collection postcode').fill('pr1 2ab');
  await quickQuote.getByLabel('Delivery postcode').fill('PR1 8QF');
  await quickQuote.getByRole('button', { name: 'Get my quote' }).click();
  const quotation = page.getByRole('dialog', { name: 'Your quotation' });
  await expect(quotation).toBeVisible();
  await expect(page).toHaveURL(websiteUrl);
  await expect(quotation).toHaveAttribute('data-modal-view', 'quote');
  await expect.poll(() => quotation.evaluate((dialog: HTMLDialogElement) => Math.round(dialog.getBoundingClientRect().width))).toBe(880);
  await expect.poll(() => quotation.evaluate((dialog: HTMLDialogElement) => Math.round(dialog.getBoundingClientRect().height)), { timeout: 10_000 }).toBeLessThan(700);
  await expect(quotation.getByLabel('Collection postcode')).toHaveValue('PR1 2AB');
  await expect(quotation.getByLabel('Delivery postcode')).toHaveValue('PR1 8QF');
  for (const width of [1920, 1440, 768, 390, 360]) {
    await page.setViewportSize({ width, height: width < 700 ? 844 : 900 });
    await expect(quotation).toBeVisible();
    await expect(quotation.locator('.mva-quote-progress')).toBeVisible();
    if (width < 700) {
      const mobileQuoteLayout = await quotation.evaluate((dialog) => {
        const controls = Array.from(dialog.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>('.mva-quote-form input:not([type="checkbox"]),.mva-quote-form select,.mva-quote-form textarea')).filter(control => control.getClientRects().length > 0);
        const nextButton = dialog.querySelector<HTMLButtonElement>('.mva-quote-form > div:last-child > button:last-child')!;
        const firstButton = dialog.querySelector<HTMLButtonElement>('.mva-quote-form > div:last-child > button:first-child')!;

        return {
          dialogWidth: dialog.getBoundingClientRect().width,
          dialogClientWidth: dialog.clientWidth,
          dialogRight: dialog.getBoundingClientRect().right,
          documentWidth: document.documentElement.scrollWidth,
          viewportWidth: window.innerWidth,
          controls: controls.map(control => ({
            width: control.getBoundingClientRect().width,
            height: control.getBoundingClientRect().height,
            fontSize: getComputedStyle(control).fontSize,
            right: control.getBoundingClientRect().right,
          })),
          firstButtonDisplay: getComputedStyle(firstButton).display,
          nextButtonRight: nextButton.getBoundingClientRect().right,
        };
      });

      expect(mobileQuoteLayout.dialogWidth).toBeGreaterThan(width - 20);
      expect(mobileQuoteLayout.dialogClientWidth).toBeGreaterThan(width - 40);
      expect(mobileQuoteLayout.dialogRight).toBeLessThanOrEqual(width);
      expect(mobileQuoteLayout.documentWidth).toBeLessThanOrEqual(mobileQuoteLayout.viewportWidth);
      expect(mobileQuoteLayout.controls.length).toBeGreaterThan(0);
      expect(mobileQuoteLayout.controls.every(control => control.fontSize === '16px' && control.height === 52)).toBe(true);
      expect(Math.max(...mobileQuoteLayout.controls.map(control => control.width)) - Math.min(...mobileQuoteLayout.controls.map(control => control.width))).toBeLessThanOrEqual(1);
      expect(mobileQuoteLayout.controls.every(control => control.right <= mobileQuoteLayout.dialogRight)).toBe(true);
      expect(mobileQuoteLayout.firstButtonDisplay).toBe('none');
      expect(mobileQuoteLayout.nextButtonRight).toBeLessThanOrEqual(mobileQuoteLayout.dialogRight);
    }
    await page.screenshot({ path: testInfo.outputPath(`quote-modal-${width}.png`) });
  }
  await quotation.getByRole('button', { name: 'Close dialog' }).click();
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.getByRole('button', { name: 'Contact us' }).first().click();
  const contact = page.getByRole('dialog', { name: 'Contact the business' });
  await expect(contact).toHaveAttribute('data-modal-view', 'contact');
  await expect(contact.getByRole('heading', { name: 'How can we help?' })).toBeVisible();
  await expect(contact.getByRole('button', { name: /Get a quote/ })).toBeVisible();
  await expect.poll(() => contact.evaluate((dialog: HTMLDialogElement) => Math.round(dialog.getBoundingClientRect().width))).toBe(650);
  await expect.poll(() => contact.evaluate((dialog: HTMLDialogElement) => Math.round(dialog.getBoundingClientRect().height)), { timeout: 10_000 }).toBeLessThan(600);
  await expect.poll(() => contact.getByRole('button', { name: /Get a quote/ }).evaluate((button: HTMLButtonElement) => getComputedStyle(button).backgroundColor)).toBe('rgb(204, 255, 0)');
  await expect(contact.locator('a[href^="https://wa.me/"]')).toHaveAttribute('href', /wa\.me\/447383719954/);
  await expect(contact.locator('a[href^="tel:"]')).toHaveCount(1);
  await page.screenshot({ path: testInfo.outputPath('contact-modal-desktop.png') });
  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => contact.evaluate((dialog: HTMLDialogElement) => Math.round(dialog.getBoundingClientRect().width))).toBeGreaterThan(370);
  await contact.getByRole('button', { name: /Send an enquiry/ }).click();
  await expect(contact.getByRole('heading', { name: 'Tell us what you need.' })).toBeVisible();
  await expect(contact.locator('.mva-enquiry-form').getByLabel('Your name')).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('contact-enquiry-mobile.png') });
  await contact.getByRole('button', { name: 'Close dialog' }).click();
  await page.goto(websiteUrl);

  const accountLink = page.getByRole('link', { name: 'My account' }).first();
  if (await accountLink.count()) {
    await accountLink.click();
    await expect(page.getByRole('heading', { name: 'Your quotations' })).toBeVisible();
    await expect(page.getByText('Sign in to view quotations linked to your customer account.')).toBeVisible();
  }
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
    await expect(page.getByRole('heading', { name: /Moving sorted\. No faff\./ })).toBeVisible();
    await expect(page.locator('.mva-quick-quote input').first()).toBeVisible();
  }

  await page.emulateMedia({ colorScheme: 'light' });
  await expect(page.getByRole('heading', { name: 'Pick a job.' })).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('phase-07-desktop.png'), fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(page.getByText('Menu', { exact: true })).toHaveCount(0);
  await page.getByRole('contentinfo').getByRole('link', { name: 'Services', exact: true }).click();
  await expect(page).toHaveURL(/\/services$/);
  await expect(page.getByRole('heading', { name: 'Moving services' })).toBeVisible();
  await page.goto(websiteUrl);
  await page.emulateMedia({ colorScheme: 'dark' });
  await expect(page.getByRole('heading', { name: /Moving sorted\. No faff\./ })).toBeVisible();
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

test('homepage availability passes the selected server candidate into the quote modal', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await page.route('**/availability/candidates?**', route => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: {
    timezone: 'Europe/London', first_candidate_date: '2099-06-03', last_candidate_date: '2099-06-17',
    from_date: '2099-06-03', through_date: '2099-06-16', days: [{ date: '2099-06-03', windows: [
      { starts_at: '2099-06-03T07:00:00+00:00', ends_at: '2099-06-03T11:00:00+00:00', label: '08:00–12:00', status: 'provisional' },
    ] }],
  } }) }));

  await page.goto('http://mva.localhost:3000');
  const availability = page.locator('.mva-slot-card');
  await expect(availability.getByRole('button', { name: /3 Jun.*Provisional/ })).toBeVisible();
  await expect(availability.getByRole('button', { name: /08:00–12:00.*Provisional/ })).toHaveAttribute('aria-pressed', 'true');
  await availability.getByRole('button', { name: /Use this preferred window/ }).click();
  const quotation = page.getByRole('dialog', { name: 'Your quotation' });
  await expect(quotation).toBeVisible();
  await expect(quotation.getByText('2099-06-03', { exact: true })).toBeVisible();
  await expect(quotation.getByText('08:00–12:00', { exact: true })).toBeVisible();
  await expect(quotation.getByText(/provisional window based on organisation hours/)).toBeVisible();
});

test('Journey 7 — public website host resolution keeps tenant branding and content isolated', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await page.goto('http://mva.localhost:3000');
  await expect(page.getByRole('heading', { name: /Moving sorted\. No faff\./ })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Moves made easy in the North.' })).toHaveCount(0);
  await page.goto('http://north.mva.localhost:3000');
  await expect(page.getByRole('heading', { name: 'Moves made easy in the North.' })).toBeVisible();
  await expect(page.getByRole('heading', { name: /Moving sorted\. No faff\./ })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Northside student moves' })).toBeVisible();
  await expect(page.getByText('Careful home moves', { exact: true })).toHaveCount(0);
});

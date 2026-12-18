import { expect } from '@playwright/test';
import { test } from './fixtures';
import { mailVerificationCode } from './helpers';

const previewUrl = 'http://mva.localhost:3000';

async function submitPublicRequest(page: import('@playwright/test').Page, email: string, withManualInventory: boolean) {
  await page.goto(`${previewUrl}/quote`);
  await page.getByLabel('Collection postcode').fill('PR1 2AR');
  await page.getByLabel('Delivery postcode').fill('PR1 8QF');
  await page.getByRole('button', { name: 'Continue', exact: true }).click();

  if (withManualInventory) {
    await expect(page.getByRole('heading', { name: 'What are you moving?' })).toBeVisible();
    await page.getByLabel('Global catalogue item').selectOption('');
    await page.getByLabel('Item name').fill('Customer reported sofa');
    await page.getByLabel('Quantity').fill('1');
    await page.getByLabel('Length (mm)').fill('2100');
    await page.getByLabel('Width (mm)').fill('900');
    await page.getByLabel('Height (mm)').fill('850');
    await page.getByLabel('Weight (grams)').fill('65000');
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
  } else {
    await page.getByRole('button', { name: 'Continue with photos', exact: true }).click();
  }

  const emailResponse = page.waitForResponse(response => response.url().endsWith('/api/v1/quote-requests') && response.request().method() === 'POST');
  await page.getByLabel('Your name').fill('Phase 07 Browser');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Collection street address').fill('1 Market Street');
  await page.getByLabel('Delivery street address').fill('2 Fishergate');
  await page.getByLabel('Enabled transport service').selectOption({ index: 1 });
  await page.getByRole('button', { name: 'Send quotation request' }).click();
  const submitted = await emailResponse;
  expect(submitted.status()).toBe(201);
  await expect(page.getByRole('status')).toContainText('Request sent');
  await page.getByLabel('Email verification code').fill(await mailVerificationCode(page, email));
  await page.getByRole('button', { name: 'Verify email' }).click();
  await expect(page.getByRole('status')).toContainText('Email verified');
}

test('Journey 2 — customer submits a manual inventory quotation request', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await submitPublicRequest(page, `phase07-manual-${Date.now()}@example.test`, true);
  const recognition = page.getByRole('region', { name: 'Photo inventory recognition' });
  await expect(recognition.getByText(/Customer reported sofa × 1 · customer reported/)).toBeVisible();
  await expect(recognition.getByRole('button', { name: 'Confirm manual inventory' })).toBeVisible();
  await recognition.getByRole('button', { name: 'Confirm manual inventory' }).click();
  await expect(recognition.getByRole('status')).toContainText('Manual inventory confirmed');
});

test('Journey 3 — customer continues manually after an authorised AI analysis failure', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await submitPublicRequest(page, `phase07-ai-recovery-${Date.now()}@example.test`, false);
  const recognition = page.getByRole('region', { name: 'Photo inventory recognition' });
  await recognition.locator('input[name="photos"]').setInputFiles('e2e/fixtures/sofa.png');
  await recognition.getByLabel('I agree to use photo recognition for this request.').check();
  await recognition.getByRole('button', { name: 'Upload photos' }).click();
  await expect(recognition.getByRole('list', { name: 'Uploaded photos' })).toContainText('sofa.png · ready', { timeout: 120_000 });
  await page.route('**/api/v1/guest/quote-requests/*/inventory-analyses', route => route.request().method() === 'POST'
    ? route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'The test AI provider is unavailable.' }) })
    : route.continue());
  await recognition.getByRole('button', { name: 'Recognize items' }).click();
  await expect(recognition.getByRole('status')).toContainText('continue with the provider’s manual inventory workflow');
  await recognition.getByLabel('Item name').fill('Manually recovered bookcase');
  await recognition.getByLabel('Quantity').fill('1');
  await recognition.getByLabel('length mm').fill('1800');
  await recognition.getByLabel('width mm').fill('800');
  await recognition.getByLabel('height mm').fill('400');
  await recognition.getByLabel('weight grams').fill('42000');
  await recognition.getByRole('button', { name: 'Save manual item' }).click();
  await expect(recognition.getByText(/Manually recovered bookcase × 1 · customer reported/)).toBeVisible();
  await recognition.getByRole('button', { name: 'Confirm manual inventory' }).click();
  await expect(recognition.getByRole('status')).toContainText('Manual inventory confirmed');
});

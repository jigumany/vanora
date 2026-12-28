import { expect } from '@playwright/test';
import { test } from './fixtures';
import { mailVerificationCode, rejectOptionalCookies } from './helpers';

const previewUrl = 'http://mva.localhost:3000';

async function submitPublicRequest(page: import('@playwright/test').Page, email: string, withManualInventory: boolean) {
  await page.goto(previewUrl);
  await rejectOptionalCookies(page);
  const quickQuote = page.locator('.mva-quick-quote');
  await quickQuote.getByLabel('Collection postcode').fill('PR1 2AR');
  await quickQuote.getByLabel('Delivery postcode').fill('PR1 8QF');
  await quickQuote.getByRole('button', { name: 'Get my quote' }).click();
  const quotation = page.getByRole('dialog', { name: 'Your quotation' });
  await quotation.getByLabel('Collection postcode').fill('PR1 2AR');
  await quotation.getByLabel('Delivery postcode').fill('PR1 8QF');
  await quotation.getByLabel('What kind of move?').selectOption({ index: 1 });
  await quotation.getByRole('button', { name: 'Continue to photos →', exact: true }).click();

  await expect(quotation.getByRole('heading', { name: 'What are you moving?' })).toBeVisible();
  if (withManualInventory) {
    const manualInventory = quotation.getByRole('region', { name: 'Enter items manually' });
    await manualInventory.getByLabel('Item name').fill('Customer reported sofa');
    await manualInventory.getByLabel('Quantity').fill('1');
    await manualInventory.getByRole('button', { name: 'Add item' }).click();
  }
  if (!withManualInventory) {
    await quotation.locator('input[name="item_photos"]').setInputFiles('e2e/fixtures/sofa.png');
    await quotation.getByLabel('I agree to private photo processing for this quotation request.').check();
  }
  await quotation.getByRole('button', { name: 'Continue to details →', exact: true }).click();

  await quotation.getByLabel('Your name').fill('Phase 07 Browser');
  await quotation.getByLabel('Email', { exact: true }).fill(email);
  await quotation.getByLabel('Collection street address').fill('1 Market Street');
  await quotation.getByLabel('Delivery street address').fill('2 Fishergate');
  await quotation.getByRole('button', { name: 'Review request →', exact: true }).click();
  await expect(quotation.getByRole('heading', { name: 'Review your request' })).toBeVisible();
  await quotation.getByLabel('I have checked these details and am ready to send the request.').check();
  const emailResponse = page.waitForResponse(response => response.url().includes('/quote-requests') && response.request().method() === 'POST');
  await quotation.getByRole('button', { name: 'Send quotation request' }).click();
  const submitted = await emailResponse;
  expect(submitted.status()).toBe(201);
  await expect(quotation.getByText(/Request sent\. We’ve emailed you a verification code/)).toBeVisible();
  await quotation.getByLabel('Email verification code').fill(await mailVerificationCode(page, email));
  await quotation.getByRole('button', { name: 'Verify email' }).click();
  await expect(quotation.getByRole('status').filter({ hasText: 'Email verified' })).toBeVisible();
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
  const manualItemForm = recognition.locator('form').filter({ hasText: 'Add an item manually' });
  await manualItemForm.getByLabel('Item name').fill('Manually recovered bookcase');
  await manualItemForm.getByLabel('Quantity').fill('1');
  await manualItemForm.getByLabel('length mm').fill('1800');
  await manualItemForm.getByLabel('width mm').fill('800');
  await manualItemForm.getByLabel('height mm').fill('400');
  await manualItemForm.getByLabel('weight grams').fill('42000');
  await manualItemForm.getByRole('button', { name: 'Save manual item' }).click();
  await expect(recognition.getByText(/Manually recovered bookcase × 1 · customer reported/)).toBeVisible();
  await recognition.getByRole('button', { name: 'Confirm manual inventory' }).click();
  await expect(recognition.getByRole('status')).toContainText('Manual inventory confirmed');
});

import { expect } from '@playwright/test';
import { test } from './fixtures';
import { rejectOptionalCookies } from './helpers';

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
  await quotation.getByRole('button', { name: 'Continue to items →', exact: true }).click();

  await expect(quotation.getByRole('heading', { name: 'What are you moving?' })).toBeVisible();
  if (withManualInventory) {
    const manualInventory = quotation.locator('details.mva-manual-inventory');
    await expect(manualInventory.getByLabel('Catalogue item')).toBeVisible();
    await manualInventory.getByLabel('Item name').fill('Customer reported sofa');
    await manualInventory.getByLabel('Quantity').fill('1');
    await manualInventory.getByRole('button', { name: 'Add item' }).click();
  }
  if (!withManualInventory) {
    await quotation.locator('input[name="item_photos"]').setInputFiles('e2e/fixtures/sofa.png');
    await quotation.getByLabel('I agree to private photo processing for this quotation request.').check();
  }
  await quotation.getByRole('button', { name: 'Get my estimate →', exact: true }).click();
  await expect(quotation.getByRole('heading', { name: 'Your estimate and details' })).toBeVisible();
  if (withManualInventory) {
    await expect(quotation.getByText('We could not calculate an instant estimate for these details.')).toBeVisible();
  }

  await quotation.getByLabel('Your name').fill('Phase 07 Browser');
  await quotation.getByLabel('Email', { exact: true }).fill(email);
  await quotation.getByLabel('Collection street address').fill('1 Market Street');
  await quotation.getByLabel('Delivery street address').fill('2 Fishergate');
  const emailResponse = page.waitForResponse(response => response.url().includes('/quote-requests') && response.request().method() === 'POST');
  await quotation.getByRole('button', { name: withManualInventory ? 'Save request →' : 'Save request & upload photos →', exact: true }).click();
  const submitted = await emailResponse;
  expect(submitted.status()).toBe(201);
  await expect(quotation.getByText(/Your request is saved\. Photos will upload and be analysed automatically/)).toBeVisible();
}

test('Journey 2 — customer submits a manual inventory quotation request', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await submitPublicRequest(page, `phase07-manual-${Date.now()}@example.test`, true);
  const recognition = page.getByRole('region', { name: 'Photo inventory recognition' });
  await expect(recognition.getByText(/Customer reported sofa × 1 · customer reported/)).toBeVisible();
  await expect(recognition.getByRole('button', { name: 'Confirm item list' })).toBeVisible();
  await recognition.getByRole('button', { name: 'Confirm item list' }).click();
  await expect(recognition.getByText('Your item list is confirmed')).toBeVisible();
});

test('Journey 3 — customer continues manually after an authorised AI analysis failure', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  await page.route('**/api/v1/guest/quote-requests/*/inventory-analyses', route => route.request().method() === 'POST'
    ? route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'The test AI provider is unavailable.' }) })
    : route.continue());
  await submitPublicRequest(page, `phase07-ai-recovery-${Date.now()}@example.test`, false);
  const recognition = page.getByRole('region', { name: 'Photo inventory recognition' });
  await expect(recognition.getByRole('list', { name: 'Uploaded photos' })).toContainText(/sofa\.png.*ready/, { timeout: 120_000 });
  await expect(recognition.getByRole('status').last()).toContainText('continue with the provider’s manual inventory workflow');
  const manualItemForm = recognition.locator('details').filter({ hasText: 'Need to add an item manually?' });
  await manualItemForm.locator('summary').click();
  await manualItemForm.getByLabel('Item name').fill('Manually recovered bookcase');
  await manualItemForm.getByLabel('Quantity').fill('1');
  await manualItemForm.getByRole('button', { name: 'Add item' }).click();
  await expect(recognition.getByText(/Manually recovered bookcase × 1 · customer reported/)).toBeVisible();
  await expect(recognition.getByRole('button', { name: 'Confirm item list and continue' })).toBeVisible();
  await recognition.getByRole('button', { name: 'Confirm item list and continue' }).click();
  await expect(recognition.getByText('Your item list is confirmed')).toBeVisible();
});

test('customer receives a non-binding estimate in the branded modal after selecting catalogue inventory', async ({ page }) => {
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  let submittedItems: unknown;
  await page.route('**/api/v1/public/websites/*/quote-estimates', async route => {
    submittedItems = route.request().postDataJSON()?.items;
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: {
      available: true, type: 'non_binding_estimate', currency: 'GBP', total_minor: 6000,
      line_items: [{ description: 'Base service charge and additional item', quantity: '2', total_minor: 6000 }],
      manual_review_reasons: [], assumptions: ['This is a non-binding estimate. It does not reserve a vehicle, driver, or collection time.'],
      reservation_created: false,
    } }) });
  });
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
  await quotation.getByRole('button', { name: 'Continue to items →', exact: true }).click();
  const catalogue = quotation.locator('details.mva-manual-inventory');
  await expect(quotation.getByRole('heading', { name: 'What are you moving?' })).toBeVisible();
  await expect(catalogue.getByLabel('Catalogue item')).toBeVisible();
  await expect(catalogue.getByLabel('Catalogue item').getByRole('option', { name: 'Sofa', exact: true })).toHaveCount(1);
  await catalogue.getByLabel('Catalogue item').selectOption({ label: 'Sofa' });
  await catalogue.getByRole('button', { name: 'Add catalogue item' }).click();
  await catalogue.getByRole('button', { name: 'Increase Sofa quantity' }).click();
  await expect(catalogue.getByText('2', { exact: true })).toBeVisible();
  const estimateResponse = page.waitForResponse(response => response.url().includes('/quote-estimates') && response.request().method() === 'POST');
  await quotation.getByRole('button', { name: 'Get my estimate →', exact: true }).click();
  expect((await estimateResponse).status()).toBe(200);
  await expect(quotation.getByRole('heading', { name: 'Your estimate and details' })).toBeVisible();
  await expect(quotation.getByText('£60.00 GBP', { exact: true })).toBeVisible();
  expect(submittedItems).toEqual([expect.objectContaining({ quantity: 2 })]);
});

import { expect } from '@playwright/test';
import { test } from './fixtures';
import { browserApi, createOrganisation, login, mailVerificationCode, register } from './helpers';

test('provider publishes a rate and a guest submits and verifies a quotation request', async ({ browser, page }) => {
  test.setTimeout(900_000);
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const run = Date.now();
  const ownerEmail = `phase04-owner-${run}@example.test`;
  const customerEmail = `phase04-customer-${run}@example.test`;
  const platform = await browser.newPage();
  const guest = await browser.newPage();
  try {
    await register(page, ownerEmail, 'Phase04');
    const organisationId = await createOrganisation(page, `Phase 04 Provider ${run}`, `phase04-provider-${run}`);
    const catalogue = await browserApi(page, '/catalogues/services');
    const service = catalogue.body.data.find((row: { code: string }) => row.code === 'man-with-a-van');
    expect(service).toBeTruthy();
    const vehicleTypes = await browserApi(page, '/catalogues/vehicle-types');
    const suitableVehicleType = vehicleTypes.body.data.find((row: { code: string }) => row.code === 'medium-van');
    expect(suitableVehicleType).toBeTruthy();
    const enabledService = await browserApi(page, `/organisations/${organisationId}/services`, 'POST', { service_id: service.id, minimum_crew_size: 1, vehicle_type_ids: [suitableVehicleType.id] });
    expect(enabledService.status).toBe(201);
    expect((await browserApi(page, `/organisations/${organisationId}/submit`, 'POST')).status).toBe(200);

    await login(platform, 'platform-browser@example.test');
    await platform.goto('/platform');
    await platform.getByRole('combobox', { name: 'Organisation', exact: true }).selectOption(organisationId);
    await platform.getByRole('button', { name: 'Start review', exact: true }).click();
    await platform.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(platform.getByRole('combobox', { name: 'Organisation', exact: true })).toContainText('approved');

    await page.goto('/app');
    await page.getByLabel('Selected organisation').selectOption(organisationId);
    const rateForm = page.locator('form').filter({ hasText: 'Create a draft rate card' });
    await rateForm.locator('input[name="name"]').fill('Phase 04 browser fixed rate');
    await rateForm.locator('select[name="strategy"]').selectOption('fixed');
    await rateForm.locator('input[name="base_minor"]').fill('12500');
    await rateForm.locator('input[name="effective_from"]').fill(new Date(Date.now() - 60_000).toISOString().slice(0, 16));
    await rateForm.getByRole('button', { name: 'Save draft rate' }).click();
    await expect(page.getByText('Phase 04 browser fixed rate')).toBeVisible();
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(page.getByText(/fixed · GBP · published/)).toBeVisible();

    const vehicleResponse = await browserApi(page, `/organisations/${organisationId}/vehicles`, 'POST', {
      registration_number: `P04${String(run).slice(-6)}`, vehicle_type_id: suitableVehicleType.id,
      status: 'active', capacity_verified: true, internal_length_mm: 3000, internal_width_mm: 1700,
      internal_height_mm: 1800, usable_payload_grams: 1000000,
    });
    expect(vehicleResponse.status, JSON.stringify(vehicleResponse.body)).toBe(201);

    const rateCardList = await browserApi(page, `/organisations/${organisationId}/rate-cards`);
    const rateCard = rateCardList.body.data.data.find((row: { name: string }) => row.name === 'Phase 04 browser fixed rate');
    expect(rateCard).toBeTruthy();
    const rateVersion = rateCard.versions.find((row: { status: string }) => row.status === 'published');
    expect(rateVersion).toBeTruthy();
    const cardResponse = await browserApi(page, `/organisations/${organisationId}/rate-cards`, 'POST', {
      name: 'Phase 04 service vehicle fixed rate', organisation_service_id: enabledService.body.data.id,
      vehicle_type_id: suitableVehicleType.id, strategy: 'fixed', currency: 'GBP',
      tax_mode: 'none', tax_rate_basis_points: 0, components: { base_charge_minor: 12500 },
      minimum_charge_minor: 0, effective_from: new Date(Date.now() - 60_000).toISOString(),
    });
    expect(cardResponse.status, JSON.stringify(cardResponse.body)).toBe(201);
    const linkedVersionId = cardResponse.body.data.versions[0].id as string;
    const publishedLinkedVersion = await browserApi(page, `/organisations/${organisationId}/rate-cards/${cardResponse.body.data.id}/versions/${linkedVersionId}/publish`, 'POST', {});
    expect(publishedLinkedVersion.status, JSON.stringify(publishedLinkedVersion.body)).toBe(200);

    await guest.goto('/quote');
    await guest.getByLabel('Search for a transport provider').fill(`Phase 04 Provider ${run}`);
    await guest.getByRole('button', { name: 'Find providers' }).click();
    await guest.getByRole('button', { name: 'Select', exact: true }).click();
    await guest.getByLabel('Your name').fill('Guest Browser');
    await guest.getByLabel('Email', { exact: true }).fill(customerEmail);
    await guest.getByLabel('Collection address').fill('1 Market Street');
    await guest.getByLabel('Collection postcode').fill('PR1 2AR');
    await guest.getByLabel('Collection longitude (WGS84)').fill('-2.703');
    await guest.getByLabel('Collection latitude (WGS84)').fill('53.763');
    await guest.getByLabel('Delivery address').fill('2 Fishergate');
    await guest.getByLabel('Delivery postcode').fill('PR1 8QF');
    await guest.getByLabel('Delivery longitude (WGS84)').fill('-2.680');
    await guest.getByLabel('Delivery latitude (WGS84)').fill('53.780');
    await guest.getByLabel('Enabled transport service').selectOption(service.id);
    await guest.locator('input[name="item_name_0"]').fill('Custom bookcase');
    await guest.locator('input[name="quantity_0"]').fill('1');
    await guest.locator('input[name="length_mm_0"]').fill('1200');
    await guest.locator('input[name="width_mm_0"]').fill('500');
    await guest.locator('input[name="height_mm_0"]').fill('600');
    await guest.locator('input[name="weight_grams_0"]').fill('30000');
    await guest.locator('select[name="stackable_0"]').selectOption('true');
    const requestResponse = guest.waitForResponse(response => response.url().endsWith('/api/v1/quote-requests') && response.request().method() === 'POST');
    await guest.getByRole('button', { name: 'Send quotation request' }).click();
    const requestId = (await (await requestResponse).json()).data.id as string;
    await expect(guest.getByRole('status')).toContainText('Request sent');
    const code = await mailVerificationCode(guest, customerEmail);
    await guest.getByLabel('Email verification code').fill(code);
    await guest.getByRole('button', { name: 'Verify email' }).click();
    await expect(guest.getByRole('status')).toContainText('Email verified');
    expect(guest.url()).not.toContain('credential=');

    await page.goto('/app');
    await page.getByLabel('Selected organisation').selectOption(organisationId);
    await page.getByRole('button', { name: 'Review request' }).click();
    await page.getByRole('button', { name: 'Confirm reviewed inventory' }).click();
    await page.getByRole('button', { name: 'Create quotation' }).click();
    await expect(page.getByText('Quotation draft created from a stable inventory snapshot.')).toBeVisible();
    await page.getByRole('button', { name: 'Calculate', exact: true }).click();
    const manualPriceForm = page.locator('form').filter({ hasText: 'Record a provider-reviewed manual quotation price' });
    await manualPriceForm.locator('select[name="quotation_id"]').selectOption({ index: 0 });
    await manualPriceForm.locator('input[name="amount_minor"]').fill('18500');
    await manualPriceForm.locator('input[name="tax_minor"]').fill('0');
    await manualPriceForm.locator('input[name="description"]').fill('Provider reviewed transport price');
    await manualPriceForm.locator('textarea[name="reason"]').fill('Reviewed customer measurements and confirmed the cargo plan.');
    const manualPriceResponse = page.waitForResponse(response => response.url().includes('/manual-price') && response.request().method() === 'POST');
    await manualPriceForm.getByRole('button', { name: 'Save reviewed manual price' }).click();
    const manualPriceResult = await manualPriceResponse;
    expect(manualPriceResult.status(), await manualPriceResult.text()).toBe(200);
    await expect(page.getByText(/Manual reviewed price recorded/)).toBeVisible();
    await expect(page.getByText(/£185\.00 GBP/)).toBeVisible();
    const issueResponse = page.waitForResponse(response => response.url().endsWith('/issue') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Issue manual', exact: true }).click();
    const issueResult = await issueResponse;
    expect(issueResult.status(), await issueResult.text()).toBe(200);
    await expect(page.getByText(/· issued · £185\.00 GBP/)).toBeVisible();

    await guest.getByRole('button', { name: 'Refresh', exact: true }).click();
    await expect(guest.getByRole('button', { name: 'Accept quotation', exact: true })).toBeVisible();
    await guest.getByRole('button', { name: 'Accept quotation', exact: true }).click();
    await expect(guest.getByRole('status')).toContainText('does not create a booking or payment');
    expect(requestId).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/i);
  } finally {
    await platform.close();
    await guest.close();
  }
});

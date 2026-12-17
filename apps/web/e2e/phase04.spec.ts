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

    const dispatchDepot = await browserApi(page, `/organisations/${organisationId}/depots`, 'POST', { name: 'Phase 05 dispatch depot', address_line_1: '1 Dispatch Street', city: 'Preston', postcode: 'PR1 2AR', longitude: -2.703, latitude: 53.763, is_primary: true });
    expect(dispatchDepot.status, JSON.stringify(dispatchDepot.body)).toBe(201);
    const serviceArea = await browserApi(page, `/organisations/${organisationId}/service-areas`, 'POST', { name: 'Phase 05 Preston coverage', coverage_type: 'radius', purpose: 'both', depot_id: dispatchDepot.body.data.id, radius_metres: 50000 });
    expect(serviceArea.status, JSON.stringify(serviceArea.body)).toBe(201);
    const vehicleResponse = await browserApi(page, `/organisations/${organisationId}/vehicles`, 'POST', {
      registration_number: `P04${String(run).slice(-6)}`, vehicle_type_id: suitableVehicleType.id, depot_id: dispatchDepot.body.data.id,
      status: 'active', capacity_verified: true, internal_length_mm: 3000, internal_width_mm: 1700,
      internal_height_mm: 1800, usable_payload_grams: 1000000,
    });
    expect(vehicleResponse.status, JSON.stringify(vehicleResponse.body)).toBe(201);
    const phase05VehicleId = vehicleResponse.body.data.id as string;

    const ownerMemberships = await browserApi(page, `/organisations/${organisationId}/members`);
    const ownerMembership = ownerMemberships.body.data.find((membership: { user: { email: string } }) => membership.user.email === ownerEmail);
    const workforceResponse = await browserApi(page, `/organisations/${organisationId}/workforce`, 'POST', { membership_id: ownerMembership.id, depot_id: dispatchDepot.body.data.id, can_drive: true, can_load: true });
    expect(workforceResponse.status, JSON.stringify(workforceResponse.body)).toBe(201);
    const phase05DriverId = workforceResponse.body.data.id as string;
    const verifiedDriver = await browserApi(page, `/organisations/${organisationId}/workforce/${phase05DriverId}`, 'PATCH', { status: 'active', driving_status: 'verified', licence_categories: 'B', licence_expires_on: '2030-01-01' });
    expect(verifiedDriver.status, JSON.stringify(verifiedDriver.body)).toBe(200);
    const authorisation = await browserApi(page, `/organisations/${organisationId}/workforce/${phase05DriverId}/vehicles`, 'PUT', { vehicles: [{ id: phase05VehicleId }] });
    expect(authorisation.status, JSON.stringify(authorisation.body)).toBe(200);

    const dispatchMonday = new Date();
    dispatchMonday.setUTCHours(10, 0, 0, 0);
    dispatchMonday.setUTCDate(dispatchMonday.getUTCDate() + ((8 - dispatchMonday.getUTCDay()) % 7 || 7));
    for (const [type, id] of [['vehicle', phase05VehicleId], ['workforce', phase05DriverId]] as const) {
      const schedule = await browserApi(page, `/organisations/${organisationId}/availability/${type}/${id}/schedules`, 'POST', { weekday: 1, starts_at_local: '08:00', ends_at_local: '17:00', overnight: false, timezone: 'Europe/London' });
      expect(schedule.status, JSON.stringify(schedule.body)).toBe(201);
    }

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
    await guest.getByRole('button', { name: 'Continue with photos' }).click();
    const requestResponse = guest.waitForResponse(response => response.url().endsWith('/api/v1/quote-requests') && response.request().method() === 'POST');
    await guest.getByRole('button', { name: 'Send quotation request' }).click();
    const requestId = (await (await requestResponse).json()).data.id as string;
    await expect(guest.getByRole('status')).toContainText('Request sent');
    const code = await mailVerificationCode(guest, customerEmail);
    await guest.getByLabel('Email verification code').fill(code);
    await guest.getByRole('button', { name: 'Verify email' }).click();
    await expect(guest.getByRole('status')).toContainText('Email verified');
    expect(guest.url()).not.toContain('credential=');
    const recognition = guest.getByRole('region', { name: 'Photo inventory recognition' });
    await recognition.locator('input[name="photos"]').setInputFiles('e2e/fixtures/sofa.png');
    await recognition.getByLabel('I agree to use photo recognition for this request.').check();
    await recognition.getByRole('button', { name: 'Upload photos' }).click();
    await expect(recognition.getByRole('status')).toContainText('Photos uploaded');
    // Exercise the actual guest-authorized component request. The generic test
    // API helper intentionally has no access to the in-memory guest credential.
    await expect(recognition.getByRole('list', { name: 'Uploaded photos' }))
      .toContainText('sofa.png · ready', { timeout: 120_000 });
    await recognition.getByRole('button', { name: 'Recognize items' }).click();
    await expect(recognition.getByRole('heading', { name: 'Analysis: requires review' })).toBeVisible();
    await recognition.getByRole('group', { name: 'Actual measurements, if known' }).getByLabel('length mm').fill('2100');
    await recognition.getByRole('button', { name: 'Save item review' }).click();
    await recognition.getByRole('button', { name: 'Confirm reviewed inventory' }).click();
    await expect(recognition.getByRole('status')).toContainText('confirmed');

    await page.goto('/app');
    await page.getByLabel('Selected organisation').selectOption(organisationId);
    await page.getByRole('button', { name: 'Review request' }).click();
    await expect(page.getByText('sofa.png')).toBeVisible();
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
    await expect(guest.getByText(/Acceptance does not create a booking or payment/)).toBeVisible();
    await expect(guest.getByRole('button', { name: 'Create booking', exact: true })).toBeVisible();
    await guest.getByRole('button', { name: 'Create booking', exact: true }).click();
    await expect(guest.getByText(/awaiting provider schedule confirmation/)).toBeVisible();

    await page.goto('/app');
    await page.getByLabel('Selected organisation').selectOption(organisationId);
    const bookingWorkspace = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Bookings and dispatch' }) });
    const guestBooking = bookingWorkspace.getByRole('button').filter({ hasText: 'Guest Browser' });
    await expect(guestBooking).toBeVisible();
    await guestBooking.click();
    const scheduleStart = dispatchMonday;
    const localScheduleStart = new Date(scheduleStart.getTime() - scheduleStart.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    await bookingWorkspace.getByLabel('Confirmed collection window start').fill(localScheduleStart);
    await bookingWorkspace.getByLabel('Operational resource start').fill(localScheduleStart);
    await bookingWorkspace.getByRole('button', { name: 'Confirm schedule' }).click();
    await expect(bookingWorkspace.getByText(/Booking: confirmed/)).toBeVisible();
    await bookingWorkspace.getByRole('button', { name: 'Find eligible resources' }).click();
    await expect(bookingWorkspace.getByText(/Eligible vehicle and driver combinations/)).toBeVisible();
    await expect(bookingWorkspace.getByText(`${phase05VehicleId} · ${phase05DriverId}`)).toBeVisible();
    await bookingWorkspace.locator('#booking-driver').fill(phase05DriverId);
    await bookingWorkspace.locator('#booking-vehicle').fill(phase05VehicleId);
    await bookingWorkspace.locator('#capacity-manual-override').check();
    await bookingWorkspace.locator('#capacity-override-reason').fill('Verified the declared dimensions and approved this vehicle after manual capacity review.');
    const allocationResponse = page.waitForResponse(response => response.url().endsWith('/allocate') && response.request().method() === 'POST');
    await bookingWorkspace.getByRole('button', { name: 'Allocate resources' }).click();
    const allocationResult = await allocationResponse;
    expect(allocationResult.status(), await allocationResult.text()).toBe(201);
    await expect(bookingWorkspace.getByText(/Allocation: allocated/)).toBeVisible();
    await page.goto('/driver/jobs');
    const driverWorkspace = page.locator('main').filter({ has: page.getByRole('heading', { name: 'My assigned jobs' }) });
    await expect(driverWorkspace.getByRole('button', { name: 'start', exact: true })).toBeVisible();
    await driverWorkspace.getByRole('button', { name: 'start', exact: true }).click();
    await driverWorkspace.getByRole('button', { name: 'collection confirm', exact: true }).click();
    await driverWorkspace.getByRole('button', { name: 'transit', exact: true }).click();
    page.once('dialog', dialog => dialog.accept('Guest Browser recipient'));
    await driverWorkspace.getByRole('button', { name: 'delivery confirm', exact: true }).click();
    const completionResponse = page.waitForResponse(response => response.url().endsWith('/milestones') && response.request().method() === 'POST');
    await driverWorkspace.getByRole('button', { name: 'complete', exact: true }).click();
    const completionResult = await completionResponse;
    expect(completionResult.status(), await completionResult.text()).toBe(200);
    await expect(driverWorkspace.getByRole('status')).toContainText('Job status updated.');
    await expect(driverWorkspace.getByRole('listitem')).toHaveCount(0);
    expect(requestId).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/i);
  } finally {
    await platform.close();
    await guest.close();
  }
});

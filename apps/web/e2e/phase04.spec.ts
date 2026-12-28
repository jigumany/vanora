import { expect } from '@playwright/test';
import { test } from './fixtures';
import { browserApi, createOrganisation, login, mailVerificationCode, register, rejectOptionalCookies } from './helpers';

test('provider publishes a rate and a guest submits and verifies a quotation request', async ({ browser, page }, testInfo) => {
  test.setTimeout(900_000);
  await page.setViewportSize({ width: 1440, height: 900 });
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
    const submittedOrganisation = await browserApi(page, `/organisations/${organisationId}/submit`, 'POST');
    expect(submittedOrganisation.status, JSON.stringify(submittedOrganisation.body)).toBe(200);

    await login(platform, 'platform-browser@example.test');
    await platform.goto('/platform');
    const platformList = await browserApi(platform, `/platform/organisations?per_page=50&search=${encodeURIComponent(`Phase 04 Provider ${run}`)}`);
    expect(platformList.status, JSON.stringify(platformList.body)).toBe(200);
    expect(platformList.body.data.map((item: { id: string }) => item.id)).toContain(organisationId);
    const reviewOrganisation = platform.getByRole('combobox', { name: 'Organisation', exact: true });
    const organisationSearch = platform.getByPlaceholder('Search by name or slug');
    const organisationSearchForm = platform.locator('form').filter({ has: organisationSearch });
    await organisationSearch.fill(`Phase 04 Provider ${run}`);
    await organisationSearchForm.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(reviewOrganisation.locator('option').filter({ hasText: `Phase 04 Provider ${run}` })).toHaveCount(1);
    await reviewOrganisation.selectOption(organisationId);
    await platform.getByRole('button', { name: 'Start review', exact: true }).click();
    await platform.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(platform.getByRole('combobox', { name: 'Organisation', exact: true })).toContainText('approved');

    await page.goto('/app/pricing');
    await page.getByLabel('Active organisation').selectOption(organisationId);
    await page.getByText('Create or edit a draft rate card', { exact: true }).click();
    const rateForm = page.locator('form').filter({ has: page.getByRole('button', { name: 'Save draft rate', exact: true }) });
    await expect(rateForm.locator('input[name="name"]')).toBeVisible();
    await rateForm.locator('input[name="name"]').fill('Phase 04 browser fixed rate');
    await rateForm.locator('select[name="strategy"]').selectOption('fixed');
    await rateForm.locator('input[name="base_minor"]').fill('12500');
    await rateForm.locator('input[name="effective_from"]').fill(new Date(Date.now() - 60_000).toISOString().slice(0, 16));
    await rateForm.getByRole('button', { name: 'Save draft rate' }).click();
    await expect(page.getByText('Phase 04 browser fixed rate')).toBeVisible();
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    const pricingWorkspace = page.getByRole('region', { name: 'Pricing and rate cards' });
    await expect(pricingWorkspace.getByRole('status')).toHaveText('Rate version published.');
    await expect(page.getByRole('row').filter({ hasText: 'Phase 04 browser fixed rate' })).toContainText('published');

    const dispatchDepot = await browserApi(page, `/organisations/${organisationId}/depots`, 'POST', { name: 'Phase 05 dispatch depot', address_line_1: '1 Dispatch Street', city: 'Preston', postcode: 'PR1 2AR', longitude: -2.703, latitude: 53.763, is_primary: true });
    expect(dispatchDepot.status, JSON.stringify(dispatchDepot.body)).toBe(201);
    const serviceArea = await browserApi(page, `/organisations/${organisationId}/service-areas`, 'POST', { name: 'Phase 05 Preston coverage', coverage_type: 'radius', purpose: 'both', depot_id: dispatchDepot.body.data.id, radius_metres: 50000 });
    expect(serviceArea.status, JSON.stringify(serviceArea.body)).toBe(201);
    const postcodeArea = await browserApi(page, `/organisations/${organisationId}/service-areas`, 'POST', { name: 'Phase 05 Preston postcode coverage', coverage_type: 'postcode', purpose: 'both', postcode_pattern: 'PR1' });
    expect(postcodeArea.status, JSON.stringify(postcodeArea.body)).toBe(201);
    const vehicleResponse = await browserApi(page, `/organisations/${organisationId}/vehicles`, 'POST', {
      registration_number: `P04${String(run).slice(-6)}`, vehicle_type_id: suitableVehicleType.id, depot_id: dispatchDepot.body.data.id,
      status: 'active', capacity_verified: true, website_visible: true, internal_length_mm: 3000, internal_width_mm: 1700,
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

    // Start a document on this context before the browser-side API helper reads
    // the CSRF cookie; a fresh Playwright page is still about:blank here.
    await guest.goto('/');
    await rejectOptionalCookies(guest);
    // The provider is already known from this website. Create the request for
    // that provider directly instead of exercising the retired provider search.
    const requestResponse = await browserApi(guest, '/quote-requests', 'POST', {
      provider_organisation_id: organisationId,
      contact_name: 'Guest Browser', contact_email: customerEmail, contact_phone: null,
      transport_service_id: service.id,
      journey: {
        collection: { postcode: 'PR1 2AR', address_line_1: '1 Market Street' },
        delivery: { postcode: 'PR1 8QF', address_line_1: '2 Fishergate' },
      },
      preferred_date: null, preferred_time_window: null, instructions: null,
      collection_access: { property_type: 'house', floor_level: 0, stairs: false, lift_available: false, lift_suitable: false, parking_available: true, walking_distance_metres: 0, unknown: true, difficult_access: false, customer_loading_assistance: false },
      delivery_access: { property_type: 'house', floor_level: 0, stairs: false, lift_available: false, lift_suitable: false, parking_available: true, walking_distance_metres: 0, unknown: true, difficult_access: false, customer_loading_assistance: false },
      items: [{ source: 'customer', name: 'Sofa', quantity: 1, length_mm: 2100, width_mm: 900, height_mm: 800, measurement_source: 'customer_reported' }],
    });
    expect(requestResponse.status, JSON.stringify(requestResponse.body)).toBe(201);
    const requestPayload = requestResponse.body;
    const requestId = requestPayload.data.id as string;
    const guestCredential = requestPayload.guest_access_credential as string;
    expect(guestCredential).toHaveLength(64);
    const code = await mailVerificationCode(guest, customerEmail);
    const verified = await browserApi(guest, '/guest/quote-request/verify', 'POST', { request_id: requestId, credential: guestCredential, code });
    expect(verified.status, JSON.stringify(verified.body)).toBe(200);
    await guest.goto('/quote/access');
    await guest.getByLabel('Request ID').fill(requestId);
    await guest.getByLabel('Private access credential').fill(guestCredential);
    await guest.getByRole('button', { name: 'Open request' }).click();
    await expect(guest.getByRole('status')).toContainText('Request opened securely');

    await page.goto('/app');
    await page.getByLabel('Active organisation').selectOption(organisationId);
    // The CRM V2 request detail is addressable directly, so the browser
    // workflow exercises the same review panel opened by the review queue.
    await page.goto(`/app/quotations?request=${encodeURIComponent(requestId)}`);
    await expect(page.getByText('Sofa × 1 · customer reported', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-quotation-photos-desktop.png'), fullPage: true });
    await page.getByRole('button', { name: 'Confirm reviewed inventory' }).click();
    const draftResponse = page.waitForResponse(response => response.url().includes(`/organisations/${organisationId}/quote-requests/${requestId}/quotations`) && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Create quotation' }).click();
    const draftResult = await draftResponse;
    expect(draftResult.status(), await draftResult.text()).toBe(201);
    const quotationId = ((await draftResult.json()) as { data: { id: string } }).data.id;
    await expect(page.getByText('Quotation draft created from a stable inventory snapshot.')).toBeVisible();
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await page.getByRole('button', { name: 'Calculate', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Calculate', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Calculation', exact: true }).click();
    await page.getByText('Manual pricing and review', { exact: true }).click();
    const manualPriceForm = page.locator('form').filter({ hasText: 'Record a provider-reviewed manual quotation price' });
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
    await expect(page.getByRole('status').filter({ hasText: 'Quotation issue complete.' })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-quotation-calculation-desktop.png'), fullPage: true });

    await guest.getByRole('button', { name: 'Refresh', exact: true }).click();
    await expect(guest.getByRole('button', { name: 'Accept quotation', exact: true })).toBeVisible();
    const documentResult = await guest.evaluate(async ({ requestId, quotationId, credential }) => {
      const response = await fetch(`/api/v1/guest/quote-requests/${requestId}/quotations/${quotationId}/document?revision=1`, {
        headers: { Authorization: `Bearer ${credential}`, Accept: 'application/pdf' },
        credentials: 'include',
      });
      const bytes = new Uint8Array(await response.arrayBuffer());
      return { status: response.status, contentType: response.headers.get('Content-Type'), prefix: new TextDecoder().decode(bytes.slice(0, 5)) };
    }, { requestId, quotationId, credential: guestCredential });
    expect(documentResult.status).toBe(200);
    expect(documentResult.contentType).toContain('application/pdf');
    expect(documentResult.prefix).toBe('%PDF-');
    await guest.getByRole('button', { name: 'Accept quotation', exact: true }).click();
    await expect(guest.getByText(/Acceptance does not create a booking or payment/)).toBeVisible();
    await expect(guest.getByRole('button', { name: 'Create booking', exact: true })).toBeVisible();
    await guest.getByRole('button', { name: 'Create booking', exact: true }).click();
    await expect(guest.getByText(/awaiting provider schedule confirmation/)).toBeVisible();

    const websiteSettingsResponse = page.waitForResponse(response => response.url().endsWith(`/organisations/${organisationId}/website`));
    const websiteServicesResponse = page.waitForResponse(response => response.url().endsWith(`/organisations/${organisationId}/services`) && response.request().method() === 'GET');
    await page.goto('/app');
    await page.getByLabel('Active organisation').selectOption(organisationId);
    await page.goto('/app/website');
    await expect(page.getByRole('heading', { name: 'Website & media', exact: true })).toBeVisible();
    const websitePanel = page.locator('.card.setup');
    expect((await websiteSettingsResponse).status()).toBe(200);
    expect((await websiteServicesResponse).status()).toBe(200);
    const websitePermissions = await browserApi(page, `/organisations/${organisationId}`);
    expect(websitePermissions.body.data.my_permissions).toContain('organisation.services.manage');
    const websiteServices = await browserApi(page, `/organisations/${organisationId}/services`);
    expect(websiteServices.status).toBe(200);
    expect(websiteServices.body.data.length).toBeGreaterThan(0);
    expect(websiteServices.body.data.some((row: { effective_enabled: boolean; vehicle_types: unknown[] }) => row.effective_enabled && row.vehicle_types.length > 0)).toBe(true);
    await websitePanel.getByRole('button', { name: 'Services & reviews', exact: true }).click();
    await expect(websitePanel.getByRole('heading', { name: 'Public service and fleet cards' })).toBeVisible();
    const publicServiceName = websiteServices.body.data.find((row: { effective_enabled: boolean }) => row.effective_enabled).service.name;
    const publicServiceCard = websitePanel.locator('form').filter({ hasText: publicServiceName });
    await publicServiceCard.getByLabel('Public fleet title').fill('Careful medium van');
    await publicServiceCard.getByLabel('Customer-friendly capacity label').fill('Suitable for selected small flat moves after item and access checks.');
    await publicServiceCard.getByLabel('Suitable uses and description').fill('A practical category for furniture and boxed household items. The provider confirms fit against your inventory.');
    await publicServiceCard.getByLabel('Included equipment (comma separated)').fill('Furniture blankets, Securing straps');
    await publicServiceCard.getByRole('button', { name: 'Save service card' }).click();
    await expect(page.getByRole('status')).toContainText('fleet card guidance updated');
    await websitePanel.getByRole('button', { name: 'Media library', exact: true }).click();
    const mediaForm = websitePanel.locator('form').filter({ hasText: 'Photo use' });
    await mediaForm.getByLabel('Photo use').selectOption('service');
    await mediaForm.getByLabel('Card title').fill('Man with a van');
    await mediaForm.getByLabel('Accessible alternative text').fill('A sofa ready for careful transport.');
    await mediaForm.locator('input[name="image"]').setInputFiles('e2e/fixtures/sofa.png');
    await mediaForm.getByRole('button', { name: 'Upload photo' }).click();
    await expect(page.getByRole('status')).toContainText('private quarantined derivative');
    const mediaSection = websitePanel.getByRole('heading', { name: 'Website photographs' }).locator('xpath=..');
    const websitePhoto = mediaSection.locator('li').filter({ hasText: 'Man with a van' });
    await expect(websitePhoto).toContainText('quarantined');
    await expect.poll(async () => {
      const media = await browserApi(page, `/organisations/${organisationId}/website/media`);
      return media.body.data.find((item: { title: string }) => item.title === 'Man with a van')?.scanner_status;
    }, { timeout: 120_000 }).toBe('clean');
    await websitePhoto.getByRole('button', { name: 'Check scan status' }).click();
    await expect(websitePhoto.getByRole('button', { name: 'Approve local preview' })).toBeVisible();
    await websitePhoto.getByRole('button', { name: 'Approve local preview' }).click();
    await expect(websitePhoto).toContainText('approved');
    await websitePanel.getByRole('button', { name: 'Website settings', exact: true }).click();
    await websitePanel.getByText('Business information', { exact: true }).click();
    await websitePanel.getByLabel('Website brand name').fill(`Phase 07 Moves ${run}`);
    await websitePanel.getByLabel('Service area label').fill('Preston & Lancashire');
    await websitePanel.getByLabel('Hero headline').fill('A smooth move starts here.');
    await websitePanel.getByLabel('Public business address').fill('1 Market Street, Preston');
    await websitePanel.getByLabel('Opening hours (one public line per day)').fill('Monday–Friday: 09:00–17:00');
    await websitePanel.getByLabel('Instagram profile URL').fill('https://instagram.com/phase07');
    await websitePanel.getByRole('button', { name: 'Save website settings' }).click();
    await expect(page.getByRole('status')).toContainText('draft saved');
    const draftSite = await browserApi(page, `/organisations/${organisationId}/website`);
    expect(draftSite.body.data.settings.brand_name).toBe(`Phase 07 Moves ${run}`);
    expect(draftSite.body.data.settings.opening_hours).toContain('Monday–Friday: 09:00–17:00');
    expect(draftSite.body.data.settings.social_links.instagram).toBe('https://instagram.com/phase07');
    await websitePanel.getByRole('button', { name: 'Preview', exact: true }).click();
    await websitePanel.getByText('Preview saved website draft').click();
    await expect(websitePanel.getByText('Preview saved website draft')).toBeVisible();
    await websitePanel.getByRole('button', { name: 'Website settings', exact: true }).click();
    await websitePanel.locator('form').filter({ hasText: 'Hero headline' }).getByLabel('Publication').selectOption('published');
    await websitePanel.getByRole('button', { name: 'Save website settings' }).click();
    await expect(page.getByRole('status')).toContainText('draft saved');
    await guest.goto('/bookings');
    await expect(guest.getByRole('heading', { name: 'Your quotations' })).toBeVisible();
    await expect(guest.getByText('Sign in to view quotations linked to your customer account.')).toBeVisible();
    await guest.getByRole('link', { name: 'Open a guest request' }).click();
    await expect(guest).toHaveURL(/\/quote\/access/);

    await page.goto('/app/bookings');
    await page.getByLabel('Active organisation').selectOption(organisationId);
    const bookingWorkspace = page.locator('.workspace-route');
    await expect(page.locator('#workspace-main .crm-route-transition')).toBeVisible();
    await expect.poll(() => page.evaluate(() => getComputedStyle(document.querySelector('#workspace-main')!).scrollBehavior)).toBe('smooth');
    await expect(bookingWorkspace.getByRole('heading', { name: 'Bookings & dispatch' })).toBeVisible();
    const guestBooking = bookingWorkspace.getByRole('button').filter({ hasText: 'Guest Browser' });
    await expect(guestBooking).toBeVisible();
    await guestBooking.click();
    await bookingWorkspace.getByText('Schedule and allocation', { exact: true }).click();
    const scheduleStart = dispatchMonday;
    const localScheduleStart = new Date(scheduleStart.getTime() - scheduleStart.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    await bookingWorkspace.getByLabel('Confirmed collection window start').fill(localScheduleStart);
    await bookingWorkspace.getByLabel('Operational resource start').fill(localScheduleStart);
    await bookingWorkspace.getByRole('button', { name: 'Confirm schedule' }).click();
    await expect(bookingWorkspace.getByRole('status')).toContainText('Schedule confirmed.');
    const candidateResponse = page.waitForResponse(response => response.url().includes('/dispatch/bookings/') && response.url().endsWith('/candidates'));
    await bookingWorkspace.getByRole('button', { name: 'Find eligible resources' }).click();
    const candidateResult = await candidateResponse;
    expect(candidateResult.status()).toBe(200);
    const candidatePayload = await candidateResult.json() as { data: { drivers: Array<{ id: string }>; vehicles: Array<{ vehicle_id: string }> } };
    expect(candidatePayload.data.drivers.map(driver => driver.id)).toContain(phase05DriverId);
    expect(candidatePayload.data.vehicles.map(vehicle => vehicle.vehicle_id)).toContain(phase05VehicleId);
    await expect(bookingWorkspace.getByRole('status')).toContainText('Eligible resources refreshed');
    await expect(bookingWorkspace.getByLabel('Driver', { exact: true }).locator(`option[value="${phase05DriverId}"]`)).toHaveCount(1);
    await expect(bookingWorkspace.getByLabel('Vehicle', { exact: true }).locator(`option[value="${phase05VehicleId}"]`)).toHaveCount(1);
    await bookingWorkspace.getByLabel('Driver', { exact: true }).selectOption(phase05DriverId);
    await bookingWorkspace.getByLabel('Vehicle', { exact: true }).selectOption(phase05VehicleId);
    await bookingWorkspace.getByLabel('Approve a vehicle that needs manual capacity assessment').check();
    await bookingWorkspace.getByLabel('Capacity assessment or reassignment reason').fill('Verified the declared dimensions and approved this vehicle after manual capacity review.');
    const allocationResponse = page.waitForResponse(response => response.url().endsWith('/allocate') && response.request().method() === 'POST');
    await bookingWorkspace.getByRole('button', { name: 'Allocate resources' }).click();
    const allocationResult = await allocationResponse;
    expect(allocationResult.status(), await allocationResult.text()).toBe(201);
    await expect(bookingWorkspace.getByRole('status')).toContainText('Resources allocated.');
    await page.screenshot({ path: testInfo.outputPath('crm-dispatch-booking-detail-desktop.png'), fullPage: true });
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
    await page.goto('/app/bookings');
    await page.getByLabel('Active organisation').selectOption(organisationId);
    const paymentWorkspace = page.locator('.workspace-route');
    await expect(paymentWorkspace.getByRole('heading', { name: 'Bookings & dispatch' })).toBeVisible();
    await paymentWorkspace.getByRole('button').filter({ hasText: 'Guest Browser' }).click();
    await paymentWorkspace.getByText('Record payment', { exact: true }).click();
    await paymentWorkspace.getByLabel('Amount (£)').fill('50');
    await paymentWorkspace.getByLabel('Method').selectOption('cash');
    const paymentResponse = page.waitForResponse(response => response.url().endsWith('/financial-entries') && response.request().method() === 'POST');
    await paymentWorkspace.getByRole('button', { name: 'Save payment' }).click();
    const paymentResult = await paymentResponse;
    expect(paymentResult.status(), await paymentResult.text()).toBe(201);
    await expect(paymentWorkspace.getByRole('status')).toContainText('Payment recorded.');

    await page.goto('/app/customers');
    await expect(page.getByRole('heading', { name: 'Customers', exact: true })).toBeVisible();
    const customerRow = page.locator('.crm-v2-table tbody tr').filter({ hasText: customerEmail });
    await expect(customerRow).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-customers-desktop.png'), fullPage: true });
    await customerRow.getByRole('button', { name: 'View history' }).click();
    await expect(page.getByText('Quote requests', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-customer-detail-desktop.png'), fullPage: true });
    await page.getByRole('button', { name: 'Email customer' }).click();
    await expect(page).toHaveURL(/\/app\/inbox\?conversation=/);
    await expect(page.getByText(customerEmail)).toBeVisible();
    await page.getByLabel('Message type').selectOption('note');
    await page.getByLabel('Message').fill('Browser fixture note: confirm access details with the customer.');
    await page.getByRole('button', { name: 'Save message' }).click();
    await expect(page.getByText('Internal note saved.')).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-inbox-desktop.png'), fullPage: true });

    await page.goto('/app/invoices');
    await expect(page.getByRole('heading', { name: 'Invoices', exact: true })).toBeVisible();
    const invoiceIssuePanel = page.locator('.crm-v2-issue');
    await invoiceIssuePanel.getByRole('button', { name: 'Issue invoice' }).click();
    await expect(page.getByRole('status')).toContainText('Invoice issued from the accepted booking snapshot.');
    const invoiceRow = page.locator('.crm-v2-table tbody tr').first();
    await expect(invoiceRow).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-invoices-desktop.png'), fullPage: true });
    await invoiceRow.getByRole('button', { name: 'View', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Record an external payment' })).toBeVisible();
    await page.getByLabel('Amount (GBP)').fill('3000');
    await page.getByLabel('External reference').fill(`phase04-${run}`);
    await page.getByRole('button', { name: 'Record payment' }).click();
    await expect(page.getByRole('status')).toContainText('External payment recorded against this booking.');
    await page.screenshot({ path: testInfo.outputPath('crm-invoice-detail-desktop.png'), fullPage: true });

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/app/customers');
    await expect(page.getByRole('heading', { name: 'Customers', exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-customers-mobile.png'), fullPage: true });
    await page.goto('/app/invoices');
    await expect(page.getByRole('heading', { name: 'Invoices', exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-invoices-mobile.png'), fullPage: true });
    await page.goto('/app/inbox');
    await expect(page.getByRole('heading', { name: 'Communications', exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('crm-inbox-mobile.png'), fullPage: true });
    await page.setViewportSize({ width: 1440, height: 900 });

    await guest.goto('/quote/access');
    await guest.getByLabel('Request ID').fill(requestId);
    await guest.getByLabel('Private access credential').fill(guestCredential);
    await guest.getByRole('button', { name: 'Open request' }).click();
    await expect(guest.getByText('Move progress')).toBeVisible();
    await expect(guest.getByText('job started')).toBeVisible();
    await expect(guest.getByText('completed', { exact: true })).toBeVisible();
    const receiptDownload = guest.waitForEvent('download');
    await guest.getByRole('button', { name: /Download receipt/ }).click();
    expect((await receiptDownload).suggestedFilename()).toMatch(/^receipt-.*\.pdf$/);
    expect(requestId).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/i);
  } finally {
    await platform.close();
    await guest.close();
  }
});

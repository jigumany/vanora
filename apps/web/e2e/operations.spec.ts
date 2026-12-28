import { expect } from '@playwright/test';
import { test } from './fixtures';
import { browserApi, createOrganisation, login, mailLink, password, register } from './helpers';

test('organisation owner completes the Phase 03 operations workflow', async ({ browser, page }) => {
  test.setTimeout(900_000);
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const run = Date.now();
  const email = `operations-${run}@example.test`;
  const admin = await browser.newPage();
  const restricted = await browser.newPage();
  try {
    await test.step('authenticate and create a transport organisation', async () => {
      await register(page, email, 'Operations');
      await createOrganisation(page, `Operations ${run}`, `operations-${run}`);
      await expect(page.getByRole('heading', { name: 'Overview', exact: true })).toBeVisible();
    });
    const organisationId = await page.getByLabel('Active organisation').inputValue();
    const services = await browserApi(page, '/catalogues/services');
    const service = services.body.data.find((item: { code: string }) => item.code === 'man-with-a-van');
    let serviceId = '';
    let depotId = '';
    let vehicleId = '';
    let driverId = '';
    let coverageId = '';
  let complianceDocumentId = '';
    await test.step('enable an organisation transport service', async () => {
      const result = await browserApi(page, `/organisations/${organisationId}/services`, 'POST', { service_id: service.id, minimum_crew_size: 1 });
      expect(result.status).toBe(201);
      serviceId = result.body.data.id;
      expect((await browserApi(page, `/organisations/${organisationId}/services/${serviceId}`)).status).toBe(200);
    });
    await test.step('create a Preston depot and set its operating location', async () => {
      const result = await browserApi(page, `/organisations/${organisationId}/depots`, 'POST', { name: 'Preston base', address_line_1: '1 Example Street', city: 'Preston', postcode: 'PR1 1AA', longitude: -2.703, latitude: 53.763, is_primary: true });
      expect(result.status).toBe(201);
      depotId = result.body.data.id;
    });
    await test.step('configure radius coverage for collection and delivery', async () => {
      const result = await browserApi(page, `/organisations/${organisationId}/service-areas`, 'POST', { name: 'Preston radius', coverage_type: 'radius', purpose: 'both', depot_id: depotId, radius_metres: 25000 });
      expect(result.status).toBe(201);
      coverageId = result.body.data.id;
      const check = await browserApi(page, `/organisations/${organisationId}/service-areas/check-coverage`, 'POST', { service_id: serviceId, collection: { longitude: -2.703, latitude: 53.763, postcode: 'pr1 1aa' }, delivery: { longitude: -2.7, latitude: 53.76, postcode: 'PR1 2BB' } });
      expect(check.body.eligible).toBe(true);
      expect((await browserApi(page, `/organisations/${organisationId}/service-areas/${coverageId}`, 'PATCH', { is_active: false })).status).toBe(200);
      expect((await browserApi(page, `/organisations/${organisationId}/service-areas/${coverageId}`, 'PATCH', { is_active: true })).status).toBe(200);
    });
    await test.step('register a vehicle and verify actual capacity', async () => {
      const types = await browserApi(page, '/catalogues/vehicle-types');
      const medium = types.body.data.find((item: { code: string }) => item.code === 'medium-van');
      const result = await browserApi(page, `/organisations/${organisationId}/vehicles`, 'POST', { registration_number: `OP${run.toString().slice(-6)}`, vehicle_type_id: medium.id, depot_id: depotId });
      expect(result.status).toBe(201);
      vehicleId = result.body.data.id;
      const updated = await browserApi(page, `/organisations/${organisationId}/vehicles/${vehicleId}`, 'PATCH', { status: 'active', capacity_verified: true, internal_length_mm: 3000, internal_width_mm: 1700, internal_height_mm: 1700, door_width_mm: 1500, door_height_mm: 1500, usable_payload_grams: 1200000 });
      expect(updated.status).toBe(200);
    });
    await test.step('configure vehicle handling equipment', async () => {
      const equipment = await browserApi(page, '/catalogues/equipment-types');
      const straps = equipment.body.data.find((item: { code: string }) => item.code === 'securing-straps');
      expect((await browserApi(page, `/organisations/${organisationId}/vehicles/${vehicleId}/equipment`, 'PUT', { equipment: [{ id: straps.id, quantity: 8 }] })).status).toBe(200);
    });
    await test.step('create and verify the owner driver profile', async () => {
      const members = await browserApi(page, `/organisations/${organisationId}/members`);
      const ownerMembership = members.body.data.find((item: { user: { email: string } }) => item.user.email === email);
      const created = await browserApi(page, `/organisations/${organisationId}/workforce`, 'POST', { membership_id: ownerMembership.id, depot_id: depotId, can_drive: true, can_load: true });
      expect(created.status).toBe(201);
      driverId = created.body.data.id;
      const updated = await browserApi(page, `/organisations/${organisationId}/workforce/${driverId}`, 'PATCH', { status: 'active', driving_status: 'verified', licence_categories: 'B', licence_expires_on: '2030-01-01' });
      expect(updated.status).toBe(200);
    });
    await test.step('authorise the driver to use the active vehicle', async () => {
      expect((await browserApi(page, `/organisations/${organisationId}/workforce/${driverId}/vehicles`, 'PUT', { vehicles: [{ id: vehicleId }] })).status).toBe(200);
      expect((await browserApi(page, `/organisations/${organisationId}/workforce/${driverId}/vehicles`)).body.data[0].id).toBe(vehicleId);
    });
    const monday = new Date();
    monday.setUTCHours(0, 0, 0, 0);
    monday.setUTCDate(monday.getUTCDate() + ((8 - monday.getUTCDay()) % 7 || 7));
    const date = monday.toISOString().slice(0, 10);
    const startsAt = new Date(`${date}T10:00:00+00:00`).toISOString();
    const endsAt = new Date(`${date}T11:00:00+00:00`).toISOString();
    await test.step('set recurring working schedules and an unavailable exception', async () => {
      for (const [type, id] of [['vehicle', vehicleId], ['workforce', driverId]] as const) {
        const saved = await browserApi(page, `/organisations/${organisationId}/availability/${type}/${id}/schedules`, 'POST', { weekday: 1, starts_at_local: '08:00', ends_at_local: '17:00', overnight: false, timezone: 'Europe/London' });
        expect(saved.status).toBe(201);
      }
      const starts = new Date(`${date}T06:00:00+00:00`).toISOString();
      const ends = new Date(`${date}T07:00:00+00:00`).toISOString();
      expect((await browserApi(page, `/organisations/${organisationId}/availability/vehicle/${vehicleId}/exceptions`, 'POST', { kind: 'unavailable', reason: 'Maintenance window', starts_at: starts, ends_at: ends })).status).toBe(201);
      expect((await browserApi(page, `/organisations/${organisationId}/availability/vehicle/${vehicleId}/check`, 'POST', { starts_at: startsAt, ends_at: endsAt })).body.available).toBe(true);
    });
    await test.step('configure required insurance and upload a private document', async () => {
      const types = await browserApi(page, `/organisations/${organisationId}/compliance-document-types`);
      const insurance = types.body.data.find((item: { code: string }) => item.code === 'operator-insurance');
      expect((await browserApi(page, `/organisations/${organisationId}/compliance-requirements`, 'PUT', { requirements: [{ document_type_id: insurance.id, subject_type: 'organisation', is_required: true }] })).status).toBe(200);
      await page.goto('/app/drivers');
      await page.getByRole('row').filter({ hasText: email }).getByRole('button', { name: 'Open', exact: true }).click();
      await page.getByRole('button', { name: 'Media & compliance', exact: true }).click();
      await page.locator('select[name="document_type_id"]').selectOption(insurance.id);
      await page.locator('select[name="subject"]').selectOption(`organisation:${organisationId}`);
      await page.locator('input[name="expires_on"]').fill('2030-01-01');
      await page.locator('input[name="file"]').setInputFiles({ name: 'operator-policy.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 fictional test document') });
      await page.getByRole('button', { name: 'Upload document' }).click({ noWaitAfter: true });
      await expect(page.getByRole('status').filter({ hasText: 'Document uploaded' })).toBeVisible();
      await expect.poll(async () => {
        const documents = await browserApi(page, `/organisations/${organisationId}/compliance-documents`);
        const document = documents.body.data.find((row: { original_filename: string }) => row.original_filename === 'operator-policy.pdf');
        complianceDocumentId = document?.id ?? '';
        return document?.scanner_status;
      }, { timeout: 120_000 }).toBe('clean');
      await page.getByRole('button', { name: 'Refresh documents', exact: true }).click();
      await expect(page.getByRole('button', { name: 'Verify', exact: true })).toBeEnabled();
      await page.getByRole('button', { name: 'Verify', exact: true }).click();
    });
    await test.step('approve the organisation with a restricted platform session', async () => {
      await page.goto('/app/settings');
      await page.getByRole('button', { name: 'Verification & ownership', exact: true }).click();
      await expect(page.getByRole('heading', { name: 'Verification', exact: true })).toBeVisible();
      await page.getByRole('button', { name: 'Submit for review' }).click();
      await login(admin, 'platform-browser@example.test', password);
      expect(complianceDocumentId).not.toBe('');
      const documentReview = await browserApi(admin, `/platform/compliance-documents/${complianceDocumentId}/review`, 'POST', { decision: 'verified' });
      expect(documentReview.status).toBe(200);
      await admin.goto('/platform');
      await admin.getByRole('link', { name: 'Verification', exact: true }).click();
      await expect(admin.getByRole('heading', { name: 'Organisation verification' })).toBeVisible();
      const organisationSearch = admin.getByPlaceholder('Search by name or slug');
      const organisationSearchForm = admin.locator('form').filter({ has: organisationSearch });
      await organisationSearch.fill(`Operations ${run}`);
      await organisationSearchForm.getByRole('button', { name: 'Search', exact: true }).click();
      const organisationSelect = admin.getByLabel('Organisation', { exact: true });
      await expect(organisationSelect.locator('option').filter({ hasText: `Operations ${run}` })).toHaveCount(1);
      await organisationSelect.selectOption(organisationId);
      await admin.getByRole('button', { name: 'Start review', exact: true }).click();
      await admin.getByRole('button', { name: 'Approve', exact: true }).click();
      await expect(admin.getByLabel('Organisation', { exact: true })).toContainText('approved');
    });
    await test.step('check operational eligibility with real resources and PostGIS coverage', async () => {
      await page.goto('/app/services');
      await page.getByRole('button', { name: 'Service requirements', exact: true }).click();
      const eligibilityForm = page.locator('form').filter({ has: page.getByRole('button', { name: 'Check eligibility' }) });
      await expect(eligibilityForm.locator(`select[name="service_id"] option[value="${serviceId}"]`)).toHaveCount(1);
      await expect(eligibilityForm.locator(`select[name="vehicle_id"] option[value="${vehicleId}"]`)).toHaveCount(1);
      await expect(eligibilityForm.locator(`select[name="driver_id"] option[value="${driverId}"]`)).toHaveCount(1);
      await eligibilityForm.locator('select[name="service_id"]').selectOption(serviceId);
      await eligibilityForm.locator('select[name="vehicle_id"]').selectOption(vehicleId);
      await eligibilityForm.locator('select[name="driver_id"]').selectOption(driverId);
      await eligibilityForm.locator('input[name="starts_at"]').fill(`${date}T10:00`);
      await eligibilityForm.locator('input[name="ends_at"]').fill(`${date}T11:00`);
      for (const location of ['collection', 'delivery']) {
        await eligibilityForm.locator(`input[name="${location}_postcode"]`).fill('PR1 1AA');
        await eligibilityForm.locator(`input[name="${location}_longitude"]`).fill('-2.703');
        await eligibilityForm.locator(`input[name="${location}_latitude"]`).fill('53.763');
      }
      await eligibilityForm.getByRole('button', { name: 'Check eligibility' }).click();
      await expect(page.getByRole('status').filter({ hasText: 'Operationally eligible' })).toBeVisible();
    });
    await test.step('verify a restricted member can view operations but cannot manage resources', async () => {
      const memberEmail = `operations-viewer-${run}@example.test`;
      expect((await browserApi(page, `/organisations/${organisationId}/invitations`, 'POST', { email: memberEmail, role: 'organisation.viewer' })).status).toBe(201);
      const invitationLink = await mailLink(page, memberEmail, '/invitations/accept#');
      await restricted.goto(invitationLink);
      await restricted.getByRole('link', { name: 'Create an account', exact: true }).click();
      await restricted.getByLabel('First name').fill('Operations');
      await restricted.getByLabel('Last name').fill('Viewer');
      await restricted.getByLabel('Email', { exact: true }).fill(memberEmail);
      await restricted.getByLabel('Password', { exact: true }).fill(password);
      await restricted.getByLabel('Confirm password').fill(password);
      await restricted.getByRole('button', { name: 'Create account' }).click();
      await expect(restricted.getByRole('status')).toContainText('Account created');
      await restricted.getByRole('link', { name: 'Already registered? Sign in' }).click();
      await restricted.getByLabel('Email', { exact: true }).fill(memberEmail);
      await restricted.getByLabel('Password', { exact: true }).fill(password);
      await restricted.getByRole('button', { name: 'Sign in', exact: true }).click();
      await expect(restricted.getByRole('status')).toContainText('email address');
      await restricted.goto(await mailLink(restricted, memberEmail, '/auth/email/verify/'));
      const verifiedAccount = await browserApi(restricted, '/auth/me');
      expect(verifiedAccount.body.data.email_verified_at).toBeTruthy();
      await restricted.goto(invitationLink);
      await expect(restricted.getByRole('status')).toContainText('Invitation accepted');
      await restricted.goto('/app');
      await restricted.getByLabel('Active organisation').selectOption(organisationId);
      await expect(restricted.getByRole('heading', { name: 'Overview', exact: true })).toBeVisible();
      await restricted.goto('/app/vehicles');
      await expect(restricted.getByRole('heading', { name: 'Vehicles', exact: true })).toBeVisible();
      await expect(restricted.getByRole('button', { name: 'Register vehicle', exact: true })).toHaveCount(0);
      await restricted.goto('/app/services');
      await expect(restricted.getByRole('heading', { name: 'Services & areas', exact: true })).toBeVisible();
      await expect(restricted.getByRole('button', { name: 'Check eligibility', exact: true })).toHaveCount(0);
    });
    await test.step('switch organisations and verify tenant isolation', async () => {
      await page.bringToFront();
      const second = await createOrganisation(page, `Isolation ${run}`, `isolation-${run}`);
      expect((await browserApi(page, `/organisations/${second}/vehicles/${vehicleId}`)).status).toBe(404);
      await page.getByLabel('Active organisation').selectOption(organisationId);
      await expect(page.getByLabel('Active organisation')).toHaveValue(organisationId);
      const vehicleListResponse = page.waitForResponse(response => response.url().includes(`/organisations/${organisationId}/vehicles`) && response.request().method() === 'GET');
      await page.goto('/app/vehicles');
      const vehicleList = await vehicleListResponse;
      expect(vehicleList.status()).toBe(200);
      expect(JSON.stringify(await vehicleList.json())).toContain(`OP${run.toString().slice(-6)}`);
      await expect(page.getByRole('heading', { name: 'Vehicles', exact: true })).toBeVisible();
      await expect(page.getByRole('row').filter({ hasText: `OP${run.toString().slice(-6)}` })).toBeVisible();
    });
  } finally {
    await restricted.close();
    await admin.close();
  }
});

import { expect } from '@playwright/test';
import { test } from './fixtures';
import { browserApi, createOrganisation, login, mailLink, password, register } from './helpers';

test('organisation lifecycle, invitation, tenant isolation, ownership, review submission and password recovery', async ({ browser, page }) => {
  test.setTimeout(900_000);
  expect(process.env.E2E_TARGET_DATABASE).toBe('vanora_e2e');
  const run = Date.now();
  const ownerEmail = `owner-${run}@example.test`;
  const memberEmail = `member-${run}@example.test`;
  const memberContext = await browser.newContext();
  const member = await memberContext.newPage();
  let organisationA = '';
  let organisationB = '';
  try {
    await test.step('register and verify the organisation owner', async () => {
      await register(page, ownerEmail, 'Owner');
    });
    await test.step('create organisations and switch the selected tenant', async () => {
      organisationA = await createOrganisation(page, `Transport A ${run}`, `transport-a-${run}`);
      await createOrganisation(page, `Transport Extra ${run}`, `transport-extra-${run}`);
      await page.getByLabel('Active organisation').selectOption(organisationA);
      await expect(page.getByLabel('Active organisation')).toHaveValue(organisationA);
    });
    await test.step('deliver an invitation and preserve its fragment through recipient registration and login', async () => {
      await page.goto('/app/settings');
      await page.getByRole('button', { name: 'Users & roles', exact: true }).click();
      await page.locator('input[name="email"]').fill(memberEmail);
      await page.getByRole('button', { name: 'Invite member' }).click();
      await expect(page.getByRole('status').filter({ hasText: 'Changes saved.' })).toBeVisible();
      const invitationLink = await mailLink(page, memberEmail, '/invitations/accept#');
      await member.bringToFront();
      await member.goto(invitationLink);
      await member.getByRole('link', { name: 'Create an account', exact: true }).click();
      await expect(member).toHaveURL(/\/register#invitation_id=/);
      await member.getByLabel('First name').fill('Member');
      await member.getByLabel('Last name').fill('Browser');
      await member.getByLabel('Email', { exact: true }).fill(memberEmail);
      await member.getByLabel('Password', { exact: true }).fill(password);
      await member.getByLabel('Confirm password').fill(password);
      await member.getByRole('button', { name: 'Create account' }).click();
      await expect(member.getByRole('status')).toContainText('Account created');
      await member.getByRole('link', { name: 'Already registered? Sign in' }).click();
      await expect(member).toHaveURL(/\/login#invitation_id=/);
      await member.getByLabel('Email', { exact: true }).fill(memberEmail);
      await member.getByLabel('Password', { exact: true }).fill(password);
      await member.getByRole('button', { name: 'Sign in', exact: true }).click();
      await expect(member.getByRole('status')).toContainText('email address');
      await member.goto(await mailLink(member, memberEmail, '/auth/email/verify/'));
      await expect(member.getByRole('heading', { name: 'Create an organisation' })).toBeVisible();
      await member.goto(invitationLink);
      await expect(member.getByRole('status')).toContainText('Invitation accepted');
      await login(member, memberEmail);
      await expect(member.getByLabel('Active organisation').getByRole('option', { name: new RegExp(`Transport A ${run}`) })).toHaveCount(1);
      await member.getByLabel('Active organisation').selectOption(organisationA);
      await member.goto('/app/settings');
      await member.getByRole('button', { name: 'Users & roles', exact: true }).click();
      await expect(member.getByRole('heading', { name: 'Members', exact: true })).toBeVisible();
      await expect(member.getByRole('button', { name: 'Save profile' })).toHaveCount(0);
      organisationB = await createOrganisation(member, `Transport B ${run}`, `transport-b-${run}`);
    });
    await test.step('reject foreign parent and nested identifiers without modifying B', async () => {
      expect((await browserApi(page, `/organisations/${organisationB}`)).status).toBe(404);
      expect((await browserApi(page, `/organisations/${organisationB}`, 'PATCH', { name: 'Intrusion' })).status).toBe(404);
      const rows = await browserApi(member, `/organisations/${organisationB}/members`);
      const membership = rows.body.data[0].id;
      expect((await browserApi(page, `/organisations/${organisationA}/members/${membership}`, 'PATCH', { role: 'organisation.viewer' })).status).toBe(404);
      expect((await browserApi(member, `/organisations/${organisationB}`)).body.data.name).toBe(`Transport B ${run}`);
      expect((await browserApi(member, `/organisations/${organisationB}/members`)).body.data[0].role).toBe('organisation.owner');
    });
    await test.step('change membership role and enforce suspension and reactivation', async () => {
      await page.bringToFront();
      await page.reload();
      await page.getByLabel('Active organisation').selectOption(organisationA);
      await page.goto('/app/settings');
      await page.getByRole('button', { name: 'Users & roles', exact: true }).click();
      await page.getByLabel(`Role for ${memberEmail}`).selectOption('organisation.dispatcher');
      await expect(page.getByRole('status').filter({ hasText: 'Action completed.' })).toBeVisible();
      let row = page.getByRole('listitem').filter({ has: page.getByLabel(`Role for ${memberEmail}`) });
      await row.getByRole('button', { name: 'Suspend', exact: true }).click();
      await expect(row.getByRole('button', { name: 'Reactivate', exact: true })).toBeVisible();
      expect((await browserApi(member, `/organisations/${organisationA}`)).status).toBe(404);
      await row.getByRole('button', { name: 'Reactivate', exact: true }).click();
      await expect(row.getByRole('button', { name: 'Suspend', exact: true })).toBeVisible();
      expect((await browserApi(member, `/organisations/${organisationA}`)).status).toBe(200);
      await page.getByLabel(`Role for ${memberEmail}`).selectOption('organisation.administrator');
      row = page.getByRole('listitem').filter({ has: page.getByLabel(`Role for ${memberEmail}`) });
      await expect(row).toContainText('organisation.administrator');
      await login(member, memberEmail);
    });
    await test.step('transfer ownership and enforce fresh permissions in both sessions', async () => {
      await page.getByRole('button', { name: 'Verification & ownership', exact: true }).click();
      await page.getByLabel('Transfer ownership to').selectOption({ label: `${memberEmail} (organisation.administrator)` });
      await page.getByRole('button', { name: 'Transfer ownership', exact: true }).click();
      await expect(page.getByRole('button', { name: 'Transfer ownership', exact: true })).toHaveCount(0);
      await member.bringToFront();
      await login(member, memberEmail);
      await member.getByLabel('Active organisation').selectOption(organisationA);
      await expect(member.getByLabel('Active organisation')).toHaveValue(organisationA);
      await member.goto('/app/settings');
      await member.getByRole('button', { name: 'Verification & ownership', exact: true }).click();
      const membershipsAfterTransfer = await browserApi(member, `/organisations/${organisationA}/members`);
      const formerOwner = membershipsAfterTransfer.body.data.find((membership: { user: { email: string } }) => membership.user.email === ownerEmail);
      expect(formerOwner?.role).toBe('organisation.administrator');
      expect(formerOwner?.status).toBe('active');
      await expect(member.getByLabel('Transfer ownership to').locator(`option[value="${formerOwner.id}"]`)).toHaveCount(1);
      await member.getByLabel('Transfer ownership to').selectOption(formerOwner.id);
      await member.getByRole('button', { name: 'Transfer ownership', exact: true }).click();
      await expect(member.getByRole('button', { name: 'Transfer ownership', exact: true })).toHaveCount(0);
      await page.bringToFront();
      await login(page, ownerEmail);
      await page.getByLabel('Active organisation').selectOption(organisationA);
      await page.goto('/app/settings');
      await page.getByRole('button', { name: 'Verification & ownership', exact: true }).click();
      await expect(page.getByRole('button', { name: 'Transfer ownership', exact: true })).toBeVisible();
    });
    await test.step('revoke membership and reject stale-session access', async () => {
      await page.getByRole('button', { name: 'Users & roles', exact: true }).click();
      const row = page.getByRole('listitem').filter({ has: page.getByLabel(`Role for ${memberEmail}`) });
      await row.getByRole('button', { name: 'Revoke', exact: true }).click();
      await expect(row).toContainText('revoked');
      expect((await browserApi(member, `/organisations/${organisationA}`)).status).toBe(404);
    });
    await test.step('deny organisation credentials on privileged platform routes', async () => {
      expect((await browserApi(page, '/platform/organisations')).status).toBe(403);
      await page.goto('/platform');
      await expect(page.getByRole('status')).toContainText('unauthorized');
      await expect(page.getByRole('button', { name: 'Approve', exact: true })).toHaveCount(0);
    });
    await test.step('submit an organisation for platform review', async () => {
      await page.goto('/app');
      await page.getByLabel('Active organisation').selectOption(organisationA);
      await page.goto('/app/settings');
      await page.getByRole('button', { name: 'Verification & ownership', exact: true }).click();
      await page.getByRole('button', { name: 'Submit for review' }).click();
      await expect(page.getByText('Status: submitted', { exact: true })).toBeVisible();
    });
    await test.step('reset password through delivered email and invalidate existing sessions', async () => {
      await page.bringToFront();
      await page.goto('/forgot-password');
      await page.getByLabel('Email', { exact: true }).fill(ownerEmail);
      await page.getByRole('button', { name: 'Send instructions' }).click();
      await expect(page.getByRole('status')).toContainText('If an account matches');
      const resetContext = await browser.newContext();
      try {
        const reset = await resetContext.newPage();
        await reset.bringToFront();
        await reset.goto(await mailLink(page, ownerEmail, '/reset-password?'));
        await reset.getByLabel('New password', { exact: true }).fill(`${password} changed`);
        await reset.getByLabel('Confirm password', { exact: true }).fill(`${password} changed`);
        await reset.getByRole('button', { name: 'Update password' }).click();
        await expect(reset.getByRole('status')).toHaveText('Password reset.');
        expect((await browserApi(page, '/auth/me')).status).toBe(401);
        await login(reset, ownerEmail, `${password} changed`);
      } finally { await resetContext.close(); }
    });
  } finally {
    await memberContext.close();
  }
});

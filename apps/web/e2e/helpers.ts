import { expect, type Page } from '@playwright/test';
import { createHmac } from 'node:crypto';

export const password = 'Vanora browser fixture 2026!';
const totpSecrets = new Map<string, string>([['platform-browser@example.test', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP']]);
let lastTotpCounter = 0;

export async function rejectOptionalCookies(page: Page) {
  const reject = page.getByRole('button', { name: 'Reject optional cookies' });
  try { await reject.waitFor({ state: 'visible', timeout: 2_000 }); }
  catch { return; }
  await reject.click();
}

function base32Bytes(secret: string) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const character of secret.replace(/=+$/, '').toUpperCase()) {
    const value = alphabet.indexOf(character);
    if (value < 0) throw new Error('Authenticator key is invalid.');
    bits += value.toString(2).padStart(5, '0');
  }
  const bytes: number[] = [];
  for (let index = 0; index + 8 <= bits.length; index += 8) bytes.push(Number.parseInt(bits.slice(index, index + 8), 2));
  return Buffer.from(bytes);
}

async function authenticatorCode(secret: string) {
  let counter = Math.floor(Date.now() / 30_000);
  if (counter <= lastTotpCounter) {
    await new Promise((resolve) => setTimeout(resolve, (lastTotpCounter + 1) * 30_000 - Date.now() + 500));
    counter = Math.floor(Date.now() / 30_000);
  }
  lastTotpCounter = counter;
  const counterBytes = Buffer.alloc(8);
  counterBytes.writeBigUInt64BE(BigInt(counter));
  const digest = createHmac('sha1', base32Bytes(secret)).update(counterBytes).digest();
  const offset = digest[digest.length - 1] & 0x0f;
  const number = (digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;
  return number.toString().padStart(6, '0');
}

export async function completeMfa(page: Page, email: string, credential = password) {
  if (!new URL(page.url()).pathname.endsWith('/mfa')) await page.goto('/mfa');
  // Organisation creation can require MFA and then route back to this page
  // after it has already verified the current session.
  if (await page.getByText('This session has completed MFA.').isVisible().catch(() => false)) {
    await page.getByRole('link', { name: 'Continue to Vanora' }).click();
    await expect.poll(() => new URL(page.url()).pathname).toMatch(/\/(app|platform)$/);
    return;
  }
  const setupButton = page.getByRole('button', { name: 'Set up authenticator' });
  if (await setupButton.isVisible().catch(() => false)) {
    await setupButton.click();
    const manualKey = (await page.locator('code').textContent())?.trim();
    if (!manualKey) throw new Error('MFA enrollment did not display its manual setup key.');
    totpSecrets.set(email.toLowerCase(), manualKey);
  }
  const secret = totpSecrets.get(email.toLowerCase());
  if (!secret) throw new Error(`No isolated test authenticator is configured for ${email}.`);
  const currentPassword = page.getByLabel('Current password');
  if (await currentPassword.isVisible().catch(() => false)) await currentPassword.fill(credential);
  const code = await authenticatorCode(secret);
  await page.getByLabel(/Authenticator or recovery code|Six-digit authenticator code/).fill(code);
  await page.getByRole('button', { name: /Enable MFA|Verify and continue/ }).click();
  const continueButton = page.getByRole('link', { name: /continue/i });
  await expect(continueButton).toBeVisible();
  await continueButton.click();
  await expect.poll(() => new URL(page.url()).pathname).toMatch(/\/(app|platform)$/);
}

export async function login(page: Page, email: string, credential = password) {
  await page.bringToFront();
  await page.goto('/login');
  await rejectOptionalCookies(page);
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(credential);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect.poll(() => new URL(page.url()).pathname).toMatch(/\/(mfa|app)$/);
  if (new URL(page.url()).pathname.endsWith('/mfa')) await completeMfa(page, email, credential);
  if (new URL(page.url()).pathname.endsWith('/platform')) await page.goto('/app');
  await expect(
    page.getByRole('heading', { name: 'Overview', exact: true })
      .or(page.getByRole('heading', { name: 'Create an organisation', exact: true }))
      .or(page.getByRole('status').filter({ hasText: 'Verify your email address before creating or opening an organisation.' })),
  ).toBeVisible();
}

export async function mailLink(page: Page, email: string, fragment: string) {
  let link = '';
  await expect.poll(async () => {
    const inbox = await (await page.request.get(`http://mailpit:8025/api/v1/search?query=${encodeURIComponent(`to:${email}`)}`)).json();
    const messages = [...(inbox.messages ?? [])].sort((left, right) =>
      new Date(right.Created ?? right.CreatedAt ?? 0).getTime() - new Date(left.Created ?? left.CreatedAt ?? 0).getTime(),
    );
    for (const message of messages) {
      const mail = await (await page.request.get(`http://mailpit:8025/api/v1/message/${message.ID}`)).json();
      const html = `${mail.Text ?? ''} ${mail.HTML ?? ''}`.replaceAll('&amp;', '&');
      const links = html.match(/https?:\/\/(?:[a-z0-9-]+\.)?localhost:(?:3000|8000)\/[^\s<>"\)]+/gi) ?? [];
      const match = links.find((candidate) => candidate.includes(fragment));
      if (match) { link = match; return true; }
    }
    return false;
  }, { timeout: 120_000 }).toBe(true);
  return link;
}

export async function mailVerificationCode(page: Page, email: string) {
  let code = '';
  await expect.poll(async () => {
    const inbox = await (await page.request.get(`http://mailpit:8025/api/v1/search?query=${encodeURIComponent(`to:${email}`)}`)).json();
    const messages = [...(inbox.messages ?? [])].sort((left, right) =>
      new Date(right.Created ?? right.CreatedAt ?? 0).getTime() - new Date(left.Created ?? left.CreatedAt ?? 0).getTime(),
    );
    for (const message of messages) {
      const mail = await (await page.request.get(`http://mailpit:8025/api/v1/message/${message.ID}`)).json();
      const body = `${mail.Text ?? ''} ${mail.HTML ?? ''}`;
      const match = body.match(/\b\d{6}\b/);
      if (match) { code = match[0]; return true; }
    }
    return false;
  }, { timeout: 30_000 }).toBe(true);
  return code;
}

export async function register(page: Page, email: string, firstName: string) {
  await page.bringToFront();
  await page.goto('/register');
  await rejectOptionalCookies(page);
  await page.getByLabel('First name').fill(firstName);
  await page.getByLabel('Last name').fill('Browser');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.getByRole('status')).toContainText('Account created');
  await login(page, email);
  await page.goto(await mailLink(page, email, '/auth/email/verify/'));
  await expect(page.getByRole('heading', { name: 'Create an organisation' })).toBeVisible();
}

export async function createOrganisation(page: Page, name: string, slug: string) {
  const account = await browserApi(page, '/auth/me');
  const ownerEmail = String(account.body?.data?.email ?? '');
  if (!ownerEmail) throw new Error('Could not determine the current owner email for MFA setup.');
  const organisationName = page.getByLabel('Organisation name');
  if (await organisationName.count() === 0) {
    const created = await browserApi(page, '/organisations', 'POST', { name, slug, type: 'transport_company' });
    expect(created.status, JSON.stringify(created.body)).toBe(201);
    await page.reload();
    await expect(page.getByLabel('Active organisation').getByRole('option', { name, exact: true })).toHaveCount(1);
    const activeOrganisation = page.getByLabel('Active organisation');
    const organisationId = await activeOrganisation.locator('option').filter({ hasText: name }).getAttribute('value');
    if (!organisationId) throw new Error(`Could not select the newly created organisation: ${name}`);
    await activeOrganisation.selectOption(organisationId);
    await expect(activeOrganisation).toHaveValue(organisationId);
    return organisationId;
  }
  await page.getByLabel('Organisation name').fill(name);
  await page.getByLabel('Unique URL slug').fill(slug);
  await page.getByRole('button', { name: 'Create organisation', exact: true }).click();
  await expect(page).toHaveURL(/\/mfa$/);
  await completeMfa(page, ownerEmail);
  await expect(page.getByLabel('Active organisation').getByRole('option', { name, exact: true })).toHaveCount(1);
  const activeOrganisation = page.getByLabel('Active organisation');
  const organisationId = await activeOrganisation.locator('option').filter({ hasText: name }).getAttribute('value');
  if (!organisationId) throw new Error(`Could not select the newly created organisation: ${name}`);
  await activeOrganisation.selectOption(organisationId);
  await expect(activeOrganisation).toHaveValue(organisationId);
  return organisationId;
}

export async function browserApi(page: Page, path: string, method = 'GET', body?: object) {
  return page.evaluate(async ({ path, method, body }) => {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
    const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.slice(11);
    const response = await fetch(`http://localhost:8000/api/v1${path}`, {
      method, credentials: 'include',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    return { status: response.status, body: await response.json().catch(() => null) };
  }, { path, method, body });
}

import { expect, type Page } from '@playwright/test';

export const password = 'Vanora browser fixture 2026!';

export async function login(page: Page, email: string, credential = password) {
  await page.bringToFront();
  await page.goto('/login');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(credential);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('heading', { name: /^Welcome,/ })).toBeVisible();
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
      const links = html.match(/http:\/\/localhost:(?:3000|8000)\/[^\s<>"\)]+/g) ?? [];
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
  }, { timeout: 120_000 }).toBe(true);
  return code;
}

export async function register(page: Page, email: string, firstName: string) {
  await page.bringToFront();
  await page.goto('/register');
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
  await page.getByLabel('Organisation name').fill(name);
  await page.getByLabel('Unique URL slug').fill(slug);
  await page.getByRole('button', { name: 'Create organisation', exact: true }).click();
  await expect(page.getByLabel('Selected organisation').getByRole('option', { name, exact: true })).toHaveCount(1);
  await page.getByLabel('Selected organisation').selectOption({ label: name });
  await expect(page.locator('form').filter({ hasText: 'Organisation profile' }).getByLabel('Name', { exact: true })).toHaveValue(name);
  return page.getByLabel('Selected organisation').inputValue();
}

export async function browserApi(page: Page, path: string, method = 'GET', body?: object) {
  return page.evaluate(async ({ path, method, body }) => {
    const token = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))?.slice(11);
    const response = await fetch(`http://localhost:8000/api/v1${path}`, {
      method, credentials: 'include',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    return { status: response.status, body: await response.json().catch(() => null) };
  }, { path, method, body });
}

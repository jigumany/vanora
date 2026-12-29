export type ApiError = { message: string; errors?: Record<string, string[]> };
export type User = { id: string; first_name: string; last_name: string; email: string; email_verified_at: string | null; platform_permissions?: string[] };
export type Organisation = { id: string; name: string; legal_name: string | null; slug: string; type: string; contact_email: string | null; contact_phone: string | null; status: string; verification_status: string; my_permissions?: string[] };

const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? '/api/v1';

async function csrf(): Promise<string> {
  const apiOrigin = apiUrl.startsWith('/') ? window.location.origin : new URL(apiUrl).origin;
  await fetch(`${apiOrigin}/sanctum/csrf-cookie`, { credentials: 'include' });
  const item = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
  if (!item) throw new Error('Could not establish a CSRF session.');
  return decodeURIComponent(item.slice('XSRF-TOKEN='.length));
}

export async function api<T>(path: string, init: RequestInit = {}, options: { redirectOnUnauthorized?: boolean } = {}): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase();
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (method !== 'GET' && method !== 'HEAD') {
    if (!(init.body instanceof FormData)) headers.set('Content-Type', 'application/json');
    headers.set('X-XSRF-TOKEN', await csrf());
  }
  const timeout = AbortSignal.timeout(90_000);
  const signal = init.signal ? AbortSignal.any([init.signal, timeout]) : timeout;
  const response = await fetch(`${apiUrl}${path}`, { ...init, method, headers, credentials: 'include', signal });
  if (!response.ok) {
    const error = (await response.json().catch(() => ({ message: 'The request could not be completed.' }))) as ApiError;
    if (response.status === 403 && error.message === 'Complete multi-factor authentication for this session.') {
      window.location.assign('/mfa');
    } else if (response.status === 401 && options.redirectOnUnauthorized !== false) {
      window.location.assign('/login');
    }
    const validationMessage = error.errors ? Object.values(error.errors).flat().find((message) => message.length > 0) : undefined;
    throw Object.assign(new Error(validationMessage ?? error.message), { errors: error.errors });
  }
  return response.status === 204 ? (undefined as T) : ((await response.json()) as T);
}

export async function apiBlob(path: string, headers: HeadersInit = {}, signal?: AbortSignal): Promise<Blob> {
  const requestHeaders = new Headers(headers);
  // Quote image previews are re-encoded to JPEG by the API preparation job.
  requestHeaders.set('Accept', 'image/jpeg');
  const response = await fetch(`${apiUrl}${path}`, {
    headers: requestHeaders,
    credentials: 'include',
    signal: signal ? AbortSignal.any([signal, AbortSignal.timeout(30_000)]) : AbortSignal.timeout(30_000),
  });
  if (!response.ok) {
    const error = (await response.json().catch(() => ({ message: 'The private image preview is unavailable.' }))) as ApiError;
    throw new Error(error.message);
  }
  const contentType = response.headers.get('Content-Type')?.split(';', 1)[0].trim().toLowerCase();
  if (response.headers.get('X-Content-Type-Options') !== 'nosniff' || contentType !== 'image/jpeg') {
    throw new Error('The private preview did not return a safe JPEG image.');
  }
  return response.blob();
}

export async function downloadPrivatePdf(path: string, headers: HeadersInit = {}, filename = 'document.pdf'): Promise<void> {
  const response = await fetch(`${apiUrl}${path}`, {
    headers: new Headers({ Accept: 'application/pdf', ...Object.fromEntries(new Headers(headers).entries()) }),
    credentials: 'include',
    signal: AbortSignal.timeout(30_000),
  });
  if (!response.ok) {
    const error = (await response.json().catch(() => ({ message: 'The document is not available.' }))) as ApiError;
    throw new Error(error.message);
  }
  if (response.headers.get('X-Content-Type-Options') !== 'nosniff' || response.headers.get('Content-Type') !== 'application/pdf') {
    throw new Error('The document response is not a safe PDF.');
  }
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a'); anchor.href = url; anchor.download = filename; anchor.rel = 'noopener'; anchor.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

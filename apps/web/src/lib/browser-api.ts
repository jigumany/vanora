export type ApiError = { message: string; errors?: Record<string, string[]> };
export type User = { id: string; first_name: string; last_name: string; email: string; email_verified_at: string | null; platform_permissions?: string[] };
export type Organisation = { id: string; name: string; legal_name: string | null; slug: string; type: string; contact_email: string | null; contact_phone: string | null; status: string; verification_status: string; my_permissions?: string[] };

const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000/api/v1';

async function csrf(): Promise<string> {
  await fetch(`${new URL(apiUrl).origin}/sanctum/csrf-cookie`, { credentials: 'include' });
  const item = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
  if (!item) throw new Error('Could not establish a CSRF session.');
  return decodeURIComponent(item.slice('XSRF-TOKEN='.length));
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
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
    throw Object.assign(new Error(error.message), { errors: error.errors });
  }
  return response.status === 204 ? (undefined as T) : ((await response.json()) as T);
}

export async function apiBlob(path: string, headers: HeadersInit = {}, signal?: AbortSignal): Promise<Blob> {
  const requestHeaders = new Headers(headers);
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
  if (response.headers.get('X-Content-Type-Options') !== 'nosniff' || response.headers.get('Content-Type') !== 'image/jpeg') {
    throw new Error('The private preview did not return a safe JPEG image.');
  }
  return response.blob();
}

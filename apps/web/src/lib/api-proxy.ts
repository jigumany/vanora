import { NextRequest, NextResponse } from 'next/server';

const allowedMethods = new Set(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']);
const forwardedRequestHeaders = ['accept', 'authorization', 'content-type', 'cookie', 'idempotency-key', 'origin', 'referer', 'x-xsrf-token', 'x-request-id'];
const forwardedResponseHeaders = ['cache-control', 'content-disposition', 'content-length', 'content-type', 'referrer-policy', 'x-content-type-options', 'x-request-id'];

export async function proxyApiRequest(request: NextRequest, apiPath: string[], service: 'api' | 'sanctum' = 'api'): Promise<NextResponse> {
  if (!allowedMethods.has(request.method)) return NextResponse.json({ message: 'Method not allowed.' }, { status: 405 });
  const configured = process.env.API_INTERNAL_URL ?? 'http://localhost:8000/api/v1';
  let upstreamUrl: URL;
  try {
    const base = new URL(configured);
    const path = apiPath.map(segment => encodeURIComponent(segment)).join('/');
    const prefix = service === 'sanctum' ? '/sanctum' : base.pathname.replace(/\/$/, '');
    upstreamUrl = new URL(`${prefix}/${path}${request.nextUrl.search}`, base.origin);
  } catch {
    return NextResponse.json({ message: 'The API proxy is not configured.' }, { status: 503 });
  }
  const headers = new Headers();
  for (const name of forwardedRequestHeaders) {
    const value = request.headers.get(name);
    if (value !== null) headers.set(name, value);
  }
  const body = request.method === 'GET' || request.method === 'HEAD' ? undefined : await request.arrayBuffer();
  try {
    const upstream = await fetch(upstreamUrl, { method: request.method, headers, body, cache: 'no-store', redirect: 'manual', signal: AbortSignal.timeout(90_000) });
    const responseHeaders = new Headers();
    for (const name of forwardedResponseHeaders) {
      const value = upstream.headers.get(name);
      if (value !== null) responseHeaders.set(name, value);
    }
    responseHeaders.set('X-Content-Type-Options', 'nosniff');
    const response = new NextResponse(upstream.body, { status: upstream.status, headers: responseHeaders });
    for (const cookie of upstream.headers.getSetCookie()) response.headers.append('set-cookie', cookie);
    return response;
  } catch {
    return NextResponse.json({ message: 'The API is temporarily unavailable.' }, { status: 503, headers: { 'Cache-Control': 'no-store' } });
  }
}

import type { MetadataRoute } from 'next';
import { headers } from 'next/headers';
import { resolvePublicWebsite } from '@/lib/website';

export const dynamic = 'force-dynamic';

export default async function robots(): Promise<MetadataRoute.Robots> {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site || site.preview) return { rules: { userAgent: '*', disallow: '/' } };
  const base = process.env.NODE_ENV === 'production' ? `https://${site.primary_hostname}` : `http://${site.hostname}`;
  return { rules: { userAgent: '*', allow: '/', disallow: ['/app', '/bookings', '/quote', '/quote/access', '/login', '/register', '/driver', '/platform', '/api'] }, sitemap: new URL('/sitemap.xml', base).toString() };
}

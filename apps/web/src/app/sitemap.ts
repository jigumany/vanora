import type { MetadataRoute } from 'next';
import { headers } from 'next/headers';
import { resolvePublicWebsite } from '@/lib/website';

export const dynamic = 'force-dynamic';

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const requestHeaders = await headers();
  const site = await resolvePublicWebsite((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  if (!site || site.preview) return [];
  const base = process.env.NODE_ENV === 'production' ? `https://${site.primary_hostname}` : `http://${site.hostname}`;
  const paths = ['', 'services', 'fleet', 'coverage', 'areas', 'about', 'contact', 'faq', ...(site.privacy_content ? ['privacy'] : []), ...(site.terms_content ? ['terms'] : []), ...site.services.map(service => `services/${encodeURIComponent(service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`), ...site.areas.map(area => `areas/${encodeURIComponent(area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`)];
  return paths.map(path => ({ url: new URL(path ? `/${path}` : '/', base).toString(), changeFrequency: 'weekly', priority: path ? 0.6 : 1 }));
}

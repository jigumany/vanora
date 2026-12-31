import type { MetadataRoute } from 'next';
import { headers } from 'next/headers';
import { resolvePublicWebsite } from '@/lib/website';

export const dynamic = 'force-dynamic';

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const requestHeaders = await headers();
  const site = await resolvePublicWebsite((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  if (!site || site.preview) return [];
  const base = process.env.NODE_ENV === 'production' ? `https://${site.primary_hostname}` : `http://${site.hostname}`;
  const servicePaths = site.services.map(service => `services/${service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`);
  const configuredAreaPaths = site.areas.map(area => `areas/${area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`);
  const localAreaPaths = ['preston', 'fulwood', 'penwortham', 'ribbleton', 'bamber-bridge', 'lostock-hall', 'leyland', 'chorley',
    'longridge', 'garstang', 'kirkham', 'freckleton', 'blackburn', 'blackpool', 'lancaster'].map(area => `areas/${area}`);
  const paths = ['', 'services', 'fleet', 'coverage', 'areas', 'about', 'faq',
    ...(site.privacy_content ? ['privacy'] : []), ...(site.terms_content ? ['terms'] : []), ...(site.cancellation_content ? ['cancellation'] : []),
    ...servicePaths, ...configuredAreaPaths, ...localAreaPaths];
  return [...new Set(paths)].map(path => ({ url: new URL(path ? `/${path}` : '/', base).toString(), changeFrequency: 'weekly', priority: path ? 0.6 : 1 }));
}

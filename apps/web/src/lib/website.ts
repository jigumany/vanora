import 'server-only';
import { cache } from 'react';

export type PublicWebsite = {
  hostname: string;
  primary_hostname: string;
  preview: boolean;
  organisation_id: string;
  name: string;
  service_area_label: string | null;
  tagline: string | null;
  headline: string | null;
  supporting_text: string | null;
  brand_palette: 'mva_blue_lime' | 'forest_sun' | 'berry_ice' | 'royal_sky';
  meta_description: string | null;
  contact_email: string | null;
  contact_phone: string | null;
  whatsapp_phone: string | null;
  business_address: string | null;
  opening_hours: string[] | null;
  social_links: Record<string, string> | null;
  google_business_profile_url: string | null;
  about_content: string | null;
  privacy_content: string | null;
  terms_content: string | null;
  cancellation_content: string | null;
  services: Array<{ id: string; name: string; title: string | null; display_order: number; description: string | null }>;
  areas: Array<{ name: string; purpose: 'collection' | 'delivery' | 'both' }>;
  fleet: Array<{ id: string; name: string; capacity_label: string | null; description: string; equipment: string[] }>;
  media: Array<{ id: string; kind: 'hero' | 'service' | 'fleet' | 'logo'; title: string; alt_text: string; width_px: number; height_px: number; url: string }>;
  reviews: Array<{ name: string; text: string; source_label: string; status: string }>;
};

const inFlightWebsiteLookups = new Map<string, Promise<PublicWebsite | null>>();

async function fetchPublicWebsite(hostname: string): Promise<PublicWebsite | null> {
  const base = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000/api/v1';
  try {
    const response = await fetch(`${base}/public/websites/resolve?hostname=${encodeURIComponent(hostname)}`, { cache: 'no-store', signal: AbortSignal.timeout(60000) });
    if (!response.ok) return null;
    const result = (await response.json()) as { data: PublicWebsite };
    return { ...result.data, reviews: Array.isArray(result.data.reviews) ? result.data.reviews : [] };
  } catch {
    return null;
  }
}

async function resolvePublicWebsiteUncached(hostname: string): Promise<PublicWebsite | null> {
  const activeLookup = inFlightWebsiteLookups.get(hostname);
  if (activeLookup) return activeLookup;

  const lookup = fetchPublicWebsite(hostname);
  inFlightWebsiteLookups.set(hostname, lookup);
  try {
    return await lookup;
  } finally {
    if (inFlightWebsiteLookups.get(hostname) === lookup) inFlightWebsiteLookups.delete(hostname);
  }
}

// Metadata and page rendering can run in separate React cache scopes. Coalesce
// only concurrent requests for the same exact host; never retain tenant data
// across requests or serve it under another hostname.
export const resolvePublicWebsite = cache(resolvePublicWebsiteUncached);

export function normalizePublicHostname(hostname: string): string {
  // Local root is a development convenience for the configured MVA preview.
  return process.env.NODE_ENV !== 'production' && hostname === 'localhost' ? 'mva.localhost' : hostname;
}

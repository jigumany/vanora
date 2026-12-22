import Link from 'next/link';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import type { Metadata } from 'next';
import { resolvePublicWebsite } from '@/lib/website';

function slug(value: string): string {
  return value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

async function areaForCurrentHost(areaSlug: string) {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) return null;
  const area = site.areas.find(item => slug(item.name) === areaSlug);
  return area ? { site, area } : null;
}

export async function generateMetadata({ params }: { params: Promise<{ area: string }> }): Promise<Metadata> {
  const { area: areaSlug } = await params;
  const result = await areaForCurrentHost(areaSlug);
  if (!result) return { title: 'Service area not found', robots: { index: false, follow: false } };
  const title = `${result.area.name} transport services | ${result.site.name}`;
  const description = `${result.site.name} provides transport services for ${result.area.name}. Collection and delivery postcodes are checked against configured coverage when you request a quote.`;
  const base = process.env.NODE_ENV === 'production' && !result.site.preview ? `https://${result.site.primary_hostname}` : undefined;
  return { title, description, alternates: base ? { canonical: `/areas/${areaSlug}` } : undefined,
    openGraph: { title, description, type: 'website', ...(base ? { url: `/areas/${areaSlug}` } : {}) },
    robots: result.site.preview ? { index: false, follow: false } : undefined,
    ...(base ? { metadataBase: new URL(base) } : {}) };
}

export default async function ServiceAreaPage({ params }: { params: Promise<{ area: string }> }) {
  const { area: areaSlug } = await params;
  const result = await areaForCurrentHost(areaSlug);
  if (!result) notFound();
  const host = (await headers()).get('host')?.replace(/:\d+$/, '').toLowerCase();
  if (process.env.NODE_ENV === 'production' && !result.site.preview && host !== result.site.primary_hostname) redirect(`https://${result.site.primary_hostname}/areas/${areaSlug}`);
  const work = result.area.purpose === 'both' ? 'collection and delivery' : result.area.purpose;
  return <main className="mva-site mva-info-page" data-palette={result.site.brand_palette}>
    <header className="mva-nav"><Link className="mva-wordmark" href="/"><span>{result.site.name.toUpperCase()}</span><small>{result.site.service_area_label || 'LOCAL & LONG DISTANCE'}</small></Link><Link className="mva-button mva-button-blue" href="/quote">Get a quote →</Link></header>
    <section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">{result.site.name} · {result.site.service_area_label || 'Transport services'}</p><h1>Moving services in {result.area.name}</h1><p>Configured {work} coverage is available for {result.area.name}. We check both journey postcodes when you request a quotation, then the provider reviews vehicle suitability and final availability.</p></div></section>
    <section className="mva-section"><div className="mva-wrap mva-info-content"><article><span>01</span><p>Share your collection and delivery postcodes to check the provider’s configured coverage for this service area.</p></article><article><span>02</span><p>Your inventory, access details, vehicle suitability and schedule are checked through the provider’s existing quotation and operations workflow.</p></article><div className="mva-info-actions"><Link className="mva-button mva-button-blue" href={`/quote?provider=${encodeURIComponent(result.site.organisation_id)}`}>Request a quotation →</Link><Link className="mva-button mva-button-lime" href="/areas">All configured areas</Link></div></div></section>
    <footer className="mva-footer"><div className="mva-wrap mva-footer-bottom"><Link href="/">{result.site.name.toUpperCase()}</Link><span>{result.site.tagline || 'Moving sorted. No faff.'}</span></div></footer>
  </main>;
}

import Link from 'next/link';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import type { Metadata } from 'next';
import { resolvePublicWebsite } from '@/lib/website';

function slug(value: string): string { return value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }

async function serviceForCurrentHost(serviceSlug: string) {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) return null;
  const service = site.services.find(item => slug(item.name) === serviceSlug);
  return service ? { site, service } : null;
}

export async function generateMetadata({ params }: { params: Promise<{ service: string }> }): Promise<Metadata> {
  const { service: serviceSlug } = await params;
  const result = await serviceForCurrentHost(serviceSlug);
  if (!result) return { title: 'Service not found', robots: { index: false, follow: false } };
  const title = result.service.title || result.service.name;
  const description = result.service.description || `Request a quotation for ${title} from ${result.site.name}.`;
  const base = process.env.NODE_ENV === 'production' && !result.site.preview ? `https://${result.site.primary_hostname}` : undefined;
  return { title: `${title} | ${result.site.name}`, description,
    robots: result.site.preview ? { index: false, follow: false } : undefined,
    ...(base ? { metadataBase: new URL(base), alternates: { canonical: `/services/${serviceSlug}` }, openGraph: { title, description, url: `/services/${serviceSlug}`, type: 'website' } } : {}) };
}

export default async function ServicePage({ params }: { params: Promise<{ service: string }> }) {
  const { service: serviceSlug } = await params;
  const result = await serviceForCurrentHost(serviceSlug);
  if (!result) notFound();
  const host = (await headers()).get('host')?.replace(/:\d+$/, '').toLowerCase();
  if (process.env.NODE_ENV === 'production' && !result.site.preview && host !== result.site.primary_hostname) redirect(`https://${result.site.primary_hostname}/services/${serviceSlug}`);
  return <main className="mva-site mva-info-page" data-palette={result.site.brand_palette}>
    <header className="mva-nav"><Link className="mva-wordmark" href="/"><span>{result.site.name.toUpperCase()}</span><small>{result.site.service_area_label || 'LOCAL & LONG DISTANCE'}</small></Link><Link className="mva-button mva-button-blue" href="/quote">Get a quote →</Link></header>
    <section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">{result.site.name} · {result.site.service_area_label || 'Transport services'}</p><h1>{result.service.title || result.service.name}</h1><p>{result.service.description || 'Tell us the route, inventory and access details. The transport provider will review them and prepare an appropriate quotation.'}</p></div></section>
    <section className="mva-section"><div className="mva-wrap mva-info-content"><article><span>01</span><p>Vehicle suitability, route and price are assessed through the provider’s operational and quotation workflows.</p></article><article><span>02</span><p>A quotation request is not a booking. The provider confirms the booking and collection schedule separately.</p></article><div className="mva-info-actions"><Link className="mva-button mva-button-blue" href={`/quote?provider=${encodeURIComponent(result.site.organisation_id)}`}>Request this service →</Link><Link className="mva-button mva-button-lime" href="/services">All services</Link></div></div></section>
    <footer className="mva-footer"><div className="mva-wrap mva-footer-bottom"><Link href="/">{result.site.name.toUpperCase()}</Link><span>{result.site.tagline || 'Moving sorted. No faff.'}</span></div></footer>
  </main>;
}

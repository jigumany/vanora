import Link from 'next/link';
import { PublicSiteHeader } from '@/components/public-site-header';
import { PublicSiteFooter } from '@/components/public-site-footer';
import { PublicServiceQuoteButton } from '@/components/public-service-grid';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import type { Metadata } from 'next';
import { resolvePublicWebsite } from '@/lib/website';
import { PublicModalProvider } from '@/components/public-modal-provider';

function slug(value: string): string {
  return value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

const researchedAreas: Record<string, { name: string; context: string }> = {
  preston: { name: 'Preston', context: 'Preston is the central city in Central Lancashire, with the River Ribble along its southern side. Share the exact collection and delivery postcodes so the route can be checked for your move.' },
  'preston-local-radius': { name: 'Preston', context: 'Preston is the central city in Central Lancashire, with the River Ribble along its southern side. Share the exact collection and delivery postcodes so the route can be checked for your move.' },
  fulwood: { name: 'Fulwood', context: 'Fulwood is a northern Preston suburb. For furniture or household moves, include the property access, parking and item details at both ends of the journey.' },
  penwortham: { name: 'Penwortham', context: 'Penwortham forms part of the South Ribble urban area south of the River Ribble. Add both postcodes and your move details so the provider can review the route.' },
  'bamber-bridge': { name: 'Bamber Bridge', context: 'Bamber Bridge is part of the connected South Ribble urban area south of the River Ribble. Share both postcodes, item dimensions and any access constraints for a route and capacity check.' },
  'lostock-hall': { name: 'Lostock Hall', context: 'Lostock Hall sits within the South Ribble urban area south of Preston. Provide the collection and delivery postcodes to check the specific journey.' },
  leyland: { name: 'Leyland', context: 'Leyland is a key service centre south of Preston. Include the route, item list and access details so the provider can decide whether the journey and available vehicle are suitable.' },
  chorley: { name: 'Chorley', context: 'Chorley is a key service centre south of Preston within Central Lancashire. A request can be reviewed against the exact route, inventory and available schedule.' },
  blackburn: { name: 'Blackburn', context: 'Blackburn lies east of Preston. For a cross-county journey, provide both postcodes and the full item and access details; coverage and availability need provider confirmation.' },
  blackpool: { name: 'Blackpool', context: 'Blackpool is on the Lancashire coast west of Preston. Share both postcodes and the preferred date so the provider can assess the longer route and current capacity.' },
  lancaster: { name: 'Lancaster', context: 'Lancaster lies north of Preston. Tell us the postcodes, items and access arrangements so the provider can review the distance and availability before quoting.' },
  'pr-outward-coverage': { name: 'PR postcode areas', context: 'PR postcodes cover places across Preston and South Ribble. A postcode district alone does not confirm service: enter both full postcodes for a route-specific coverage check.' },
};

async function areaForCurrentHost(areaSlug: string) {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) return null;
  const configuredArea = site.areas.find(item => slug(item.name) === areaSlug);
  const researchedArea = researchedAreas[areaSlug];
  if (!configuredArea && !researchedArea) return null;
  return { site, area: configuredArea, researchedArea };
}

export async function generateMetadata({ params }: { params: Promise<{ area: string }> }): Promise<Metadata> {
  const { area: areaSlug } = await params;
  const result = await areaForCurrentHost(areaSlug);
  if (!result) return { title: 'Service area not found', robots: { index: false, follow: false } };
  const areaName = result.researchedArea?.name ?? result.area!.name;
  const title = `Man with a van in ${areaName} | Preston & Lancashire`;
  const description = `${result.researchedArea?.context ?? `Request transport in ${areaName}.`} Coverage, vehicle suitability and availability are confirmed for each route.`;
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
  const areaName = result.researchedArea?.name ?? result.area!.name;
  const work = result.area ? (result.area.purpose === 'both' ? 'collection and delivery' : result.area.purpose) : 'quotation requests';
  const context = result.researchedArea?.context ?? `Share your move details for ${areaName} so the provider can review the route.`;
  return <PublicModalProvider hostname={result.site.hostname} providerId={result.site.organisation_id} businessName={result.site.name} contactPhone={result.site.contact_phone} whatsappPhone={result.site.whatsapp_phone}><main className="mva-site mva-info-page" data-palette={result.site.brand_palette}>
    <PublicSiteHeader siteName={result.site.name} serviceAreaLabel={result.site.service_area_label || "LOCAL & LONG DISTANCE"} hostname={result.site.hostname}/>
    <section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">Preston · Lancashire moving routes</p><h1>Man with a van in {areaName}</h1><p>{context}</p></div></section>
    <section className="mva-section"><div className="mva-wrap mva-info-content"><article><span>01</span><p><strong>Local route</strong> · {result.area ? `The provider has configured ${work} coverage for this named area.` : 'This location is nearby, but it is not itself a configured coverage promise.'} Enter both full postcodes to check the actual journey.</p></article><article><span>02</span><p><strong>Plan the move</strong> · List the items and approximate dimensions, preferred date, floors, lift availability and parking or loading restrictions at collection and delivery.</p></article><article><span>03</span><p><strong>Provider confirmation</strong> · The provider reviews route coverage, vehicle capacity and schedule before issuing a quotation. A request is not a confirmed booking.</p></article><div className="mva-info-actions"><PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={result.site.organisation_id} hostname={result.site.hostname}>Request a quotation →</PublicServiceQuoteButton><Link className="mva-button mva-button-lime" href="/areas">All areas</Link></div></div></section>
    <PublicSiteFooter siteName={result.site.name} serviceAreaLabel={result.site.service_area_label || "LOCAL & LONG DISTANCE"} tagline={result.site.tagline} contactEmail={result.site.contact_email} contactPhone={result.site.contact_phone} providerId={result.site.organisation_id} hostname={result.site.hostname} hasPrivacy={Boolean(result.site.privacy_content)} hasTerms={Boolean(result.site.terms_content)}/>
  </main></PublicModalProvider>;
}

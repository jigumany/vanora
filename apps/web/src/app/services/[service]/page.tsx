import Link from 'next/link';
import { PublicSiteHeader } from '@/components/public-site-header';
import { PublicSiteFooter } from '@/components/public-site-footer';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import type { Metadata } from 'next';
import { normalizePublicHostname, resolvePublicWebsite } from '@/lib/website';
import { PublicServiceQuoteButton } from '@/components/public-service-grid';
import { PublicModalProvider } from '@/components/public-modal-provider';

function slug(value: string): string { return value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }

const serviceCopy: Record<string, { title: string; intro: string; planning: string; suitability: string }> = {
  'man-with-a-van': { title: 'Man with a van in Preston', intro: 'Request transport for furniture, household items or a smaller move in Preston and Lancashire. Share both postcodes, what needs moving and the property access details so the provider can review the job.', planning: 'Include the preferred date, item list and any stairs, lift or parking restrictions at collection and delivery.', suitability: 'Vehicle capacity, coverage and availability are checked against your actual move before a quotation is confirmed.' },
  'single-item-delivery': { title: 'Single-item delivery in Preston', intro: 'Arrange a quotation to move one piece of furniture, an appliance or another bulky item between addresses in Preston and Lancashire.', planning: 'Enter both postcodes and the item. No measurements are needed; photos can help explain unusual size or access.', suitability: 'The provider checks the item and route against the available vehicle before confirming whether the delivery can be completed.' },
  'furniture-delivery': { title: 'Furniture delivery in Preston', intro: 'Request a furniture collection and delivery quotation for a sofa, bed, table or other household item in Preston and Lancashire.', planning: 'Choose the furniture item and quantity; no measurements are needed. Add any stairs, narrow access or parking restrictions at both addresses.', suitability: 'The provider reviews handling and vehicle fit from the details you send. Assembly or extra services should be agreed directly before booking.' },
  'appliance-delivery': { title: 'Appliance delivery in Preston', intro: 'Ask about transporting a household appliance between addresses in Preston and Lancashire. Share the appliance type so the provider can assess the job.', planning: 'Mention whether the appliance is disconnected, plus steps, stairs, lift or access limits at both addresses. No measurements are required.', suitability: 'The provider confirms that the vehicle and handling arrangements are suitable before issuing a quotation.' },
  'multi-item-delivery': { title: 'Multi-item delivery in Preston', intro: 'Request a quotation for several furniture pieces, appliances or boxed items moving between Preston and Lancashire addresses.', planning: 'List the main items and quantities, and describe access and parking at each address. You do not need to provide measurements.', suitability: 'The full inventory helps the provider check vehicle capacity, route and availability for the requested move.' },
  'small-house-removals': { title: 'Small house removals in Preston', intro: 'Ask for a quotation for a smaller household move in Preston and Lancashire. The provider reviews your inventory and journey before confirming what can be moved.', planning: 'List the larger items and boxes, give both postcodes and note stairs, lift access, parking and any items needing special handling.', suitability: 'A room count alone may not show the full load. The provider confirms vehicle suitability and availability from the move details.' },
  'flat-removals': { title: 'Flat removals in Preston', intro: 'Plan a flat move with a quotation request covering your route, belongings and access at both properties in Preston and Lancashire.', planning: 'Include floor numbers, lift availability, parking or loading restrictions and the larger items in your inventory. No measurements are required.', suitability: 'The provider reviews access and load size together before confirming whether the move fits the available vehicle and schedule.' },
  'student-removals': { title: 'Student removals in Preston', intro: 'Request help planning a student move between accommodation, home or storage in Preston and Lancashire.', planning: 'Share the postcodes, preferred date, main items and any residence access or loading rules. Add notes about stairs, lifts and parking.', suitability: 'The provider confirms the route, vehicle fit and date with you before a booking is agreed.' },
  'house-removals': { title: 'House removals in Preston', intro: 'Plan a household move in Preston with a quotation based on your route, item list and property access at both addresses.', planning: 'List larger furniture and appliances, box quantities, floor numbers, lift access, parking and any restricted loading times.', suitability: 'A home move is reviewed against its actual inventory and route. Vehicle and schedule suitability must be confirmed by the provider.' },
  'marketplace-collections': { title: 'Marketplace collections in Preston', intro: 'Plan collection and delivery of a furniture or household purchase. Confirm the seller’s collection window and provide item and access details.', planning: 'Include the seller’s postcode, your delivery postcode, the main item and collection availability and access at both addresses. Measurements are not required for an estimate.', suitability: 'The provider checks the route and vehicle fit before confirming the collection.' },
  'marketplace-collection': { title: 'Marketplace collection in Preston', intro: 'Ask for a collection and delivery quotation for a furniture or household item bought through a marketplace in Preston and Lancashire.', planning: 'Check the seller’s collection window and provide both postcodes, the item and access details. Measurements are not required.', suitability: 'The provider reviews the item and both locations before confirming whether the collection can be arranged.' },
  'store-collection': { title: 'Store collection and delivery in Preston', intro: 'Request a quotation to collect a bulky purchase from a store and deliver it to an address in Preston or Lancashire.', planning: 'Provide the store location, delivery postcode, item type and any collection reference or time window the store has given you. Measurements are not required for an estimate.', suitability: 'Collection availability, vehicle fit and any store-specific handover requirements must be confirmed before booking.' },
  'office-relocations': { title: 'Office relocation quotations in Preston', intro: 'Share the route, equipment and access details for an office move in Preston and Lancashire so the provider can assess the work.', planning: 'List furniture, boxed contents and equipment, and note stairs, lifts, loading access, parking and any time restrictions.', suitability: 'The provider reviews the scope and available capacity before confirming whether the requested relocation can be quoted.' },
  'same-day-delivery': { title: 'Same-day delivery requests in Preston', intro: 'Send the item, route and timing details for a same-day delivery request in Preston and Lancashire.', planning: 'Include both postcodes, the item and access details, and the latest acceptable collection and delivery times. Measurements are optional.', suitability: 'Same-day service is subject to the provider confirming capacity, route and availability. A request is not a confirmed booking.' },
  'business-delivery': { title: 'Business delivery quotations in Preston', intro: 'Request a quotation for a business delivery in Preston and Lancashire, including the items, route and required delivery window.', planning: 'Share the item types and quantities, collection and delivery postcodes, site access instructions and any time restrictions. Measurements are optional.', suitability: 'The provider checks the delivery against available vehicle capacity and schedule before confirming the work.' },
  'small-part-load-removals': { title: 'Small and part-load removals in Preston', intro: 'Ask for a quotation for a smaller move or part load between addresses in Preston and Lancashire.', planning: 'List the main furniture and boxes, give both postcodes and note any stairs, lift, parking or access constraints.', suitability: 'The provider uses the complete inventory and route to assess whether the available vehicle and schedule are suitable.' },
};

async function serviceForCurrentHost(serviceSlug: string) {
  const requestHeaders = await headers();
  const hostname = normalizePublicHostname((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  const site = await resolvePublicWebsite(hostname);
  if (!site) return null;
  const configured = site.services.find(item => slug(item.name) === serviceSlug);
  if (!configured) return null;
  const service = { id: configured.id, name: configured.name, title: configured.title || configured.name, description: configured.description };
  return { site, service };
}

export async function generateMetadata({ params }: { params: Promise<{ service: string }> }): Promise<Metadata> {
  const { service: serviceSlug } = await params;
  const result = await serviceForCurrentHost(serviceSlug);
  if (!result) return { title: 'Service not found', robots: { index: false, follow: false } };
  const copy = serviceCopy[serviceSlug] ?? { title: `${result.service.name} in Preston`, intro: `Get an estimate for ${result.service.name.toLowerCase()} in Preston and Lancashire. Share both postcodes, the items and access details.`, planning: 'Include the preferred date, main items and any stairs, lift or parking restrictions. Measurements are optional.', suitability: 'Eligible moves can receive a non-binding estimate. The provider validates route, vehicle fit and availability before confirming a booking.' };
  const title = copy.title;
  const description = copy.intro;
  const base = process.env.NODE_ENV === 'production' && !result.site.preview ? `https://${result.site.primary_hostname}` : undefined;
  const socialImage = result.site.media.find(media => media.kind === 'hero')?.url;
  return { title: `${title} | ${result.site.name}`, description,
    robots: result.site.preview ? { index: false, follow: false } : undefined,
    ...(base ? { metadataBase: new URL(base), alternates: { canonical: `/services/${serviceSlug}` }, openGraph: { title, description, url: `/services/${serviceSlug}`, type: 'website', ...(socialImage ? { images: [socialImage] } : {}) } } : {}) };
}

export default async function ServicePage({ params }: { params: Promise<{ service: string }> }) {
  const { service: serviceSlug } = await params;
  const result = await serviceForCurrentHost(serviceSlug);
  if (!result) notFound();
  const host = (await headers()).get('host')?.replace(/:\d+$/, '').toLowerCase();
  if (process.env.NODE_ENV === 'production' && !result.site.preview && host !== result.site.primary_hostname) redirect(`https://${result.site.primary_hostname}/services/${serviceSlug}`);
  const copy = serviceCopy[serviceSlug] ?? { title: `${result.service.name} in Preston`, intro: `Request a quotation for ${result.service.name.toLowerCase()} in Preston and Lancashire. Share both postcodes, the items and access details so the provider can assess the move.`, planning: 'Include the preferred date, main items and any stairs, lift or parking restrictions. Measurements are optional.', suitability: 'An estimate is non-binding. The provider validates route, vehicle fit and availability before confirming a booking.' };
  return <PublicModalProvider hostname={result.site.hostname} providerId={result.site.organisation_id} businessName={result.site.name} contactPhone={result.site.contact_phone} whatsappPhone={result.site.whatsapp_phone}><main className="mva-site mva-info-page" data-palette={result.site.brand_palette}>
    <PublicSiteHeader siteName={result.site.name} serviceAreaLabel={result.site.service_area_label || "LOCAL & LONG DISTANCE"} hostname={result.site.hostname}/>
    <section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">{result.site.service_area_label || 'Preston & Lancashire'} · Moving services</p><h1>{copy.title}</h1><p>{copy.intro}</p></div></section>
    <section className="mva-section"><div className="mva-wrap mva-info-content"><article><span>01</span><p><strong>What to include</strong> · {copy.planning}</p></article><article><span>02</span><p><strong>Vehicle and route check</strong> · {copy.suitability}</p></article><article><span>03</span><p><strong>Quotation and booking</strong> · A quotation request is not a booking. Review the provider’s quotation and confirm the collection arrangements separately.</p></article><div className="mva-info-actions"><PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={result.site.organisation_id} hostname={result.site.hostname} serviceId={result.service.id}>Request this service →</PublicServiceQuoteButton><Link className="mva-button mva-button-lime" href="/services">All services</Link></div></div></section>
    <PublicSiteFooter siteName={result.site.name} serviceAreaLabel={result.site.service_area_label || "LOCAL & LONG DISTANCE"} tagline={result.site.tagline} contactEmail={result.site.contact_email} contactPhone={result.site.contact_phone} openingHours={result.site.opening_hours} providerId={result.site.organisation_id} hostname={result.site.hostname} hasPrivacy={Boolean(result.site.privacy_content)} hasTerms={Boolean(result.site.terms_content)} hasCancellation={Boolean(result.site.cancellation_content)}/>
  </main></PublicModalProvider>;
}

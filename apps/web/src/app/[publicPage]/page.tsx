import Image from 'next/image';
import Link from 'next/link';
import { PublicSiteHeader } from '@/components/public-site-header';
import { PublicSiteFooter } from '@/components/public-site-footer';
import { PublicServiceQuoteButton } from '@/components/public-service-grid';
import { PublicContactModal } from '@/components/public-contact-modal';
import { notFound, redirect } from 'next/navigation';
import { headers } from 'next/headers';
import { resolvePublicWebsite } from '@/lib/website';
import type { Metadata } from 'next';
import { PublicModalProvider } from '@/components/public-modal-provider';

const pages: Record<string, { title: string; intro: string; sections: string[] }> = {
  services: { title: 'Moving services', intro: 'Explore furniture collection and delivery, house removals, student moves, single-item deliveries, office removals and marketplace collections around Preston. Share the route and inventory for a provider quotation.', sections: [] },
  fleet: { title: 'Our van', intro: 'See the vehicle category published for local moves. Tell us what you need to move; measurements are not required for an estimate.', sections: [] },
  coverage: { title: 'Service coverage', intro: 'Enter your collection and delivery postcodes to check the provider’s configured coverage.', sections: ['Coverage is checked against the active service area.', 'A route requiring review will be referred to the transport provider.'] },
  areas: { title: 'Areas we serve', intro: 'Based in Preston, we help with local collections and moves across Lancashire. Coverage is checked using the exact collection and delivery postcodes for each journey.', sections: [] },
  about: { title: 'About us', intro: 'A Preston man-with-a-van service for local collections, household moves and selected journeys around Lancashire. Eligible local moves can receive an immediate non-binding estimate.', sections: ['From one bulky item to a smaller household move, start with your route and the main items.', 'Add any stairs, lift, parking or loading details that could affect the move. Item measurements are not required for an estimate.', 'An estimate is not a confirmed booking. The provider checks the move and schedule before confirming transport.'] },
  contact: { title: 'Get in touch', intro: 'Tell us about your move and we will review the details.', sections: ['For a new move, include collection and delivery postcodes, the main items and preferred date in a quotation request.', 'Provider contact details are shown when they have been confirmed for this website.'] },
  faq: { title: 'Frequently asked questions', intro: 'Answers about planning a man-with-a-van move around Preston and Lancashire.', sections: ['Can you move one item? Yes. Enter the item and route to see whether an instant estimate is available; unusual or oversized items may need an assisted quote.', 'How do I get an estimate? Enter collection and delivery postcodes, choose catalogue items or optionally add photos, then review the estimate when the move qualifies.', 'Do I need to choose a van? No. Vehicle suitability and the final schedule are checked before a booking is confirmed.', 'Are routes outside Preston covered? Enter both full postcodes. Journeys outside the configured local fixed-price limit may still be considered by arrangement.', 'Is an estimate a confirmed booking? No. An estimate is non-binding. A booking is confirmed only after the provider validates the move and availability.'] },
  privacy: { title: 'Privacy information', intro: 'Privacy information for this website.', sections: ['The provider must publish its approved privacy notice here before accepting customer information through this website.'] },
  terms: { title: 'Terms and conditions', intro: 'Terms for quotation and transport requests.', sections: ['The provider must publish its approved terms here before accepting bookings. A quotation request alone does not confirm transport.'] },
  cancellation: { title: 'Cancellation information', intro: 'Review the transport provider’s cancellation information before accepting a quotation.', sections: ['The transport provider has not added cancellation information yet.'] },
};

export function generateStaticParams() { return Object.keys(pages).map(publicPage => ({ publicPage })); }

export async function generateMetadata({ params }: { params: Promise<{ publicPage: string }> }): Promise<Metadata> {
  const { publicPage } = await params;
  const page = pages[publicPage];
  if (!page) return { title: 'Page not found', robots: { index: false, follow: false } };
  const requestHeaders = await headers();
  const site = await resolvePublicWebsite((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  if (!site) return { title: 'Website unavailable', robots: { index: false, follow: false } };
  const title = publicPage === 'about' ? 'About Man with a Van Preston' : page.title;
  const description = page.intro;
  const base = process.env.NODE_ENV === 'production' && !site.preview ? `https://${site.primary_hostname}` : undefined;
  const legalContent = publicPage === 'privacy' ? site.privacy_content : publicPage === 'terms' ? site.terms_content : site.cancellation_content;
  return { title: `${title} | ${site.name}`, description, robots: site.preview || ['privacy','terms','cancellation'].includes(publicPage) && !legalContent ? { index: false, follow: false } : undefined,
    ...(base ? { metadataBase: new URL(base), alternates: { canonical: `/${publicPage}` }, openGraph: { title, description, url: `/${publicPage}`, type: 'website' } } : {}) };
}

export default async function PublicInfoPage({ params }: { params: Promise<{ publicPage: string }> }) {
  const { publicPage } = await params;
  const page = pages[publicPage];
  if (!page) notFound();
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) notFound();
  if (publicPage === 'contact') redirect('/?contact=1');
  if (process.env.NODE_ENV === 'production' && !site.preview && hostname !== site.primary_hostname) redirect(`https://${site.primary_hostname}/${publicPage}`);
  const legalCopy = publicPage === 'privacy' ? site.privacy_content : publicPage === 'terms' ? site.terms_content : publicPage === 'cancellation' ? site.cancellation_content : null;
  const aboutCopy = publicPage === 'about' ? site.about_content : null;
  const sections = legalCopy ? [legalCopy] : aboutCopy ? [aboutCopy] : page.sections;
  const title = publicPage === 'about' ? 'About Man with a Van Preston' : page.title;
  const usePalette = site.brand_palette;
  const description = site.supporting_text || page.intro;
  const fleetMedia = site.media.filter(media => media.kind === 'fleet');
  return <PublicModalProvider hostname={site.hostname} providerId={site.organisation_id} businessName={site.name} contactPhone={site.contact_phone} whatsappPhone={site.whatsapp_phone}><main className="mva-site mva-info-page" data-palette={usePalette}><PublicSiteHeader siteName={site.name} serviceAreaLabel={site.service_area_label || "LOCAL & LONG DISTANCE"} hostname={site.hostname}/><section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">Man with a Van · {site.service_area_label || 'Preston and Lancashire'}</p><h1>{title}</h1><p>{description}</p></div></section><section className="mva-section"><div className="mva-wrap mva-info-content">{publicPage === 'services' && site.services.map((service,index)=><article key={service.id}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{service.title || service.name}</strong>{service.description ? ` · ${service.description}` : ''} <Link href={`/services/${encodeURIComponent(service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Details and quotation →</Link></p></article>)}{publicPage === 'fleet' && (site.preview ? site.fleet.slice(0,1) : site.fleet).map((vehicle,index)=>{const photo=fleetMedia.find(media=>media.title.trim().toLowerCase()===vehicle.name.trim().toLowerCase())??fleetMedia[index];return <article key={vehicle.id} className="mva-info-fleet-card"><span>{String(index+1).padStart(2,'0')}</span>{photo&&<Image src={photo.url} alt={photo.alt_text} width={photo.width_px} height={photo.height_px} unoptimized/>}<p><strong>{site.preview ? 'Our van' : vehicle.name}</strong>{!site.preview && vehicle.capacity_label ? ` · ${vehicle.capacity_label}` : ''} · {site.preview ? 'Share your route and items so the provider can confirm whether this vehicle is suitable.' : vehicle.capacity_label ? vehicle.description : 'Vehicle suitability is checked against your items, route and access details.'} {!site.preview && vehicle.equipment.length ? `Equipment: ${vehicle.equipment.join(', ')}.` : ''}</p></article>})}{publicPage === 'areas' && site.areas.map((area,index)=><article key={`${area.name}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{area.name}</strong> · {area.purpose === 'both' ? 'Collection and delivery' : `${area.purpose} only`} · <Link href={`/areas/${encodeURIComponent(area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Area details →</Link></p></article>)}{publicPage === 'areas' && site.areas.length === 0 && <p>Enter both postcodes in a quotation request to check the route with the provider.</p>}{publicPage !== 'services' && publicPage !== 'fleet' && publicPage !== 'areas' && sections.map((section,index)=><article key={`${section.slice(0,40)}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p>{section}</p></article>)}{publicPage === 'fleet' && site.fleet.length === 0 && <div><p>Our van is checked against the items and access details you share.</p>{fleetMedia.map(photo=><Image key={photo.id} src={photo.url} alt={photo.alt_text} width={photo.width_px} height={photo.height_px} unoptimized className="mva-info-fleet-photo"/>)}</div>}{publicPage === 'services' && site.services.length === 0 && <p>Services will appear when enabled and selected for public presentation by this transport provider.</p>}<div className="mva-info-actions"><PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={site.organisation_id} hostname={site.hostname}>Start a quote →</PublicServiceQuoteButton></div></div></section><PublicSiteFooter siteName={site.name} serviceAreaLabel={site.service_area_label || "LOCAL & LONG DISTANCE"} tagline={site.tagline} contactEmail={site.contact_email} contactPhone={site.contact_phone} openingHours={site.opening_hours} providerId={site.organisation_id} hostname={site.hostname} hasPrivacy={Boolean(site.privacy_content)} hasTerms={Boolean(site.terms_content)} hasCancellation={Boolean(site.cancellation_content)}/><div className="mva-mobile-bar"><PublicContactModal hostname={site.hostname} className="mva-mobile-contact-trigger"/><PublicServiceQuoteButton className="mva-mobile-quote-trigger" providerId={site.organisation_id} hostname={site.hostname}>Get a quote</PublicServiceQuoteButton></div></main></PublicModalProvider>;
}

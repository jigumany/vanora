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
  fleet: { title: 'Our van', intro: 'One vehicle is available for the launch. Share item dimensions, route and access details so the provider can check whether the available vehicle suits your move.', sections: [] },
  coverage: { title: 'Service coverage', intro: 'Enter your collection and delivery postcodes to check the provider’s configured coverage.', sections: ['Coverage is checked against the active service area.', 'A route requiring review will be referred to the transport provider.'] },
  areas: { title: 'Configured service areas', intro: 'Transport coverage configured by the provider.', sections: [] },
  about: { title: 'About us', intro: 'A Preston man-with-a-van service for local collections, household moves and selected journeys around Lancashire. Each request is reviewed against the postcodes, items, property access and vehicle availability.', sections: ['From one bulky item to a smaller household move, the quotation starts with your actual route and inventory.', 'Share stairs, lift, parking and loading details at collection and delivery so the provider can review the work before confirming a quotation.', 'A quotation request is not a confirmed booking. The provider confirms scope and schedule with you.'] },
  contact: { title: 'Get in touch', intro: 'Tell us about your move and we will review the details.', sections: ['For a new move, include collection and delivery postcodes, the main items and preferred date in a quotation request.', 'Provider contact details are shown when they have been confirmed for this website.'] },
  faq: { title: 'Frequently asked questions', intro: 'Answers about planning a man-with-a-van move around Preston and Lancashire.', sections: ['Can you move one item? Yes. Describe its dimensions and access at both addresses so the provider can assess the job.', 'How do I get a quote? Enter collection and delivery postcodes, add your items and access details, then submit the request for provider review.', 'Do I need to choose a van? No. The provider checks the available vehicle against your inventory and route.', 'Are routes outside Preston covered? Enter both full postcodes. The provider must confirm coverage and availability for that journey.', 'Is a quotation request a booking? No. A booking is only confirmed after the provider agrees the details and collection schedule.'] },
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
  return <PublicModalProvider hostname={site.hostname} providerId={site.organisation_id} businessName={site.name} contactPhone={site.contact_phone} whatsappPhone={site.whatsapp_phone}><main className="mva-site mva-info-page" data-palette={usePalette}><PublicSiteHeader siteName={site.name} serviceAreaLabel={site.service_area_label || "LOCAL & LONG DISTANCE"} hostname={site.hostname}/><section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">Man with a Van · {site.service_area_label || 'Preston and Lancashire'}</p><h1>{title}</h1><p>{publicPage === 'about' && site.about_content ? site.about_content : description}</p></div></section><section className="mva-section"><div className="mva-wrap mva-info-content">{publicPage === 'services' && site.services.map((service,index)=><article key={service.id}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{service.title || service.name}</strong>{service.description ? ` · ${service.description}` : ''} <Link href={`/services/${encodeURIComponent(service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Details and quotation →</Link></p></article>)}{publicPage === 'fleet' && (site.preview ? site.fleet.slice(0,1) : site.fleet).map((vehicle,index)=><article key={vehicle.id}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{site.preview ? 'Our van' : vehicle.name}</strong>{!site.preview && vehicle.capacity_label ? ` · ${vehicle.capacity_label}` : ''} · {site.preview ? 'Share your route and items so the provider can confirm whether this vehicle is suitable.' : vehicle.description} {!site.preview && vehicle.equipment.length ? `Equipment: ${vehicle.equipment.join(', ')}.` : ''}</p></article>)}{publicPage === 'areas' && site.areas.map((area,index)=><article key={`${area.name}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{area.name}</strong> · {area.purpose === 'both' ? 'Collection and delivery' : `${area.purpose} only`} · <Link href={`/areas/${encodeURIComponent(area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Area details →</Link></p></article>)}{publicPage === 'areas' && site.areas.length === 0 && <p>Enter both postcodes in a quotation request to check the route with the provider.</p>}{publicPage !== 'services' && publicPage !== 'fleet' && publicPage !== 'areas' && sections.map((section,index)=><article key={`${section.slice(0,40)}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p>{section}</p></article>)}{publicPage === 'fleet' && site.fleet.length === 0 && <p>Vehicle details will appear after the provider confirms the information for publication.</p>}{publicPage === 'services' && site.services.length === 0 && <p>Services will appear when enabled and selected for public presentation by this transport provider.</p>}<div className="mva-info-actions"><PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={site.organisation_id} hostname={site.hostname}>Start a quote →</PublicServiceQuoteButton></div></div></section><PublicSiteFooter siteName={site.name} serviceAreaLabel={site.service_area_label || "LOCAL & LONG DISTANCE"} tagline={site.tagline} contactEmail={site.contact_email} contactPhone={site.contact_phone} providerId={site.organisation_id} hostname={site.hostname} hasPrivacy={Boolean(site.privacy_content)} hasTerms={Boolean(site.terms_content)}/><div className="mva-mobile-bar"><PublicContactModal hostname={site.hostname} className="mva-mobile-contact-trigger"/><PublicServiceQuoteButton className="mva-mobile-quote-trigger" providerId={site.organisation_id} hostname={site.hostname}>Get a quote</PublicServiceQuoteButton></div></main></PublicModalProvider>;
}

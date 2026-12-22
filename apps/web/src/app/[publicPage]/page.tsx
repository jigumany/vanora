import Link from 'next/link';
import { notFound, redirect } from 'next/navigation';
import { headers } from 'next/headers';
import { resolvePublicWebsite } from '@/lib/website';
import type { Metadata } from 'next';

const pages: Record<string, { title: string; intro: string; sections: string[] }> = {
  services: { title: 'Moving services', intro: 'Tell us what you need moved and the provider will review your route, inventory and access requirements.', sections: [] },
  fleet: { title: 'The fleet', intro: 'Your confirmed inventory and access details inform vehicle suitability. The provider confirms the vehicle for each booking.', sections: [] },
  coverage: { title: 'Service coverage', intro: 'Enter your collection and delivery postcodes to check the provider’s configured coverage.', sections: ['Coverage is checked against the active service area.', 'A route requiring review will be referred to the transport provider.'] },
  areas: { title: 'Configured service areas', intro: 'Transport coverage configured by the provider.', sections: [] },
  about: { title: 'About us', intro: 'Company information', sections: ['Business profile and company information are awaiting confirmation by the website administrator.'] },
  contact: { title: 'Get in touch', intro: 'Start a quotation request or sign in to review an existing move.', sections: ['The business telephone, WhatsApp and email contact details are awaiting configuration.'] },
  faq: { title: 'Frequently asked questions', intro: 'A few useful things to know before you request a quote.', sections: ['A booking remains pending until the transport provider confirms it.', 'The provider reviews route, inventory, access and vehicle suitability.', 'AI inventory suggestions are advisory and must be checked by you.'] },
  privacy: { title: 'Privacy information', intro: 'Draft page — publication is blocked until the business administrator supplies and approves the company privacy information.', sections: ['This page is not legal advice and does not replace the company’s approved privacy notice.'] },
  terms: { title: 'Terms and conditions', intro: 'Draft page — publication is blocked until the business administrator supplies and approves the company terms.', sections: ['No transport contract is created by requesting a quotation.'] },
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
  const title = publicPage === 'about' ? `About ${site.name}` : page.title;
  const description = site.meta_description || site.supporting_text || page.intro;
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
  if (process.env.NODE_ENV === 'production' && !site.preview && hostname !== site.primary_hostname) redirect(`https://${site.primary_hostname}/${publicPage}`);
  const legalCopy = publicPage === 'privacy' ? site.privacy_content : publicPage === 'terms' ? site.terms_content : publicPage === 'cancellation' ? site.cancellation_content : null;
  const aboutCopy = publicPage === 'about' ? site.about_content : null;
  const sections = legalCopy ? [legalCopy] : aboutCopy ? [aboutCopy] : page.sections;
  const title = publicPage === 'about' ? `About ${site.name}` : page.title;
  const usePalette = site.brand_palette;
  const description = site.supporting_text || page.intro;
  return <main className="mva-site mva-info-page" data-palette={usePalette}><header className="mva-nav"><Link className="mva-wordmark" href="/"><span>{site.name.toUpperCase()}</span><small>{site.service_area_label || 'LOCAL & LONG DISTANCE'}</small></Link><Link className="mva-button mva-button-blue" href="/quote">Get a quote →</Link></header><section className="mva-info-hero"><div className="mva-wrap"><p className="mva-kicker">{site.name} · {site.service_area_label || 'Transport services'}</p><h1>{title}</h1><p>{publicPage === 'about' ? site.tagline || (site.about_content ? page.intro : description) : description}</p></div></section><section className="mva-section"><div className="mva-wrap mva-info-content">{publicPage === 'services' && site.services.map((service,index)=><article key={service.id}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{service.title || service.name}</strong>{service.description ? ` · ${service.description}` : ''} <Link href={`/services/${encodeURIComponent(service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Details and quotation →</Link></p></article>)}{publicPage === 'fleet' && site.fleet.map((vehicle,index)=><article key={vehicle.id}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{vehicle.name}</strong>{vehicle.capacity_label ? ` · ${vehicle.capacity_label}` : ''} · {vehicle.description} {vehicle.equipment.length ? `Equipment: ${vehicle.equipment.join(', ')}.` : ''}</p></article>)}{publicPage === 'areas' && site.areas.map((area,index)=><article key={`${area.name}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p><strong>{area.name}</strong> · {area.purpose === 'both' ? 'Collection and delivery' : `${area.purpose} only`} · <Link href={`/areas/${encodeURIComponent(area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))}`}>Area details →</Link></p></article>)}{publicPage === 'areas' && site.areas.length === 0 && <p>The transport provider has not published named service areas yet. Enter both postcodes in a quotation request to check configured coverage.</p>}{publicPage !== 'services' && publicPage !== 'fleet' && publicPage !== 'areas' && sections.map((section,index)=><article key={`${section.slice(0,40)}-${index}`}><span>{String(index+1).padStart(2,'0')}</span><p>{section}</p></article>)}{publicPage === 'fleet' && site.fleet.length === 0 && <p>Fleet categories will appear when this provider enables active vehicles with verified capacity for public presentation.</p>}{publicPage === 'services' && site.services.length === 0 && <p>Services will appear when enabled and selected for public presentation by this transport provider.</p>}<div className="mva-info-actions"><Link className="mva-button mva-button-blue" href="/quote">Start a quote →</Link>{publicPage==='contact'&&<Link className="mva-button mva-button-lime" href="/bookings">My account</Link>}{publicPage==='contact'&&site.contact_email&&<a className="mva-button mva-button-lime" href={`mailto:${site.contact_email}`}>Email us</a>}{publicPage==='contact'&&site.contact_phone&&<a className="mva-button mva-button-lime" href={`tel:${site.contact_phone.replace(/[^+\d]/g,'')}`}>Call us</a>}{publicPage==='contact'&&site.whatsapp_phone&&<a className="mva-button mva-button-lime" href={`https://wa.me/${site.whatsapp_phone.replace(/\D/g,'')}`} target="_blank" rel="noopener noreferrer">Open WhatsApp conversation</a>}</div></div></section><footer className="mva-footer"><div className="mva-wrap mva-footer-bottom"><Link href="/">{site.name.toUpperCase()} · {site.service_area_label || 'TRANSPORT SERVICES'}</Link><span>{site.tagline || 'Moving sorted. No faff.'}</span></div></footer><div className="mva-mobile-bar"><Link href="/contact">Contact</Link><Link href="/quote">Get a quote</Link></div></main>;
}

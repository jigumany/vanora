import Image from 'next/image';
import Link from 'next/link';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import { PublicQuoteCard } from '@/components/public-quote-card';
import { PublicSiteHeader } from '@/components/public-site-header';
import { PublicSiteFooter } from '@/components/public-site-footer';
import { PublicAvailability } from '@/components/public-availability';
import { PublicReviewsCarousel } from '@/components/public-reviews-carousel';
import { PublicServiceGrid, PublicServiceQuoteButton } from '@/components/public-service-grid';
import { PublicContactModal } from '@/components/public-contact-modal';
import { PublicModalProvider } from '@/components/public-modal-provider';
import { normalizePublicHostname, PublicWebsite, resolvePublicWebsite } from '@/lib/website';
import type { Metadata } from 'next';

export default async function Home({ searchParams }: { searchParams: Promise<{ quote?: string; contact?: string; service?: string; collection?: string; delivery?: string }> }) {
  const params = await searchParams;
  const requestHeaders = await headers();
  const hostname = normalizePublicHostname((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  const site = await resolvePublicWebsite(hostname);
  if (!site) notFound();
  if (process.env.NODE_ENV === 'production' && !site.preview && hostname !== site.primary_hostname) redirect(`https://${site.primary_hostname}/`);
  return <ManWithVanHome site={site} autoOpenQuote={params.quote === '1'} autoOpenContact={params.contact === '1'} initialServiceId={params.service} initialCollection={params.collection} initialDelivery={params.delivery}/>;
}

export async function generateMetadata(): Promise<Metadata> {
  const requestHeaders = await headers();
  const hostname = normalizePublicHostname((requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase());
  const site = await resolvePublicWebsite(hostname);
  if (!site) return { title: 'Website unavailable', robots: { index: false, follow: false } };
  const base = process.env.NODE_ENV === 'production' && !site.preview ? `https://${site.primary_hostname}` : undefined;
  const description = site.meta_description || 'Man with a Van Preston provides furniture delivery, single-item collections and small house removals across Preston and Lancashire. Request a free moving quote.';
  const publicTitle = [site.name, site.service_area_label].filter(Boolean).join(' | ');
  return { title: publicTitle, description, robots: site.preview ? { index: false, follow: false } : undefined,
    openGraph: { title: publicTitle, description, type: 'website', ...(base ? { url: base } : {}) },
    ...(base && !site.preview ? { metadataBase: new URL(base), alternates: { canonical: '/' } } : {}) };
}

function upcomingCollectionDates() {
  const londonParts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
  const london = Object.fromEntries(londonParts.map(part => [part.type, part.value]));
  const date = new Date(Date.UTC(Number(london.year), Number(london.month) - 1, Number(london.day), 12));
  return Array.from({ length: 3 }, (_, offset) => {
    const day = new Date(date);
    day.setUTCDate(day.getUTCDate() + offset);
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(day);
    const values = Object.fromEntries(parts.map(part => [part.type, part.value]));
    return {
      value: `${values.year}-${values.month}-${values.day}`,
      label: new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short' }).format(day),
    };
  });
}

function ManWithVanHome({ site, autoOpenQuote = false, autoOpenContact = false, initialServiceId, initialCollection, initialDelivery }: { site: PublicWebsite; autoOpenQuote?: boolean; autoOpenContact?: boolean; initialServiceId?: string; initialCollection?: string; initialDelivery?: string }) {
  const brandName = site.name;
  const brandArea = site.service_area_label || 'LOCAL & LONG DISTANCE';
  const tagline = site.tagline || 'Local moves. Made easy.';
  const headline = site.headline;
  const heroText = site.supporting_text || 'One sofa or a whole flat? Tell us what you need moved and we’ll help you get started.';
  const visibleServices = site.services.map(service => ({ id: service.id, name: service.name, title: service.title || service.name, description: service.description || 'Describe your move and request a provider quotation.' }));
  const publicServicePhotos = site.media.filter(media => media.kind === 'service');
  const stockServicePhotos = [
    { url: 'https://images.pexels.com/photos/7464687/pexels-photo-7464687.jpeg?auto=compress&cs=tinysrgb&w=700', alt_text: 'Illustrative stock photo of a sofa and moving boxes.' },
    { url: 'https://images.pexels.com/photos/7464232/pexels-photo-7464232.jpeg?auto=compress&cs=tinysrgb&w=700', alt_text: 'Illustrative stock photo of a mover carrying a box.' },
    { url: 'https://images.pexels.com/photos/4246184/pexels-photo-4246184.jpeg?auto=compress&cs=tinysrgb&w=700', alt_text: 'Illustrative stock photo of people packing for a home move.' },
    { url: 'https://images.pexels.com/photos/7464497/pexels-photo-7464497.jpeg?auto=compress&cs=tinysrgb&w=700', alt_text: 'Illustrative stock photo of a student packing belongings.' },
  ];
  const heroPhoto = site.media.find(media => media.kind === 'hero');
  const collectionDates = upcomingCollectionDates();
  const servicePhoto = (title: string, index: number) => publicServicePhotos.find(media => media.title.trim().toLowerCase() === title.trim().toLowerCase()) ?? publicServicePhotos[index] ?? stockServicePhotos[index];
  const homeServices = visibleServices.slice(0,4).map((service,index)=>{const photo=servicePhoto(service.title,index);return {id:service.id,title:service.title,description:service.description,number:String(index+1).padStart(2,'0'),photo,isStock:!publicServicePhotos.includes(photo as typeof publicServicePhotos[number])};});
  const businessData = JSON.stringify({ '@context': 'https://schema.org', '@type': 'Organization', name: site.name, url: `https://${site.hostname}`, ...(site.service_area_label ? { areaServed: site.service_area_label } : {}), ...(site.contact_email ? { email: site.contact_email } : {}), ...(site.contact_phone ? { telephone: site.contact_phone } : {}), ...(site.business_address ? { address: { '@type': 'PostalAddress', streetAddress: site.business_address } } : {}), ...(site.opening_hours?.length ? { openingHours: site.opening_hours } : {}), ...((site.social_links || site.google_business_profile_url) ? { sameAs: [...Object.values(site.social_links ?? {}), ...(site.google_business_profile_url ? [site.google_business_profile_url] : [])] } : {}) }).replaceAll('<', '\\u003c');
  const configuredReviews = site.reviews?.filter(review => review.status === 'published') ?? [];
  const reviews = configuredReviews.length ? configuredReviews.slice(0, 3) : [];
  // The supplied Preston fleet photographs are tenant-specific. Render that
  // approved showcase on the Preston site even before its vehicle record is
  // configured for public fleet listings; other tenants still need their own
  // explicitly published fleet data.
  const hasPrestonFleetShowcase = site.hostname === 'mva.localhost'
    || site.hostname === 'manwithavanpreston.co.uk'
    || site.name.toLowerCase().includes('man with a van');
  return <PublicModalProvider hostname={site.hostname} providerId={site.organisation_id} businessName={site.name} contactPhone={site.contact_phone} whatsappPhone={site.whatsapp_phone} autoOpenQuote={autoOpenQuote} autoOpenContact={autoOpenContact} initialServiceId={initialServiceId} initialCollection={initialCollection} initialDelivery={initialDelivery}><div className="mva-site" data-palette={site.brand_palette} id="top">
    {!site.preview && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: businessData }} />}
    <PublicSiteHeader siteName={brandName} serviceAreaLabel={brandArea} hostname={site.hostname} autoOpenContact={autoOpenContact}/>
    <main id="main-content">
    <section className="mva-hero"><div className="mva-wrap mva-hero-grid"><div className="mva-hero-copy"><p className="mva-kicker"><i/> {tagline}</p><h1 className="mva-headline">{headline ? <>{headline}<br/><em>{site.tagline || 'Moving sorted.'}</em></> : <>Moving<br/>sorted.<br/><em>No faff.</em></>}</h1><p className="mva-lead">{heroText}</p><PublicQuoteCard providerId={site.organisation_id} hostname={site.hostname} autoOpen={autoOpenQuote} initialServiceId={initialServiceId} initialCollection={initialCollection} initialDelivery={initialDelivery}/><div className="mva-trust"><span>Upfront quotations</span><span>Flexible collection</span><span>Local &amp; long distance</span></div></div><div className="mva-mascot-wrap">{heroPhoto && <Image className="mva-hero-photo" src={heroPhoto.url} alt={heroPhoto.alt_text} width={heroPhoto.width_px} height={heroPhoto.height_px} sizes="(max-width: 680px) 112px, 180px"/>}<span className="mva-spark mva-spark-one" aria-hidden="true">✦</span><span className="mva-spark mva-spark-two" aria-hidden="true">✦</span><Image className="mva-mascot" src="/man-with-a-van-mascot.webp" width={760} height={640} priority alt="Illustrated mover giving a thumbs up beside a van"/><span className="mva-mascot-caption">Your move. Our mission.</span></div></div></section>

    <div className="mva-marquee" aria-label="Moving sorted. No faff. Local moves made easy."><div className="mva-marquee-track" aria-hidden="true">{Array.from({length:4},(_,i)=><span key={i}>FLEXIBLE BOOKINGS <b>✦</b> UPFRONT QUOTATIONS <b>✦</b> LOCAL &amp; LONG DISTANCE <b>✦</b> ONE ITEM OR A WHOLE FLAT <b>✦</b> MOVING MADE EASY <b>✦</b></span>)}</div></div>

    <section className="mva-section" id="services"><div className="mva-wrap"><div className="mva-section-head"><div><p className="mva-kicker">01 / What we do</p><h2>Pick a job.<br/><em>We’ll move it.</em></h2></div><p>From a single item to a whole household. Choose the move that fits your day — we’ll handle the heavy stuff.</p></div><PublicServiceGrid services={homeServices} providerId={site.organisation_id} hostname={site.hostname}/></div></section>

    <section className="mva-fleet" id="fleet">
      <div className="mva-wrap">
        <div className="mva-section-head">
          <div><p className="mva-kicker">02 / Preston &amp; Lancashire removals</p><h2>Local moves.<br/><em>Made easy.</em></h2></div>
          <p>From single-item collection to small house removals, Man with a Van helps customers move around Preston and Lancashire.</p>
        </div>
        {site.fleet.length===0&&!hasPrestonFleetShowcase
          ? <p className="mva-empty-fleet">Explore local furniture delivery and removal services, or request a quote for your move.</p>
          : <article className="mva-fleet-card mva-fleet-showcase">
              <Image className="mva-fleet-photo" src="/man-with-a-van-fleet-redacted.png" alt="Man with a Van ready for a local removal in Preston." width={2304} height={768} sizes="(max-width: 900px) 92vw, 1240px"/>
              <div className="mva-fleet-copy">
                <span className="mva-pill">Local removals &amp; delivery</span>
                <h3>Moving help for home and business</h3>
                <p>Need furniture collected, a sofa delivered or help with a smaller house move? Man with a Van provides local collection, delivery and removal services across Preston and Lancashire.</p>
                <p>Supporting households, students and businesses, with routes across Preston, Leyland, Chorley, Blackburn, Blackpool and nearby towns. Request a free quotation and the team will review your journey and move details.</p>
                <ul className="mva-fleet-details"><li>Furniture and appliance delivery</li><li>Single-item collections and part-load moves</li><li>Small house, flat, student and office removals</li></ul>
              </div>
            </article>}
      </div>
    </section>

    <section className="mva-availability" id="availability"><div className="mva-wrap mva-availability-grid"><div><p className="mva-kicker">03 / Plan your move</p><h2>Find your<br/><em>perfect slot.</em></h2><p>Let us know the date and collection window that work for you. The team will confirm availability with your booking.</p><PublicServiceQuoteButton className="mva-button mva-button-lime" providerId={site.organisation_id} hostname={site.hostname}>Check my route <span aria-hidden="true">→</span></PublicServiceQuoteButton></div><PublicAvailability hostname={site.hostname} dates={collectionDates}/></div></section>

    <section className="mva-section" id="how"><div className="mva-wrap"><p className="mva-kicker">04 / No complicated forms</p><h2>Three steps.<br/><em>Zero faff.</em></h2><div className="mva-steps"><article><b>01</b><h3>Tell us about your move</h3><p>Share your postcodes and add photos or a short list of the items you need moved.</p></article><article><b>02</b><h3>Get your quotation</h3><p>Our team reviews your route and move details, then sends you a clear quotation to consider.</p></article><article><b>03</b><h3>Plan your move</h3><p>Once you’re happy to go ahead, agree a collection time with the team.</p></article></div><PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={site.organisation_id} hostname={site.hostname}>Start your quote <span aria-hidden="true">→</span></PublicServiceQuoteButton></div></section>

    <section className="mva-reviews" id="reviews"><div className="mva-wrap mva-review-grid"><div><p className="mva-kicker">05 / Word on the street</p><h2>Customer stories.<br/><em>From real moves.</em></h2><p>As customers share their experiences, genuine feedback will appear here.</p>{site.google_business_profile_url&&<a className="mva-text-link" href={site.google_business_profile_url} target="_blank" rel="noopener noreferrer">View our Google Business Profile <span aria-hidden="true">↗</span></a>}</div>{reviews.length > 0
      ? <PublicReviewsCarousel reviews={reviews}/>
      : <article className="mva-review-card mva-review-empty"><span className="mva-google">Customer reviews</span><h3>Real feedback, as it comes in.</h3><p>We’ll share customer reviews here once they’re collected and published.</p></article>}</div></section>

    <section className="mva-coverage" id="areas">
      <div className="mva-wrap mva-coverage-grid">
        <div>
          <p className="mva-kicker">06 / Local knowledge</p>
          <h2>Around<br/><em>your way?</em></h2>
          <p>Based in Preston, serving Lancashire and beyond.</p>
          <div className="mva-area-tags">
            {['Preston','Leyland','Chorley','Blackburn','Blackpool','Lancaster'].map((area) => <Link key={area} href={`/areas/${area.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`}>{area}</Link>)}
          </div>
        </div>
        <div>
          <article className="mva-coverage-card">
            <h3>Check your journey.</h3>
            <p>Tell us your two postcodes in the quote form. We’ll check whether your journey is covered.</p>
            <PublicServiceQuoteButton className="mva-button mva-button-blue" providerId={site.organisation_id} hostname={site.hostname}>Check my route <span aria-hidden="true">→</span></PublicServiceQuoteButton>
          </article>
        </div>
      </div>
    </section>

    <section className="mva-faq" id="faq">
      <div className="mva-wrap mva-faq-grid">
        <div>
          <p className="mva-kicker">07 / Good to know</p>
          <h2>Good<br/><em>questions.</em></h2>
          <PublicContactModal hostname={site.hostname} className="mva-button mva-button-blue">Talk to us <span aria-hidden="true">→</span></PublicContactModal>
        </div>
        <div className="mva-faq-list">
          <details><summary>Can you move just one item?</summary><p>Choose the single-item move option in your quotation request and describe the item.</p></details>
          <details><summary>How do I get a quotation?</summary><p>Share your collection and delivery postcodes, then tell us what needs moving. The team will review the details and send you a quotation.</p></details>
          <details><summary>What moving services do you offer?</summary><p>We help with furniture and appliance delivery, single-item collections, part-load moves, and smaller house, flat, student and office removals.</p></details>
          <details><summary>Can I move outside Lancashire?</summary><p>Enter both postcodes to check the provider’s configured service coverage for your journey.</p></details>
          <details><summary>Does a quote request book my move?</summary><p>No. A quote request is free and does not reserve a date. The team will discuss the quotation and collection arrangements with you.</p></details>
        </div>
      </div>
    </section>

    </main>
    <PublicSiteFooter siteName={site.name} serviceAreaLabel={brandArea} tagline={site.tagline} contactEmail={site.contact_email} contactPhone={site.contact_phone} providerId={site.organisation_id} hostname={site.hostname} hasPrivacy={Boolean(site.privacy_content)} hasTerms={Boolean(site.terms_content)}/>
    <div className="mva-mobile-bar"><PublicContactModal hostname={site.hostname} className="mva-mobile-contact-trigger"/><PublicServiceQuoteButton className="mva-mobile-quote-trigger" providerId={site.organisation_id} hostname={site.hostname}>Get a quote</PublicServiceQuoteButton></div>
  </div></PublicModalProvider>;
}

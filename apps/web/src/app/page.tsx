import Image from 'next/image';
import Link from 'next/link';
import { headers } from 'next/headers';
import { notFound, redirect } from 'next/navigation';
import { PublicQuoteCard } from '@/components/public-quote-card';
import { PublicAvailability } from '@/components/public-availability';
import { PublicWebsite, resolvePublicWebsite } from '@/lib/website';
import type { Metadata } from 'next';

export default async function Home() {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) notFound();
  if (process.env.NODE_ENV === 'production' && !site.preview && hostname !== site.primary_hostname) redirect(`https://${site.primary_hostname}/`);
  return <ManWithVanHome site={site}/>;
}

export async function generateMetadata(): Promise<Metadata> {
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site) return { title: 'Website unavailable', robots: { index: false, follow: false } };
  const base = process.env.NODE_ENV === 'production' && !site.preview ? `https://${site.primary_hostname}` : undefined;
  const description = site.meta_description || site.tagline || 'Request a transport quotation.';
  return { title: site.name, description, robots: site.preview ? { index: false, follow: false } : undefined,
    openGraph: { title: site.name, description, type: 'website', ...(base ? { url: base } : {}) },
    ...(base && !site.preview ? { metadataBase: new URL(base), alternates: { canonical: '/' } } : {}) };
}

function ManWithVanHome({ site }: { site: PublicWebsite }) {
  const publicServices = site.services.length ? site.services.slice(0, 4).map((service,index) => [service.title || service.name, service.description || 'Describe your move and request a provider quotation.', String(index+1).padStart(2,'0'), service.id, service.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')]) : [];
  const publicFleetPhotos = site.media.filter(media => media.kind === 'fleet');
  const publicServicePhotos = site.media.filter(media => media.kind === 'service');
  const serviceStockPhotos = [
    { url: 'https://images.pexels.com/photos/7464687/pexels-photo-7464687.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Movers carrying a household item during a residential move.' },
    { url: 'https://images.pexels.com/photos/7464232/pexels-photo-7464232.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Moving crew handling boxes inside a home.' },
    { url: 'https://images.pexels.com/photos/4246184/pexels-photo-4246184.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Household items being packed for a move.' },
    { url: 'https://images.pexels.com/photos/7464497/pexels-photo-7464497.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Moving team carrying boxes together.' },
  ];
  const fleetStockPhotos = [
    { url: 'https://images.pexels.com/photos/5025667/pexels-photo-5025667.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Compact delivery van outside a home.' },
    { url: 'https://images.pexels.com/photos/7464458/pexels-photo-7464458.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Moving van prepared for a residential job.' },
    { url: 'https://images.pexels.com/photos/6169028/pexels-photo-6169028.jpeg?auto=compress&cs=tinysrgb&w=900', alt_text: 'Larger box van for household moves.' },
  ];
  const heroPhoto = site.media.find(media => media.kind === 'hero');
  const logo = site.media.find(media => media.kind === 'logo');
  const servicePhoto = (title: string, index: number) => publicServicePhotos.find(media => media.title.trim().toLowerCase() === title.trim().toLowerCase()) ?? publicServicePhotos[index] ?? serviceStockPhotos[index];
  const businessData = JSON.stringify({ '@context': 'https://schema.org', '@type': 'Organization', name: site.name, url: `https://${site.hostname}`, ...(site.service_area_label ? { areaServed: site.service_area_label } : {}), ...(site.contact_email ? { email: site.contact_email } : {}), ...(site.contact_phone ? { telephone: site.contact_phone } : {}), ...(site.business_address ? { address: { '@type': 'PostalAddress', streetAddress: site.business_address } } : {}), ...(site.opening_hours?.length ? { openingHours: site.opening_hours } : {}), ...((site.social_links || site.google_business_profile_url) ? { sameAs: [...Object.values(site.social_links ?? {}), ...(site.google_business_profile_url ? [site.google_business_profile_url] : [])] } : {}) }).replaceAll('<', '\\u003c');
  const configuredReviews = site.reviews?.filter(review => review.status === 'published') ?? [];
  const reviews = configuredReviews.length ? configuredReviews.slice(0, 3) : [];
  return <main className="mva-site" data-palette={site.brand_palette} id="top">
    {!site.preview && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: businessData }} />}
    <header className="mva-nav"><Link className="mva-wordmark" href="/" aria-label={`${site.name} home`}>{logo&&<Image className="mva-business-logo" src={logo.url} alt="" width={logo.width_px} height={logo.height_px} sizes="44px"/>}<span>{site.name.toUpperCase()}</span><small>{site.service_area_label || 'LOCAL & LONG DISTANCE'}</small></Link><nav className="mva-links" aria-label="Main navigation"><a href="#services">Services</a><a href="#fleet">Our fleet</a><a href="#how">How it works</a><a href="#faq">FAQs</a><Link href="/bookings">My account</Link></nav><details className="mva-mobile-menu"><summary>Menu</summary><nav aria-label="Mobile navigation"><a href="#services">Services</a><a href="#fleet">Our fleet</a><a href="#how">How it works</a><a href="#faq">FAQs</a><Link href="/contact">Contact</Link><Link href="/bookings">My account</Link></nav></details><Link className="mva-button mva-button-lime" href="/quote">Get a quote <span aria-hidden="true">↗</span></Link></header>

    <section className="mva-hero"><div className="mva-wrap mva-hero-grid"><div className="mva-hero-copy"><p className="mva-kicker"><i/> {site.tagline || 'Local moves. Made easy.'}</p><h1>{site.headline ? <>{site.headline}<br/><em>{site.tagline || 'Moving sorted.'}</em></> : <>Moving<br/>sorted.<br/><em>No faff.</em></>}</h1><p className="mva-lead">{site.supporting_text || 'One sofa or a whole flat? Tell us what you need moved and we’ll help you get started.'}</p><PublicQuoteCard providerId={site.organisation_id} hostname={site.hostname}/><div className="mva-trust"><span>Upfront quotations</span><span>Flexible collection</span><span>Local &amp; long distance</span></div></div><div className="mva-mascot-wrap">{heroPhoto && <Image className="mva-hero-photo" src={heroPhoto.url} alt={heroPhoto.alt_text} width={heroPhoto.width_px} height={heroPhoto.height_px} sizes="(max-width: 680px) 112px, 180px"/>}<span className="mva-spark" aria-hidden="true">✦</span><Image className="mva-mascot" src="/man-with-a-van-mascot.webp" width={760} height={640} priority alt="Original Man with a Van illustrated mover giving a thumbs up beside a van"/><span className="mva-mascot-caption">YOUR LOCAL MOVING CREW</span></div></div></section>

    <div className="mva-marquee" aria-label="Moving sorted. No faff. Local moves made easy."><div className="mva-marquee-track" aria-hidden="true">{Array.from({length:4},(_,i)=><span key={i}>MOVING SORTED <b>✳</b> NO FAFF <b>✳</b> LOCAL MOVES MADE EASY <b>✳</b> {site.service_area_label?.toUpperCase() || 'YOUR LOCAL AREA'} <b>✳</b></span>)}</div></div>

    <section className="mva-section" id="services"><div className="mva-wrap"><div className="mva-section-head"><div><p className="mva-kicker">01 / Pick a job</p><h2>Pick a job.<br/><em>We’ll move it.</em></h2></div><p>From one favourite chair to a whole new chapter, start with what you need moved. We’ll work through the details together.</p></div><div className="mva-service-grid">{publicServices.map(([title,desc,num,id,slug],index)=><article className="mva-service-card" key={`${num}-${title}`}><div className="mva-card-top"><span>{num} / MOVE TYPE</span><span aria-hidden="true">↗</span></div>{servicePhoto(title,index)?<Image className="mva-card-photo" src={servicePhoto(title,index)!.url} alt={servicePhoto(title,index)!.alt_text} width={'width_px' in servicePhoto(title,index)! ? servicePhoto(title,index)!.width_px : 900} height={'height_px' in servicePhoto(title,index)! ? servicePhoto(title,index)!.height_px : 600} sizes="(max-width: 680px) 50vw, (max-width: 900px) 45vw, 260px"/>:<div className="mva-service-icon" aria-hidden="true">{num==='01'?'▱':num==='02'?'▧':num==='03'?'⌂':'▤'}</div>}<h3>{title}</h3><p>{desc}</p><Link href={id ? `/services/${encodeURIComponent(slug)}` : "/quote"} className="mva-text-link">Get a quote <span aria-hidden="true">↗</span></Link></article>)}</div></div></section>

    <section className="mva-fleet" id="fleet"><div className="mva-wrap"><div className="mva-section-head"><div><p className="mva-kicker">02 / Meet the fleet</p><h2>Room for<br/><em>your stuff.</em></h2></div><p>We’ll match a public vehicle category to your confirmed inventory and access details. Final suitability and availability are checked for each move.</p></div>{site.fleet.length===0?<p className="mva-empty-fleet">Fleet categories will appear here after the operator enables verified vehicles for public presentation.</p>:<div className="mva-fleet-grid">{site.fleet.map((vehicle,i)=>{const photo=publicFleetPhotos.find(media=>media.title.trim().toLowerCase()===vehicle.name.trim().toLowerCase());const stockPhoto=fleetStockPhotos[i%fleetStockPhotos.length];return <article className="mva-fleet-card" key={vehicle.id}>{photo?<Image className="mva-fleet-photo" src={photo.url} alt={photo.alt_text} width={photo.width_px} height={photo.height_px} sizes="(max-width: 680px) 40vw, (max-width: 900px) 33vw, 380px"/>:<Image className="mva-fleet-photo" src={stockPhoto.url} alt={stockPhoto.alt_text} width={900} height={600} sizes="(max-width: 680px) 40vw, (max-width: 900px) 33vw, 380px"/>}<div className="mva-fleet-copy"><span className="mva-pill">Illustrative capacity only</span><h3>{vehicle.name}</h3>{vehicle.capacity_label&&<p className="mva-fleet-capacity">{vehicle.capacity_label}</p>}<p>{vehicle.description}</p>{vehicle.equipment.length>0&&<p className="mva-fleet-equipment">Equipment: {vehicle.equipment.join(", ")}</p>}<Link className="mva-button mva-button-blue" href="/quote">Find my fit <span aria-hidden="true">→</span></Link></div></article>})}</div>}</div></section>

    <section className="mva-availability"><div className="mva-wrap mva-availability-grid"><div><p className="mva-kicker">03 / Your preferred day</p><h2>Moving day,<br/><em>your way.</em></h2><p>Let us know the date and collection window that work for you. The team will confirm availability with your booking.</p><Link className="mva-button mva-button-lime" href="/quote">Check my route <span aria-hidden="true">→</span></Link></div><PublicAvailability hostname={site.hostname}/></div></section>

    <section className="mva-section" id="how"><div className="mva-wrap"><p className="mva-kicker">04 / How it works</p><h2>Three steps.<br/><em>Less stress.</em></h2><div className="mva-steps"><article><b>01</b><h3>Tell us the route</h3><p>Add collection and delivery postcodes to get started.</p></article><article><b>02</b><h3>Show us the move</h3><p>Add photos or list your items. Check and confirm the inventory.</p></article><article><b>03</b><h3>Review your quote</h3><p>The transport provider reviews your details and sends a quotation.</p></article></div><Link href="/quote" className="mva-button mva-button-blue">Start your quote <span aria-hidden="true">→</span></Link></div></section>

    <section className="mva-reviews"><div className="mva-wrap mva-review-grid"><div><p className="mva-kicker">05 / Your move matters</p><h2>Good moves<br/><em>start here.</em></h2><p>{configuredReviews.length ? 'Customer feedback shared with permission and published by the transport provider.' : 'Customer feedback will appear here when the business has verified reviews and permission to share them.'}</p>{site.google_business_profile_url&&<a className="mva-text-link" href={site.google_business_profile_url} target="_blank" rel="noopener noreferrer">View the business profile <span aria-hidden="true">↗</span></a>}</div>{configuredReviews.length>0&&<div className="mva-review-cards">{reviews.map((review,index)=><article key={`${review.name}-${index}`} className="mva-review-card"><span className="mva-google">{review.source_label}</span><h3>{review.name}</h3><p>{review.text}</p></article>)}</div>}</div></section>

    <section className="mva-coverage" id="areas">
      <div className="mva-wrap mva-coverage-grid">
        <div>
          <p className="mva-kicker">06 / Local knowledge</p>
          <h2>Around<br/><em>your way?</em></h2>
          <p>{site.service_area_label ? `${site.service_area_label}.` : 'Enter your postcodes and the configured service coverage will check your journey.'} Collection and delivery coverage is checked when you request a quote.</p>
        </div>
        <div>
          <div className="mva-area-tags">
            {site.areas.length > 0
              ? site.areas.map((area) => {
                  const areaSlug = area.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
                  return <Link key={area.name} href={`/areas/${encodeURIComponent(areaSlug)}`}>{area.name}</Link>;
                })
              : site.service_area_label?.split(/[,;&]/).map((area) => area.trim()).filter(Boolean).map((area) => <span key={area}>{area}</span>)}
          </div>
          <article className="mva-coverage-card">
            <h3>Check your journey.</h3>
            <p>Your collection and delivery postcodes are checked against configured service coverage when you request a quote.</p>
            <Link className="mva-button mva-button-blue" href="/quote">Check my route <span aria-hidden="true">→</span></Link>
          </article>
        </div>
      </div>
    </section>

    <section className="mva-faq" id="faq">
      <div className="mva-wrap mva-faq-grid">
        <div>
          <p className="mva-kicker">07 / Good to know</p>
          <h2>Good<br/><em>questions.</em></h2>
          <Link className="mva-button mva-button-blue" href="/contact">Talk to us <span aria-hidden="true">→</span></Link>
        </div>
        <div className="mva-faq-list">
          <details><summary>Can you move just one item?</summary><p>Choose the single-item move option in your quotation request and describe the item.</p></details>
          <details><summary>How is my quote calculated?</summary><p>The provider reviews your inventory, route, vehicle suitability, access and labour requirements using Vanora’s quotation engine.</p></details>
          <details><summary>What if I don’t know my van size?</summary><p>You do not need to choose a vehicle. Add your items and the provider will assess vehicle suitability.</p></details>
          <details><summary>Can I move outside Lancashire?</summary><p>Enter both postcodes to check the provider’s configured service coverage for your journey.</p></details>
          <details><summary>Is my booking confirmed immediately?</summary><p>No. A booking request remains pending until the provider confirms the schedule and resources.</p></details>
        </div>
      </div>
    </section>

    <footer className="mva-footer"><div className="mva-wrap"><div className="mva-footer-grid"><div><Link className="mva-wordmark mva-wordmark-footer" href="/" aria-label={`${site.name} home`}><span>{site.name.toUpperCase()}</span><small>{site.service_area_label || 'LOCAL & LONG DISTANCE'}</small></Link><p>{site.tagline || 'Moving sorted. No faff.'}</p>{site.contact_email&&<a href={`mailto:${site.contact_email}`}>{site.contact_email}</a>}{site.contact_phone&&<a href={`tel:${site.contact_phone.replace(/[^+\d]/g,'')}`}>{site.contact_phone}</a>}{site.business_address&&<p>{site.business_address}</p>}{site.opening_hours?.map((hours,index)=><p key={`hours-${index}`}>{hours}</p>)}{site.social_links&&Object.entries(site.social_links).map(([network,url])=><a key={network} href={url} target="_blank" rel="noopener noreferrer">{network[0].toUpperCase()+network.slice(1)}</a>)}</div><div><b>Explore</b><Link href="/services">Services</Link><Link href="/fleet">Our fleet</Link><Link href="/coverage">Coverage</Link><Link href="/faq">FAQs</Link></div><div><b>Your account</b><Link href="/quote">Get a quote</Link><Link href="/login">Sign in</Link><Link href="/bookings">My bookings</Link></div><div><b>Information</b><Link href="/about">About us</Link><Link href="/contact">Contact</Link>{site.privacy_content&&<Link href="/privacy">Privacy</Link>}{site.terms_content&&<Link href="/terms">Terms</Link>}</div></div><div className="mva-footer-bottom"><span>{site.name.toUpperCase()} · {site.service_area_label || 'TRANSPORT SERVICES'}</span><span>© {new Date().getFullYear()} · {site.tagline || 'Moving sorted. No faff.'}</span></div></div></footer>
    <div className="mva-mobile-bar"><Link href="/contact" aria-label="Contact the moving company">Contact</Link><Link href="/quote">Get a quote</Link></div>
  </main>;
}

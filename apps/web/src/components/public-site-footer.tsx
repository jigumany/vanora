import Link from 'next/link';
import { PublicServiceQuoteButton } from '@/components/public-service-grid';
import { CookieSettingsTrigger } from '@/components/cookie-preferences';
import { PublicContactModal } from '@/components/public-contact-modal';

export function PublicSiteFooter({ siteName, serviceAreaLabel, tagline, contactEmail, contactPhone, openingHours, providerId, hostname, hasPrivacy = false, hasTerms = false, hasCancellation = false }: { siteName: string; serviceAreaLabel: string; tagline?: string | null; contactEmail?: string | null; contactPhone?: string | null; openingHours?: string[] | null; providerId?: string; hostname?: string; hasPrivacy?: boolean; hasTerms?: boolean; hasCancellation?: boolean }) {
  const isManWithAVanBrand = /^man with a van\b/i.test(siteName);
  const brand = isManWithAVanBrand ? 'MAN WITH A VAN' : siteName.toUpperCase();
  const area = serviceAreaLabel.toUpperCase();
  const publicTagline = tagline || 'Moving sorted. No faff.';
  const dialNumber = contactPhone?.replace(/[^+\d]/g, '') ?? '';

  return <footer className="mva-footer"><div className="mva-wrap">
    <div className="mva-footer-grid">
      <div className="mva-footer-primary"><Link className="mva-wordmark mva-wordmark-footer" href="/" aria-label={`${brand} home`}><span>{isManWithAVanBrand ? <>MAN WITH<br/>A VAN<i>.</i></> : brand}</span><small>{area}</small></Link><h2 className="mva-footer-cta">Let’s get<br/><em>moving.</em></h2>{providerId?<PublicServiceQuoteButton className="mva-button mva-button-lime" providerId={providerId} hostname={hostname}>Get my quote <span aria-hidden="true">→</span></PublicServiceQuoteButton>:<Link className="mva-button mva-button-lime" href="/quote">Get my quote <span aria-hidden="true">→</span></Link>}</div>
      <div><b>Explore</b><Link href="/services">Services</Link><Link href="/fleet">Our vans</Link><Link href="/#availability">Availability</Link><Link href="/areas">Areas we cover</Link></div>
      <div><b>Get in touch</b>{hostname && <PublicContactModal hostname={hostname} className="mva-footer-contact-button"/>}{contactPhone && <a href={`tel:${dialNumber}`}>Call {contactPhone}</a>}<Link href="/bookings">My bookings</Link>{contactEmail && <a href={`mailto:${contactEmail}`}>{contactEmail}</a>}<p>Preston, Lancashire<br/>United Kingdom</p>{hasPrivacy && <Link href="/privacy">Privacy</Link>}{hasTerms && <Link href="/terms">Terms</Link>}{hasCancellation && <Link href="/cancellation">Cancellation</Link>}</div>
      {openingHours?.length ? <div><b>Opening hours</b><ul className="mva-footer-hours">{openingHours.map((hours, index) => <li key={`${hours}-${index}`}>{hours}</li>)}</ul><small>Times shown in UK local time.</small></div> : null}
    </div>
    <div className="mva-footer-bottom"><span>{isManWithAVanBrand ? 'Man with a Van' : siteName} · Powered by Vanora</span><span>© {new Date().getFullYear()} · {publicTagline}</span><CookieSettingsTrigger/></div>
  </div></footer>;
}

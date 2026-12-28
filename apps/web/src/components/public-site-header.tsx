import Link from 'next/link';
import { PublicContactModal } from '@/components/public-contact-modal';

export function PublicSiteHeader({ siteName, serviceAreaLabel, hostname, autoOpenContact = false }: { siteName: string; serviceAreaLabel: string; hostname?: string; autoOpenContact?: boolean }) {
  const isManWithAVanBrand = /^man with a van\b/i.test(siteName);
  const brand = isManWithAVanBrand ? 'MAN WITH A VAN' : siteName.toUpperCase();
  const area = serviceAreaLabel.toUpperCase();

  return <header className="mva-nav">
    <Link className="mva-wordmark" href="/" aria-label={`${brand} home`}><span>{isManWithAVanBrand ? <>MAN WITH<br/>A VAN<i>.</i></> : brand}</span><small>{area}</small></Link>
    <nav className="mva-links" aria-label="Main navigation">
      <Link href="/#services">Services</Link><Link href="/#fleet">Our van</Link><Link href="/#availability">Availability</Link><Link href="/#reviews">Reviews</Link><Link href="/#areas">Areas</Link>
    </nav>
    <div className="mva-nav-actions">{hostname && <PublicContactModal hostname={hostname} autoOpen={autoOpenContact}/>}<Link className="mva-button mva-button-lime" href="/bookings">My bookings ↗</Link></div>
  </header>;
}

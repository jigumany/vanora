'use client';

import Image from 'next/image';
import { type ReactNode } from 'react';
import { usePublicModal } from '@/components/public-modal-provider';

type PublicServiceCard = {
  id: string;
  title: string;
  description: string;
  number: string;
  photo?: { url: string; alt_text: string; width_px?: number; height_px?: number };
  isStock: boolean;
};

export function PublicServiceGrid({ services }: { services: PublicServiceCard[]; providerId: string; hostname: string }) {
  const { openQuote } = usePublicModal();

  return <>
    <div className="mva-service-grid">
      {services.map((service) => <article className="mva-service-card" key={`${service.number}-${service.id}`}>
        <div className="mva-card-top"><span>{service.number} / MOVE TYPE</span><span aria-hidden="true">↗</span></div>
        {service.photo
          ? <Image className="mva-card-photo" src={service.photo.url} alt={service.photo.alt_text} width={service.photo.width_px ?? 900} height={service.photo.height_px ?? 600} sizes="(max-width: 680px) 50vw, (max-width: 900px) 45vw, 260px"/>
          : <div className="mva-service-icon" aria-hidden="true">{service.number==='01'?'▱':service.number==='02'?'▧':service.number==='03'?'⌂':'▤'}</div>}
        {service.isStock&&<small className="mva-photo-note">Illustrative stock photo</small>}
        <h3>{service.title}</h3><p>{service.description}</p>
        <button type="button" className="mva-text-link" onClick={()=>openQuote({ serviceId: service.id })}>Get a quote <span aria-hidden="true">↗</span></button>
      </article>)}
    </div>
  </>;
}

export function PublicServiceQuoteButton({ serviceId, className, children }: { providerId: string; hostname?: string; serviceId?: string; className: string; children: ReactNode }) {
  const { openQuote } = usePublicModal();
  return <button type="button" className={className} onClick={() => openQuote({ serviceId })}>{children}</button>;
}

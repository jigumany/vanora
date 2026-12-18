import { GuestQuoteWizard } from '@/components/phase04-workspace';
import { headers } from 'next/headers';
import { notFound } from 'next/navigation';
import { resolvePublicWebsite } from '@/lib/website';

export default async function QuotePage({ searchParams }: { searchParams: Promise<{ collection?: string; delivery?: string; provider?: string; coverage?: string }> }) {
  const params = await searchParams;
  const requestHeaders = await headers();
  const hostname = (requestHeaders.get('host') ?? '').replace(/:\d+$/, '').toLowerCase();
  const site = await resolvePublicWebsite(hostname);
  if (!site && !params.provider) return <GuestQuoteWizard initialCollection={params.collection ?? ''} initialDelivery={params.delivery ?? ''}/>;
  if (!site || (params.provider && params.provider !== site.organisation_id)) notFound();
  const coverageNotice = params.coverage === 'covered' ? 'Your postcodes match configured coverage. The route and vehicle suitability are still confirmed by the provider.'
    : params.coverage === 'outside_configured_coverage' ? 'One or both postcodes are outside configured postcode areas. You can still request a quotation; the provider will review the route.'
      : params.coverage === 'operator_confirmation_required' ? 'Radius or polygon coverage requires the provider to confirm your route.'
        : params.coverage === 'unavailable' ? 'Coverage could not be checked right now. The provider can review your route with the quotation request.' : undefined;
  return <GuestQuoteWizard providerId={site.organisation_id} initialCollection={params.collection ?? ''} initialDelivery={params.delivery ?? ''} providerName={site.name} contactPhone={site.contact_phone} whatsappPhone={site.whatsapp_phone} coverageNotice={coverageNotice}/>;
}

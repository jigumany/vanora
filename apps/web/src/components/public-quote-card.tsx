'use client';

import { FormEvent, useState } from 'react';
import { api } from '@/lib/browser-api';
import { usePublicModal } from '@/components/public-modal-provider';

function normalisePostcode(value: string) {
  const compact = value.toUpperCase().replace(/\s+/g, '');
  return `${compact.slice(0, -3)} ${compact.slice(-3)}`.trim();
}
function validPostcode(value: string) {
  return /^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i.test(value.trim());
}

export function PublicQuoteCard({ hostname, initialServiceId, initialCollection = '', initialDelivery = '' }: { providerId: string; hostname: string; autoOpen?: boolean; initialServiceId?: string; initialCollection?: string; initialDelivery?: string }) {
  const { openQuote } = usePublicModal();
  const [error, setError] = useState('');
  const [coverage, setCoverage] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    const collection = String(values.get('collection') ?? '');
    const delivery = String(values.get('delivery') ?? '');
    if (!validPostcode(collection) || !validPostcode(delivery)) { setError('Enter two valid UK postcodes to continue.'); return; }
    const normalizedCollection = normalisePostcode(collection);
    const normalizedDelivery = normalisePostcode(delivery);
    setBusy(true); setCoverage('Checking configured postcode coverage…');
    let coverageNotice = '';
    try {
      const result = await api<{ data: { coverage_status: string } }>(`/public/websites/${encodeURIComponent(hostname)}/coverage/check`, { method: 'POST', body: JSON.stringify({ collection_postcode: normalizedCollection, delivery_postcode: normalizedDelivery }) });
      coverageNotice = result.data.coverage_status === 'covered' ? 'Both postcodes are within the provider’s configured service area.' : result.data.coverage_status === 'outside_configured_coverage' ? 'One or both postcodes are outside configured areas. The provider can still review your route.' : result.data.coverage_status === 'provider_unavailable' ? 'Postcode coverage could not be checked just now. The provider can review your route.' : 'Coverage needs provider confirmation.';
      setCoverage(coverageNotice);
    } catch { coverageNotice = 'Coverage could not be checked right now. The provider can review it with your request.'; setCoverage(coverageNotice); }
    finally { setBusy(false); }
    openQuote({ collection: normalizedCollection, delivery: normalizedDelivery, serviceId: initialServiceId, coverageNotice });
  }

  return <form className="mva-quick-quote" onSubmit={event => void submit(event)} noValidate>
    <p className="mva-quick-eyebrow">FREE QUOTE · NO ACCOUNT NEEDED</p><h2>Where are we moving you?</h2><p>Two postcodes to start. Add photos or choose your items next.</p>
    <div className="mva-postcode-fields"><label>Collection postcode<input name="collection" autoComplete="postal-code" maxLength={10} defaultValue={initialCollection} placeholder="e.g. PR1 2AB" required aria-invalid={Boolean(error)} aria-describedby={error ? 'mva-postcode-error' : undefined} className={error ? 'mva-input-invalid' : undefined} onChange={() => setError('')}/></label><label>Delivery postcode<input name="delivery" autoComplete="postal-code" maxLength={10} defaultValue={initialDelivery} placeholder="e.g. BB1 1AA" required aria-invalid={Boolean(error)} aria-describedby={error ? 'mva-postcode-error' : undefined} className={error ? 'mva-input-invalid' : undefined} onChange={() => setError('')}/></label></div>
    {error && <p className="mva-form-error" id="mva-postcode-error" role="alert">{error}</p>}{coverage && <p role="status" aria-live="polite" className="mva-form-status">{coverage}</p>}
    <button className="mva-button mva-button-lime" type="submit" disabled={busy}>{busy ? 'Checking coverage…' : 'Get my quote'} <span aria-hidden="true">→</span></button><small>No payment needed to request a quote.</small>
  </form>;
}

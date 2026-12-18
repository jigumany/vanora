'use client';

import { FormEvent, useState } from 'react';
import { useRouter } from 'next/navigation';
import { api } from '@/lib/browser-api';

function normalisePostcode(value: string) {
  const compact = value.toUpperCase().replace(/\s+/g, '');
  return `${compact.slice(0, -3)} ${compact.slice(-3)}`.trim();
}

function validPostcode(value: string) {
  return /^(?:GIR\s?0AA|(?:[A-PR-UWYZ][0-9][0-9A-HJKSTUW]?|[A-PR-UWYZ][A-HK-Y][0-9][0-9ABEHMNPRVWXY]?)\s?[0-9][ABD-HJLNP-UW-Z]{2})$/i.test(value.trim());
}

export function PublicQuoteCard({ providerId, hostname }: { providerId: string; hostname: string }) {
  const router = useRouter();
  const [error, setError] = useState('');
  const [coverage, setCoverage] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    const collection = String(values.get('collection') ?? '');
    const delivery = String(values.get('delivery') ?? '');
    if (!validPostcode(collection) || !validPostcode(delivery)) {
      setError('Enter two valid UK postcodes to continue.');
      return;
    }
    const normalizedCollection = normalisePostcode(collection);
    const normalizedDelivery = normalisePostcode(delivery);
    const query = new URLSearchParams({ collection: normalizedCollection, delivery: normalizedDelivery, provider: providerId });
    let coverageStatus = 'unavailable';
    setBusy(true); setCoverage('Checking configured postcode coverage…');
    try {
      const result = await api<{ data: { coverage_status: string } }>(`/public/websites/${encodeURIComponent(hostname)}/coverage/check`, {
        method: 'POST', body: JSON.stringify({ collection_postcode: normalizedCollection, delivery_postcode: normalizedDelivery }),
      });
      coverageStatus = result.data.coverage_status;
      setCoverage(result.data.coverage_status === 'covered'
        ? 'Both postcodes match the provider’s configured postcode coverage.'
        : result.data.coverage_status === 'outside_configured_coverage'
          ? 'One or both postcodes are outside the configured postcode areas. You can still send a request; the provider will review the route.'
          : 'Postcode coverage needs provider confirmation because configured radius or polygon coverage requires a location check.');
    } catch {
      coverageStatus = 'unavailable';
      setCoverage('Coverage could not be checked right now. The provider can review it with your quotation request.');
    } finally { setBusy(false); }
    query.set('coverage', coverageStatus);
    router.push(`/quote?${query.toString()}`);
  }

  return <form className="mva-quick-quote" onSubmit={submit} noValidate>
    <p className="mva-quick-eyebrow">FREE QUOTE · NO ACCOUNT NEEDED</p>
    <h2>Where are we moving you?</h2>
    <p>Two postcodes to start. Add photos or choose your items next.</p>
    <div className="mva-postcode-fields">
      <label>Collection postcode<input name="collection" autoComplete="postal-code" maxLength={10} placeholder="e.g. PR1 2AB" required aria-describedby={error ? 'mva-postcode-error' : undefined}/></label>
      <label>Delivery postcode<input name="delivery" autoComplete="postal-code" maxLength={10} placeholder="e.g. BB1 1AA" required aria-describedby={error ? 'mva-postcode-error' : undefined}/></label>
    </div>
    {error && <p className="mva-form-error" id="mva-postcode-error" role="alert">{error}</p>}
    {coverage && <p role="status" aria-live="polite" className="mva-form-error">{coverage}</p>}
    <button className="mva-button mva-button-blue" type="submit" disabled={busy}>{busy ? 'Checking coverage…' : 'Get my quote'} <span aria-hidden="true">→</span></button>
    <small>No payment needed to request a quote.</small>
  </form>;
}

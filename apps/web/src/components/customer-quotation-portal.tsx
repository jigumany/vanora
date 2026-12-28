'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { api, downloadPrivatePdf } from '@/lib/browser-api';

type Quote = {
  id: string; reference: string; status: string; revision: number | null; type: string | null; currency: string | null;
  subtotal_minor: number | null; discount_minor: number | null; tax_minor: number | null; total_minor: number | null;
  valid_until: string | null; terms: string | null; assumptions: string[]; manual_review_reasons: string[]; can_accept: boolean;
  journey: { collection?: { postcode?: string }; delivery?: { postcode?: string } } | null;
  preferred_date: string | null; route: { distance_miles?: number; duration_minutes?: number } | null;
  capacity: { vehicle_type?: string; capacity_utilisation_percent?: number; payload_utilisation_percent?: number; status?: string } | null;
  inventory: Array<{ name: string; quantity: number; measurement_source: string | null }>;
  line_items: Array<{ description: string; quantity: string; total_minor: number }>;
  provider: { name: string; contact_email: string | null; contact_phone: string | null } | null;
};

const money = (amount: number | null, currency = 'GBP') => amount == null ? 'Pending provider review' : new Intl.NumberFormat('en-GB', { style: 'currency', currency }).format(amount / 100);
const stateLabel: Record<string, string> = { draft: 'Being prepared', issued: 'Ready for your review', accepted: 'Accepted', expired: 'Expired', withdrawn: 'Withdrawn', rejected: 'Declined' };

export function CustomerQuotationPortal() {
  const [quotes, setQuotes] = useState<Quote[]>([]);
  const [notice, setNotice] = useState('Loading your quotations…');
  const [busyId, setBusyId] = useState('');
  const refresh = useCallback(async (signal?: AbortSignal) => {
    try { const response = await api<{ data: Quote[] }>('/customer/quotations', { signal }, { redirectOnUnauthorized: false }); if (!signal?.aborted) { setQuotes(response.data); setNotice(''); } }
    catch (error) { if (!signal?.aborted) { const message=(error as Error).message; setNotice(message); if (message.toLowerCase().includes('unauthenticated') || message.toLowerCase().includes('unauthorized')) setNotice('Sign in to view quotations linked to your customer account. Verified guest requests remain available from the private quote access page.'); } }
  }, []);
  useEffect(() => { const controller = new AbortController(); const timer = window.setTimeout(() => void refresh(controller.signal), 0); return () => { window.clearTimeout(timer); controller.abort(); }; }, [refresh]);

  async function accept(quote: Quote) {
    if (!quote.revision) return;
    setBusyId(quote.id);
    try { await api(`/quotations/${encodeURIComponent(quote.id)}/accept`, { method: 'POST', body: JSON.stringify({ revision: quote.revision }) }); setNotice('Quotation accepted. No booking has been created yet.'); await refresh(); }
    catch (error) { setNotice((error as Error).message); }
    finally { setBusyId(''); }
  }

  async function createBooking(quote: Quote) {
    setBusyId(quote.id);
    try { const result = await api<{ data: { reference: string; status: string } }>(`/quotations/${encodeURIComponent(quote.id)}/booking`, { method: 'POST', body: '{}' }); setNotice(`Booking request ${result.data.reference} created. It is awaiting provider schedule confirmation.`); }
    catch (error) { setNotice((error as Error).message); }
    finally { setBusyId(''); }
  }

  async function download(quote: Quote) {
    try { await downloadPrivatePdf(`/quotations/${encodeURIComponent(quote.id)}/document?revision=${quote.revision}`, {}, `quotation-${quote.reference}-r${quote.revision}.pdf`); }
    catch (error) { setNotice((error as Error).message); }
  }

  return <section className="mx-auto max-w-5xl space-y-4 px-5 pt-10" aria-labelledby="customer-quotes-heading">
    <div className="flex flex-wrap items-end justify-between gap-3"><div><p className="text-xs font-bold uppercase tracking-widest text-blue-700">Customer account</p><h1 id="customer-quotes-heading" className="text-3xl font-bold">Your quotations</h1></div><Link href="/quote" className="rounded bg-blue-700 px-4 py-2 font-semibold text-white">Request another quote</Link></div>
    {notice && <div role="status" className="rounded bg-blue-50 p-3 text-sm text-blue-950">{notice}{notice.startsWith('Sign in to view')&&<span className="ml-2"><Link className="underline" href="/login">Sign in</Link> · <Link className="underline" href="/quote/access">Open a guest request</Link></span>}</div>}
    {!notice && quotes.length === 0 && <p className="rounded-xl border p-5 text-sm text-slate-700">No quotations are linked to this account yet. Guest quotations can be linked from their verified request using the secure claim workflow.</p>}
    <ul className="space-y-4">{quotes.map(quote => <li key={quote.id} className="rounded-xl border border-slate-200 bg-white p-5">
      <header className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-lg font-semibold">{quote.reference} · revision {quote.revision ?? '—'}</h2><p className="text-sm text-slate-600">{quote.provider?.name ?? 'Transport provider'} · {stateLabel[quote.status] ?? quote.status}</p></div><strong className="text-xl">{money(quote.total_minor, quote.currency ?? 'GBP')}</strong></header>
      <p className="mt-3 text-sm">{quote.journey?.collection?.postcode ?? 'Collection'} → {quote.journey?.delivery?.postcode ?? 'delivery'} · Preferred date: {quote.preferred_date ?? 'Not selected'}</p>
      {quote.capacity && <p className="mt-1 text-sm text-slate-700">Vehicle category: {quote.capacity.vehicle_type ?? 'Provider review'}{quote.capacity.status ? ` · ${quote.capacity.status.replaceAll('_', ' ')}` : ''}</p>}
      {quote.route && <p className="mt-1 text-sm text-slate-700">Route estimate: {quote.route.distance_miles ?? '—'} miles · {quote.route.duration_minutes ?? '—'} minutes</p>}
      {quote.inventory.length > 0 && <div className="mt-3"><h3 className="text-sm font-semibold">Inventory recorded</h3><ul className="mt-1 list-inside list-disc text-sm">{quote.inventory.map((item,index)=><li key={`${item.name}-${index}`}>{item.quantity} × {item.name}{item.measurement_source === 'catalogue_estimate' ? ' · catalogue estimate' : ''}</li>)}</ul></div>}
      <ul className="mt-3 divide-y rounded border px-3">{quote.line_items.map((line,index)=><li key={`${line.description}-${index}`} className="flex justify-between gap-3 py-2 text-sm"><span>{line.description} · {line.quantity}</span><span>{money(line.total_minor, quote.currency ?? 'GBP')}</span></li>)}</ul>
      <p className="mt-2 text-xs text-slate-600">Subtotal {money(quote.subtotal_minor, quote.currency ?? 'GBP')} · Tax {money(quote.tax_minor, quote.currency ?? 'GBP')} · Valid until {quote.valid_until ?? 'Not specified'}</p>
      {quote.manual_review_reasons.length > 0 && <p className="mt-3 rounded bg-amber-50 p-3 text-sm">This quotation needs operator review: {quote.manual_review_reasons.join(', ')}. Treat any estimate as provisional.</p>}
      {quote.assumptions.length > 0 && <details className="mt-2 text-sm"><summary className="cursor-pointer font-semibold">Quotation assumptions</summary><ul className="list-inside list-disc pt-2">{quote.assumptions.map((assumption,index)=><li key={index}>{assumption}</li>)}</ul></details>}
      {quote.terms && <p className="mt-2 text-sm">{quote.terms}</p>}
      <div className="mt-4 flex flex-wrap gap-2">{['issued','accepted','expired','withdrawn'].includes(quote.status) && <button disabled={busyId===quote.id} onClick={()=>void download(quote)} className="rounded border px-3 py-2 text-sm font-semibold">Download quotation PDF</button>}{quote.can_accept && <button disabled={busyId===quote.id} onClick={()=>void accept(quote)} className="rounded bg-green-700 px-3 py-2 text-sm font-semibold text-white">Accept quotation</button>}{quote.status==='accepted' && <button disabled={busyId===quote.id} onClick={()=>void createBooking(quote)} className="rounded bg-blue-700 px-3 py-2 text-sm font-semibold text-white">Continue to booking request</button>}{quote.provider?.contact_phone && <a className="rounded border px-3 py-2 text-sm" href={`tel:${quote.provider.contact_phone.replace(/[^+\d]/g,'')}`}>Call provider</a>}{quote.provider?.contact_email && <a className="rounded border px-3 py-2 text-sm" href={`mailto:${quote.provider.contact_email}?subject=${encodeURIComponent(`Help with quotation ${quote.reference}`)}`}>Request operator assistance</a>}</div>
    </li>)}</ul>
  </section>;
}

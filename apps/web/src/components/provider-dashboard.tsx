'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/browser-api';

type Row = { id: string; status: string; allocation_status?: string; requested_start?: string | null; confirmed_start?: string | null; created_at?: string };
type Collection = { data: Row[] | { data: Row[] } };
function rows(value: Collection): Row[] { return Array.isArray(value.data) ? value.data : value.data.data; }

export function ProviderDashboard({ organisationId, permissions }: { organisationId: string; permissions: string[] }) {
  const [quotes, setQuotes] = useState<Row[]>([]); const [requests, setRequests] = useState<Row[]>([]); const [bookings, setBookings] = useState<Row[]>([]); const [notice, setNotice] = useState('Loading operational overview…');
  const refresh = useCallback(async (signal?: AbortSignal) => {
    try {
      const [q, r, b] = await Promise.all([
        permissions.includes('organisation.quotations.view') ? api<Collection>(`/organisations/${organisationId}/quotations?per_page=100`, { signal }) : Promise.resolve({ data: [] as Row[] }),
        permissions.includes('organisation.quote-requests.view') ? api<Collection>(`/organisations/${organisationId}/quote-requests?per_page=100`, { signal }) : Promise.resolve({ data: [] as Row[] }),
        permissions.includes('organisation.bookings.view') ? api<Collection>(`/organisations/${organisationId}/bookings?per_page=100`, { signal }) : Promise.resolve({ data: [] as Row[] }),
      ]);
      if (signal?.aborted) return;
      setQuotes(rows(q)); setRequests(rows(r)); setBookings(rows(b)); setNotice('');
    } catch (error) { if (!signal?.aborted) setNotice((error as Error).message); }
  }, [organisationId, permissions]);
  useEffect(() => { const controller = new AbortController(); const timer = window.setTimeout(() => void refresh(controller.signal), 0); return () => { window.clearTimeout(timer); controller.abort(); }; }, [refresh]);
  const count = (collection: Row[], statuses: string[]) => collection.filter(row => statuses.includes(row.status)).length;
  const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/London' });
  const upcoming = bookings.filter(row => row.status === 'confirmed' && (row.confirmed_start ?? row.requested_start ?? '') >= today).length;
  const tasks = [
    ['Review requests', count(requests, ['submitted', 'under_review']), 'Quotations'],
    ['Issue or revise quotations', count(quotes, ['draft', 'needs_review']), 'Quotations'],
    ['Confirm booking requests', count(bookings, ['awaiting_confirmation']), 'Bookings and dispatch'],
    ['Allocate resources', bookings.filter(row => row.status === 'confirmed' && (row.allocation_status ?? 'pending') !== 'allocated').length, 'Bookings and dispatch'],
    ['Record payments or resolve exceptions', bookings.filter(row => ['confirmed', 'in_progress', 'completed'].includes(row.status)).length, 'Bookings and dispatch'],
  ] as const;
  return <section className="rounded-xl border border-slate-200 bg-white p-5" aria-labelledby="provider-dashboard-title">
    <header><p className="text-xs font-bold uppercase tracking-widest text-blue-700">Company overview</p><h2 id="provider-dashboard-title" className="mt-1 text-2xl font-bold">Today at a glance</h2><p className="mt-1 text-sm text-slate-600">Operational counts from current quotation and booking records. Revenue is not inferred from quotes or bookings.</p></header>
    {notice && <p role="status" className="mt-3 rounded bg-blue-50 p-3 text-sm">{notice}</p>}
    {!notice && <><dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">{[['New requests', count(requests, ['submitted'])], ['Quotes to review', count(quotes, ['draft', 'needs_review'])], ['Bookings awaiting confirmation', count(bookings, ['awaiting_confirmation'])], ['Bookings awaiting allocation', bookings.filter(row => row.status === 'confirmed' && (row.allocation_status ?? 'pending') !== 'allocated').length], ["Today's / upcoming confirmed moves", upcoming]].map(([label, value]) => <div key={label} className="rounded-lg border bg-slate-50 p-3"><dt className="text-xs text-slate-600">{label}</dt><dd className="mt-1 text-2xl font-bold">{value}</dd></div>)}</dl>
      <div className="mt-5 grid gap-5 md:grid-cols-2"><div><h3 className="font-semibold">Action centre</h3><ul className="mt-2 divide-y">{tasks.map(([label, value, target]) => <li key={label} className="flex items-center justify-between gap-3 py-2 text-sm"><span>{label}</span><span className="flex items-center gap-3"><strong>{value}</strong><Link href="#operations-workspaces" className="underline">Open {target}</Link></span></li>)}</ul></div><nav aria-label="Operations navigation"><h3 className="font-semibold">Operations</h3><ul className="mt-2 grid grid-cols-2 gap-2 text-sm">{[['Quotations', 'Quotations'], ['Bookings', 'Bookings and dispatch'], ['Dispatch', 'Bookings and dispatch'], ['Fleet', 'Transport operations'], ['Drivers and staff', 'Transport operations'], ['Availability', 'Transport operations'], ['Service areas', 'Transport operations'], ['Pricing', 'Pricing and quotations'], ['Payments', 'Bookings and dispatch'], ['Website management', 'Public website'], ['Organisation settings', 'Organisation profile']].map(([label, heading]) => <li key={label}><a className="block rounded border p-2 underline" href="#operations-workspaces" aria-label={`${label}: ${heading}`}>{label}</a></li>)}</ul></nav></div></>}
  </section>;
}

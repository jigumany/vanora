'use client';

import { useCallback, useEffect, useState } from 'react';
import { Action, Badge, DataTable, PageHeader, Panel, Pipeline, Search } from './crm-v2/ui';
import { api, downloadPrivatePdf } from '@/lib/browser-api';

type Booking = { id: string; reference: string; provider_name?: string; status: string; allocation_status?: string; fulfilment_status?: string; payment_status?: string; customer_name?: string; requested_start?: string | null; confirmed_start?: string | null; total_minor?: number; currency?: string; timezone?: string; milestones?: Array<{status:string;occurred_at:string}>; receipts?: Array<{id:string;amount_minor:number;currency:string;occurred_at:string}>; stops?: Array<{type:string;location:Record<string,unknown>;instructions?:string|null;contact?:{name?:string;telephone?:string|null}}>; change_orders?: Array<{id:string;status:string;reason:string;revised_total_minor:number;currency:string;scope_changes:unknown}> };
type Resource<T> = { data: T };

export function formatBookingMoney(minor?: number, currency = 'GBP') { return minor == null ? '—' : new Intl.NumberFormat('en-GB', { style: 'currency', currency }).format(minor / 100); }
function formatBookingTime(value: string | null | undefined, timezone = 'Europe/London') { if (!value) return 'Schedule pending'; try { return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone }).format(new Date(value)); } catch { return value; } }
export function phase05ApiPaths(organisationId: string, bookingId: string) { return { bookings: `/organisations/${encodeURIComponent(organisationId)}/bookings`, schedule: `/organisations/${encodeURIComponent(organisationId)}/bookings/${encodeURIComponent(bookingId)}/schedule`, allocation: `/organisations/${encodeURIComponent(organisationId)}/bookings/${encodeURIComponent(bookingId)}/allocate`, customer: '/customer/bookings', driver: '/driver/jobs' }; }
const money = formatBookingMoney;
const publicStatus = (value: string) => ({ awaiting_confirmation: 'Booking requested — awaiting provider confirmation', confirmed: 'Booking confirmed', in_progress: 'Move in progress', cancelled: 'Booking cancelled', booking_requested: 'Booking request sent', booking_confirmed: 'Booking confirmed', job_started: 'Collection started', collection_confirmed: 'Items collected', in_transit: 'In transit', delivery_confirmed: 'Delivery completed', completed: 'Move completed' } as Record<string,string>)[value] ?? value.replaceAll('_',' ');

export function ProviderPhase05({ organisationId, permissions }: { organisationId: string; permissions: string[] }) {
  const [bookings, setBookings] = useState<Booking[]>([]);
  const [selected, setSelected] = useState<Booking | null>(null);
  const [notice, setNotice] = useState('');
  const [noticeTone, setNoticeTone] = useState<'success' | 'error'>('success');
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [dispatchView, setDispatchView] = useState(true);
  const [driverId, setDriverId] = useState('');
  const [vehicleId, setVehicleId] = useState('');
  const [overrideReason, setOverrideReason] = useState('');
  const [manualOverride, setManualOverride] = useState(false);
  const [candidates, setCandidates] = useState<{ vehicles: Array<{ vehicle_id: string; reference?: string; status: string }>; drivers: Array<{ id: string; reference: string }>; assistants: Array<{ id: string; reference: string }>; eligible_vehicle_driver_pairs: Array<{ vehicle_id: string; driver_id: string; eligible: boolean; reasons: string[] }> } | null>(null);
  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);
  const canView = permissions.includes('organisation.bookings.view');
  const base = phase05ApiPaths(organisationId, '').bookings;
  const report = (message: string, tone: 'success' | 'error' = 'success') => { setNotice(message); setNoticeTone(tone); };

  const refresh = useCallback(async (signal?: AbortSignal) => {
    if (!canView) {
      setBookings([]);
      report('Booking access is not enabled for this membership.', 'error');
      setLoading(false);
      return;
    }
    setLoading(true);
    setNotice('');
    try {
      const url = dispatchView ? `/organisations/${encodeURIComponent(organisationId)}/dispatch` : base;
      const result = await api<Resource<Booking[]> & { meta: { last_page: number } }>(`${url}?page=${page}`, { signal });
      if (!signal?.aborted) { setBookings(result.data); setPages(result.meta.last_page); }
    } catch (error) {
      if (!signal?.aborted) report((error as Error).message, 'error');
    } finally {
      if (!signal?.aborted) setLoading(false);
    }
  }, [base, canView, dispatchView, organisationId, page]);

  useEffect(() => {
    const controller = new AbortController();
    void Promise.resolve().then(() => refresh(controller.signal));
    return () => controller.abort();
  }, [refresh]);

  async function action(path: string, body: object, successMessage = 'Booking updated.') {
    setBusy(true);
    try {
      const result = await api<Resource<Booking>>(path, { method: 'POST', body: JSON.stringify(body) });
      if (selected && result.data) {
        const updated = await api<Resource<Booking>>(base + '/' + selected.id);
        setSelected(updated.data);
      }
      await refresh();
      report(successMessage);
    } catch (error) {
      report((error as Error).message, 'error');
    } finally {
      setBusy(false);
    }
  }

  async function findCandidates() {
    if (!selected) return;
    setBusy(true);
    try {
      const result = await api<{ data: NonNullable<typeof candidates> }>(`/organisations/${encodeURIComponent(organisationId)}/dispatch/bookings/${encodeURIComponent(selected.id)}/candidates`);
      setCandidates(result.data);
      report('Eligible resources refreshed against capacity, availability and compliance.');
    } catch (error) {
      report((error as Error).message, 'error');
    } finally {
      setBusy(false);
    }
  }

  const [filter, setFilter] = useState('All');
  const [search, setSearch] = useState('');
  const [date, setDate] = useState('');

  const [record] = useState(() => typeof window === 'undefined' ? '' : new URLSearchParams(window.location.search).get('record'));
  const canManage = permissions.includes('organisation.bookings.manage');
  const open = useCallback(async (id: string, signal?: AbortSignal) => {
    try {
      const result = await api<Resource<Booking>>(base + '/' + encodeURIComponent(id), { signal });
      if (signal?.aborted) return;
      setSelected(result.data);
      setCandidates(null);
      setDriverId('');
      setVehicleId('');
      setManualOverride(false);
      setOverrideReason('');
      setNotice('');
    } catch (error) {
      if (!signal?.aborted) report((error as Error).message, 'error');
    }
  }, [base]);
  useEffect(() => {
    if (!record || !canView) return;
    const controller = new AbortController();
    void Promise.resolve().then(() => open(record, controller.signal));
    return () => controller.abort();
  }, [record, canView, open]);

  const matches = bookings.filter(item => {
    const time = item.confirmed_start ?? item.requested_start;
    return (!date || (time && new Date(time).toLocaleDateString('sv-SE', { timeZone: 'Europe/London' }) === date))
      && (item.reference + ' ' + item.customer_name).toLowerCase().includes(search.toLowerCase());
  });
  const driverOptions = new Map<string, string>();
  for (const driver of candidates?.drivers ?? []) {
    if (driver.id) driverOptions.set(driver.id, driver.reference?.trim() || `Driver ${driver.id.slice(-6)}`);
  }
  for (const pair of candidates?.eligible_vehicle_driver_pairs ?? []) {
    if (pair.driver_id && !driverOptions.has(pair.driver_id)) driverOptions.set(pair.driver_id, `Driver ${pair.driver_id.slice(-6)}`);
  }
  const lanes = [
    { label: 'Needs confirmation', icon: 'alert', colour: 'amber', rows: matches.filter(item => ['awaiting_confirmation','booking_requested'].includes(item.status)) },
    { label: 'Needs allocation', icon: 'truck', colour: 'blue', rows: matches.filter(item => item.status === 'confirmed' && item.allocation_status !== 'allocated') },
    { label: 'Scheduled', icon: 'calendar', colour: 'green', rows: matches.filter(item => item.status === 'confirmed' && item.allocation_status === 'allocated') },
    { label: 'In transit / completed', icon: 'clock', rows: matches.filter(item => ['in_progress','completed'].includes(item.status)) },
  ] as const;
  const rows = lanes.find(lane => lane.label === filter)?.rows ?? matches;
  const journey = (item: Booking) => item.stops?.map(stop => String(stop.location.postcode ?? stop.location.address_line_1 ?? '—')).join(' → ');
  const schedule = (item: Booking) => formatBookingTime(item.confirmed_start ?? item.requested_start, item.timezone);
  return <>
    {notice && <p role={noticeTone === 'error' ? 'alert' : 'status'} className={'crm-v2-notice is-' + noticeTone}>{notice}</p>}
    {selected ? <>
      <PageHeader title={selected.reference} description={selected.customer_name ?? 'Booking'}>
        <button className="btn" onClick={() => { setSelected(null); setNotice(''); }}>Back to bookings</button>
        <Badge status={selected.status}/>
      </PageHeader>
      <div className="workbench">
        <Panel title="Journey" subtitle={schedule(selected)}>
          <div className="pad">{selected.stops?.map(stop => <div key={stop.type} className="booking-stop">
            <h3>{stop.type}</h3>
            <p>{[stop.location.address_line_1, stop.location.city, stop.location.postcode].filter(Boolean).join(', ')}</p>
            <p>{stop.contact?.name} · {stop.contact?.telephone}</p><small>{stop.instructions}</small>
          </div>)}</div>
          {canManage && <details className="pad"><summary>Schedule and allocation</summary>
            <button className="btn" disabled={busy} onClick={() => void findCandidates()}>Find eligible resources</button>
            <div className="booking-fields">
              <label>Confirmed collection window start<input id="booking-start" type="datetime-local" /></label><label>Operational resource start<input id="operational-start" type="datetime-local" /></label><label>Collection window length (minutes)<input id="collection-window" type="number" min="15" max="480" defaultValue="60" /></label><label>Full operational duration (minutes)<input id="operational-duration" type="number" min="30" max="1440" defaultValue="180" /></label>
              <button disabled={busy} onClick={() => { const collection = (document.getElementById('booking-start') as HTMLInputElement).value; const operational = (document.getElementById('operational-start') as HTMLInputElement).value; if (!collection || !operational) { report('Enter both schedule start times before confirming.', 'error'); return; } void action(`${base}/${selected.id}/schedule`, { confirmed_start_at: new Date(collection).toISOString(), operational_start_at: new Date(operational).toISOString(), collection_window_minutes: Number((document.getElementById('collection-window') as HTMLInputElement).value), duration_minutes: Number((document.getElementById('operational-duration') as HTMLInputElement).value) }, 'Schedule confirmed.') }} className="btn is-primary">Confirm schedule</button>
              <label>Driver<select value={driverId} onChange={event => setDriverId(event.target.value)}><option value="">Choose driver</option>{Array.from(driverOptions, ([id, reference]) => <option value={id} key={id}>{reference}</option>)}</select></label>
              <label>Vehicle<select value={vehicleId} onChange={event => setVehicleId(event.target.value)}><option value="">Choose vehicle</option>{candidates?.vehicles.map(vehicle => <option value={vehicle.vehicle_id} key={vehicle.vehicle_id}>{vehicle.reference ?? vehicle.vehicle_id} · {vehicle.status}</option>)}</select></label><label className="crm-v2-checkbox"><input type="checkbox" checked={manualOverride} onChange={(event) => setManualOverride(event.target.checked)} />Approve a vehicle that needs manual capacity assessment</label><label>Capacity assessment or reassignment reason<input value={overrideReason} onChange={(event) => setOverrideReason(event.target.value)} /></label>
              <button disabled={busy || !driverId || !vehicleId} onClick={() => void action(phase05ApiPaths(organisationId, selected.id).allocation, { driver_id: driverId, vehicle_id: vehicleId, manual_capacity_override: manualOverride, reason: overrideReason || null }, 'Resources allocated.')} className="btn is-primary">Allocate resources</button><button disabled={busy} onClick={() => window.confirm("Cancel this booking?") && void action(`${base}/${selected.id}/cancel`, { reason: 'Provider cancelled after operational review.' }, 'Booking cancelled.')} className="btn is-danger">Cancel booking</button>
            </div>

            {candidates && <div className="pad">{candidates.eligible_vehicle_driver_pairs.map(pair => <button key={pair.vehicle_id + pair.driver_id} className="btn" disabled={!pair.eligible} onClick={() => { setVehicleId(pair.vehicle_id); setDriverId(pair.driver_id); }}>
              {driverOptions.get(pair.driver_id)} · {pair.vehicle_id} · {pair.eligible ? 'Select' : pair.reasons.join(', ')}
            </button>)}</div>}
          </details>}
          <div className="pad"><h3>Activity</h3>{selected.milestones?.length ? selected.milestones.map((item,index) => <p key={index}>{publicStatus(item.status)} · {formatBookingTime(item.occurred_at, selected.timezone)}</p>) : <small>No recorded milestones</small>}</div>
        </Panel>
        <aside className="right-sticky"><Panel title="Booking summary">
          <div className="pad"><strong className="num">{money(selected.total_minor, selected.currency)}</strong>
            <p>Payment · {publicStatus(selected.payment_status ?? 'unpaid')}</p>
            <p>Allocation · {selected.allocation_status ?? 'Pending'}</p>
            <p>Fulfilment · {publicStatus(selected.fulfilment_status ?? 'not_started')}</p>
            {selected.receipts?.map(payment => <p key={payment.id}>{money(payment.amount_minor,payment.currency)} · {formatBookingTime(payment.occurred_at)}</p>)}
            {permissions.includes('organisation.payments.manage') && <details><summary>Record payment</summary>
              <form className="booking-fields" onSubmit={event => {
                event.preventDefault();
                const values = new FormData(event.currentTarget);
                void action(base + '/' + selected.id + '/financial-entries', { kind: 'payment', amount_minor: Math.round(Number(values.get('amount')) * 100), currency: selected.currency, method: values.get('method'), idempotency_key: crypto.randomUUID(), reason: 'External payment confirmed by operator.', occurred_at: new Date().toISOString() }, 'Payment recorded.');
              }}><label>Amount (£)<input name="amount" required type="number" min="0.01" step="0.01"/></label>
                <label>Method<select name="method"><option value="cash">Cash</option><option value="bank_transfer">Bank transfer</option><option value="external_card">Card</option><option value="other">Other</option></select></label>
                <button className="btn primary" disabled={busy}>Save payment</button>
              </form></details>}
            {canManage && <details><summary>Issue change order</summary><form className="booking-fields" onSubmit={event => {
              event.preventDefault();
              const values = new FormData(event.currentTarget);
              const reason = String(values.get('reason'));
              void action(base + '/' + selected.id + '/change-orders', { reason, scope_changes: { summary: reason }, adjustment_minor: Math.round(Number(values.get('amount')) * 100) }, 'Change order issued.');
            }}><label>Reason<input required name="reason"/></label><label>Adjustment (£)<input required type="number" step="0.01" name="amount"/></label><button disabled={busy} className="btn">Issue for approval</button></form></details>}
          </div>
        </Panel></aside>
      </div>
    </> : <>
      <PageHeader title="Bookings & dispatch" description="Manage allocations and transport delivery from confirmation to completion.">
        <div className="view-switch">{['Board','List'].map(name => <button key={name} className={dispatchView === (name === 'Board') ? 'active' : ''} onClick={() => { setDispatchView(name === 'Board'); setFilter('All'); setPage(1); }}>{name}</button>)}</div>
        {permissions.includes('organisation.availability.view') && <Action href="/app/availability" icon="calendar">Availability</Action>}
      </PageHeader>
      {loading ? <p className="empty" role="status">Loading bookings…</p> : noticeTone === 'error' && notice ? <button className="btn" onClick={() => void refresh()}>Try again</button> : <>
        <Pipeline selected={filter} onSelect={label => setFilter(label === filter ? 'All' : label)} stages={lanes.map(lane => ({ ...lane, count: lane.rows.length }))}/>
        <div className="filters"><Search value={search} onChange={setSearch} placeholder="Search booking or customer…"/>
          <label>Collection date <input type="date" value={date} onChange={event => setDate(event.target.value)}/></label>
          <select aria-label="Booking status" value={filter} onChange={event => setFilter(event.target.value)}>
            <option>All</option>{lanes.map(lane => <option key={lane.label}>{lane.label}</option>)}
          </select>
        </div>
        {dispatchView ? <div className="board">{lanes.map(lane => <section key={lane.label} className="board-column">
          <div className="board-title">{lane.label}<span className="pill">{lane.rows.length}</span></div>
          {lane.rows.length && (filter === 'All' || filter === lane.label) ? lane.rows.map(item => <button key={item.id} className="card pad booking-card" onClick={() => void open(item.id)}>
            <strong>{item.reference}</strong><span>{item.customer_name}</span><span>{journey(item)}</span><small>{schedule(item)}</small><Badge status={item.status}/>
          </button>) : <div className="empty-board">No jobs</div>}
        </section>)}</div> : <section className="card"><DataTable headers={['Reference','Customer','Journey','Collection','Allocation','Status','']} rows={rows.map(item => ({
          id: item.id, cells: [item.reference,item.customer_name,journey(item),schedule(item),item.allocation_status,<Badge key="badge" status={item.status}/>,<button key="open" className="btn" onClick={() => void open(item.id)}>Open</button>],
        }))}/></section>}
        <div className="footer-row"><span>Page {page} of {pages}</span><div className="head-actions">
          <button className="btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
          <button className="btn" disabled={page >= pages} onClick={() => setPage(page + 1)}>Next</button>
        </div></div>
      </>}
    </>}
  </>;
}

export function CustomerBookingPortal() { return <BookingList endpoint="/customer/bookings" title="Your bookings" />; }
export function DriverJobWorkspace() { return <BookingList endpoint="/driver/jobs" title="My assigned jobs" />; }
function BookingList({ endpoint, title }: { endpoint: string; title: string }) {
  const [rows, setRows] = useState<Booking[]>([]); const [notice, setNotice] = useState('Loading…'); const [busy, setBusy] = useState(false);
  const refresh = useCallback(async (signal?: AbortSignal) => { try { const r = await api<Resource<Booking[]>>(`${endpoint}?per_page=50`, { signal }, { redirectOnUnauthorized: endpoint !== '/customer/bookings' }); if (!signal?.aborted) { setRows(r.data); setNotice(''); } } catch (e) { if (!signal?.aborted) setNotice((e as Error).message); } }, [endpoint]);
  useEffect(() => { const c = new AbortController(); void Promise.resolve().then(() => refresh(c.signal)); return () => c.abort(); }, [refresh]);
  async function milestone(id: string, action: 'start' | 'collection_confirm' | 'transit' | 'delivery_confirm' | 'complete') { setBusy(true); try { await api(`/driver/jobs/${encodeURIComponent(id)}/milestones`, { method: 'POST', body: JSON.stringify({ action, ...(action === 'delivery_confirm' ? { recipient_name: window.prompt('Recipient name for proof of delivery') } : {}) }) }); await refresh(); setNotice('Job status updated.'); } catch (e) { setNotice((e as Error).message); } finally { setBusy(false); } }
  async function customerAction(path: string, body: object, message: string) { setBusy(true); try { await api(path, { method: 'POST', body: JSON.stringify(body) }); await refresh(); setNotice(message); } catch (e) { setNotice((e as Error).message); } finally { setBusy(false); } }
  async function downloadReceipt(booking: Booking, entry: string) { try { await downloadPrivatePdf(`/bookings/${encodeURIComponent(booking.id)}/receipts/${encodeURIComponent(entry)}`, {}, `receipt-${booking.reference}.pdf`); } catch (error) { setNotice((error as Error).message); } }
  async function downloadBookingSummary(booking: Booking) { try { await downloadPrivatePdf(`/bookings/${encodeURIComponent(booking.id)}/document`, {}, `booking-${booking.reference}.pdf`); } catch (error) { setNotice((error as Error).message); } }
  return <main className="mx-auto max-w-5xl space-y-5 px-5 py-10"><h1 className="text-3xl font-bold">{title}</h1>{notice && <p role="status">{notice}</p>}<ul className="space-y-4">{rows.map((b) => <li key={b.id} className="rounded-xl border p-5"><h2 className="font-semibold">{b.reference} · {publicStatus(b.status)}</h2><p className="mt-1 text-sm">Provider: {b.provider_name ?? 'Transport provider'}</p><p className="mt-1 text-sm">{formatBookingTime(b.confirmed_start ?? b.requested_start, b.timezone)}</p>{endpoint === '/customer/bookings' && <button disabled={busy} onClick={()=>void downloadBookingSummary(b)} className="mt-2 rounded border px-3 py-2 text-sm">Download booking summary</button>}{endpoint === '/driver/jobs' ? <><ol className="my-3 list-decimal pl-5">{(b.stops ?? []).map((stop) => <li key={stop.type}>{stop.type}: {JSON.stringify(stop.location)}{stop.contact?.telephone ? ` · ${stop.contact.telephone}` : ''}</li>)}</ol><div className="mt-3 flex flex-wrap gap-2">{(b.fulfilment_status === 'not_started' ? ['start'] : b.fulfilment_status === 'collection_due' ? ['collection_confirm'] : b.fulfilment_status === 'collected' ? ['transit'] : b.fulfilment_status === 'in_transit' || b.fulfilment_status === 'delivery_due' ? ['delivery_confirm'] : b.fulfilment_status === 'delivered' ? ['complete'] : []).map((a) => <button key={a} disabled={busy} onClick={() => void milestone(b.id, a as 'start' | 'collection_confirm' | 'transit' | 'delivery_confirm' | 'complete')} className="rounded border px-3 py-2 text-sm">{a.replaceAll('_', ' ')}</button>)}</div></> : <><p className="mt-2">Fulfilment: {publicStatus(b.fulfilment_status ?? 'not_started')}</p>{b.milestones && <div className="mt-3"><h3 className="text-sm font-semibold">Move progress</h3><ol className="mt-2 space-y-1 border-l-2 border-blue-700 pl-4 text-sm">{b.milestones.map((item,index)=><li key={`${item.status}-${item.occurred_at}-${index}`}><strong>{publicStatus(item.status)}</strong><span className="ml-2 text-slate-600">{formatBookingTime(item.occurred_at,b.timezone)}</span></li>)}</ol></div>}{endpoint !== '/driver/jobs'&&b.receipts?.map(payment=><button key={payment.id} disabled={busy} onClick={()=>void downloadReceipt(b,payment.id)} className="mt-2 mr-2 rounded border px-3 py-2 text-sm">Download receipt · {money(payment.amount_minor,payment.currency)}</button>)}{(b.change_orders ?? []).filter((o) => o.status === 'issued').map((order) => <div key={order.id} className="mt-3 rounded bg-amber-50 p-3"><p>Change request: {order.reason} · revised total {money(order.revised_total_minor, order.currency)}</p><button disabled={busy} className="mt-2 rounded border px-3 py-2" onClick={() => void customerAction(`/bookings/${encodeURIComponent(b.id)}/change-orders/${encodeURIComponent(order.id)}/accept`, {}, 'Change order accepted.')}>Accept change</button></div>)}{!['completed','cancelled','in_progress'].includes(b.status) && <div className="mt-3 flex flex-wrap gap-2"><button disabled={busy} className="rounded border px-3 py-2" onClick={() => { const requested_start_at = window.prompt('Preferred new collection time (ISO timestamp with timezone)'); if (requested_start_at) void customerAction(`/bookings/${encodeURIComponent(b.id)}/schedule-requests`, { requested_start_at, reason: 'Customer requested a schedule change.' }, 'Schedule request sent to provider.'); }}>Request reschedule</button><button disabled={busy} className="rounded border border-red-700 px-3 py-2 text-red-700" onClick={() => { if (window.confirm('Request cancellation of this booking?')) void customerAction(`/bookings/${encodeURIComponent(b.id)}/cancel`, { reason: 'Customer requested cancellation.' }, 'Cancellation recorded.'); }}>Cancel booking</button></div>}</>}</li>)}</ul>{!rows.length && !notice && <p>No bookings are available.</p>}</main>;
}

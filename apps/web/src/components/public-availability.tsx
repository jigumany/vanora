'use client';

import { FormEvent, useState } from 'react';
import { api } from '@/lib/browser-api';

function londonInstant(date: string, time: string): string {
  const nominal = new Date(`${date}T${time}:00Z`);
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(nominal);
  const values = Object.fromEntries(parts.map(part => [part.type, part.value]));
  const localAsUtc = Date.UTC(Number(values.year), Number(values.month) - 1, Number(values.day), Number(values.hour), Number(values.minute));
  return new Date(nominal.getTime() - (localAsUtc - nominal.getTime())).toISOString();
}

export function PublicAvailability({ hostname }: { hostname: string }) {
  const [date, setDate] = useState('');
  const [startTime, setStartTime] = useState('09:00');
  const [endTime, setEndTime] = useState('12:00');
  const [notice, setNotice] = useState('Choose a date and preferred collection window to check current resources.');
  const [busy, setBusy] = useState(false);

  async function check(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!date) { setNotice('Choose a collection date to check.'); return; }
    if (endTime <= startTime) { setNotice('Choose an end time after the start time.'); return; }
    setBusy(true); setNotice('Checking the provider’s current vehicle and verified driver availability…');
    try {
      const result = await api<{ data: { available: boolean; status: string; reservation_created: false } }>(`/public/websites/${encodeURIComponent(hostname)}/availability/check`, {
        method: 'POST', body: JSON.stringify({ starts_at: londonInstant(date, startTime), ends_at: londonInstant(date, endTime) }),
      });
      setNotice(result.data.available ? 'Suitable operational resources appear available for this requested window. The provider will confirm this with your quotation and booking.' : 'This window needs provider confirmation. You can still request a quotation with your preferred date.');
    } catch (error) { setNotice(`${(error as Error).message} You can still add your preferred date to a quotation request.`); }
    finally { setBusy(false); }
  }

  return <aside className="mva-slot-card"><p className="mva-card-label">PREFERRED COLLECTION</p><h3>Choose a time that suits you.</h3><p>Check the provider’s current working schedules and reservations for a time you choose. This check never reserves a resource.</p><form onSubmit={(event)=>void check(event)} className="mva-availability-form"><label>Date<input type="date" value={date} onChange={event=>setDate(event.target.value)} required/></label><label>From<input type="time" value={startTime} onChange={event=>setStartTime(event.target.value)} required/></label><label>Until<input type="time" value={endTime} onChange={event=>setEndTime(event.target.value)} required/></label><button className="mva-button mva-button-lime" disabled={busy}>{busy?'Checking…':'Check availability'}</button></form><p role="status" aria-live="polite" className="mva-availability-status">{notice}</p><small>Availability is not held. Vehicle capacity and final eligibility are confirmed from your inventory.</small></aside>;
}

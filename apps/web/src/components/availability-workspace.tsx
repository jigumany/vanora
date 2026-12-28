'use client';

import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';
import { londonDateTimeToIso } from '@/lib/london-time';

type Row<T> = { data: T[] };
type Schedule = { public_id: string; weekday: number; starts_at_local: string; ends_at_local: string; overnight: boolean; timezone: string; is_active: boolean };
type Exception = { public_id: string; kind: string; reason: string; starts_at: string; ends_at: string };
type Result = { available: boolean; reasons: string[] };
type ResourceOption = { type: 'organisation' | 'depot' | 'vehicle' | 'workforce'; id: string; label: string };

export function AvailabilityWorkspace({ organisationId, permissions, resources }: { organisationId: string; permissions: string[]; resources: ResourceOption[] }) {
  const [week, setWeek] = useState(() => {
    const start = new Date();
    start.setDate(start.getDate() - start.getDay());
    start.setHours(0, 0, 0, 0);
    return start;
  });
  const [choice, setChoice] = useState('');
  const selected = resources.find((resource) => `${resource.type}:${resource.id}` === choice) ?? resources[0];
  const [schedules, setSchedules] = useState<Schedule[]>([]);
  const [exceptions, setExceptions] = useState<Exception[]>([]);
  const [result, setResult] = useState<Result | null>(null);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const path = selected ? `/organisations/${organisationId}/availability/${selected.type}/${selected.id}` : '';

  useEffect(() => {
    if (!path || !permissions.includes('organisation.availability.view')) return;
    const controller = new AbortController();
    void Promise.all([api<Row<Schedule>>(`${path}/schedules`, { signal: controller.signal }), api<Row<Exception>>(`${path}/exceptions`, { signal: controller.signal })])
      .then(([working, exceptional]) => { if (!controller.signal.aborted) { setSchedules(working.data); setExceptions(exceptional.data); } })
      .catch((error) => { if (!controller.signal.aborted) setMessage((error as Error).message); });
    return () => controller.abort();
  }, [path, permissions]);

  async function save(event: FormEvent<HTMLFormElement>, segment: string, body: object) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    try {
      await api(`${path}/${segment}`, { method: 'POST', body: JSON.stringify(body) });
      const [working, exceptional] = await Promise.all([api<Row<Schedule>>(`${path}/schedules`), api<Row<Exception>>(`${path}/exceptions`)]);
      setSchedules(working.data); setExceptions(exceptional.data); setMessage('Availability saved.');
      form.reset();
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function toggleSchedule(item: Schedule) {
    setBusy(true);
    try {
      await api(`${path}/schedules/${item.public_id}`, { method: 'PUT', body: JSON.stringify({ weekday: item.weekday, starts_at_local: item.starts_at_local, ends_at_local: item.ends_at_local, overnight: item.overnight, timezone: item.timezone, is_active: !item.is_active }) });
      setSchedules((await api<Row<Schedule>>(`${path}/schedules`)).data);
      setMessage('Working interval updated.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function removeException(item: Exception) {
    setBusy(true);
    try {
      await api(`${path}/exceptions/${item.public_id}`, { method: 'DELETE' });
      setExceptions((await api<Row<Exception>>(`${path}/exceptions`)).data);
      setMessage('Availability exception removed.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  if (!permissions.includes('organisation.availability.view')) return null;
  const moveWeek = (offset: number) => {
    const next = new Date(week);
    next.setDate(next.getDate() + offset * 7);
    setWeek(next);
  };
  return <section className="card setup pad">
    <div className="head">
      <h2>Week of {week.toLocaleDateString('en-GB', { dateStyle: 'long' })}</h2>
      <div className="head-actions"><button className="btn" onClick={() => moveWeek(-1)}>Previous week</button><button className="btn" onClick={() => moveWeek(1)}>Next week</button></div>
    </div>
    <label className="mt-3 block text-sm">Resource<select value={selected ? `${selected.type}:${selected.id}` : ''} onChange={(event) => setChoice(event.target.value)} className="mt-1 block w-full rounded border p-2"><option value="">Choose a resource</option>{resources.map((resource) => <option key={`${resource.type}:${resource.id}`} value={`${resource.type}:${resource.id}`}>{resource.label}</option>)}</select></label>
    {message && <p role="status" className="mt-3 rounded bg-blue-50 p-3 text-sm">{message}</p>}
    {selected && <div className="week-grid">{Array.from({ length: 7 }, (_, index) => {
      const current = new Date(week);
      current.setDate(current.getDate() + index);
      const next = new Date(current);
      next.setDate(next.getDate() + 1);
      return <div className="board-column" key={index}>
        <h3>{current.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</h3>
        {schedules.filter(item => item.weekday === index && item.is_active).map(item => <p className="pill" key={item.public_id}>{item.starts_at_local.slice(0,5)}–{item.ends_at_local.slice(0,5)}{item.overnight && ' +1 day'}</p>)}
        {exceptions.filter(item => new Date(item.starts_at) < next && new Date(item.ends_at) > current).map(item => <p key={item.public_id}>{item.kind} · {item.reason}</p>)}
      </div>;
    })}</div>}
    {selected && <><div className="mt-4 grid gap-6 md:grid-cols-2"><div><h4 className="font-semibold">Working hours</h4>{schedules.length === 0 ? <p className="text-sm text-slate-600">No regular hours.</p> : <ul className="mt-2 space-y-1 text-sm">{schedules.map((item) => <li key={item.public_id} className="flex items-center justify-between gap-2">{['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][item.weekday]}: {item.starts_at_local}–{item.ends_at_local}{item.overnight ? ' overnight' : ''} · {item.timezone} · {item.is_active ? 'Active' : 'Inactive'}{permissions.includes('organisation.availability.manage') && <button type="button" disabled={busy} onClick={() => void toggleSchedule(item)} className="underline">{item.is_active ? 'Disable' : 'Enable'}</button>}</li>)}</ul>}</div><div><h4 className="font-semibold">Exceptions</h4>{exceptions.length === 0 ? <p className="text-sm text-slate-600">No exceptions.</p> : <ul className="mt-2 space-y-1 text-sm">{exceptions.map((item) => <li key={item.public_id} className="flex items-center justify-between gap-2">{item.kind}: {item.reason} · {new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(item.starts_at))}–{new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(item.ends_at))}{permissions.includes('organisation.availability.manage') && <button type="button" disabled={busy} onClick={() => void removeException(item)} className="underline">Remove</button>}</li>)}</ul>}</div></div>
      {permissions.includes('organisation.availability.manage') && <div className="mt-5 grid gap-6 border-t pt-4 md:grid-cols-2"><form onSubmit={(event) => { const data = new FormData(event.currentTarget); void save(event, 'schedules', { weekday: Number(data.get('weekday')), starts_at_local: String(data.get('starts_at_local')), ends_at_local: String(data.get('ends_at_local')), overnight: data.has('overnight'), timezone: 'Europe/London' }); }} className="space-y-2"><h4 className="font-semibold">Add working interval</h4><label className="block text-sm">Day<select name="weekday" className="mt-1 block w-full rounded border p-2">{['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'].map((day, index) => <option key={day} value={index}>{day}</option>)}</select></label><label className="block text-sm">Start<input name="starts_at_local" type="time" required className="mt-1 block w-full rounded border p-2" /></label><label className="block text-sm">End<input name="ends_at_local" type="time" required className="mt-1 block w-full rounded border p-2" /></label><label className="flex gap-2 text-sm"><input name="overnight" type="checkbox" />Overnight</label><button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm text-white">Add hours</button></form>
      <form onSubmit={(event) => { const data = new FormData(event.currentTarget); void save(event, 'exceptions', { kind: String(data.get('kind')), reason: String(data.get('reason')), starts_at: londonDateTimeToIso(String(data.get('starts_at'))), ends_at: londonDateTimeToIso(String(data.get('ends_at'))) }); }} className="space-y-2"><h4 className="font-semibold">Add exception</h4><label className="block text-sm">Kind<select name="kind" className="mt-1 block w-full rounded border p-2"><option value="unavailable">Unavailable</option><option value="available">Additional availability</option></select></label><label className="block text-sm">Reason<input name="reason" required className="mt-1 block w-full rounded border p-2" /></label><label className="block text-sm">Starts<input name="starts_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label><label className="block text-sm">Ends<input name="ends_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label><button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm text-white">Add exception</button></form></div>}
      <form onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); setBusy(true); void api<Result>(`${path}/check`, { method: 'POST', body: JSON.stringify({ starts_at: londonDateTimeToIso(String(data.get('starts_at'))), ends_at: londonDateTimeToIso(String(data.get('ends_at'))) }) }).then(setResult).catch((error) => setMessage((error as Error).message)).finally(() => setBusy(false)); }} className="mt-5 grid gap-3 border-t pt-4 sm:grid-cols-2"><h4 className="sm:col-span-2 font-semibold">Check schedule availability (UK local time)</h4><label className="text-sm">Starts<input name="starts_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label><label className="text-sm">Ends<input name="ends_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label><button disabled={busy} className="rounded border px-4 py-2 text-sm">Check availability</button>{result && <p role="status" className="text-sm">{result.available ? 'Available by schedule' : `Unavailable: ${result.reasons.join(', ')}`}</p>}</form>
    </>}
  </section>;
}

'use client';

import { FormEvent, useState } from 'react';
import { api } from '@/lib/browser-api';
import { usePublicModal } from '@/components/public-modal-provider';

function londonInstant(date: string, time: string): string {
  const nominal = new Date(`${date}T${time}:00Z`);
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(nominal);
  const values = Object.fromEntries(parts.map(part => [part.type, part.value]));
  const localAsUtc = Date.UTC(Number(values.year), Number(values.month) - 1, Number(values.day), Number(values.hour), Number(values.minute));
  return new Date(nominal.getTime() - (localAsUtc - nominal.getTime())).toISOString();
}

type CollectionDate = { value: string; label: string };

export function PublicAvailability({ hostname, dates }: { hostname: string; dates: CollectionDate[] }) {
  const { openQuote } = usePublicModal();
  const [date, setDate] = useState('');
  const [window, setWindow] = useState('08:00|11:00');
  const [notice, setNotice] = useState('Choose a date and preferred collection window to check current resources.');
  const [busy, setBusy] = useState(false);
  const windows = [
    { label: '08:00–11:00', value: '08:00|11:00' },
    { label: '11:00–14:00', value: '11:00|14:00' },
    { label: '14:00–17:00', value: '14:00|17:00' },
  ];

  async function check(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!date) { setNotice('Choose a collection date to check.'); return; }
    const [startTime, endTime] = window.split('|');
    if (endTime <= startTime) { setNotice('Choose an end time after the start time.'); return; }
    setBusy(true); setNotice('Checking the provider’s current vehicle and verified driver availability…');
    let resultNotice = 'Availability could not be checked right now. You can still request this preferred date.';
    try {
      const result = await api<{ data: { available: boolean; status: string; reservation_created: false } }>(`/public/websites/${encodeURIComponent(hostname)}/availability/check`, {
        method: 'POST', body: JSON.stringify({ starts_at: londonInstant(date, startTime), ends_at: londonInstant(date, endTime) }),
      });
      resultNotice = result.data.available ? 'This preferred window appears to fit the current schedule. The provider will confirm the date with your quotation and booking.' : 'This is a preferred collection window, not a confirmed booking time. The team will confirm the date with your quotation.';
      setNotice(resultNotice);
    } catch (error) { resultNotice = `${(error as Error).message} You can still add your preferred date to a quotation request.`; setNotice(resultNotice); }
    finally { setBusy(false); }
    openQuote({ date, window: `${startTime}–${endTime}`, coverageNotice: resultNotice });
  }

  return <aside className="mva-slot-card">
    <h3>When suits you?</h3>
    <p className="mva-availability-hint">Choose a preferred collection date</p>
    <form onSubmit={(event) => void check(event)} className="mva-availability-form">
      <div className="mva-availability-dates" role="group" aria-label="Preferred collection date">
        {dates.map(option => <button key={option.value} type="button" className={`mva-slot-choice${date === option.value ? ' active' : ''}`} aria-pressed={date === option.value} onClick={() => setDate(option.value)}>{option.label}</button>)}
      </div>
      <span className="mva-availability-label">Collection window</span>
      <div className="mva-availability-windows" role="group" aria-label="Preferred collection window">
        {windows.map(option => <button key={option.value} type="button" className={`mva-slot-choice${window === option.value ? ' active' : ''}`} aria-pressed={window === option.value} onClick={() => setWindow(option.value)}>{option.label}</button>)}
      </div>
      <button className="mva-button mva-button-lime" disabled={busy}>{busy ? 'Checking…' : 'Use this preferred window'} <span aria-hidden="true">→</span></button>
    </form>
    <p role="status" aria-live="polite" className="mva-availability-status">{notice}</p>
    <small>Your preferred date is confirmed by the team when your booking is accepted.</small>
  </aside>;
}

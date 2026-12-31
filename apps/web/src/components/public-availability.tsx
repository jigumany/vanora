'use client';

import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';
import { usePublicModal } from '@/components/public-modal-provider';

type CandidateWindow = { starts_at: string; ends_at: string; label: string; status: 'available' | 'limited' | 'unavailable' | 'provisional' };
type CandidateDay = { date: string; windows: CandidateWindow[] };
type Candidates = { timezone: string; first_candidate_date: string; last_candidate_date: string; from_date: string; through_date: string; days: CandidateDay[] };

export function PublicAvailability({ hostname, transportServiceId }: { hostname: string; transportServiceId?: string }) {
  const { openQuote } = usePublicModal();
  const [date, setDate] = useState('');
  const [window, setWindow] = useState('');
  const [candidates, setCandidates] = useState<Candidates | null>(null);
  const [notice, setNotice] = useState('Loading current collection windows…');
  const [busy, setBusy] = useState(false);
  const selectedDay = candidates?.days.find(day => day.date === date);
  const selectedWindow = selectedDay?.windows.find(option => option.starts_at === window);
  const firstSelectableDay = candidates?.days.find(day => day.windows.some(option => option.status !== 'unavailable'));

  const load = useCallback(async (fromDate?: string) => {
    setBusy(true);
    try {
      const query = new URLSearchParams();
      if (transportServiceId) query.set('transport_service_id', transportServiceId);
      if (fromDate) query.set('from_date', fromDate);
      const result = await api<{data: Candidates}>(`/public/websites/${encodeURIComponent(hostname)}/availability/candidates?${query}`);
      setCandidates(result.data);
      const firstDay = result.data.days.find(day => day.windows.some(option => option.status !== 'unavailable'));
      setDate(firstDay?.date ?? '');
      setWindow(firstDay?.windows.find(option => option.status === 'available' || option.status === 'limited' || option.status === 'provisional')?.starts_at ?? '');
      setNotice(firstDay?.windows.some(option => option.status === 'available' || option.status === 'limited')
        ? 'These windows reflect current verified schedules. Booking is confirmed only after your move is checked.'
        : firstDay ? 'Operating hours are available, but a verified vehicle and driver pair is not. Choose a preferred window for the provider to review.'
          : 'No collection windows are open in the current browsing range. You can still request an estimate and share your preferred date.');
    } catch (error) {
      setCandidates(null);
      setNotice(`${(error as Error).message} You can still request a quotation and give the team your preferred date.`);
    } finally { setBusy(false); }
  }, [hostname, transportServiceId]);

  useEffect(() => {
    const timer = globalThis.setTimeout(() => { void load(); }, 0);
    return () => globalThis.clearTimeout(timer);
  }, [load]);

  function chooseDate(nextDate: string) {
    const day = candidates?.days.find(option => option.date === nextDate);
    setDate(nextDate);
    setWindow(day?.windows.find(option => option.status === 'available' || option.status === 'limited')?.starts_at ?? day?.windows.find(option => option.status === 'provisional')?.starts_at ?? '');
  }

  function continueWithWindow() {
    if (!selectedDay || !selectedWindow) return;
    const detail = selectedWindow.status === 'available' ? 'This window currently has more than one verified vehicle and driver pair.'
      : selectedWindow.status === 'limited' ? 'This window currently has limited verified vehicle and driver availability.'
        : selectedWindow.status === 'provisional' ? 'This is a provisional window based on organisation hours; a verified vehicle and driver schedule is not configured.'
          : 'No verified vehicle and driver pair is currently available for this window.';
    const resultNotice = `${detail} The provider will recheck operational availability before confirming a booking.`;
    setNotice(resultNotice);
    openQuote({ date, window: selectedWindow.label, coverageNotice: resultNotice });
  }

  return <aside className="mva-slot-card" aria-busy={busy}>
    <h3>When suits you?</h3>
    <p className="mva-availability-hint">Dates and windows are checked against current operating schedules.</p>
    <div className="mva-availability-form">
      <div className="mva-availability-dates" role="group" aria-label="Preferred collection date">
        {candidates?.days.map(day => { const status = day.windows.some(option => option.status === 'available') ? 'Available' : day.windows.some(option => option.status === 'limited') ? 'Limited' : day.windows.some(option => option.status === 'provisional') ? 'Provisional' : 'Unavailable'; return <button key={day.date} type="button" disabled={busy || status === 'Unavailable'} className={`mva-slot-choice${date === day.date ? ' active' : ''}`} aria-pressed={date === day.date} onClick={() => chooseDate(day.date)}>{new Intl.DateTimeFormat('en-GB', { timeZone: candidates.timezone, weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(`${day.date}T12:00:00Z`))}<small>{status}</small></button>; })}
      </div>
      <span className="mva-availability-label">Collection window</span>
      {candidates?.days.length === 0 && <p className="mva-availability-status">No collection windows are open in the current booking horizon. You can still request an estimate and tell the provider your preferred date.</p>}
      <div className="mva-availability-windows" role="group" aria-label="Preferred collection window">
        {selectedDay?.windows.map(option => <button key={option.starts_at} type="button" disabled={busy || option.status === 'unavailable'} className={`mva-slot-choice${window === option.starts_at ? ' active' : ''}`} aria-pressed={window === option.starts_at} onClick={() => setWindow(option.starts_at)}>{option.label}<small>{option.status === 'available' ? 'Available' : option.status === 'limited' ? 'Limited' : option.status === 'provisional' ? 'Provisional' : 'Unavailable'}</small></button>)}
      </div>
      <div className="mva-availability-paging"><button type="button" disabled={busy || !candidates || candidates.from_date <= candidates.first_candidate_date} onClick={() => { if (!candidates) return; const previous = new Date(`${candidates.from_date}T12:00:00Z`); previous.setUTCDate(previous.getUTCDate() - 14); const first = new Date(`${candidates.first_candidate_date}T12:00:00Z`); void load(previous < first ? candidates.first_candidate_date : previous.toISOString().slice(0, 10)); }}>Previous dates</button><button type="button" disabled={busy || !candidates || candidates.through_date >= candidates.last_candidate_date} onClick={() => { if (!candidates) return; const next = new Date(`${candidates.through_date}T12:00:00Z`); next.setUTCDate(next.getUTCDate() + 1); void load(next.toISOString().slice(0, 10)); }}>More dates</button></div>
      <button type="button" className="mva-button mva-button-lime" disabled={busy || !selectedWindow} onClick={continueWithWindow}>{busy ? 'Loading…' : 'Use this preferred window'} <span aria-hidden="true">→</span></button>
    </div>
    <p role="status" aria-live="polite" className="mva-availability-status">{notice}</p>
    <small>This is a preferred window, not a confirmed booking time. {firstSelectableDay && date !== firstSelectableDay.date ? 'Other dates can also be browsed.' : ''}</small>
  </aside>;
}

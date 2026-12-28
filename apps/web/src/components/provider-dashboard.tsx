'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/browser-api';

type Attention = { key: string; label: string; count: number; href: string };
type DashboardRow = { id: string; status: string; quote_number?: string; customer_name?: string; reference?: string; allocation_status?: string; confirmed_start?: string | null; requested_start?: string | null };
type DashboardData = {
  metrics: Record<string, number>;
  outstanding_by_currency: Array<{ currency: string; invoice_count: number; balance_minor: number }>;
  attention: Attention[];
  recent_quotations: DashboardRow[];
  upcoming_bookings: DashboardRow[];
  unread_messages: number | null;
  updated_at: string;
};

const emptyData: DashboardData = { metrics: {}, outstanding_by_currency: [], attention: [], recent_quotations: [], upcoming_bookings: [], unread_messages: null, updated_at: '' };
const formatMoney = (amount: number, currency: string) => new Intl.NumberFormat('en-GB', { style: 'currency', currency }).format(amount / 100);
const formatDate = (value: string | null | undefined) => value ? new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/London' }).format(new Date(value)) : 'Schedule to be agreed';

export function ProviderDashboard({ organisationId }: { organisationId: string; permissions: string[] }) {
  const [data, setData] = useState(emptyData);
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');

  const refresh = useCallback(async (signal?: AbortSignal) => {
    try {
      const result = await api<{ data: DashboardData }>(`/organisations/${organisationId}/overview`, { signal });
      if (signal?.aborted) return;
      setData(result.data);
      setState('ready');
      setError('');
    } catch (cause) {
      if (signal?.aborted) return;
      setError((cause as Error).message || 'The overview could not be refreshed.');
      setState('error');
    }
  }, [organisationId]);

  useEffect(() => {
    const controller = new AbortController();
    const initial = window.setTimeout(() => void refresh(controller.signal), 0);
    const interval = window.setInterval(() => void refresh(controller.signal), 60_000);
    return () => { window.clearTimeout(initial); window.clearInterval(interval); controller.abort(); };
  }, [refresh]);

  const metric = (key: string) => data.metrics[key] ?? 0;
  const outstandingTotal = data.outstanding_by_currency.map(item => formatMoney(item.balance_minor, item.currency)).join(' · ') || '£0.00';
  const outstandingCount = data.outstanding_by_currency.reduce((sum, item) => sum + item.invoice_count, 0);
  const tasks = data.attention;

  return <section className="provider-overview" aria-labelledby="provider-dashboard-title">
    <header className="provider-overview-head">
      <div><p className="provider-overview-kicker">Business overview</p><h2 id="provider-dashboard-title">Today’s workload</h2><p>Follow customer demand from the first request through delivery.</p></div>
      <div className="provider-overview-refresh"><span>{data.updated_at ? `Updated ${formatDate(data.updated_at)}` : 'Loading live overview'}</span><button type="button" onClick={() => void refresh()} disabled={state === 'loading'}>{state === 'loading' ? 'Updating…' : 'Refresh'}</button></div>
    </header>

    {state === 'loading' && <p role="status" className="provider-overview-message">Loading your organisation overview…</p>}
    {state === 'error' && <p role="alert" className="provider-overview-message is-error">{error}</p>}
    {state === 'ready' && <>
      <div className={`provider-overview-priority${tasks.length ? '' : ' is-clear'}`}>
        <span className="provider-priority-mark" aria-hidden="true">{tasks.length ? '!' : '✓'}</span>
        <div className="provider-priority-copy"><span>{tasks.length ? 'NEXT ACTION' : 'WORKFLOW STATUS'}</span><strong>{tasks.length ? tasks[0].label : 'You’re all caught up'}</strong><p>{tasks.length ? `${tasks[0].count} ${tasks[0].count === 1 ? 'item is' : 'items are'} waiting in the workspace.` : 'New customer requests and bookings will appear here.'}</p></div>
        {tasks.length > 0 && <Link href={tasks[0].href}>Open workspace <span aria-hidden="true">→</span></Link>}
      </div>
      <div className="provider-overview-stats" aria-label="Business performance and workload">
        <Link href="/app/quotations" className="provider-overview-stat"><span>Requests to review</span><strong>{metric('requests_to_review')}</strong><small>Current customer demand</small></Link>
        <Link href="/app/quotations" className="provider-overview-stat"><span>Quotes to prepare</span><strong>{metric('quotes_to_prepare')}</strong><small>Drafts needing action</small></Link>
        <Link href="/app/bookings" className="provider-overview-stat"><span>Bookings to confirm</span><strong>{metric('bookings_to_confirm')}</strong><small>Awaiting a schedule</small></Link>
        <Link href="/app/bookings" className="provider-overview-stat"><span>Upcoming moves</span><strong>{metric('upcoming_moves')}</strong><small>{metric('bookings_to_allocate')} need allocation</small></Link>
        {Object.hasOwn(data.metrics, 'outstanding_invoice_count') && <Link href="/app/invoices" className="provider-overview-stat"><span>Outstanding invoices</span><strong>{outstandingTotal}</strong><small>{outstandingCount} unpaid invoice{outstandingCount === 1 ? '' : 's'}</small></Link>}
      </div>

      <div className="provider-overview-lower">
        <section className="provider-action-queue" aria-labelledby="provider-action-title">
          <div className="provider-panel-heading"><div><p className="provider-overview-kicker">What needs attention</p><h3 id="provider-action-title">Next actions</h3></div><span>{tasks.length ? `${tasks.length} ${tasks.length === 1 ? 'task' : 'tasks'}` : 'All clear'}</span></div>
          {tasks.length ? <ol>{tasks.map((task, index) => <li key={task.key}><span className="provider-action-number">{String(index + 1).padStart(2, '0')}</span><div><strong>{task.label}</strong><p>{task.count} {task.count === 1 ? 'record' : 'records'} need attention.</p></div><Link href={task.href}>Open <span aria-hidden="true">→</span></Link></li>)}</ol> : <div className="provider-all-clear"><span aria-hidden="true">✓</span><div><strong>No actions are waiting</strong><p>New requests will be added to this list automatically.</p></div></div>}
        </section>
        <section className="provider-action-queue" aria-labelledby="provider-activity-title">
          <div className="provider-panel-heading"><div><p className="provider-overview-kicker">Sales pipeline · last 30 days</p><h3 id="provider-activity-title">Quotation activity</h3></div><Link href="/app/quotations">All quotations →</Link></div>
          <div className="provider-activity-summary"><span><strong>{metric('quotes_issued_30_days')}</strong> issued</span><span><strong>{metric('quotes_accepted_30_days')}</strong> accepted</span></div>
          {data.recent_quotations.length ? <ul>{data.recent_quotations.map(quote => <li key={quote.id}><span className="provider-action-number" aria-hidden="true">{quote.status === 'issued' ? '↗' : quote.status === 'accepted' ? '✓' : '•'}</span><div><strong>{quote.quote_number ?? 'Quotation'}</strong><p>{quote.customer_name ? `${quote.customer_name} · ` : ''}{quote.status.replaceAll('_', ' ')}</p></div><Link href="/app/quotations">Review</Link></li>)}</ul> : <p className="provider-all-clear">No quotations have been recorded yet.</p>}
        </section>
        <section className="provider-action-queue" aria-labelledby="provider-upcoming-title">
          <div className="provider-panel-heading"><div><p className="provider-overview-kicker">Operations</p><h3 id="provider-upcoming-title">Upcoming confirmed moves</h3></div><Link href="/app/bookings">Dispatch board →</Link></div>
          {data.upcoming_bookings.length ? <ul>{data.upcoming_bookings.map(booking => <li key={booking.id}><span className="provider-action-number" aria-hidden="true">→</span><div><strong>{booking.reference}</strong><p>{formatDate(booking.confirmed_start ?? booking.requested_start)} · {booking.customer_name}</p></div><span className={`provider-booking-state${booking.allocation_status === 'allocated' ? ' is-ready' : ''}`}>{booking.allocation_status === 'allocated' ? 'Allocated' : 'Needs allocation'}</span></li>)}</ul> : <p className="provider-all-clear">No upcoming confirmed moves.</p>}
        </section>
      </div>
      <p className="provider-overview-footnote">Counts are tenant-wide and permission-scoped. Invoice balances use confirmed financial entries and remain grouped by currency. Quotation activity covers the last 30 days.</p>
    </>}
  </section>;
}

'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';
import { NewRequest } from './new-request';
import { useRouter } from 'next/navigation';
import { Action, Badge, DataTable, Icon, money, PageHeader, Panel, StatCard } from './ui';

type Row = { id: string; customer_name: string; status: string; quote_number: string; reference: string; confirmed_start?: string; requested_start?: string; allocation_status: string };
export type Overview = {
  metrics: Record<string, number>;
  quotation_pipeline: Record<string, number>;
  quotation_activity: { day: string; issued: number; accepted: number }[];
  outstanding_by_currency: { balance_minor: number; currency: string }[];
  attention: { key: string; label: string; count: number; href: string }[];
  recent_quotations: Row[];
  upcoming_bookings: Row[];
  updated_at: string;
};

export function useOverview(id: string) {
  const [data, setData] = useState<Overview>();
  const [error, setError] = useState('');
  useEffect(() => {
    if (!id) return;
    const controller = new AbortController();
    const refresh = () => api<{ data: Overview }>('/organisations/' + id + '/overview', { signal: controller.signal })
      .then(response => {
        if (!controller.signal.aborted) {
          setData(response.data);
          setError('');
        }
      }).catch(() => { if (!controller.signal.aborted) setError('Unable to refresh the overview.'); });
    void refresh();
    const timer = setInterval(refresh, 60000);
    return () => { controller.abort(); clearInterval(timer); };
  }, [id]);
  return { data, error };
}

const formatDate = (value?: string) => value ? new Date(value).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/London' }) : 'To be agreed';

export function Dashboard({ data, error, permissions, organisationId }: { data?: Overview; error: string; permissions: string[]; organisationId: string }) {
  const router = useRouter();
  const can = (key: string) => permissions.includes('organisation.' + key);
  const quotes = can('quotations.view');
  const bookings = can('bookings.view');
  const metrics = data?.metrics ?? {};
  const pipeline = data?.quotation_pipeline ?? {};
  const activity = data?.quotation_activity ?? [];
  const maximum = Math.max(1, ...activity.flatMap(day => [day.issued, day.accepted]));
  const open = (pipeline.issued ?? 0) + (pipeline.draft ?? 0) + (pipeline.needs_review ?? 0);
  return <>
    <PageHeader title="Overview" description={'Your transport business at a glance.' + (data?.updated_at ? ' Updated ' + new Date(data.updated_at).toLocaleDateString('en-GB', { dateStyle: 'long', timeZone: 'Europe/London' }) + '.' : '')}>
      {can('website.view') && <Action href="/app/website" icon="external">Website & media</Action>}
      {quotes && can('quote-requests.manage') && can('services.view') ? <NewRequest organisationId={organisationId} onCreated={id => router.push('/app/quotations?request=' + id)}/> :
        quotes && <Action href="/app/quotations?queue=review" icon="quote" primary>Review requests</Action>}
    </PageHeader>
    {error && <p role="alert" className="crm-v2-notice is-error">{error}</p>}
    {!data ? !error && <div className="card empty" role="status">Loading business activity…</div> : <>
      <div className="hero-spark">
        <div><h2>Your operations, at a glance</h2>
          <p>{data.attention.map(item => item.label + ' (' + item.count + ')').join(' · ') || 'No outstanding actions'}</p>
        </div>
        <div className="spark-actions">
          {quotes && <Action href="/app/quotations?queue=review" icon="quote">Open review queue</Action>}
          {bookings && <Action href="/app/bookings?view=board" icon="truck" primary>Dispatch board</Action>}
        </div>
      </div>
      <div className="cards">
        {quotes && <StatCard label="Open quotations" value={open} detail="Awaiting a customer or review" icon="quote"/>}
        {bookings && <StatCard label="Upcoming bookings" value={metrics.upcoming_moves} detail={data.upcoming_bookings.length ? 'Next job: ' + formatDate(data.upcoming_bookings[0].confirmed_start ?? data.upcoming_bookings[0].requested_start) : 'No confirmed moves'} icon="calendar" colour="blue"/>}
        {can('invoices.view') && <StatCard label="Outstanding invoices" value={data.outstanding_by_currency.map(item => money(item.balance_minor, item.currency)).join(' · ') || '£0.00'} detail={metrics.outstanding_invoice_count + ' outstanding invoices'} icon="pound" colour="amber"/>}
        {can('vehicles.view') && <StatCard label="Active vehicles" value={metrics.vehicles_active + ' / ' + metrics.vehicles_total} detail="Check availability before allocation" icon="truck" colour="green"/>}
      </div>
      <div className="grid2">
        {quotes && <Panel title="Quotation activity" subtitle="Last 7 days · current status by last update" action={<Link className="panel-link" href="/app/quotations">View quotations</Link>}>
          <div className="pad">
            <div className="legend"><span><i className="dot light"/>Issued</span><span><i className="dot"/>Accepted</span></div>
            {activity.every(day => day.issued === 0 && day.accepted === 0) ?
              <p className="empty activity-empty">No quotations were issued or accepted in the last 7 days.</p> : <>
                <div className="chart">{activity.map(day => <div className="barpair" key={day.day} title={day.day + ' · ' + day.issued + ' issued, ' + day.accepted + ' accepted'}>
                  <i className="bar" style={{ height: day.issued / maximum * 100 + '%' }}/><i className="bar actual" style={{ height: day.accepted / maximum * 100 + '%' }}/>
                </div>)}</div>
                <div className="chart-label">{activity.map(day => <span key={day.day}>{day.day}<small className="cell-sub">{day.issued} / {day.accepted}</small></span>)}</div>
              </>}
          </div>
        </Panel>}
        <Panel title="Needs attention" subtitle="Prioritise the work that matters">
          {data.attention.map(item => <Link className="task" href={item.href} key={item.key}>
            <span className="tile amber"><Icon name="alert"/></span><span><b>{item.label}</b><small className="cell-sub">{item.count} awaiting action</small></span><Icon name="chev"/>
          </Link>)}
          {!data.attention.length && <p className="empty">All caught up</p>}
          {can('pricing.view') && <Link className="task" href="/app/pricing"><span className="tile green"><Icon name="price"/></span><span><b>Pricing rules</b><small className="cell-sub">Check your active rates</small></span><Icon name="chev"/></Link>}
        </Panel>
      </div>
      {bookings && <Panel title="Upcoming bookings" subtitle="Next jobs in your schedule" action={<Link href="/app/bookings" className="panel-link">All bookings</Link>}>
        <DataTable headers={['Booking', 'Customer', 'Schedule', 'Allocation', 'Status']} empty="No upcoming confirmed bookings." rows={data.upcoming_bookings.map(row => ({
          id: row.id, cells: [<Link key="ref" href={'/app/bookings?record=' + row.id}>{row.reference}</Link>, row.customer_name, formatDate(row.confirmed_start ?? row.requested_start), row.allocation_status, <Badge key="status" status={row.status}/>],
        }))}/>
      </Panel>}
      {quotes && <div className="mt"><Panel title="Recent quotations"><DataTable headers={['Reference','Customer','Status']} rows={data.recent_quotations.map(row => ({
        id: row.id, cells: [<Link key="ref" href={'/app/quotations?record=' + row.id}>{row.quote_number}</Link>, row.customer_name, <Badge key="status" status={row.status}/>],
      }))}/></Panel></div>}
    </>}
  </>;
}


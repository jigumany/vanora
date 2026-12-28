import { NewRequest } from './new-request';
import { useState } from 'react';
import { Badge, DataTable, Icon, money, PageHeader, Pipeline, Search, Tabs } from './ui';
import type { Overview } from './overview';
import { journeyStop, type Quote, type ProviderRequest } from '../phase04-workspace';

const date = (value?: string) => value ? new Date(value).toLocaleDateString('en-GB') : '—';
const journey = (value: unknown) => <>{journeyStop(value, 'collection')} <Icon name="arrow"/> {journeyStop(value, 'delivery')}</>;
const filters = ['All', 'Needs review', 'Draft', 'Issued', 'Accepted', 'Expired', 'Withdrawn'];

export function Quotations({ data, quotes, requests, status, filter, search, onSearch, page, pages, onPage, open, review, dates, onDates, loading, create }: {
  data?: Overview; quotes: Quote[]; requests: ProviderRequest[]; status: string; filter: (value: string) => void;
  search: string; onSearch: (value: string) => void; page: number; pages: number; onPage: (value: number) => void;
  open: (quote: Quote) => void; review: (request: ProviderRequest) => void; dates: string[]; onDates: (value: string[]) => void; loading: boolean;
  create?: { organisationId: string; onCreated: (id: string) => void };
}) {
  const [draft, setDraft] = useState(search);
  const pipeline = data?.quotation_pipeline ?? {};
  const total = Object.values(pipeline).reduce((sum, count) => sum + Number(count), 0);
  const queue = status === 'Needs review';
  return <>
    <PageHeader title="Quotations" description="Manage enquiries, customer inventory, instant quotes and exceptions.">
      {create && <NewRequest {...create}/>}
      {!create && <button className="btn primary" onClick={() => filter('Needs review')}><Icon name="quote"/>Review requests</button>}
    </PageHeader>
    <Pipeline selected={status} onSelect={filter} stages={[
      { label: 'Needs review', count: data?.metrics.requests_to_review ?? 0, icon: 'alert', colour: 'amber' },
      { label: 'Issued', count: Number(pipeline.issued ?? 0), icon: 'quote', colour: 'blue' },
      { label: 'Accepted', count: Number(pipeline.accepted ?? 0), icon: 'check', colour: 'green' },
      { label: 'All', count: total, icon: 'box' },
    ]}/>
    <section className="card">
      <Tabs names={filters} current={status} onChange={filter}/>
      <form className="filters" onSubmit={event => { event.preventDefault(); onSearch(draft); }}>
        <Search value={draft} onChange={value => { setDraft(value); if (!value) onSearch(''); }} placeholder="Search quote, customer or postcode…"/>
        <label>From <input type="date" value={dates[0]} max={dates[1]} onChange={event => onDates([event.target.value, dates[1]])}/></label>
        <label>To <input type="date" value={dates[1]} min={dates[0]} onChange={event => onDates([dates[0], event.target.value])}/></label>
        <button className="btn">Search</button>
      </form>
      {loading ? <p className="empty" role="status">Loading records…</p> : queue ?
        <DataTable headers={['Received','Customer','Journey','Inventory','Status','']} rows={requests.map(request => ({
          id: request.public_id, cells: [date(request.created_at), <b key="customer">{request.contact_name}<small className="cell-sub">{request.contact_email}</small></b>,
            journey(request.journey), request.inventory_confirmed ? 'Confirmed' : 'Review required', <Badge key="badge" status={request.status}/>,
            <button key="open" className="btn" onClick={() => review(request)}>Review</button>],
        }))}/> :
        <DataTable headers={['Reference / date','Customer','Journey','Image analysis','Total','Status','']} rows={quotes.map(quote => {
          const revision = quote.revisions?.find(row => row.revision === quote.latest_revision);
          return { id: quote.id, cells: [
            <button key="ref" className="panel-link" onClick={() => open(quote)}>{quote.quote_number}<small className="cell-sub">{date(quote.created_at)}</small></button>,
            <b key="customer">{quote.request.contact_name}<small className="cell-sub">{quote.request.contact_email}</small></b>,
            journey(quote.request.journey), quote.request.analysis_status?.replaceAll('_', ' ') ?? '—',
            money(revision?.total_minor, revision?.currency ?? 'GBP'), <Badge key="badge" status={quote.status}/>,
            <button key="open" className="btn" onClick={() => open(quote)}>Open</button>,
          ]};
        })}/>}
      <div className="footer-row"><span>Page {page} of {pages}</span>
        <div className="head-actions"><button className="btn" disabled={page <= 1 || loading} onClick={() => onPage(page - 1)}>Previous</button>
          <button className="btn" disabled={page >= pages || loading} onClick={() => onPage(page + 1)}>Next</button></div>
      </div>
    </section>
  </>;
}


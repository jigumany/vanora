'use client';

import { FormEvent, useCallback, useEffect, useMemo, useState } from 'react';
import { PageHeader, Search, StatCard, Tabs } from './crm-v2/ui';
import { useRouter } from 'next/navigation';
import { api, downloadPrivatePdf, Organisation } from '@/lib/browser-api';

type View = 'customers' | 'invoices' | 'inbox';
type Resource<T> = { data: T; meta?: { total: number; current_page: number; last_page: number }; integrations?: { email: boolean; whatsapp: boolean } };
type Customer = { id: string; name: string; email: string; phone: string | null; quotation_count: number; booking_count: number; last_activity_at: string };
type CustomerDetail = Customer & { quote_requests: Array<{ id: string; status: string; service: string | null; created_at: string; journey: Record<string, unknown>; items: Array<{ name: string; quantity: number }> }>; quotations: Array<{ public_id: string; quote_request_id: string; quote_number: string; status: string; latest_revision: number; created_at: string }>; bookings: Array<{ id: string; reference: string; status: string; payment_status: string; total_minor: number; currency: string; created_at: string }>; invoices: Invoice[]; communications: Array<{ id: string; channel: 'email' | 'whatsapp'; subject: string | null; last_message_at: string | null; last_message: Message | null }> };
type Invoice = { id: string; invoice_number: string; status: string; currency: string; subtotal_minor: number; tax_minor: number; total_minor: number; paid_minor: number; balance_minor: number; issued_at: string; due_at: string | null; customer: { name: string; email: string; phone?: string | null }; booking: { id: string; reference: string; status: string }; lines: Array<{ description: string; quantity: string; unit_amount_minor: number; total_minor: number }>; payments?: Array<{ public_id: string; kind: string; status: string; amount_minor: number; currency: string; method: string | null; external_reference: string | null; reason: string; occurred_at: string }> };
type Conversation = { public_id: string; customer_name: string; customer_email: string; channel: 'email' | 'whatsapp'; subject: string | null; quote_request_id: string | null; quotation_id: string | null; booking_id: string | null; latest_message: Message | null };
type Message = { public_id: string; kind: string; direction: string; delivery_status: string; subject: string | null; body: string; read_at: string | null; created_at: string };

const money = (amount: number, currency: string) => new Intl.NumberFormat('en-GB', { style: 'currency', currency }).format(amount / 100);
const date = (value: string | null) => value ? new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'Europe/London' }).format(new Date(value)) : 'Not set';

export function CrmWorkspace({ organisation, view, permissions }: { organisation: Organisation; view: View; permissions: string[] }) {
  const router = useRouter();
  const base = `/organisations/${organisation.id}`;
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [customer, setCustomer] = useState<CustomerDetail | null>(null);
  const [invoices, setInvoices] = useState<Invoice[]>([]);
  const [selectedInvoice, setSelectedInvoice] = useState<Invoice | null>(null);
  const [conversations, setConversations] = useState<Conversation[]>([]);
  const [messages, setMessages] = useState<Message[]>([]);
  const [selectedConversation, setSelectedConversation] = useState<Conversation | null>(null);
  const [notice, setNotice] = useState('');
  const [isError, setIsError] = useState(false);
  const [busy, setBusy] = useState(false);
  const [filter, setFilter] = useState('All');
  const [search, setSearch] = useState('');
  const [integration, setIntegration] = useState<{ email: boolean; whatsapp: boolean }>({ email: false, whatsapp: false });
  const canIssue = permissions.includes('organisation.invoices.manage');
  const canRecordPayments = permissions.includes('organisation.payments.manage');
  const notify = (message: string, error = false) => { setNotice(message); setIsError(error); };

  const refresh = useCallback(async (signal?: AbortSignal) => {
    try {
      if (view === 'customers') setCustomers((await api<Resource<Customer[]>>(`${base}/customers?per_page=100${search ? `&search=${encodeURIComponent(search)}` : ''}`, { signal })).data);
      if (view === 'invoices') setInvoices((await api<Resource<Invoice[]>>(`${base}/invoices?per_page=100${search ? `&search=${encodeURIComponent(search)}` : ''}`, { signal })).data);
      if (view === 'inbox') {
        const result = await api<Resource<Conversation[]>>(`${base}/communications?per_page=100`, { signal });
        setConversations(result.data); setIntegration(result.integrations ?? { email: false, whatsapp: false });
      }
    } catch (error) { if (!signal?.aborted) notify((error as Error).message, true); }
  }, [base, search, view]);

  useEffect(() => {
    const controller = new AbortController();
    const load = async () => {
      try {
        if (view === 'customers') setCustomers((await api<Resource<Customer[]>>(`${base}/customers?per_page=100${search ? `&search=${encodeURIComponent(search)}` : ''}`, { signal: controller.signal })).data);
        if (view === 'invoices') setInvoices((await api<Resource<Invoice[]>>(`${base}/invoices?per_page=100${search ? `&search=${encodeURIComponent(search)}` : ''}`, { signal: controller.signal })).data);
        if (view === 'inbox') {
          const result = await api<Resource<Conversation[]>>(`${base}/communications?per_page=100`, { signal: controller.signal });
          setConversations(result.data); setIntegration(result.integrations ?? { email: false, whatsapp: false });
        }
      } catch (error) { if (!controller.signal.aborted) notify((error as Error).message, true); }
    };
    void load();
    return () => controller.abort();
  }, [base, search, view]);

  useEffect(() => {
    if (view !== 'inbox' || selectedConversation) return;
    const requestedId = new URLSearchParams(window.location.search).get('conversation');
    const thread = conversations.find(item => item.public_id === requestedId);
    if (!thread) return;
    const controller = new AbortController();
    const load = async () => {
      try {
        const result = await api<Resource<Message[]>>(`${base}/communications/${thread.public_id}/messages`, { signal: controller.signal });
        if (controller.signal.aborted) return;
        setSelectedConversation(thread); setMessages(result.data);
        await api(`${base}/communications/${thread.public_id}/read`, { method: 'POST', body: '{}', signal: controller.signal });
      } catch (error) { if (!controller.signal.aborted) notify((error as Error).message, true); }
    };
    void load();
    return () => controller.abort();
  }, [base, conversations, selectedConversation, view]);

  async function openCustomer(id: string) {
    setBusy(true);
    try { setCustomer((await api<Resource<CustomerDetail>>(`${base}/customers/${id}`)).data); }
    catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function openConversation(thread: Conversation) {
    setSelectedConversation(thread); setBusy(true);
    try {
      const [result] = await Promise.all([
        api<Resource<Message[]>>(`${base}/communications/${thread.public_id}/messages`),
        api(`${base}/communications/${thread.public_id}/read`, { method: 'POST', body: '{}' }),
      ]);
      setMessages(result.data);
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function startConversation(customerEmail: string, requestId: string, channel: 'email' | 'whatsapp', quotationId?: string) {
    setBusy(true);
    try {
      const result = await api<Resource<Conversation>>(`${base}/communications`, { method: 'POST', body: JSON.stringify({ customer_email: customerEmail, quote_request_id: requestId, quotation_id: quotationId, channel }) });
      await refresh();
      if (channel === 'whatsapp') notify('Conversation created. WhatsApp is disconnected, so messages cannot be sent.');
      else router.push(`/app/inbox?conversation=${encodeURIComponent(result.data.public_id)}`);
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function sendMessage(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!selectedConversation) return;
    const form = event.currentTarget; const data = new FormData(form); const kind = String(data.get('kind'));
    setBusy(true);
    try {
      const result = await api<Resource<Message>>(`${base}/communications/${selectedConversation.public_id}/messages`, { method: 'POST', body: JSON.stringify({ kind, subject: String(data.get('subject')) || null, body: String(data.get('body')) }) });
      setMessages(current => [...current, result.data]); form.reset(); await refresh();
      notify(kind === 'email' ? (result.data.delivery_status === 'not_configured' ? 'Email delivery is not configured. The message was saved but not sent.' : 'Email queued for delivery. The conversation will show sent only after the mail transport confirms it.') : kind === 'whatsapp' ? 'WhatsApp is disconnected. The message was saved as not configured and was not sent.' : kind === 'note' ? 'Internal note saved.' : 'Draft saved.');
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function issueInvoice(bookingId: string) {
    setBusy(true);
    try { await api(`${base}/bookings/${bookingId}/invoices`, { method: 'POST', body: '{}' }); await refresh(); notify('Invoice issued from the accepted booking snapshot.'); }
    catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function recordPayment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedInvoice) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const amountMinor = Number(values.get('amount_minor'));
    const occurredAt = String(values.get('occurred_at'));
    if (!Number.isSafeInteger(amountMinor) || amountMinor < 1 || !occurredAt) {
      notify('Enter a valid payment amount and date.', true);
      return;
    }
    setBusy(true);
    try {
      await api(`${base}/bookings/${encodeURIComponent(selectedInvoice.booking.id)}/financial-entries`, {
        method: 'POST',
        body: JSON.stringify({
          kind: 'payment', amount_minor: amountMinor, currency: selectedInvoice.currency,
          method: String(values.get('method')), external_reference: String(values.get('external_reference')) || null,
          idempotency_key: crypto.randomUUID(), reason: String(values.get('reason')),
          notes: String(values.get('notes')) || null, occurred_at: new Date(`${occurredAt}T12:00:00`).toISOString(),
        }),
      });
      const updated = await api<Resource<Invoice>>(`${base}/invoices/${encodeURIComponent(selectedInvoice.id)}`);
      setSelectedInvoice(updated.data);
      await refresh();
      form.reset();
      notify('External payment recorded against this booking. The invoice balance has been refreshed.');
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  const filteredCustomers = useMemo(() => customers, [customers]);
  const title = view === 'customers' ? 'Customers' : view === 'invoices' ? 'Invoices' : 'Communications';
  const subtitle = view === 'customers' ? 'One customer record across quote requests, quotations, bookings and invoices.' : view === 'invoices' ? 'Issued from accepted booking snapshots; balances use recorded financial entries.' : 'Customer email requests, internal notes and drafts in one tenant workspace.';

  return <section className="crm-v2-workspace">
    <PageHeader title={title} description={subtitle}>
      {view !== 'inbox' && <Search value={search} onChange={setSearch} placeholder={view === 'customers' ? 'Name, email or phone' : 'Invoice, customer or booking'}/>}
    </PageHeader>
    {view === 'invoices' && <div className="cards">
      <StatCard label="Invoices" value={invoices.length} detail="Current results" icon="billing"/>
      <StatCard label="Unpaid" value={invoices.filter(invoice => invoice.balance_minor > 0).length} detail="Outstanding balances" icon="pound" colour="amber"/>
      <StatCard label="Paid" value={invoices.filter(invoice => invoice.status === 'paid').length} detail="Settled invoices" icon="check" colour="green"/>
    </div>}
    {view !== 'inbox' && <Tabs names={view === 'invoices' ? ['All','Paid','Unpaid','Overdue'] : ['All','With bookings','With quotations']} current={filter} onChange={setFilter}/>}
    {view === 'inbox' && <Tabs names={['All','Email','WhatsApp']} current={filter} onChange={setFilter}/>} 
    {notice && <p role={isError ? 'alert' : 'status'} className={`crm-v2-notice ${isError ? 'is-error' : 'is-success'}`}>{notice}</p>}
    {view === 'customers' && <div className="card"><div className="panel-head"><div><h2>Customer directory</h2><p>Contact details are consolidated from tenant quote requests.</p></div><span className="crm-v2-count">{filteredCustomers.length} records</span></div><div className="table-wrap"><table className="table"><thead><tr><th>Customer</th><th>Quotations</th><th>Bookings</th><th>Last activity</th><th /></tr></thead><tbody>{filteredCustomers.map(item => <tr key={item.id}><td><strong>{item.name}</strong><small className="cell-sub">{item.email}{item.phone ? ` · ${item.phone}` : ''}</small></td><td>{item.quotation_count}</td><td>{item.booking_count}</td><td>{date(item.last_activity_at)}</td><td><button className="btn" onClick={() => void openCustomer(item.id)}>View history</button></td></tr>)}</tbody></table>{filteredCustomers.length === 0 && <p className="crm-v2-empty">No customer records match this search.</p>}</div></div>}
    {view === 'customers' && customer && <div className="crm-v2-card crm-v2-detail"><div className="panel-head"><div><p className="crm-v2-eyebrow">CUSTOMER RECORD</p><h2>{customer.name}</h2><p>{customer.email}{customer.phone ? ` · ${customer.phone}` : ''}</p></div><button className="btn" onClick={() => setCustomer(null)}>Close</button></div><div className="crm-v2-detail-grid"><RecordList title="Quote requests" rows={customer.quote_requests.map(row => ({ primary: row.service ?? 'Transport request', secondary: `${row.id} · ${row.status} · ${date(row.created_at)}` }))} /><RecordList title="Quotations" rows={customer.quotations.map(row => ({ primary: row.quote_number, secondary: `${row.status} · revision ${row.latest_revision}` }))} /><RecordList title="Bookings" rows={customer.bookings.map(row => ({ primary: row.reference, secondary: `${row.status} · ${money(row.total_minor, row.currency)}` }))} /><RecordList title="Invoices" rows={customer.invoices.map(row => ({ primary: row.invoice_number, secondary: `${row.status} · balance ${money(row.balance_minor, row.currency)}` }))} /><RecordList title="Communications" rows={customer.communications.map(row => ({ primary: row.subject || `${row.channel} conversation`, secondary: `${row.last_message?.delivery_status ?? 'open'} · ${date(row.last_message_at)}` }))} /></div><div className="crm-v2-actions">{customer.quote_requests[0] && <><button className="btn primary" disabled={busy} onClick={() => void startConversation(customer.email, customer.quote_requests[0].id, 'email', customer.quotations.find(quote => quote.quote_request_id === customer.quote_requests[0].id)?.public_id)}>Email customer</button><button className="btn" disabled={busy} onClick={() => void startConversation(customer.email, customer.quote_requests[0].id, 'whatsapp', customer.quotations.find(quote => quote.quote_request_id === customer.quote_requests[0].id)?.public_id)}>WhatsApp conversation</button></>}</div></div>}
    {view === 'invoices' && <div className="card"><div className="panel-head"><div><h2>Issued invoices</h2><p>Each invoice is an immutable snapshot linked to its accepted booking.</p></div><span className="crm-v2-count">{invoices.length} records</span></div><div className="table-wrap"><table className="table"><thead><tr><th>Invoice</th><th>Customer / booking</th><th>Issued</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th /></tr></thead><tbody>{invoices.filter(item => filter === "All" || (filter === "Unpaid" ? item.balance_minor > 0 : item.status === filter.toLowerCase())).map(item => <tr key={item.id}><td><strong>{item.invoice_number}</strong></td><td>{item.customer.name}<small className="cell-sub">{item.booking.reference}</small></td><td>{date(item.issued_at)}</td><td>{money(item.total_minor, item.currency)}</td><td>{money(item.paid_minor, item.currency)}</td><td><strong>{money(item.balance_minor, item.currency)}</strong></td><td><Status value={item.status} /></td><td><div className="flex gap-2"><button className="btn" onClick={async () => { try { setSelectedInvoice((await api<Resource<Invoice>>(`${base}/invoices/${item.id}`)).data); } catch (error) { notify((error as Error).message, true); } }}>View</button><button className="btn" onClick={() => void downloadPrivatePdf(`${base}/invoices/${item.id}/document`, {}, `${item.invoice_number}.pdf`).catch(error => notify((error as Error).message, true))}>PDF</button></div></td></tr>)}</tbody></table>{invoices.length === 0 && <p className="crm-v2-empty">No invoices have been issued. Issue one from an accepted booking record.</p>}</div></div>}
    {view === 'invoices' && selectedInvoice && <div className="crm-v2-card crm-v2-detail"><div className="panel-head"><div><p className="crm-v2-eyebrow">INVOICE DETAIL</p><h2>{selectedInvoice.invoice_number}</h2><p>{selectedInvoice.customer.name} · {selectedInvoice.customer.email} · Booking {selectedInvoice.booking.reference}</p></div><button className="btn" onClick={() => setSelectedInvoice(null)}>Close</button></div><div className="crm-v2-detail-grid"><RecordList title="Invoice lines" rows={selectedInvoice.lines.map(line => ({ primary: line.description, secondary: `${line.quantity} × ${money(line.unit_amount_minor, selectedInvoice.currency)} · ${money(line.total_minor, selectedInvoice.currency)}` }))} /><RecordList title="Recorded financial entries" rows={(selectedInvoice.payments ?? []).map(payment => ({ primary: `${payment.kind.replaceAll('_', ' ')} · ${money(payment.amount_minor, payment.currency)}`, secondary: `${payment.status} · ${payment.method ?? 'manual'}${payment.external_reference ? ` · ${payment.external_reference}` : ''} · ${date(payment.occurred_at)}` }))} /></div><div className="crm-v2-invoice-total"><span>Subtotal <strong>{money(selectedInvoice.subtotal_minor, selectedInvoice.currency)}</strong></span><span>Tax <strong>{money(selectedInvoice.tax_minor, selectedInvoice.currency)}</strong></span><span>Total <strong>{money(selectedInvoice.total_minor, selectedInvoice.currency)}</strong></span><span>Paid <strong>{money(selectedInvoice.paid_minor, selectedInvoice.currency)}</strong></span><span>Balance <strong>{money(selectedInvoice.balance_minor, selectedInvoice.currency)}</strong></span></div>{canRecordPayments && selectedInvoice.balance_minor > 0 && <form className="crm-v2-payment-form" onSubmit={event => void recordPayment(event)}><div><h3>Record an external payment</h3><p>This records money already received outside Vanora. It does not charge a card or move funds.</p></div><label>Amount ({selectedInvoice.currency})<input name="amount_minor" type="number" min="1" max={selectedInvoice.balance_minor} step="1" required inputMode="numeric" placeholder={`Up to ${money(selectedInvoice.balance_minor, selectedInvoice.currency)}`} /></label><label>Method<select name="method" defaultValue="bank_transfer"><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="external_card">External card terminal</option><option value="other">Other</option></select></label><label>Payment date<input name="occurred_at" type="date" required defaultValue={new Date().toISOString().slice(0, 10)} /></label><label>External reference<input name="external_reference" maxLength={120} /></label><label className="crm-v2-payment-wide">Reason<input name="reason" required maxLength={1000} defaultValue="Payment received and verified by operator." /></label><label className="crm-v2-payment-wide">Internal notes<textarea name="notes" rows={2} maxLength={2000} /></label><button className="btn primary" disabled={busy}>Record payment</button></form>}</div>}
    {view === 'invoices' && canIssue && <InvoiceIssuePanel organisationId={organisation.id} onIssue={issueInvoice} busy={busy} />}
    {view === 'inbox' && <div className="card inbox"><div className="card"><div className="panel-head"><div><h2>Conversations</h2><p>Email integration: {integration.email ? 'available through configured mail transport' : 'not configured'} · WhatsApp: disconnected</p></div></div><div className="crm-v2-thread-list">{conversations.map(thread => <button key={thread.public_id} className={`crm-v2-thread ${selectedConversation?.public_id === thread.public_id ? 'is-active' : ''}`} onClick={() => void openConversation(thread)}><strong>{thread.customer_name}</strong><small>{thread.subject || thread.latest_message?.body || 'No messages yet'}</small><span>{thread.channel} · {thread.latest_message?.delivery_status ?? 'open'}</span></button>)}{conversations.length === 0 && <p className="crm-v2-empty">No conversations yet. Open a customer record to start one.</p>}</div></div><div className="crm-v2-card crm-v2-conversation">{selectedConversation ? <><div className="panel-head"><div><h2>{selectedConversation.customer_name}</h2><p>{selectedConversation.customer_email} · {selectedConversation.channel}</p></div><Status value={selectedConversation.channel === 'whatsapp' ? 'disconnected' : 'email'} /></div><div className="crm-v2-messages">{messages.map(message => <article key={message.public_id} className={`crm-v2-message ${message.kind === 'note' ? 'is-note' : ''}`}><div><strong>{message.kind === 'note' ? 'Internal note' : message.kind === 'draft' ? 'Draft' : message.subject || 'Email'}</strong><Status value={message.delivery_status} /></div><p>{message.body}</p><small>{date(message.created_at)}</small></article>)}{messages.length === 0 && <p className="crm-v2-empty">No messages in this conversation.</p>}</div><form className="crm-v2-composer" onSubmit={event => void sendMessage(event)}><label>Message type<select name="kind" defaultValue="draft"><option value="draft">Save draft</option><option value="note">Internal note</option><option value="email" disabled={!integration.email}>Email · {integration.email ? 'queue' : 'not configured'}</option><option value="whatsapp" disabled>WhatsApp · disconnected</option></select></label><label>Subject<input name="subject" maxLength={200} /></label><label>Message<textarea name="body" required rows={5} maxLength={20000} /></label><button className="btn primary" disabled={busy}>Save message</button></form></> : <p className="crm-v2-empty">Choose a conversation to review its messages and linked customer.</p>}</div>
      <aside className="inbox-context"><h2>Customer details</h2>
        {selectedConversation && <div className="section">
          <h3>{selectedConversation.customer_name}</h3><p>{selectedConversation.customer_email}</p>
          {selectedConversation.quotation_id && <a href={'/app/quotations?record=' + selectedConversation.quotation_id}>Open quotation</a>}
          {selectedConversation.booking_id && <a href={'/app/bookings?record=' + selectedConversation.booking_id}>Open booking</a>}
          <p>Channel · {selectedConversation.channel}</p>
        </div>}
      </aside>
    </div>}
  </section>;
}

function RecordList({ title, rows }: { title: string; rows: Array<{ primary: string; secondary: string }> }) { return <section className="crm-v2-record-list"><h3>{title}<span>{rows.length}</span></h3>{rows.length ? <ul>{rows.map((row, index) => <li key={`${row.primary}-${index}`}><strong>{row.primary}</strong><small>{row.secondary}</small></li>)}</ul> : <p className="crm-v2-empty">No linked records.</p>}</section>; }
function Status({ value }: { value: string }) { const tone = ['paid', 'sent', 'internal'].includes(value) ? 'success' : ['overdue', 'failed', 'not_configured', 'disconnected'].includes(value) ? 'warning' : 'neutral'; return <span className={`crm-v2-status is-${tone}`}>{value.replaceAll('_', ' ')}</span>; }

function InvoiceIssuePanel({ organisationId, onIssue, busy }: { organisationId: string; onIssue: (bookingId: string) => Promise<void>; busy: boolean }) {
  const [bookings, setBookings] = useState<Array<{ id: string; reference: string; status: string; customer_name?: string; total_minor?: number; currency?: string }>>([]);
  const [selection, setSelection] = useState('');
  const [error, setError] = useState('');
  useEffect(() => { const controller = new AbortController(); void api<Resource<typeof bookings>>(`/organisations/${organisationId}/bookings?per_page=100`, { signal: controller.signal }).then(result => { const rows = result.data.filter(row => row.status !== 'cancelled'); setBookings(rows); if (rows[0]) setSelection(rows[0].id); }).catch(reason => { if (!controller.signal.aborted) setError((reason as Error).message); }); return () => controller.abort(); }, [organisationId]);
  return <div className="crm-v2-card crm-v2-issue"><div><h2>Issue from an accepted booking</h2><p>Invoice terms and amounts come from the booking and accepted quotation. No payment is collected here.</p></div>{error && <p role="alert" className="crm-v2-notice is-error">{error}</p>}<form onSubmit={event => { event.preventDefault(); if (selection) void onIssue(selection); }}><label>Booking<select value={selection} onChange={event => setSelection(event.target.value)}><option value="">Choose booking</option>{bookings.map(row => <option key={row.id} value={row.id}>{row.reference} · {row.status} · {row.customer_name ?? ''}</option>)}</select></label><button className="btn primary" disabled={busy || !selection}>Issue invoice</button></form>{bookings.length === 0 && !error && <p className="crm-v2-empty">No bookings are available to invoice.</p>}</div>;
}

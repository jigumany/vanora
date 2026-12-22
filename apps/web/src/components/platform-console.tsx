'use client';

import { FormEvent, useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/browser-api';

type Row = Record<string, string | number | null>;
type Page<T> = { data: T[]; current_page: number; last_page: number };
type Overview = { organisations: number; pending_verification: number; active_users: number; bookings_today: number; failed_ai_analyses_30d: number; quarantined_media: number };
type System = { database: string; redis: string; malware_scanner: string; failed_jobs: number | null; queued_jobs: number | null; routing_failures_30d: number | null; failed_outbox_events: number | null; backup_latest_status: string; backup_last_success_at: string | null; backup_age_hours: number | null; ai_provider_configured: boolean; routing_provider_configured: boolean; mail_transport: string };

export function PlatformConsole({ permissions }: { permissions: string[] }) {
  const [overview, setOverview] = useState<Overview | null>(null);
  const [system, setSystem] = useState<System | null>(null);
  const [users, setUsers] = useState<Page<Row> | null>(null);
  const [bookings, setBookings] = useState<Page<Row> | null>(null);
  const [websites, setWebsites] = useState<Page<Row> | null>(null);
  const [audits, setAudits] = useState<Page<Row> | null>(null);
  const [query, setQuery] = useState('');
  const [notice, setNotice] = useState('');
  const [selectedUserId, setSelectedUserId] = useState('');
  const [statusReason, setStatusReason] = useState('');
  const canUsers = permissions.includes('platform.users.view');
  const canManageUsers = permissions.includes('platform.users.manage');
  const canBookings = permissions.includes('platform.bookings.view');
  const canWebsites = permissions.includes('platform.websites.view');
  const canOperations = permissions.includes('platform.operations.view');
  const canAudit = permissions.includes('platform.audit.view');

  useEffect(() => {
    const abort = new AbortController();
    void Promise.all([
      permissions.includes('platform.organisations.view') ? api<{ data: Overview }>('/platform/overview', { signal: abort.signal }).then((r) => setOverview(r.data)) : Promise.resolve(),
      canOperations ? api<{ data: System }>('/platform/system', { signal: abort.signal }).then((r) => setSystem(r.data)) : Promise.resolve(),
      canUsers ? api<Page<Row>>('/platform/users?per_page=20', { signal: abort.signal }).then(setUsers) : Promise.resolve(),
      canBookings ? api<Page<Row>>('/platform/bookings?per_page=20', { signal: abort.signal }).then(setBookings) : Promise.resolve(),
      canWebsites ? api<Page<Row>>('/platform/websites?per_page=20', { signal: abort.signal }).then(setWebsites) : Promise.resolve(),
      canAudit ? api<Page<Row>>('/platform/audit-events?per_page=20', { signal: abort.signal }).then(setAudits) : Promise.resolve(),
    ]).catch((error: Error) => { if (!abort.signal.aborted) setNotice(error.message); });
    return () => abort.abort();
  }, [permissions, canBookings, canOperations, canUsers, canWebsites, canAudit]);

  async function search(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const term = encodeURIComponent(query.trim());
    try {
      const [userRows, bookingRows] = await Promise.all([
        canUsers ? api<Page<Row>>(`/platform/users?per_page=20&search=${term}`) : Promise.resolve(null),
        canBookings ? api<Page<Row>>(`/platform/bookings?per_page=20&search=${term}`) : Promise.resolve(null),
      ]);
      if (userRows) setUsers(userRows);
      if (bookingRows) setBookings(bookingRows);
    } catch (error) { setNotice((error as Error).message); }
  }

  async function page(path: string, kind: 'users' | 'bookings', pageNumber: number) {
    try {
      const result = await api<Page<Row>>(`${path}?page=${pageNumber}&per_page=20`);
      if (kind === 'users') setUsers(result); else setBookings(result);
    } catch (error) { setNotice((error as Error).message); }
  }

  async function updateUserStatus(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const target = users?.data.find((user) => user.id === selectedUserId);
    if (!target) return;
    try {
      const action = target.status === 'suspended' ? 'reactivate' : 'suspend';
      await api(`/platform/users/${selectedUserId}/${action}`, { method: 'POST', body: JSON.stringify({ reason: statusReason }) });
      const refreshed = await api<Page<Row>>('/platform/users?per_page=20');
      setUsers(refreshed);
      setStatusReason('');
      setNotice(`User account ${action}d.`);
    } catch (error) { setNotice((error as Error).message); }
  }

  return <section className="mt-8 space-y-8" aria-label="Platform operations console">
    {notice && <p role="status" className="rounded bg-amber-50 p-3 text-sm text-amber-950">{notice}</p>}
    {overview && <section aria-labelledby="platform-overview" className="rounded-xl border bg-white p-5">
      <h2 id="platform-overview" className="text-2xl font-semibold">Overview</h2>
      <dl className="mt-4 grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">{Object.entries(overview).map(([label, value]) => <div key={label} className="rounded-lg bg-slate-50 p-3"><dt className="text-xs capitalize text-slate-600">{label.replaceAll('_', ' ')}</dt><dd className="mt-1 text-xl font-semibold">{value}</dd></div>)}</dl>
    </section>}
    <form onSubmit={(event) => void search(event)} className="flex gap-2" aria-label="Search platform users and bookings">
      <label htmlFor="platform-search" className="sr-only">Search users or bookings</label><input id="platform-search" value={query} onChange={(event) => setQuery(event.target.value)} className="min-w-0 flex-1 rounded border px-3 py-2" placeholder="Search users or booking reference" />
      <button className="rounded bg-slate-800 px-4 py-2 text-white">Search</button>
    </form>
    {canUsers && <section id="platform-users" className="space-y-3"><DataTable title="Users" rows={users?.data ?? []} columns={['name', 'email', 'status', 'email_verified_at']} page={users} onPage={(p) => void page('/platform/users', 'users', p)} />{canManageUsers && <form onSubmit={(event) => void updateUserStatus(event)} className="grid gap-3 rounded-xl border bg-white p-4 sm:grid-cols-3"><label className="text-sm">User<select required value={selectedUserId} onChange={(event) => setSelectedUserId(event.target.value)} className="mt-1 block w-full rounded border p-2"><option value="">Select account</option>{users?.data.map((user) => <option key={String(user.id)} value={String(user.id)}>{String(user.name)} · {String(user.status)}</option>)}</select></label><label className="text-sm sm:col-span-2">Reason<textarea required minLength={5} maxLength={500} value={statusReason} onChange={(event) => setStatusReason(event.target.value)} className="mt-1 block w-full rounded border p-2" /></label><button disabled={!selectedUserId} className="rounded bg-red-700 px-4 py-2 font-semibold text-white">Suspend or reactivate account</button></form>}</section>}
    {canBookings && <div id="platform-bookings"><DataTable title="Bookings across organisations" rows={bookings?.data ?? []} columns={['booking_reference', 'organisation_name', 'status', 'allocation_status', 'fulfilment_status', 'payment_status', 'created_at']} page={bookings} onPage={(p) => void page('/platform/bookings', 'bookings', p)} /></div>}
    {canWebsites && <div id="platform-websites"><DataTable title="Tenant websites" rows={websites?.data ?? []} columns={['organisation_name', 'organisation_status', 'verification_status', 'website_status', 'domain_count']} /></div>}
    {canOperations && <section id="platform-system-health" className="rounded-xl border bg-white p-5"><h2 className="text-2xl font-semibold">System health</h2>{system && <dl className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{Object.entries(system).map(([key, value]) => <div key={key} className="rounded bg-slate-50 p-3"><dt className="text-xs capitalize text-slate-600">{key.replaceAll('_', ' ')}</dt><dd className="mt-1 font-semibold">{String(value)}</dd></div>)}</dl>}<p className="mt-3 text-xs text-slate-600">This is an operational summary. Provider credentials, customer payloads and secret values are never displayed.</p></section>}
    {canAudit && <div id="platform-audit-logs"><DataTable title="Recent platform audit events" rows={audits?.data ?? []} columns={['action', 'subject_type', 'subject_id', 'recorded_at']} /></div>}
    <section id="platform-settings" className="rounded-xl border bg-white p-5"><h2 className="text-2xl font-semibold">Settings</h2><p className="mt-2 text-sm text-slate-700">Integration credentials and security settings are managed through the protected deployment environment. Secret values are not editable or displayed in this dashboard.</p><Link href="/mfa" className="mt-3 inline-block text-sm font-semibold text-blue-800 underline">Review MFA settings</Link></section>
  </section>;
}

function DataTable({ title, rows, columns, page, onPage }: { title: string; rows: Row[]; columns: string[]; page?: Page<Row> | null; onPage?: (page: number) => void }) {
  return <section className="overflow-hidden rounded-xl border bg-white p-5"><h2 className="text-2xl font-semibold">{title}</h2><div className="mt-3 overflow-x-auto"><table className="w-full min-w-[640px] text-left text-sm"><thead><tr>{columns.map((column) => <th key={column} className="border-b p-2 capitalize">{column.replaceAll('_', ' ')}</th>)}</tr></thead><tbody>{rows.map((row, index) => <tr key={String(row.id ?? row.membership_id ?? `${row.subject_id}-${index}`)} className="border-b last:border-0">{columns.map((column) => <td key={column} className="p-2">{String(row[column] ?? '—')}</td>)}</tr>)}{rows.length === 0 && <tr><td colSpan={columns.length} className="p-4 text-slate-600">No records found.</td></tr>}</tbody></table></div>{page && onPage && <div className="mt-3 flex items-center justify-between text-sm"><span>Page {page.current_page} of {page.last_page}</span><div className="flex gap-2"><button disabled={page.current_page <= 1} onClick={() => onPage(page.current_page - 1)} className="rounded border px-3 py-1 disabled:opacity-40">Previous</button><button disabled={page.current_page >= page.last_page} onClick={() => onPage(page.current_page + 1)} className="rounded border px-3 py-1 disabled:opacity-40">Next</button></div></div>}</section>;
}

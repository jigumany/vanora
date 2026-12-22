'use client';

import Link from 'next/link';
import { useCallback, useEffect, useState } from 'react';
import { api, Organisation, User } from '@/lib/browser-api';
import { PlatformCatalogues } from '@/components/platform-catalogues';
import { PlatformInventoryCatalogue } from '@/components/phase04-workspace';
import { PlatformIntelligence } from '@/components/platform-intelligence';
import { PlatformConsole } from '@/components/platform-console';

type Resource<T> = { data: T; meta?: { current_page: number; last_page: number; total: number } };
type Membership = { user_id: string; name: string; email: string; account_status: string; membership_id: string; membership_status: string; role: string };

export default function PlatformPage() {
  const [user, setUser] = useState<User | null>(null);
  const [organisations, setOrganisations] = useState<Organisation[]>([]);
  const [selectedId, setSelectedId] = useState('');
  const [reason, setReason] = useState('');
  const [message, setMessage] = useState('Checking platform access…');
  const [busy, setBusy] = useState(false);
  const [organisationSearch, setOrganisationSearch] = useState('');
  const [organisationStatus, setOrganisationStatus] = useState('');
  const [verificationStatus, setVerificationStatus] = useState('');
  const [organisationPage, setOrganisationPage] = useState(1);
  const [organisationPages, setOrganisationPages] = useState(1);
  const [members, setMembers] = useState<Membership[]>([]);

  const load = useCallback(async (search = organisationSearch, page = organisationPage) => {
    try {
      const account = await api<Resource<User>>('/auth/me');
      setUser(account.data);
      const params = new URLSearchParams({ per_page: '50', search, page: String(page) });
      if (organisationStatus) params.set('status', organisationStatus);
      if (verificationStatus) params.set('verification_status', verificationStatus);
      const result = await api<Resource<Organisation[]>>(`/platform/organisations?${params.toString()}`);
      setOrganisations(result.data);
      setOrganisationPage(result.meta?.current_page ?? 1);
      setOrganisationPages(result.meta?.last_page ?? 1);
      setSelectedId((current) => current || result.data[0]?.id || '');
      setMessage('');
    } catch (error) { setMessage((error as Error).message || 'Platform access is not available.'); }
  }, [organisationSearch, organisationPage, organisationStatus, verificationStatus]);

  useEffect(() => { void Promise.resolve().then(() => load()); }, [load]);

  useEffect(() => {
    if (!selectedId) return;
    const controller = new AbortController();
    api<{ data: Membership[] }>(`/platform/organisations/${selectedId}/memberships`, { signal: controller.signal })
      .then((result) => setMembers(result.data))
      .catch((error: Error) => { if (!controller.signal.aborted) setMessage(error.message); });
    return () => controller.abort();
  }, [selectedId]);

  async function transition(action: string) {
    if (!selectedId) return;
    setBusy(true);
    try {
      await api(`/platform/organisations/${selectedId}/${action}`, { method: 'POST', body: JSON.stringify({ reason }) });
      setMessage('Organisation status updated.');
      setReason('');
      await load();
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  const permissions = user?.platform_permissions ?? [];
  const canReview = permissions.includes('platform.organisations.review');
  const canApprove = permissions.includes('platform.organisations.approve');
  const canSuspend = permissions.includes('platform.organisations.suspend');

  return <main className="mx-auto min-h-screen max-w-5xl px-5 py-10 sm:px-8">
    <header className="flex items-center justify-between border-b pb-5"><Link href="/app" className="text-xl font-bold text-blue-800">Vanora · Platform</Link><Link href="/app" className="text-sm underline">Company workspace</Link></header>
    <h1 className="mt-8 text-3xl font-bold">Platform administration</h1>
    {user && permissions.length > 0 && <nav aria-label="Platform administration" className="mt-5 flex flex-wrap gap-2 text-sm">{['Overview', 'Organisations', 'Verification', 'Users', 'Bookings', 'Websites', 'AI Usage', 'System Health', 'Audit Logs', 'Settings'].map((label) => <a key={label} href={`#platform-${label.toLowerCase().replaceAll(' ', '-')}`} className="rounded border bg-white px-3 py-2 hover:bg-slate-50">{label}</a>)}</nav>}
    <span id="platform-verification" /><h2 id="platform-organisations" className="mt-8 text-2xl font-semibold">Organisation verification</h2>
    {message && <p role="status" className="mt-4 rounded bg-slate-100 p-4 text-sm">{message}</p>}
    {user && permissions.length > 0 && <section className="mt-8 space-y-5">
      <form onSubmit={(event) => { event.preventDefault(); void load(organisationSearch, 1); }} className="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]"><label className="sr-only" htmlFor="organisation-search">Search organisations</label><input id="organisation-search" value={organisationSearch} onChange={(event) => setOrganisationSearch(event.target.value)} placeholder="Search by name or slug" className="min-w-0 rounded border p-2" /><label className="sr-only" htmlFor="organisation-status">Filter organisation status</label><select id="organisation-status" value={organisationStatus} onChange={(event) => setOrganisationStatus(event.target.value)} className="rounded border p-2"><option value="">All account states</option><option value="active">Active</option><option value="suspended">Suspended</option></select><label className="sr-only" htmlFor="verification-status">Filter verification state</label><select id="verification-status" value={verificationStatus} onChange={(event) => setVerificationStatus(event.target.value)} className="rounded border p-2"><option value="">All verification states</option>{['draft', 'submitted', 'under_review', 'more_information_required', 'approved', 'rejected'].map((status) => <option key={status} value={status}>{status.replaceAll('_', ' ')}</option>)}</select><button className="rounded bg-slate-800 px-4 py-2 text-white">Search</button></form>
      <div><label htmlFor="platform-organisation" className="block text-sm font-semibold">Organisation</label><select id="platform-organisation" value={selectedId} onChange={(event) => setSelectedId(event.target.value)} className="mt-1 block w-full rounded border p-2">{organisations.map((org) => <option value={org.id} key={org.id}>{org.name} · {org.verification_status}</option>)}</select></div>
      {selectedId && <div className="flex flex-wrap gap-3">
        {canReview && <button disabled={busy} onClick={() => void transition('review')} className="rounded border px-4 py-2">Start review</button>}
        {canReview && <button disabled={busy} onClick={() => void transition('request-information')} className="rounded border px-4 py-2">Request information</button>}
        {canApprove && <button disabled={busy} onClick={() => void transition('approve')} className="rounded bg-green-700 px-4 py-2 text-white">Approve</button>}
        {canReview && <button disabled={busy} onClick={() => void transition('reject')} className="rounded bg-red-700 px-4 py-2 text-white">Reject</button>}
        {canSuspend && <button disabled={busy} onClick={() => void transition('suspend')} className="rounded border border-red-700 px-4 py-2 text-red-800">Suspend</button>}
        {canSuspend && <button disabled={busy} onClick={() => void transition('reactivate')} className="rounded border px-4 py-2">Reactivate</button>}
      </div>}
      <label className="block text-sm">Administrative reason (required for request, reject, suspend and reactivate)<textarea value={reason} onChange={(event) => setReason(event.target.value)} maxLength={500} rows={3} className="mt-1 block w-full rounded border p-2" /></label>
      {selectedId && <section className="overflow-x-auto rounded border p-4"><h3 className="font-semibold">Organisation memberships</h3><table className="mt-2 w-full min-w-[640px] text-left text-sm"><thead><tr>{['Name', 'Email', 'Account', 'Membership', 'Role'].map((label) => <th key={label} className="border-b p-2">{label}</th>)}</tr></thead><tbody>{members.map((member) => <tr key={member.membership_id} className="border-b"><td className="p-2">{member.name}</td><td className="p-2">{member.email}</td><td className="p-2">{member.account_status}</td><td className="p-2">{member.membership_status}</td><td className="p-2">{member.role}</td></tr>)}{members.length === 0 && <tr><td colSpan={5} className="p-2 text-slate-600">No memberships recorded.</td></tr>}</tbody></table></section>}
      <div className="flex items-center justify-between text-sm"><span>Page {organisationPage} of {organisationPages}</span><div className="flex gap-2"><button disabled={organisationPage <= 1} onClick={() => void load(organisationSearch, organisationPage - 1)} className="rounded border px-3 py-1 disabled:opacity-40">Previous</button><button disabled={organisationPage >= organisationPages} onClick={() => void load(organisationSearch, organisationPage + 1)} className="rounded border px-3 py-1 disabled:opacity-40">Next</button></div></div>
      <p className="text-sm text-slate-600">Platform access is protected by the server’s verified MFA gate. This interface does not grant access or replace API authorization.</p>
    </section>}
    {user && permissions.length > 0 && <PlatformCatalogues permissions={permissions} />}
    {user && permissions.length > 0 && <PlatformInventoryCatalogue permissions={permissions} />}
    {user && permissions.length > 0 && <PlatformIntelligence permissions={permissions} />}
    {user && permissions.length > 0 && <PlatformConsole permissions={permissions} />}
  </main>;
}

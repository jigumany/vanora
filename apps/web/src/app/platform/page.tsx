'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { api, Organisation, User } from '@/lib/browser-api';
import { PlatformCatalogues } from '@/components/platform-catalogues';
import { PlatformInventoryCatalogue } from '@/components/phase04-workspace';
import { PlatformIntelligence } from '@/components/platform-intelligence';

type Resource<T> = { data: T };

export default function PlatformPage() {
  const [user, setUser] = useState<User | null>(null);
  const [organisations, setOrganisations] = useState<Organisation[]>([]);
  const [selectedId, setSelectedId] = useState('');
  const [reason, setReason] = useState('');
  const [message, setMessage] = useState('Checking platform access…');
  const [busy, setBusy] = useState(false);

  async function load() {
    try {
      const account = await api<Resource<User>>('/auth/me');
      setUser(account.data);
      const result = await api<Resource<Organisation[]>>('/platform/organisations');
      setOrganisations(result.data);
      setSelectedId((current) => current || result.data[0]?.id || '');
      setMessage('');
    } catch (error) { setMessage((error as Error).message || 'Platform access is not available.'); }
  }

  useEffect(() => { void Promise.resolve().then(load); }, []);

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
    <h1 className="mt-8 text-3xl font-bold">Organisation review</h1>
    {message && <p role="status" className="mt-4 rounded bg-slate-100 p-4 text-sm">{message}</p>}
    {user && permissions.length > 0 && <section className="mt-8 space-y-5">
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
      <p className="text-sm text-slate-600">Platform access is protected by the server’s verified MFA gate. This interface does not grant access or replace API authorization.</p>
    </section>}
    {user && permissions.length > 0 && <PlatformCatalogues permissions={permissions} />}
    {user && permissions.length > 0 && <PlatformInventoryCatalogue permissions={permissions} />}
    {user && permissions.length > 0 && <PlatformIntelligence permissions={permissions} />}
  </main>;
}

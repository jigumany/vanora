'use client';

import { FormEvent, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/browser-api';
import { OrganisationWorkspace } from '@/components/organisation-workspace';
import { useCrmSession } from '@/components/crm-v2/session';
import { usePathname, useRouter } from 'next/navigation';

export default function ApplicationPage() {
  const router = useRouter();
  const pathname = usePathname();
  const view = pathname.split('/').at(-1) ?? 'app';
  const { user, organisations, activeOrganisationId, reload } = useCrmSession();
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const selectedId = activeOrganisationId;

  async function createOrganisation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    try {
      await api('/organisations', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget).entries())) });
      form.reset();
      router.replace('/mfa');
    } catch (error) {
      setMessage((error as Error).message);
    } finally { setBusy(false); }
  }

  async function changePassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    try {
      await api('/auth/change-password', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(form).entries())) });
      setMessage('Password changed. Other sessions have been signed out.');
      form.reset();
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  const onChanged = async () => { await reload(); };
  return <div className="workspace-route" key={selectedId}>
      {message && <p role={message.startsWith('Your session') ? 'alert' : 'status'} className={`rounded-lg p-4 text-sm ${message.startsWith('Your session') ? 'border border-red-300 bg-red-50 text-red-900' : 'bg-slate-100'}`}>{message}</p>}
      {view !== 'account' && <OrganisationWorkspace user={user} organisations={organisations} activeOrganisationId={selectedId} onChanged={onChanged} />}
      {view === 'app' && organisations.length === 0 && <section className="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-5">
        <h2 className="text-xl font-semibold">Create an organisation</h2>
        <form onSubmit={createOrganisation} className="mt-4 space-y-3">
          <label className="block text-sm">Organisation name<input name="name" required maxLength={160} className="mt-1 block w-full rounded-md border border-slate-300 p-2" /></label>
          <label className="block text-sm">Unique URL slug<input name="slug" required pattern="[A-Za-z0-9_-]+" maxLength={160} className="mt-1 block w-full rounded-md border border-slate-300 p-2" /></label>
          <label className="block text-sm">Organisation type<select name="type" className="mt-1 block w-full rounded-md border border-slate-300 p-2"><option value="transport_company">Transport company</option><option value="independent_operator">Independent operator</option></select></label>
          <button disabled={busy} className="rounded-lg bg-blue-700 px-4 py-2.5 font-semibold text-white disabled:opacity-60">{busy ? 'Creating…' : 'Create organisation'}</button>
        </form>
      </section>}
    {view === 'account' && <section className="mx-auto mb-10 max-w-3xl rounded-xl border border-slate-200 bg-white p-5">
      <h2 className="text-xl font-semibold">Account security</h2>
      <Link href="/mfa" className="mt-2 inline-block text-sm font-semibold text-blue-800 underline">Manage multi-factor authentication</Link>
      <form onSubmit={changePassword} className="mt-4 space-y-3">
        <label className="block text-sm">Current password<input name="current_password" type="password" autoComplete="current-password" required className="mt-1 block w-full rounded border p-2" /></label>
        <label className="block text-sm">New password<input name="password" type="password" autoComplete="new-password" minLength={12} required className="mt-1 block w-full rounded border p-2" /></label>
        <label className="block text-sm">Confirm new password<input name="password_confirmation" type="password" autoComplete="new-password" minLength={12} required className="mt-1 block w-full rounded border p-2" /></label>
        <button disabled={busy} className="rounded border px-4 py-2 font-semibold">Update password</button>
      </form>
    </section>}
    </div>;
}

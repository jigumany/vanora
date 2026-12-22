'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import { api, Organisation, User } from '@/lib/browser-api';
import { OrganisationWorkspace } from '@/components/organisation-workspace';

type Resource<T> = { data: T };

export default function ApplicationPage() {
  const [user, setUser] = useState<User | null>(null);
  const [organisations, setOrganisations] = useState<Organisation[]>([]);
  const [message, setMessage] = useState('Loading your account…');
  const [busy, setBusy] = useState(false);

  async function load() {
    try {
      const account = await api<Resource<User>>('/auth/me');
      setUser(account.data);
      if (account.data.email_verified_at) {
        const memberships = await api<Resource<Organisation[]>>('/organisations');
        setOrganisations(memberships.data);
        setMessage('');
      } else {
        setMessage('Verify your email address before creating or opening an organisation.');
      }
    } catch {
      setMessage('Your session has expired. Sign in again to continue.');
    }
  }

  useEffect(() => { void Promise.resolve().then(load); }, []);

  async function createOrganisation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    try {
      await api('/organisations', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget).entries())) });
      form.reset();
      window.location.assign('/mfa');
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

  async function logout() {
    try { await api('/auth/logout', { method: 'POST' }); } finally { window.location.assign('/login'); }
  }

  return <main className="mx-auto min-h-screen max-w-5xl px-5 py-10 sm:px-8">
    <header className="flex items-center justify-between border-b border-slate-200 pb-5">
      <Link href="/" className="text-xl font-bold text-blue-800">Vanora</Link>
      {!!user?.platform_permissions?.length && <Link href="/platform" className="text-sm font-semibold text-blue-800">Platform administration</Link>}
      <nav className="flex gap-3 text-sm"><Link href="/bookings" className="underline">Customer bookings</Link><Link href="/driver/jobs" className="underline">Driver jobs</Link></nav>
      <button onClick={logout} className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Sign out</button>
    </header>
    <section className="py-8">
      <p className="text-sm font-semibold uppercase tracking-widest text-blue-700">Company workspace</p>
      <h1 className="mt-2 text-3xl font-bold">{user ? `Welcome, ${user.first_name}` : 'Your account'}</h1>
      {user && <p className="mt-1 text-slate-600">{user.email}</p>}
      {message && <p role="status" className="mt-5 rounded-lg bg-slate-100 p-4 text-sm">{message}</p>}
      {user && !user.email_verified_at && <button onClick={() => void api('/auth/email/verification-notification', { method: 'POST' }).then(() => setMessage('Verification instructions sent.')).catch((error) => setMessage((error as Error).message))} className="mt-3 rounded border px-4 py-2 text-sm">Resend verification email</button>}
    </section>
    {user?.email_verified_at && <div className="grid gap-8 md:grid-cols-[1.2fr_0.8fr]">
      <section><h2 className="mb-4 text-xl font-semibold">Your organisations</h2><OrganisationWorkspace user={user} organisations={organisations} onChanged={load} /></section>
      <section className="rounded-xl border border-slate-200 bg-white p-5">
        <h2 className="text-xl font-semibold">Create an organisation</h2>
        <form onSubmit={createOrganisation} className="mt-4 space-y-3">
          <label className="block text-sm">Organisation name<input name="name" required maxLength={160} className="mt-1 block w-full rounded-md border border-slate-300 p-2" /></label>
          <label className="block text-sm">Unique URL slug<input name="slug" required pattern="[A-Za-z0-9_-]+" maxLength={160} className="mt-1 block w-full rounded-md border border-slate-300 p-2" /></label>
          <label className="block text-sm">Organisation type<select name="type" className="mt-1 block w-full rounded-md border border-slate-300 p-2"><option value="transport_company">Transport company</option><option value="independent_operator">Independent operator</option></select></label>
          <button disabled={busy} className="rounded-lg bg-blue-700 px-4 py-2.5 font-semibold text-white disabled:opacity-60">{busy ? 'Creating…' : 'Create organisation'}</button>
        </form>
      </section>
    </div>}
    {user && <section className="mt-8 max-w-lg rounded-xl border border-slate-200 bg-white p-5">
      <h2 className="text-xl font-semibold">Account security</h2>
      <Link href="/mfa" className="mt-2 inline-block text-sm font-semibold text-blue-800 underline">Manage multi-factor authentication</Link>
      <form onSubmit={changePassword} className="mt-4 space-y-3">
        <label className="block text-sm">Current password<input name="current_password" type="password" autoComplete="current-password" required className="mt-1 block w-full rounded border p-2" /></label>
        <label className="block text-sm">New password<input name="password" type="password" autoComplete="new-password" minLength={12} required className="mt-1 block w-full rounded border p-2" /></label>
        <label className="block text-sm">Confirm new password<input name="password_confirmation" type="password" autoComplete="new-password" minLength={12} required className="mt-1 block w-full rounded border p-2" /></label>
        <button disabled={busy} className="rounded border px-4 py-2 font-semibold">Update password</button>
      </form>
    </section>}
  </main>;
}

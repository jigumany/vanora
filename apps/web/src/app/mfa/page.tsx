'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Status = { required: boolean; platform_admin: boolean; enrolled: boolean; verified_for_session: boolean; email_verified: boolean };
type Setup = { secret: string; qr_code: string; message: string };

export default function MfaPage() {
  const [status, setStatus] = useState<Status | null>(null);
  const [setup, setSetup] = useState<Setup | null>(null);
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
  const [showRecoveryForm, setShowRecoveryForm] = useState(false);
  const [showDisableForm, setShowDisableForm] = useState(false);
  const [message, setMessage] = useState('Loading security status…');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api<Status>('/auth/mfa/status').then((result) => {
      setStatus(result);
      setMessage(result.verified_for_session ? 'This session has completed MFA.' : result.enrolled ? 'Verify your authenticator to continue.' : 'Protect this privileged account with an authenticator app.');
    }).catch((error: Error) => setMessage(error.message));
  }, []);

  async function beginSetup() {
    setBusy(true);
    try {
      setSetup(await api<Setup>('/auth/mfa/setup', { method: 'POST', body: '{}' }));
      setMessage('Scan the QR code or enter the setup key in your authenticator app.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    try {
      if (status?.enrolled) await api('/auth/mfa/challenge', { method: 'POST', body: JSON.stringify({ code: data.code }) });
      else {
        const result = await api<{ recovery_codes: string[] }>('/auth/mfa/confirm', { method: 'POST', body: JSON.stringify({ code: data.code, current_password: data.current_password }) });
        setRecoveryCodes(result.recovery_codes);
        setSetup(null);
      }
      const next = await api<Status>('/auth/mfa/status');
      setStatus(next);
      setMessage(next.verified_for_session ? 'MFA verified for this session.' : 'MFA setup is complete.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function regenerate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    try {
      const result = await api<{ recovery_codes: string[] }>('/auth/mfa/recovery-codes', { method: 'POST', body: JSON.stringify({ current_password: data.current_password }) });
      setRecoveryCodes(result.recovery_codes);
      setShowRecoveryForm(false);
      setMessage('New recovery codes generated. Previous recovery codes are no longer valid.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function disable(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    try {
      await api('/auth/mfa', { method: 'DELETE', body: JSON.stringify({ current_password: data.current_password, code: data.code }) });
      window.location.assign('/login');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  return <main className="mx-auto flex min-h-screen max-w-xl items-center px-5 py-12">
    <section className="w-full rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9">
      <Link href="/" className="text-sm font-semibold text-blue-700">Vanora</Link>
      <h1 className="mt-5 text-3xl font-bold">Multi-factor authentication</h1>
      <p role="status" className="mt-3 text-sm text-slate-700">{message}</p>
      {setup && <div className="mt-6 rounded-xl border border-slate-200 p-4">
        <img src={setup.qr_code} alt="Authenticator enrollment QR code" className="mx-auto h-60 w-60" />
        <p className="mt-3 text-sm">Manual setup key</p><code className="block select-all break-all rounded bg-slate-100 p-3">{setup.secret}</code>
      </div>}
      {recoveryCodes.length > 0 && <section className="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4" aria-live="polite">
        <h2 className="font-semibold">Save your recovery codes</h2><p className="mt-1 text-sm">Each code works once. They will not be shown again.</p>
        <ul className="mt-3 grid grid-cols-2 gap-2 font-mono">{recoveryCodes.map((code) => <li key={code}>{code}</li>)}</ul>
      </section>}
      {!status?.enrolled && !setup && <button disabled={busy} onClick={beginSetup} className="mt-6 w-full rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white disabled:opacity-60">Set up authenticator</button>}
      {(setup || status?.enrolled) && !status?.verified_for_session && <form className="mt-6 space-y-4" onSubmit={submit}>
        {!status?.enrolled && <Field name="current_password" label="Current password" type="password" />}
        <Field name="code" label={status?.enrolled ? 'Authenticator or recovery code' : 'Six-digit authenticator code'} autoComplete="one-time-code" />
        <button disabled={busy} className="w-full rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white disabled:opacity-60">{busy ? 'Verifying…' : status?.enrolled ? 'Verify and continue' : 'Enable MFA'}</button>
      </form>}
      {status?.enrolled && status.verified_for_session && <section className="mt-6 space-y-4 rounded-xl border border-slate-200 p-4">
        <h2 className="text-lg font-semibold">Authenticator security</h2>
        <button type="button" onClick={() => setShowRecoveryForm((open) => !open)} className="rounded border px-3 py-2 text-sm">Regenerate recovery codes</button>
        {showRecoveryForm && <form onSubmit={(event) => void regenerate(event)} className="space-y-3"><Field name="current_password" label="Current password" type="password" /><button disabled={busy} className="rounded bg-blue-700 px-3 py-2 text-sm font-semibold text-white">Replace recovery codes</button></form>}
        {status.required ? <p className="text-sm text-slate-700">MFA stays enabled while this account has platform or organisation administration access. Remove those roles before disabling MFA.</p> : <><button type="button" onClick={() => setShowDisableForm((open) => !open)} className="rounded border border-red-700 px-3 py-2 text-sm text-red-800">Disable MFA</button>{showDisableForm && <form onSubmit={(event) => void disable(event)} className="space-y-3"><Field name="current_password" label="Current password" type="password" /><Field name="code" label="Fresh authenticator code" autoComplete="one-time-code" /><button disabled={busy} className="rounded bg-red-700 px-3 py-2 text-sm font-semibold text-white">Confirm MFA disable</button></form>}</>}
      </section>}
      {status?.verified_for_session && <Link href={status.platform_admin && status.email_verified ? '/platform' : '/app'} className="mt-6 inline-flex rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white">{recoveryCodes.length > 0 ? 'I saved my recovery codes — continue' : status.required && !status.email_verified ? 'Verify email address' : 'Continue to Vanora'}</Link>}
    </section>
  </main>;
}

function Field({ name, label, type = 'text', autoComplete }: { name: string; label: string; type?: string; autoComplete?: string }) {
  return <label className="block text-sm font-medium text-slate-800">{label}<input required name={name} type={type} autoComplete={autoComplete} className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-blue-600" /></label>;
}

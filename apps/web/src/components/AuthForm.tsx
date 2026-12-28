'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Mode = 'login' | 'register';

export function AuthForm({ mode }: { mode: Mode }) {
  const router = useRouter();
  const [message, setMessage] = useState('');
  const [messageError, setMessageError] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [invitationHash, setInvitationHash] = useState('');
  const modePath = mode === 'login' ? '/register' : '/login';
  const modeHref = `${modePath}${invitationHash}`;

  useEffect(() => {
    // Keep invitation fragments intact while a recipient registers then signs in.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setInvitationHash(window.location.hash);
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    setMessage('');
    setMessageError(false);
    const data = Object.fromEntries(new FormData(event.currentTarget).entries());
    try {
      await api(mode === 'login' ? '/auth/login' : '/auth/register', { method: 'POST', body: JSON.stringify(data) });
      if (mode === 'login') {
        const invitation = new URLSearchParams(window.location.hash.slice(1));
        if (invitation.has('invitation_id')) router.replace(`/invitations/accept#${invitation.toString()}`);
        else {
          const security = await api<{ required: boolean; enrolled: boolean; verified_for_session: boolean; email_verified: boolean }>('/auth/mfa/status');
          router.replace(security.required && !security.verified_for_session ? '/mfa' : '/app');
        }
      }
      else setMessage('Account created. Check your email for the verification link, then sign in.');
    } catch (error) {
      const failure = error as Error & { errors?: Record<string, string[]> };
      setMessage(failure.message);
      setMessageError(true);
      setErrors(failure.errors ?? {});
    } finally {
      setBusy(false);
    }
  }

  return <main className="mx-auto flex min-h-screen max-w-lg items-center px-5 py-12">
    <section className="w-full rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9">
      <Link href="/" className="text-sm font-semibold text-blue-700">Vanora</Link>
      <h1 className="mt-5 text-3xl font-bold">{mode === 'login' ? 'Sign in' : 'Create your account'}</h1>
      <p className="mt-2 text-sm text-slate-600">Use your secure Vanora browser session.</p>
      <form method="post" className="mt-7 space-y-4" onSubmit={submit}>
        {mode === 'register' && <>
          <Field name="first_name" label="First name" autoComplete="given-name" error={errors.first_name?.[0]} />
          <Field name="last_name" label="Last name" autoComplete="family-name" error={errors.last_name?.[0]} />
        </>}
        <Field name="email" label="Email" type="email" autoComplete="email" error={errors.email?.[0]} />
        <Field name="password" label="Password" type="password" autoComplete={mode === 'login' ? 'current-password' : 'new-password'} error={errors.password?.[0]} />
        {mode === 'register' && <Field name="password_confirmation" label="Confirm password" type="password" autoComplete="new-password" />}
        <button disabled={busy} className="w-full rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white disabled:opacity-60">{busy ? 'Please wait…' : mode === 'login' ? 'Sign in' : 'Create account'}</button>
      </form>
      {message && <p role={messageError ? 'alert' : 'status'} className={`mt-4 rounded-md border p-3 text-sm ${messageError ? 'mva-auth-error' : 'border-blue-200 bg-blue-50 text-blue-950'}`}>{message}</p>}
      <div className="mt-5 flex justify-between text-sm text-blue-700">
        <Link href={modeHref}>
          {mode === 'login' ? 'Create an account' : 'Already registered? Sign in'}
        </Link>
        {mode === 'login' && <Link href="/forgot-password">Forgot password?</Link>}
      </div>
    </section>
  </main>;
}

function Field({ name, label, type = 'text', autoComplete, error }: { name: string; label: string; type?: string; autoComplete?: string; error?: string }) {
  return <label className="block text-sm font-medium text-slate-800">{label}
    <input required name={name} type={type} autoComplete={autoComplete} aria-invalid={Boolean(error)} className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-blue-600" />
    {error && <span className="mt-1 block text-sm text-red-700">{error}</span>}
  </label>;
}

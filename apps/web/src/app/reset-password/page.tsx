'use client';

import Link from 'next/link';
import { FormEvent, Suspense, useState } from 'react';
import { useSearchParams } from 'next/navigation';
import { api } from '@/lib/browser-api';

function ResetPasswordForm() {
  const params = useSearchParams();
  const [message, setMessage] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    try {
      const result = await api<{ message: string }>('/auth/reset-password', {
        method: 'POST',
        body: JSON.stringify({
          token: params.get('token') ?? '',
          email: params.get('email') ?? '',
          password: form.get('password'),
          password_confirmation: form.get('password_confirmation'),
        }),
      });
      setMessage(result.message);
    } catch (error) {
      setMessage((error as Error).message);
    }
  }

  return <main className="mx-auto flex min-h-screen max-w-lg items-center px-5 py-12"><section className="w-full rounded-2xl border bg-white p-8">
    <h1 className="text-2xl font-bold">Choose a new password</h1>
    <p className="mt-2 text-sm text-slate-600">Use at least 12 characters.</p>
    <form onSubmit={submit} className="mt-6 space-y-4">
      <label className="block text-sm">New password<input required minLength={12} type="password" name="password" autoComplete="new-password" className="mt-1 block w-full rounded-md border p-2.5" /></label>
      <label className="block text-sm">Confirm password<input required minLength={12} type="password" name="password_confirmation" autoComplete="new-password" className="mt-1 block w-full rounded-md border p-2.5" /></label>
      <button className="rounded-lg bg-blue-700 px-4 py-2.5 font-semibold text-white">Update password</button>
    </form>
    {message && <p role="status" className="mt-4 text-sm">{message}</p>}
    <Link href="/login" className="mt-5 inline-block text-sm text-blue-700">Back to sign in</Link>
  </section></main>;
}

export default function ResetPasswordPage() {
  return <Suspense fallback={<main className="p-8">Loading reset form…</main>}><ResetPasswordForm /></Suspense>;
}

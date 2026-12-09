'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { api } from '@/lib/browser-api';

export default function ForgotPasswordPage() {
  const [message, setMessage] = useState('');
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    try {
      const result = await api<{ message: string }>('/auth/forgot-password', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget).entries())) });
      setMessage(result.message);
    } catch (error) { setMessage((error as Error).message); }
  }
  return <main className="mx-auto flex min-h-screen max-w-lg items-center px-5 py-12"><section className="w-full rounded-2xl border bg-white p-8">
    <h1 className="text-2xl font-bold">Reset your password</h1><p className="mt-2 text-sm text-slate-600">We’ll email instructions if an account matches.</p>
    <form onSubmit={submit} className="mt-6 space-y-4"><label className="block text-sm">Email<input required type="email" name="email" autoComplete="email" className="mt-1 block w-full rounded-md border p-2.5" /></label><button className="rounded-lg bg-blue-700 px-4 py-2.5 font-semibold text-white">Send instructions</button></form>
    {message && <p role="status" className="mt-4 text-sm">{message}</p>}<Link href="/login" className="mt-5 inline-block text-sm text-blue-700">Back to sign in</Link>
  </section></main>;
}

'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Membership = { id: string; role: string; status: string };

export default function AcceptInvitationPage() {
  const [fragment, setFragment] = useState('');
  const [message, setMessage] = useState('Checking invitation…');
  const [loginRequired, setLoginRequired] = useState(false);

  useEffect(() => {
    const value = window.location.hash.slice(1);
    // The invite secret deliberately lives in a fragment and is only readable after hydration.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setFragment(value);
    const params = new URLSearchParams(value);
    const invitationId = params.get('invitation_id');
    const token = params.get('token');
    if (!invitationId || !token) {
      setMessage('This invitation link is incomplete or invalid. Ask the organisation owner to send a new invitation.');
      return;
    }
    const apiUrl = process.env.NEXT_PUBLIC_API_URL ?? '/api/v1';
    void fetch(`${apiUrl}/auth/me`, { credentials: 'include', headers: { Accept: 'application/json' } })
      .then(async (response) => {
        if (response.status === 401) {
          setLoginRequired(true);
          setMessage('Sign in or create an account to accept this invitation.');
          return null;
        }
        if (!response.ok) throw new Error('We could not check this invitation right now. Please try again.');
        return api<{ data: Membership }>('/invitations/accept', {
          method: 'POST', body: JSON.stringify({ invitation_id: invitationId, token }),
        });
      })
      .then((result) => {
        if (result) setMessage(`Invitation accepted. Your organisation role is ${result.data.role}.`);
      })
      .catch((error: Error) => setMessage(error.message));
  }, []);

  return <main className="mx-auto flex min-h-screen max-w-lg items-center px-5 py-12"><section className="w-full rounded-2xl border bg-white p-8">
    <h1 className="text-2xl font-bold">Organisation invitation</h1>
    <p role="status" className="mt-4 text-slate-700">{message}</p>
    {loginRequired && <div className="mt-5 flex gap-4 text-sm text-blue-700">
      <Link href={`/login${fragment ? `#${fragment}` : ''}`}>Sign in to accept</Link>
      <Link href={`/register${fragment ? `#${fragment}` : ''}`}>Create an account</Link>
    </div>}
    <Link href="/app" className="mt-5 inline-block text-sm text-blue-700">Open workspace</Link>
  </section></main>;
}

'use client';

import Link from 'next/link';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, type Organisation, type User } from '@/lib/browser-api';
import { CrmShell } from './shell';

type Resource<T> = { data: T };
type Session = {
  user: User;
  organisations: Organisation[];
  activeOrganisationId: string;
  reload: () => Promise<void>;
};

const CrmSessionContext = createContext<Session | null>(null);

export function useCrmSession() {
  const session = useContext(CrmSessionContext);
  if (!session) throw new Error('useCrmSession must be used inside the CRM application layout.');
  return session;
}

export function CrmApplicationSession({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [organisations, setOrganisations] = useState<Organisation[]>([]);
  const [activeOrganisationId, setActiveOrganisationId] = useState('');
  const [status, setStatus] = useState<'loading' | 'ready' | 'unverified' | 'expired'>('loading');
  const [notice, setNotice] = useState('Loading your account…');

  const reload = useCallback(async () => {
    try {
      const account = await api<Resource<User>>('/auth/me');
      setUser(account.data);
      if (!account.data.email_verified_at) {
        setStatus('unverified');
        setNotice('Verify your email address before creating or opening an organisation.');
        return;
      }

      const memberships = await api<Resource<Organisation[]>>('/organisations');
      setOrganisations(memberships.data);
      const rememberedId = window.sessionStorage.getItem('vanora.active-organisation');
      setActiveOrganisationId(current => memberships.data.some(item => item.id === current)
        ? current
        : memberships.data.some(item => item.id === rememberedId)
          ? rememberedId ?? ''
          : (memberships.data[0]?.id ?? ''));
      setStatus('ready');
      setNotice('');
    } catch {
      setStatus('expired');
      setNotice('Your session has expired. Sign in again to continue.');
    }
  }, []);

  useEffect(() => { void Promise.resolve().then(reload); }, [reload]);

  const session = useMemo(() => user ? { user, organisations, activeOrganisationId, reload } : null, [user, organisations, activeOrganisationId, reload]);
  const onOrganisationChange = (id: string) => {
    window.sessionStorage.setItem('vanora.active-organisation', id);
    setActiveOrganisationId(id);
  };

  if (status === 'loading') return <main className="crm-session-loading" role="status" aria-live="polite">Loading your workspace…</main>;
  if (status !== 'ready' || !user) return <main className="crm-session-message">
    <p role={status === 'expired' ? 'alert' : 'status'}>{notice}</p>
    {status === 'expired' && <Link href="/login">Sign in again</Link>}
    {status === 'unverified' && <button type="button" onClick={() => void api('/auth/email/verification-notification', { method: 'POST' }).then(() => setNotice('Verification instructions sent.')).catch(error => setNotice((error as Error).message))}>Resend verification email</button>}
  </main>;

  const accountPermissions = organisations.find(item => item.id === activeOrganisationId)?.my_permissions ?? [];
  return <CrmShell user={`${user.first_name} ${user.last_name}`.trim()} permissions={accountPermissions} organisations={organisations.map(item => ({ id: item.id, name: item.name }))} activeOrganisationId={activeOrganisationId} onOrganisationChange={onOrganisationChange}>
    <CrmSessionContext.Provider value={session!}>{children}</CrmSessionContext.Provider>
  </CrmShell>;
}

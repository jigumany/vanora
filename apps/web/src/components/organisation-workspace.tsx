
'use client';

import { FormEvent, useCallback, useEffect, useState } from 'react';
import { usePathname } from 'next/navigation';
import { api, Organisation, User } from '@/lib/browser-api';
import { OperationsWorkspace } from '@/components/operations-workspace';
import { ProviderPhase04 } from '@/components/phase04-workspace';
import { ProviderPhase05 } from '@/components/phase05-workspace';
import { WebsiteManagement } from '@/components/website-management';
import { Sections } from './crm-v2/settings';
import { Dashboard, useOverview } from './crm-v2/overview';
import { CrmWorkspace } from '@/components/crm-workspace';

type Resource<T> = { data: T };
type Member = { id: string; status: string; role: string; permissions: string[]; user: { id: string; first_name: string; last_name: string; email: string } };
type Invitation = { id: string; email: string; role: string; expires_at: string; accepted_at: string | null; revoked_at: string | null };

export function OrganisationWorkspace({ user, organisations, activeOrganisationId, onChanged }: { user: User; organisations: Organisation[]; activeOrganisationId: string; onChanged: () => Promise<void> }) {
  const pathname = usePathname();
  const view = pathname.split('/').at(-1) ?? 'app';
  const selectedId = organisations.some((item) => item.id === activeOrganisationId) ? activeOrganisationId : (organisations[0]?.id ?? '');
  const [organisation, setOrganisation] = useState<Organisation | null>(null);
  const [members, setMembers] = useState<Member[]>([]);
  const [invitations, setInvitations] = useState<Invitation[]>([]);
  const [notice, setNotice] = useState('');
  const [noticeIsError, setNoticeIsError] = useState(false);
  const [busy, setBusy] = useState(false);
  const overview = useOverview(view === 'app' ? selectedId : '');
  const activeOrganisation = organisation?.id === selectedId ? organisation : null;
  const permits = (permission: string) => activeOrganisation?.my_permissions?.includes(permission) ?? false;
  const notify = (message: string, isError = false) => { setNotice(message); setNoticeIsError(isError); };

  const refresh = useCallback(async (signal?: AbortSignal) => {
    if (!selectedId) return;
    try {
      const org = await api<Resource<Organisation>>(`/organisations/${selectedId}`, { signal });
      let nextMembers: Member[] = [];
      let nextInvitations: Invitation[] = [];
      if (org.data.my_permissions?.includes('organisation.members.view')) {
        const [memberRows, invitationRows] = await Promise.all([
          api<Resource<Member[]>>(`/organisations/${selectedId}/members`, { signal }),
          api<Resource<Invitation[]>>(`/organisations/${selectedId}/invitations`, { signal }),
        ]);
        nextMembers = memberRows.data;
        nextInvitations = invitationRows.data;
      }
      if (signal?.aborted) return;
      setOrganisation(org.data);
      setMembers(nextMembers);
      setInvitations(nextInvitations);
    } catch (error) {
      if (signal?.aborted) return;
      setOrganisation(null);
      setMembers([]);
      setInvitations([]);
      notify((error as Error).message, true);
    }
  }, [selectedId]);

  useEffect(() => {
    const controller = new AbortController();
    void Promise.resolve().then(() => refresh(controller.signal));
    return () => controller.abort();
  }, [refresh]);

  async function submit(event: FormEvent<HTMLFormElement>, path: string, method: string) {
    event.preventDefault();
    const form = event.currentTarget;
    setBusy(true);
    try {
      const body = Object.fromEntries(new FormData(form).entries());
      await api(path, { method, body: JSON.stringify(body) });
      notify('Changes saved.');
      await refresh();
      await onChanged();
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  async function action(path: string, method = 'POST', body?: object) {
    setBusy(true);
    try {
      await api(path, { method, ...(body ? { body: JSON.stringify(body) } : {}) });
      notify('Action completed.');
      await refresh();
      await onChanged();
    } catch (error) { notify((error as Error).message, true); }
    finally { setBusy(false); }
  }

  if (!organisations.length) return <p className="mt-4 text-sm text-slate-600">Create an organisation to open a workspace.</p>;

  return <div className="workspace-view">
    {notice && <p role={noticeIsError ? 'alert' : 'status'} className={`crm-v2-notice ${noticeIsError ? 'is-error' : 'is-success'}`}>{notice}</p>}
    {activeOrganisation && <>
      {view === 'settings' && <Sections title="Company settings" description="Manage business information, access and verification." sections={{
        'Organisation profile': <>        {permits('organisation.profile.update') && <form key={selectedId} onSubmit={(event) => submit(event, `/organisations/${selectedId}`, 'PATCH')} className="space-y-3 rounded-xl border border-slate-200 p-5">
          <h2 className="text-xl font-semibold">Organisation profile</h2>
          <label className="block text-sm">Name<input name="name" defaultValue={activeOrganisation.name} required className="mt-1 block w-full rounded border p-2" /></label>
          <label className="block text-sm">Slug<input name="slug" defaultValue={activeOrganisation.slug} required className="mt-1 block w-full rounded border p-2" /></label>
          <label className="block text-sm">Contact email<input name="contact_email" type="email" defaultValue={activeOrganisation.contact_email ?? ''} className="mt-1 block w-full rounded border p-2" /></label>
          <label className="block text-sm">Contact phone<input name="contact_phone" defaultValue={activeOrganisation.contact_phone ?? ''} className="mt-1 block w-full rounded border p-2" /></label>
          <button disabled={busy} className="rounded bg-blue-700 px-4 py-2 font-semibold text-white">Save profile</button>
        </form>}</>,
        'Users & roles': <>      {view === 'settings' && permits('organisation.members.view') && <section className="space-y-4 rounded-xl border border-slate-200 p-5">
        <h2 className="text-xl font-semibold">Members</h2>
        <ul className="divide-y divide-slate-200">{members.map((member) => <li key={member.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
          <div><p className="font-medium">{member.user.first_name} {member.user.last_name} · {member.user.email}</p><p className="text-sm text-slate-600">{member.role} · {member.status}</p></div>
          {member.user.id !== user.id && <div className="flex flex-wrap gap-2">
            {permits('organisation.members.update') && <>
              <select aria-label={`Role for ${member.user.email}`} value={member.role} onChange={(event) => void action(`/organisations/${selectedId}/members/${member.id}`, 'PATCH', { role: event.target.value })} className="rounded border p-2 text-sm"><option value="organisation.owner" disabled>organisation.owner</option><option>organisation.viewer</option><option>organisation.finance</option><option>organisation.driver</option><option>organisation.dispatcher</option><option>organisation.administrator</option></select>
              {member.status === 'active' ? <button onClick={() => void action(`/organisations/${selectedId}/members/${member.id}/suspend`)} className="rounded border px-3 py-2 text-sm">Suspend</button> : member.status === 'suspended' && <button onClick={() => void action(`/organisations/${selectedId}/members/${member.id}/reactivate`)} className="rounded border px-3 py-2 text-sm">Reactivate</button>}
            </>}
            {permits('organisation.members.revoke') && member.status !== 'revoked' && <button onClick={() => void action(`/organisations/${selectedId}/members/${member.id}`, 'DELETE')} className="rounded border border-red-300 px-3 py-2 text-sm text-red-800">Revoke</button>}
          </div>}
        </li>)}</ul>
        {permits('organisation.members.invite') && <form onSubmit={(event) => submit(event, `/organisations/${selectedId}/invitations`, 'POST')} className="grid gap-3 border-t pt-4 sm:grid-cols-[1fr_1fr_auto]">
          <label className="text-sm">Email<input name="email" type="email" required className="mt-1 block w-full rounded border p-2" /></label>
          <label className="text-sm">Role<select name="role" className="mt-1 block w-full rounded border p-2"><option value="organisation.viewer">Viewer</option><option value="organisation.finance">Finance</option><option value="organisation.driver">Driver</option><option value="organisation.dispatcher">Dispatcher</option><option value="organisation.administrator">Administrator</option></select></label>
          <button disabled={busy} className="self-end rounded bg-blue-700 px-4 py-2 font-semibold text-white">Invite member</button>
        </form>}
        {invitations.length > 0 && <div><h3 className="font-semibold">Invitations</h3><ul>{invitations.map((invite) => <li key={invite.id} className="flex flex-wrap justify-between gap-2 py-2 text-sm"><span>{invite.email} · {invite.role} · {invite.accepted_at ? 'accepted' : invite.revoked_at ? 'revoked' : 'pending'}</span>{!invite.accepted_at && !invite.revoked_at && permits('organisation.members.invite') && <span className="flex gap-2"><button onClick={() => void action(`/organisations/${selectedId}/invitations/${invite.id}/resend`)} className="underline">Resend</button><button onClick={() => void action(`/organisations/${selectedId}/invitations/${invite.id}`, 'DELETE')} className="underline">Revoke</button></span>}</li>)}</ul></div>}
      </section>}</>,
        'Verification & ownership': <>        <section className="rounded-xl border border-slate-200 p-5">
          <h2 className="text-xl font-semibold">Verification</h2>
          <p className="mt-2 text-sm">Status: {activeOrganisation.verification_status.replaceAll('_', ' ')}</p>
          {permits('organisation.verification.submit') && ['draft', 'more_information_required'].includes(activeOrganisation.verification_status) &&
            <button disabled={busy} onClick={() => void action(`/organisations/${selectedId}/submit`)} className="mt-4 rounded bg-blue-700 px-4 py-2 font-semibold text-white">Submit for review</button>}
          {permits('organisation.ownership.transfer') && <form onSubmit={(event) => submit(event, `/organisations/${selectedId}/ownership/transfer`, 'POST')} className="mt-5 space-y-2">
            <label className="block text-sm">Transfer ownership to<select name="membership_id" required className="mt-1 block w-full rounded border p-2"><option value="">Choose an active member</option>{members.filter((member) => member.status === 'active' && member.user.id !== user.id).map((member) => <option key={member.id} value={member.id}>{member.user.email} ({member.role})</option>)}</select></label>
            <button disabled={busy} className="rounded border border-amber-700 px-4 py-2 text-sm font-semibold text-amber-900">Transfer ownership</button>
          </form>}
        </section>      {view === 'settings' && <button disabled={busy} onClick={() => void action(`/organisations/${selectedId}/members/leave`)} className="rounded border border-red-300 px-3 py-2 text-sm text-red-800">Leave organisation</button>}</>,
      }}/>}
      {view === 'app' && <Dashboard organisationId={selectedId} {...overview} permissions={activeOrganisation.my_permissions ?? []} />}
      {['availability', 'fleet', 'vehicles', 'drivers', 'services'].includes(view) && <OperationsWorkspace key={`${selectedId}-${view}`} view={view as 'availability' | 'fleet' | 'drivers' | 'services' | 'vehicles'} organisationId={selectedId} permissions={activeOrganisation.my_permissions ?? []} members={members} />}
      {view === 'quotations' && <ProviderPhase04 key={`phase04-${selectedId}`} view="quotations" organisation={activeOrganisation} permissions={activeOrganisation.my_permissions ?? []} />}
      {view === 'pricing' && <ProviderPhase04 key={`pricing-${selectedId}`} view="pricing" organisation={activeOrganisation} permissions={activeOrganisation.my_permissions ?? []} />}
      {view === 'customers' && permits('organisation.customers.view') && <CrmWorkspace key={`customers-${selectedId}`} organisation={activeOrganisation} permissions={activeOrganisation.my_permissions ?? []} view="customers" />}
      {view === 'invoices' && permits('organisation.invoices.view') && <CrmWorkspace key={`invoices-${selectedId}`} organisation={activeOrganisation} permissions={activeOrganisation.my_permissions ?? []} view="invoices" />}
      {view === 'inbox' && permits('organisation.communications.view') && <CrmWorkspace key={`inbox-${selectedId}`} organisation={activeOrganisation} permissions={activeOrganisation.my_permissions ?? []} view="inbox" />}
      {view === 'bookings' && <ProviderPhase05 key={`phase05-${selectedId}`} organisationId={selectedId} permissions={activeOrganisation.my_permissions ?? []} />}
      {view === 'website' && permits('organisation.website.view') && <WebsiteManagement key={`website-${selectedId}`} organisationId={selectedId} permissions={activeOrganisation.my_permissions ?? []} />}
    </>}
  </div>;
}

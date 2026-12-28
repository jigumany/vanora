'use client';

import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Collection<T> = { data: T[] };
type DocumentType = { id: string; name: string; applies_to: 'organisation' | 'vehicle' | 'workforce'; is_active: boolean };
type DocumentRow = { id: string; document_type_id: string; document_type_name: string; subject_type: string; subject_id: string; original_filename: string; status: string; scanner_status: 'pending' | 'clean' | 'infected' | 'failed'; issued_on: string | null; expires_on: string | null; reviewed_at?: string | null; review_reason?: string | null };
type Requirement = { document_type_id: string; subject_type: 'organisation' | 'vehicle' | 'workforce'; is_required: boolean };
type Subject = { type: 'organisation' | 'vehicle' | 'workforce'; id: string; label: string };

export function ComplianceWorkspace({ organisationId, permissions, subjects }: { organisationId: string; permissions: string[]; subjects: Subject[] }) {
  const base = `/organisations/${organisationId}`;
  const [types, setTypes] = useState<DocumentType[]>([]);
  const [documents, setDocuments] = useState<DocumentRow[]>([]);
  const [requirements, setRequirements] = useState<Requirement[]>([]);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const canView = permissions.includes('organisation.compliance.view');
  const canManage = permissions.includes('organisation.compliance.upload');
  const canReview = permissions.includes('organisation.compliance.review');
  const canDownload = permissions.includes('organisation.compliance.download');
  const canConfigure = permissions.includes('organisation.compliance.requirements.manage');

  async function refreshDocuments() {
    setBusy(true);
    try {
      const rows = await api<Collection<DocumentRow>>(`${base}/compliance-documents`);
      setDocuments(rows.data);
      setMessage('Compliance documents refreshed.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  useEffect(() => {
    if (!canView) return;
    const controller = new AbortController();
    void Promise.all([api<Collection<DocumentType>>(`${base}/compliance-document-types`, { signal: controller.signal }), api<Collection<DocumentRow>>(`${base}/compliance-documents`, { signal: controller.signal }), api<Collection<Requirement>>(`${base}/compliance-requirements`, { signal: controller.signal })])
      .then(([typeRows, documentRows, requirementRows]) => { if (!controller.signal.aborted) { setTypes(typeRows.data); setDocuments(documentRows.data); setRequirements(requirementRows.data); } })
      .catch((error) => { if (!controller.signal.aborted) setMessage((error as Error).message); });
    return () => controller.abort();
  }, [base, canView]);

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const body = new FormData(form);
    setBusy(true);
    try {
      await api(`${base}/compliance-documents`, { method: 'POST', body });
      setDocuments((await api<Collection<DocumentRow>>(`${base}/compliance-documents`)).data);
      setMessage('Document uploaded for review.');
      form.reset();
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function review(id: string, decision: 'verified' | 'rejected') {
    const reason = decision === 'rejected' ? window.prompt('Reason for rejection') : undefined;
    if (decision === 'rejected' && !reason) return;
    setBusy(true);
    try {
      await api(`${base}/compliance-documents/${id}/review`, { method: 'POST', body: JSON.stringify({ decision, ...(reason ? { reason } : {}) }) });
      setDocuments((await api<Collection<DocumentRow>>(`${base}/compliance-documents`)).data);
      setMessage('Review saved.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function replace(document: DocumentRow, form: HTMLFormElement) {
    const body = new FormData(form);
    body.set('document_type_id', document.document_type_id);
    body.set('subject_type', document.subject_type);
    body.set('subject_id', document.subject_id);
    setBusy(true);
    try {
      await api(`${base}/compliance-documents/${document.id}`, { method: 'PUT', body });
      setDocuments((await api<Collection<DocumentRow>>(`${base}/compliance-documents`)).data);
      setMessage('Replacement uploaded for review.');
      form.reset();
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function saveRequirements() {
    setBusy(true);
    try {
      const saved = await api<Collection<Requirement>>(`${base}/compliance-requirements`, { method: 'PUT', body: JSON.stringify({ requirements }) });
      setRequirements(saved.data);
      setMessage('Required documents saved.');
    } catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  function toggleRequirement(type: DocumentType, checked: boolean) {
    setRequirements((current) => [...current.filter((item) => item.document_type_id !== type.id), { document_type_id: type.id, subject_type: type.applies_to, is_required: checked }]);
  }

  if (!canView) return null;
  return <section className="rounded-xl border p-5"><div className="flex flex-wrap items-center justify-between gap-3"><h3 className="text-xl font-semibold">Compliance documents</h3><button type="button" disabled={busy} onClick={() => void refreshDocuments()} className="rounded border px-3 py-2 text-sm">Refresh documents</button></div>
    {message && <p role="status" className="mt-3 rounded bg-blue-50 p-3 text-sm">{message}</p>}
    {canConfigure && <div className="mt-4 border-b pb-4"><h4 className="font-semibold">Eligibility document requirements</h4><div className="mt-2 grid gap-2 sm:grid-cols-2">{types.map((type) => <label key={type.id} className="flex items-center gap-2 text-sm"><input type="checkbox" disabled={!type.is_active && !requirements.some((item) => item.document_type_id === type.id && item.is_required)} checked={requirements.find((item) => item.document_type_id === type.id)?.is_required ?? false} onChange={(event) => toggleRequirement(type, event.target.checked)} />{type.name} ({type.applies_to}){!type.is_active && ' · inactive catalogue type'}</label>)}</div><button type="button" disabled={busy} onClick={() => void saveRequirements()} className="mt-3 rounded border px-4 py-2 text-sm">Save requirements</button></div>}
    {documents.length === 0 ? <p className="mt-2 text-sm text-slate-600">No documents uploaded.</p> : <ul className="mt-3 divide-y">{documents.map((document) => <li key={document.id} className="py-3 text-sm"><div className="flex flex-wrap items-center justify-between gap-3"><span>{subjects.find((subject) => subject.type === document.subject_type && subject.id === document.subject_id)?.label ?? document.subject_type} · {document.document_type_name} · {document.original_filename} · {document.status} · malware scan {document.scanner_status}{document.expires_on ? ` · expires ${document.expires_on}` : ''}{document.review_reason ? ` · ${document.review_reason}` : ''}</span><span className="flex gap-2">{canDownload && <a href={`${process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000/api/v1'}${base}/compliance-documents/${document.id}/download`} className="underline">Download</a>}{canReview && document.status === 'pending' && <><button type="button" disabled={busy || document.scanner_status !== 'clean'} onClick={() => void review(document.id, 'verified')} className="underline">Verify</button><button type="button" disabled={busy} onClick={() => void review(document.id, 'rejected')} className="underline">Reject</button></>}</span></div>{canManage && document.status !== 'superseded' && <form onSubmit={(event) => { event.preventDefault(); void replace(document, event.currentTarget); }} className="mt-2 flex flex-wrap items-end gap-2"><label className="text-xs">Replace file<input name="file" type="file" required className="mt-1 block max-w-xs rounded border p-1" /></label><label className="text-xs">Issue date<input name="issued_on" type="date" defaultValue={document.issued_on ?? ''} className="mt-1 block rounded border p-1" /></label><label className="text-xs">Expiry date<input name="expires_on" type="date" defaultValue={document.expires_on ?? ''} className="mt-1 block rounded border p-1" /></label><button disabled={busy} className="rounded border px-3 py-1">Upload replacement</button></form>}</li>)}</ul>}
    {canManage && <form onSubmit={(event) => void upload(event)} className="mt-5 grid gap-3 border-t pt-4 sm:grid-cols-2"><h4 className="sm:col-span-2 font-semibold">Upload document</h4><label className="text-sm">Document type<select name="document_type_id" required className="mt-1 block w-full rounded border p-2"><option value="">Choose a type</option>{types.filter((type) => type.is_active).map((type) => <option key={type.id} value={type.id}>{type.name}</option>)}</select></label><label className="text-sm">Subject<select name="subject" required onChange={(event) => { const [type, id] = event.target.value.split(':'); const form = event.target.form; if (form) { (form.elements.namedItem('subject_type') as HTMLInputElement).value = type; (form.elements.namedItem('subject_id') as HTMLInputElement).value = id; } }} className="mt-1 block w-full rounded border p-2"><option value="">Choose a resource</option>{subjects.map((subject) => <option key={`${subject.type}:${subject.id}`} value={`${subject.type}:${subject.id}`}>{subject.label}</option>)}</select></label><input type="hidden" name="subject_type" /><input type="hidden" name="subject_id" /><label className="text-sm">Issue date<input name="issued_on" type="date" className="mt-1 block w-full rounded border p-2" /></label><label className="text-sm">Expiry date<input name="expires_on" type="date" className="mt-1 block w-full rounded border p-2" /></label><label className="text-sm">File<input name="file" type="file" required className="mt-1 block w-full rounded border p-2" /></label><button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm text-white">Upload document</button></form>}
  </section>;
}

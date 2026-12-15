'use client';

import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Entry = { id: string; code: string; name: string; is_active: boolean; display_order: number; description?: string | null; applies_to?: string; internal_length_mm?: number | null; internal_width_mm?: number | null; internal_height_mm?: number | null; indicative_payload_grams?: number | null };
type CataloguePage = { data: Entry[] };
type Kind = { path: 'services' | 'vehicle-types' | 'equipment-types' | 'compliance-document-types'; title: string; permission: string };
const kinds: Kind[] = [
  { path: 'services', title: 'Transport services', permission: 'platform.services.manage' },
  { path: 'vehicle-types', title: 'Vehicle types', permission: 'platform.vehicle-types.manage' },
  { path: 'equipment-types', title: 'Equipment types', permission: 'platform.equipment-types.manage' },
  { path: 'compliance-document-types', title: 'Compliance document types', permission: 'platform.compliance.manage' },
];
const input = 'mt-1 block w-full rounded border border-slate-300 p-2';

export function PlatformCatalogues({ permissions }: { permissions: string[] }) {
  const available = kinds.filter((kind) => permissions.includes(kind.permission));
  const [selected, setSelected] = useState(available[0]?.path ?? 'services');
  const [rows, setRows] = useState<Entry[]>([]);
  const [editingId, setEditingId] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const current = available.find((kind) => kind.path === selected) ?? available[0];
  const currentPath = current?.path;

  async function refresh() {
    if (!current) return;
    const result = await api<CataloguePage>(`/platform/${current.path}`);
    setRows(result.data);
  }

  useEffect(() => {
    if (!currentPath) return;
    const controller = new AbortController();
    void api<CataloguePage>(`/platform/${currentPath}`, { signal: controller.signal })
      .then((result) => { if (!controller.signal.aborted) setRows(result.data); })
      .catch((error) => { if (!controller.signal.aborted) setMessage((error as Error).message); });
    return () => controller.abort();
  }, [currentPath]);

  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!current) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const body: Record<string, string | number> = { code: String(data.get('code')), name: String(data.get('name')) };
    if (current.path !== 'compliance-document-types') body.display_order = Number(data.get('display_order'));
    if (data.get('description')) body.description = String(data.get('description'));
    if (current.path === 'vehicle-types') {
      for (const field of ['internal_length_mm', 'internal_width_mm', 'internal_height_mm'] as const) if (data.get(field)) body[field] = Number(data.get(field));
      if (data.get('indicative_payload_kg')) body.indicative_payload_grams = Number(data.get('indicative_payload_kg')) * 1000;
    }
    if (current.path === 'compliance-document-types') body.applies_to = String(data.get('applies_to'));
    setBusy(true);
    try { await api(`/platform/${current.path}`, { method: 'POST', body: JSON.stringify(body) }); await refresh(); setMessage('Catalogue entry created.'); form.reset(); }
    catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function toggle(entry: Entry) {
    if (!current) return;
    setBusy(true);
    try { await api(`/platform/${current.path}/${entry.id}`, { method: 'PATCH', body: JSON.stringify({ is_active: !entry.is_active }) }); await refresh(); setMessage('Catalogue status updated.'); }
    catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  async function updateEntry(event: FormEvent<HTMLFormElement>, entry: Entry) {
    event.preventDefault();
    if (!current) return;
    const data = new FormData(event.currentTarget);
    const body: Record<string, string | number | null> = { name: String(data.get('name')) };
    if (current.path === 'compliance-document-types') body.applies_to = String(data.get('applies_to'));
    else { body.description = String(data.get('description')) || null; body.display_order = Number(data.get('display_order')); }
    if (current.path === 'vehicle-types') {
      for (const field of ['internal_length_mm', 'internal_width_mm', 'internal_height_mm'] as const) body[field] = data.get(field) ? Number(data.get(field)) : null;
      body.indicative_payload_grams = data.get('indicative_payload_kg') ? Math.round(Number(data.get('indicative_payload_kg')) * 1000) : null;
    }
    setBusy(true);
    try { await api(`/platform/${current.path}/${entry.id}`, { method: 'PATCH', body: JSON.stringify(body) }); setEditingId(''); await refresh(); setMessage('Catalogue entry updated.'); }
    catch (error) { setMessage((error as Error).message); }
    finally { setBusy(false); }
  }

  if (available.length === 0) return null;
  return <section className="mt-10 rounded-xl border p-5"><h2 className="text-2xl font-semibold">Operational catalogues</h2><p className="mt-1 text-sm text-slate-600">Stable codes remain fixed after creation. Deactivate entries to preserve historical references.</p>
    <label className="mt-4 block text-sm">Catalogue<select value={current?.path ?? ''} onChange={(event) => setSelected(event.target.value as Kind['path'])} className={input}>{available.map((kind) => <option key={kind.path} value={kind.path}>{kind.title}</option>)}</select></label>
    {message && <p role="status" className="mt-3 rounded bg-blue-50 p-3 text-sm">{message}</p>}
    {current && <><ul className="mt-4 divide-y">{rows.map((entry) => <li key={entry.id} className="py-3 text-sm"><div className="flex flex-wrap items-center justify-between gap-3"><span><strong>{entry.name}</strong> · {entry.code} · {entry.is_active ? 'Active' : 'Inactive'}{entry.applies_to ? ` · ${entry.applies_to}` : ''}{current.path === 'vehicle-types' && entry.internal_length_mm ? ` · ${entry.internal_length_mm} × ${entry.internal_width_mm} × ${entry.internal_height_mm} mm (estimate)` : ''}</span><span className="flex gap-2"><button type="button" onClick={() => setEditingId(editingId === entry.id ? '' : entry.id)} className="rounded border px-3 py-2">{editingId === entry.id ? 'Close edit' : 'Edit'}</button><button type="button" disabled={busy} onClick={() => void toggle(entry)} className="rounded border px-3 py-2">{entry.is_active ? 'Deactivate' : 'Activate'}</button></span></div>{editingId === entry.id && <form onSubmit={(event) => void updateEntry(event, entry)} className="mt-3 grid gap-3 rounded bg-slate-50 p-4 sm:grid-cols-2"><label className="text-sm">Name<input name="name" required maxLength={120} defaultValue={entry.name} className={input} /></label>{current.path === 'compliance-document-types' && <label className="text-sm">Applies to<select name="applies_to" defaultValue={entry.applies_to} className={input}><option value="organisation">Organisation</option><option value="vehicle">Vehicle</option><option value="workforce">Workforce</option></select></label>}{current.path !== 'compliance-document-types' && <label className="text-sm">Description<input name="description" maxLength={5000} defaultValue={entry.description ?? ''} className={input} /></label>}{current.path !== 'compliance-document-types' && <label className="text-sm">Display order<input name="display_order" type="number" min="0" defaultValue={entry.display_order} className={input} /></label>}{current.path === 'vehicle-types' && <>{(['internal_length_mm', 'internal_width_mm', 'internal_height_mm'] as const).map((field) => <label key={field} className="text-sm">{field.replaceAll('_', ' ')}<input name={field} type="number" min="1" defaultValue={entry[field] ?? ''} className={input} /></label>)}<label className="text-sm">Indicative payload (kg)<input name="indicative_payload_kg" type="number" min="0.001" step="0.001" defaultValue={entry.indicative_payload_grams ? entry.indicative_payload_grams / 1000 : ''} className={input} /></label></>}<div className="flex gap-2"><button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm text-white">Save changes</button><button type="button" onClick={() => setEditingId('')} className="rounded border px-4 py-2 text-sm">Cancel</button></div></form>}</li>)}</ul>
      <form onSubmit={(event) => void create(event)} className="mt-5 grid gap-3 border-t pt-4 sm:grid-cols-2"><h3 className="sm:col-span-2 font-semibold">Add {current.title.toLowerCase().replace(/s$/, '')}</h3><label className="text-sm">Stable code<input name="code" required pattern="[a-z0-9-]+" maxLength={64} className={input} /></label><label className="text-sm">Name<input name="name" required maxLength={120} className={input} /></label>{current.path !== 'compliance-document-types' && <label className="text-sm">Display order<input name="display_order" type="number" min="0" defaultValue="0" className={input} /></label>}{current.path !== 'compliance-document-types' && <label className="text-sm">Description<input name="description" maxLength={5000} className={input} /></label>}{current.path === 'compliance-document-types' && <label className="text-sm">Applies to<select name="applies_to" className={input}><option value="organisation">Organisation</option><option value="vehicle">Vehicle</option><option value="workforce">Workforce</option></select></label>}{current.path === 'vehicle-types' && <>{(['internal_length_mm', 'internal_width_mm', 'internal_height_mm'] as const).map((field) => <label key={field} className="text-sm">{field.replaceAll('_', ' ')}<input name={field} type="number" min="1" className={input} /></label>)}<label className="text-sm">Indicative payload (kg)<input name="indicative_payload_kg" type="number" min="1" className={input} /></label></>}<button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Create catalogue entry</button></form></>}
  </section>;
}

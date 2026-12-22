'use client';

import { FormEvent, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type Alias = { id: number; alias: string; normalized_alias: string; inventory_item?: { name: string }; catalogue_item_name?: string };
type Item = { id: string; name: string; variants?: Item[] };
type Category = { items: Item[] };
type Summary = { period_days: number; analyses: number; completed: number; failed: number; requires_review: number; estimated_usage: { images: number; input_tokens: number; output_tokens: number; cost_microusd: number }; recent_failure_categories: Array<{ error_classification: string; occurrences: number }> };
type OrganisationUsage = { public_id: string; name: string; analysis_count: number; failed_count: number; review_count: number; estimated_cost_microusd: number };
type Failure = { id: string; organisation_name: string; error_classification: string | null; attempt_count: number; created_at: string };

export function PlatformIntelligence({ permissions }: { permissions: string[] }) {
  const [summary, setSummary] = useState<Summary | null>(null);
  const [aliases, setAliases] = useState<Alias[]>([]);
  const [items, setItems] = useState<Item[]>([]);
  const [organisations, setOrganisations] = useState<OrganisationUsage[]>([]);
  const [failures, setFailures] = useState<Failure[]>([]);
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const canView = permissions.includes('platform.intelligence.view');
  const canManageAliases = permissions.includes('platform.intelligence.aliases.manage');

  async function refresh() {
    const [metrics, aliasRows] = await Promise.all([
      api<{ data: Summary }>('/platform/intelligence/summary'),
      api<{ data: { data: Alias[] } }>('/platform/intelligence/catalogue-aliases'),
    ]);
    setSummary(metrics.data); setAliases(aliasRows.data.data);
  }
  useEffect(() => {
    if (!canView && !canManageAliases) return;
    const controller = new AbortController();
    void Promise.all([
      canView ? api<{ data: Summary }>('/platform/intelligence/summary', { signal: controller.signal }).then(result => setSummary(result.data)) : Promise.resolve(),
      canView ? api<{ data: { data: Alias[] } }>('/platform/intelligence/catalogue-aliases', { signal: controller.signal }).then(result => setAliases(result.data.data)) : Promise.resolve(),
      canView ? api<{ data: OrganisationUsage[] }>('/platform/intelligence/organisations?per_page=100', { signal: controller.signal }).then(result => setOrganisations(result.data)) : Promise.resolve(),
      canView ? api<{ data: Failure[] }>('/platform/intelligence/failures?per_page=30', { signal: controller.signal }).then(result => setFailures(result.data)) : Promise.resolve(),
      canManageAliases ? api<{ data: Category[] }>('/platform/inventory', { signal: controller.signal }).then(result => setItems(result.data.flatMap(category => category.items))) : Promise.resolve(),
    ]).catch(error => { if (!controller.signal.aborted) setNotice((error as Error).message); });
    return () => controller.abort();
  }, [canView, canManageAliases]);

  async function createAlias(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; const data = new FormData(form); setBusy(true);
    try { await api('/platform/intelligence/catalogue-aliases', { method: 'POST', body: JSON.stringify({ inventory_item_id: String(data.get('item_id')), alias: String(data.get('alias')) }) }); await refresh(); form.reset(); setNotice('Catalogue alias added.'); }
    catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }
  async function deleteAlias(alias: Alias) {
    setBusy(true); try { await api(`/platform/intelligence/catalogue-aliases/${alias.id}`, { method: 'DELETE' }); await refresh(); setNotice('Catalogue alias removed.'); }
    catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }
  if (!canView && !canManageAliases) return null;
  return <section id="platform-ai-usage" className="mt-8 rounded-xl border p-5" aria-label="AI inventory operations">
    <h2 className="text-2xl font-semibold">Inventory recognition operations</h2>
    <p className="mt-1 text-sm text-slate-600">Aggregated usage and catalogue matching controls. This workspace never exposes customer photographs or raw model output.</p>
    {notice && <p role="status" className="mt-3 rounded bg-blue-50 p-3 text-sm">{notice}</p>}
    {canView && summary && <><dl className="mt-4 grid gap-3 sm:grid-cols-3"><div className="rounded bg-slate-50 p-3"><dt className="text-sm">Analyses · last {summary.period_days} days</dt><dd className="text-xl font-semibold">{summary.analyses}</dd></div><div className="rounded bg-slate-50 p-3"><dt className="text-sm">Completed · failed · review</dt><dd className="text-xl font-semibold">{summary.completed} · {summary.failed} · {summary.requires_review}</dd></div><div className="rounded bg-slate-50 p-3"><dt className="text-sm">Images · estimated cost</dt><dd className="text-xl font-semibold">{summary.estimated_usage.images} · ${(summary.estimated_usage.cost_microusd / 1_000_000).toFixed(4)} USD</dd></div><div className="rounded bg-slate-50 p-3 sm:col-span-3"><dt className="text-sm">Provider usage tokens (estimate)</dt><dd>{summary.estimated_usage.input_tokens} input · {summary.estimated_usage.output_tokens} output</dd></div></dl><div className="mt-4"><h3 className="font-semibold">Recent failure categories</h3>{summary.recent_failure_categories.length ? <ul className="mt-2 flex flex-wrap gap-2 text-sm">{summary.recent_failure_categories.map(row => <li key={row.error_classification} className="rounded bg-rose-50 px-3 py-2">{row.error_classification} · {row.occurrences}</li>)}</ul> : <p className="mt-1 text-sm text-slate-600">No recorded failures in the last 30 days.</p>}</div></>}
    {canView && <div className="mt-4 overflow-x-auto"><h3 className="font-semibold">Organisation usage · last 30 days</h3><table className="mt-2 w-full text-left text-sm"><thead><tr><th className="p-2">Organisation</th><th className="p-2">Analyses</th><th className="p-2">Failed</th><th className="p-2">Needs review</th><th className="p-2">Estimated cost</th></tr></thead><tbody>{organisations.map(row => <tr key={row.public_id} className="border-t"><td className="p-2">{row.name}</td><td className="p-2">{row.analysis_count}</td><td className="p-2">{row.failed_count}</td><td className="p-2">{row.review_count}</td><td className="p-2">${(row.estimated_cost_microusd / 1_000_000).toFixed(4)} USD</td></tr>)}</tbody></table></div>}
    {canView && <div className="mt-5 overflow-x-auto"><h3 className="font-semibold">Failed analysis requests</h3><table className="mt-2 w-full text-left text-sm"><thead><tr><th className="p-2">Request</th><th className="p-2">Organisation</th><th className="p-2">Failure category</th><th className="p-2">Attempts</th><th className="p-2">Created</th></tr></thead><tbody>{failures.map(row => <tr key={row.id} className="border-t"><td className="p-2 font-mono">{row.id}</td><td className="p-2">{row.organisation_name}</td><td className="p-2">{row.error_classification ?? 'unclassified'}</td><td className="p-2">{row.attempt_count}</td><td className="p-2">{row.created_at}</td></tr>)}{failures.length === 0 && <tr><td colSpan={5} className="p-2 text-slate-600">No failed analysis requests.</td></tr>}</tbody></table></div>}
    {canManageAliases && <form onSubmit={event => void createAlias(event)} className="mt-5 grid gap-3 rounded bg-slate-50 p-4 sm:grid-cols-3"><h3 className="sm:col-span-3 font-semibold">Add a catalogue recognition alias</h3><label className="text-sm">Catalogue item<select name="item_id" required className="mt-1 block w-full rounded border p-2">{items.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label><label className="text-sm">Common item name<input name="alias" required maxLength={180} className="mt-1 block w-full rounded border p-2" /></label><button disabled={busy || items.length === 0} className="self-end rounded bg-blue-700 px-4 py-2 font-semibold text-white">Save alias</button></form>}
    <ul className="mt-4 divide-y">{aliases.map(alias => <li key={alias.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"><span>{alias.alias} → {alias.inventory_item?.name ?? alias.catalogue_item_name ?? 'catalogue item'}</span>{canManageAliases && <button disabled={busy} onClick={() => void deleteAlias(alias)} className="rounded border px-3 py-1">Remove</button>}</li>)}</ul>
  </section>;
}

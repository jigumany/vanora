'use client';

import { FormEvent, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Image from 'next/image';
import { api, apiBlob } from '@/lib/browser-api';

type Suggestion = { id: string; label: string; quantity: number; requires_review: boolean; review_reason: string | null; duplicate_group: string | null; duplicate_resolution: string | null; status: string; catalogue_item_id: string | null; catalogue_item_name: string | null; candidate_item_ids: string[]; measurement_estimate: Record<string, number | null> | null; customer_measurements: Record<string, number | null> | null };
type Analysis = { id: string; status: string; error_classification: string | null; result_summary?: { image_quality_issues?: Array<{ image_id: string; issue: string }> }; suggestions: Suggestion[] };
type ImageRecord = { id: string; filename: string; processing_status: string; security_status: string };
type RequestInventory = { inventory_confirmed: boolean; items: Array<{ id: string; name: string; quantity: number; measurement_source: string }> };
const fieldClass = 'mt-1 block w-full rounded border border-slate-300 p-2';

export function InventoryRecognition({ quoteId, path, authorization, provider = false, onConfirmed, initialFiles = [] }: {
  quoteId: string; path: string; authorization?: string; provider?: boolean; onConfirmed?: () => void; initialFiles?: File[];
}) {
  const previewDialog = useRef<HTMLDialogElement>(null);
  const [activePreview, setActivePreview] = useState('');
  const [images, setImages] = useState<ImageRecord[]>([]);
  const [requestInventory, setRequestInventory] = useState<RequestInventory | null>(null);
  const [previews, setPreviews] = useState<Record<string, string>>({});
  const [analysis, setAnalysis] = useState<Analysis | null>(null);
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<{ completed: number; total: number } | null>(null);
  const [manualAdded, setManualAdded] = useState(false);
  const initialUploadStarted = useRef(false);
  const analyseAfterUpload = useRef(false);
  const headers = useMemo(() => {
    const result: Record<string, string> = {};
    if (authorization) result.Authorization = `Bearer ${authorization}`;
    return result;
  }, [authorization]);
  const base = `${path}/quote-requests/${quoteId}`;

  const refresh = useCallback(async () => {
    const result = await api<{ data: ImageRecord[] }>(`${base}/images`, { headers });
    setImages(result.data);
  }, [base, headers]);

  useEffect(() => { const controller = new AbortController(); void api<{ data: ImageRecord[] }>(`${base}/images`, { headers, signal: controller.signal }).then(result => { if (!controller.signal.aborted) setImages(result.data); }).catch(error => { if (!controller.signal.aborted) setNotice((error as Error).message); }); return () => controller.abort(); }, [base, headers]);
  useEffect(() => {
    if (!images.some(image => image.processing_status === 'pending' || image.processing_status === 'preparing')) return;
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      void api<{ data: ImageRecord[] }>(`${base}/images`, { headers, signal: controller.signal })
        .then(result => { if (!controller.signal.aborted) setImages(result.data); })
        .catch(error => { if (!controller.signal.aborted) setNotice((error as Error).message); });
    }, 1500);
    return () => { controller.abort(); window.clearTimeout(timer); };
  }, [base, headers, images]);
  const refreshInventory = useCallback(async () => {
    const result = await api<{ data: RequestInventory }>(base, { headers });
    setRequestInventory(result.data);
  }, [base, headers]);
  useEffect(() => { const controller = new AbortController(); void api<{ data: RequestInventory }>(base, { headers, signal: controller.signal }).then(result => { if (!controller.signal.aborted) setRequestInventory(result.data); }).catch(() => undefined); return () => controller.abort(); }, [base, headers]);

  useEffect(() => {
    const controller = new AbortController(); const urls: Record<string, string> = {};
    void Promise.all(images.filter(image => image.processing_status === 'ready' && image.security_status === 'scanner_approved').map(async image => {
      try { const blob = await apiBlob(`${base}/images/${image.id}/preview`, headers, controller.signal); urls[image.id] = URL.createObjectURL(blob); }
      catch { /* Keep the authorized filename/status visible when a preview is unavailable. */ }
    })).then(() => { if (!controller.signal.aborted) setPreviews(urls); else Object.values(urls).forEach(URL.revokeObjectURL); });
    return () => { controller.abort(); Object.values(urls).forEach(URL.revokeObjectURL); };
  }, [base, headers, images]);

  const uploadFiles = useCallback(async (files: File[], form?: HTMLFormElement) => {
    const uniqueFiles = files.filter((file, index, all) => all.findIndex(candidate => candidate.name === file.name && candidate.size === file.size && candidate.lastModified === file.lastModified) === index);
    if (!uniqueFiles.length) return;
    if (uniqueFiles.length > Math.max(0, 10 - images.length)) { setNotice(`Choose up to ${Math.max(0, 10 - images.length)} more photo${10 - images.length === 1 ? '' : 's'} for this request.`); return; }
    analyseAfterUpload.current = true;
    setBusy(true); setUploadProgress({ completed: 0, total: uniqueFiles.length }); try {
      for (const [index, file] of uniqueFiles.entries()) { const body = new FormData(); body.append('image', file); await api(`${base}/images`, { method: 'POST', headers, body }); setUploadProgress({ completed: index + 1, total: uniqueFiles.length }); }
      form?.reset(); await refresh(); setAnalysis(null); setNotice('Photos uploaded privately. They are being checked and prepared before analysis.');
    } catch (error) { setNotice(`${(error as Error).message} ${uploadProgress?.completed ?? 0} of ${uniqueFiles.length} photos uploaded; retry with the remaining photos.`); } finally { setBusy(false); setUploadProgress(null); }
  }, [base, headers, images.length, refresh, uploadProgress?.completed]);

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; const ordinary = Array.from((form.elements.namedItem('photos') as HTMLInputElement).files ?? []); const camera = Array.from((form.elements.namedItem('camera-photos') as HTMLInputElement).files ?? []); const files = [...ordinary, ...camera];
    await uploadFiles(files, form);
  }

  useEffect(() => {
    if (initialUploadStarted.current || initialFiles.length === 0) return;
    initialUploadStarted.current = true;
    void uploadFiles(initialFiles);
  }, [initialFiles, uploadFiles]);

  const pollAnalysis = useCallback(async (initial: Analysis) => {
    let current = initial; setAnalysis(current);
    for (let attempt = 0; attempt < 45 && ['pending', 'preparing_images', 'queued', 'processing'].includes(current.status); attempt++) {
      await new Promise(resolve => window.setTimeout(resolve, 2000));
      const result = await api<{ data: Analysis }>(`${base}/inventory-analyses/${current.id}`, { headers }); current = result.data; setAnalysis(current);
    }
    setNotice(current.status === 'completed' || current.status === 'requires_review'
      ? 'We found these items. Check the names and counts, then confirm your list. No measurements are needed.'
      : current.status === 'failed'
        ? current.error_classification === 'configuration_missing'
          ? 'Photo recognition is temporarily unavailable. Your photos are saved; you do not need to upload them again. Try again later or continue without measurements.'
          : 'We could not finish reading the photos this time. Your photos are saved; you do not need to upload them again. Try analysing them again, or continue without measurements.'
        : 'Photo analysis is still running. Your photos are saved; you can leave this page and return to the same request later.');
  }, [base, headers]);

  const startAnalysis = useCallback(async () => {
    setBusy(true); setNotice('Preparing inventory analysis…');
    try {
      const started = await api<{ data: Analysis }>(`${base}/inventory-analyses`, { method: 'POST', headers: { ...headers, 'Idempotency-Key': crypto.randomUUID() }, body: '{}' });
      await pollAnalysis(started.data);
    } catch (error) { setNotice(`${(error as Error).message} You can continue with the provider’s manual inventory workflow.`); } finally { setBusy(false); }
  }, [base, headers, pollAnalysis]);

  useEffect(() => {
    if (!analyseAfterUpload.current || images.length === 0 || !images.every(image => image.processing_status === 'ready' && image.security_status === 'scanner_approved')) return;
    analyseAfterUpload.current = false;
    const timer = window.setTimeout(() => { void startAnalysis(); }, 0);
    return () => window.clearTimeout(timer);
  }, [images, startAnalysis]);

  async function updateSuggestion(suggestion: Suggestion, event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const data = new FormData(event.currentTarget); setBusy(true);
    try {
      const measurements = Object.fromEntries(['length_mm', 'width_mm', 'height_mm', 'weight_grams'].filter(key => Boolean(data.get(key))).map(key => [key, Number(data.get(key))]));
      const duplicateResolution = String(data.get('duplicate_resolution') || '');
      const catalogueItemId = String(data.get('catalogue_item_id') || '');
      const body = { label: String(data.get('label')), quantity: Number(data.get('quantity')), include: data.get('include') === 'on', ...(duplicateResolution ? { duplicate_resolution: duplicateResolution } : {}), ...(catalogueItemId ? { catalogue_item_id: catalogueItemId } : {}), ...(Object.values(measurements).some(value => value !== null) ? { customer_measurements: measurements } : {}) };
      await api(`${base}/inventory-analyses/${analysis?.id}/suggestions/${suggestion.id}`, { method: 'PATCH', headers, body: JSON.stringify(body) });
      const result = await api<{ data: Analysis }>(`${base}/inventory-analyses/${analysis?.id}`, { headers }); setAnalysis(result.data); setNotice('Suggestion saved. AI size estimates are advisory; use customer or measured dimensions when known.');
    } catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  async function confirm() {
    if (!analysis) return; setBusy(true); try { await api(`${base}/inventory-analyses/${analysis.id}/confirm`, { method: 'POST', headers, body: '{}' }); await refreshInventory(); setNotice('Reviewed inventory confirmed and added to the quotation request.'); onConfirmed?.(); } catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  async function cancelAnalysis() {
    if (!analysis) return; setBusy(true); try { const result = await api<{ data: { id: string; status: string } }>(`${base}/inventory-analyses/${analysis.id}/cancel`, { method: 'POST', headers, body: '{}' }); setAnalysis({ ...analysis, status: result.data.status }); setNotice('Inventory analysis cancelled. You can continue with manual entry or start a new analysis.'); }
    catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  async function addManualItem(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; const data = new FormData(form); setBusy(true);
    try {
      await api(`${base}/items`, { method: 'POST', headers, body: JSON.stringify({
        source: provider ? 'operator' : 'customer', name: String(data.get('name')), quantity: Number(data.get('quantity')),
        length_mm: data.get('length_mm') ? Number(data.get('length_mm')) : null,
        width_mm: data.get('width_mm') ? Number(data.get('width_mm')) : null,
        height_mm: data.get('height_mm') ? Number(data.get('height_mm')) : null,
        weight_grams: data.get('weight_grams') ? Number(data.get('weight_grams')) : null,
        measurement_source: provider ? 'operator_measured' : 'customer_reported',
      }) });
      form.reset(); setManualAdded(true); await refreshInventory(); setNotice('Manual inventory item saved. Add any other items, then confirm the inventory.'); onConfirmed?.();
    } catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  async function confirmManualInventory() {
    setBusy(true); try { await api(`${base}/confirm-inventory`, { method: 'POST', headers, body: '{}' }); await refreshInventory(); setNotice('Manual inventory confirmed. The provider can now prepare the quotation.'); onConfirmed?.(); }
    catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  async function deleteImage(image: ImageRecord) {
    if (!window.confirm(`Remove ${image.filename || 'this photo'} from this request?`)) return;
    setBusy(true); try { await api(`${base}/images/${image.id}`, { method: 'DELETE', headers }); await refresh(); setAnalysis(null); setNotice('Photo removed. A new analysis is required for the updated image set.'); }
    catch (error) { setNotice((error as Error).message); } finally { setBusy(false); }
  }

  return <section aria-label="Photo inventory recognition" className="mt-4 rounded border border-blue-200 bg-blue-50/40 p-4">
    <h4 className="font-semibold">Build inventory from photos</h4>
    <p className="mt-1 text-sm text-slate-700">Take clear photos of the items. We’ll suggest item names and counts for you to check. You do not need to measure anything. Photos remain private.</p>
    <p className="mt-1 text-xs text-slate-600">If you choose photo recognition, prepared photos are sent to Vanora’s configured AI provider. Default retention is up to 30 days for originals and 90 days for private previews. You can continue with manual inventory instead.</p>
    {requestInventory && <div className="mt-3 rounded border bg-white p-3"><h5 className="font-medium">Current request inventory · {requestInventory.inventory_confirmed ? 'confirmed' : 'not confirmed'}</h5>{requestInventory.items.length ? <ul className="mt-1 list-inside list-disc text-sm">{requestInventory.items.map(item => <li key={item.id}>{item.name} × {item.quantity} · {item.measurement_source.replaceAll('_', ' ')}</li>)}</ul> : <p className="mt-1 text-sm text-slate-600">No items added yet.</p>}</div>}
    <details open={images.length === 0} className="mt-3 rounded border border-blue-200 bg-white p-3">
    <summary className="cursor-pointer font-medium">{images.length > 0 ? 'Add more photos (optional)' : 'Add item photos'}</summary>
    <form onSubmit={event => void upload(event)} onDragOver={event => { event.preventDefault(); event.currentTarget.classList.add('ring-2', 'ring-blue-500'); }} onDragLeave={event => event.currentTarget.classList.remove('ring-2', 'ring-blue-500')} onDrop={event => { event.preventDefault(); event.currentTarget.classList.remove('ring-2', 'ring-blue-500'); const input = event.currentTarget.elements.namedItem('photos') as HTMLInputElement; const transfer = new DataTransfer(); for (const file of Array.from(input.files ?? []).concat(Array.from(event.dataTransfer.files))) transfer.items.add(file); input.files = transfer.files; setNotice(`${transfer.files.length} photo${transfer.files.length === 1 ? '' : 's'} ready to upload.`); }} className="mt-3 flex flex-wrap items-end gap-3 rounded border-2 border-dashed border-blue-200 p-3 transition">
      <label className="text-sm">Choose or drop JPEG, PNG or WebP photos<input className={fieldClass} type="file" name="photos" accept="image/jpeg,image/png,image/webp" multiple /></label>
      <label className="text-sm">Take a photo on your phone<input className={fieldClass} type="file" name="camera-photos" accept="image/jpeg,image/png,image/webp" capture="environment" multiple /></label>
      <label className="flex items-center gap-2 text-sm"><input name="photo-processing-consent" type="checkbox" required /> I agree to use photo recognition for this request.</label>
      <button disabled={busy || images.length >= 10} className="rounded border bg-white px-4 py-2">Upload photos</button>{uploadProgress && <span role="status" className="text-sm">Uploading photo {uploadProgress.completed} of {uploadProgress.total}…</span>}
    </form></details>
    <dialog ref={previewDialog} aria-label="Photo preview" className="m-auto max-h-[92dvh] max-w-[min(96vw,72rem)] rounded-xl bg-white p-3 shadow-2xl backdrop:bg-slate-950/75">
      <button type="button" className="rounded border px-3 py-2" onClick={() => previewDialog.current?.close()}>Close preview</button>
      {previews[activePreview] && <Image unoptimized src={previews[activePreview]} alt="Private customer photograph" width={1600} height={1200} className="mt-2 max-h-[82dvh] w-auto max-w-full object-contain"/>}
    </dialog>
    {images.length > 0 && <p className="mt-3 rounded border border-blue-200 bg-white p-3 text-sm text-slate-700">{images.every(image => image.processing_status === 'ready' && image.security_status === 'scanner_approved') ? `Your ${images.length} uploaded photo${images.length === 1 ? ' is' : 's are'} ready. You do not need to select them again; analyse the uploaded photos below.` : 'Your uploaded photos are being securely checked and prepared. You do not need to select them again; analysis will be available when preparation is complete.'}</p>}
    <ul className="mt-3 grid gap-3 sm:grid-cols-2" aria-label="Uploaded photos">{images.map(image => <li key={image.id} className="grid grid-cols-[7rem_minmax(0,1fr)] items-center gap-3 rounded border bg-white p-2 text-sm sm:grid-cols-[7rem_minmax(0,1fr)_auto]">{previews[image.id] ? <button type="button" aria-label={'Enlarge ' + image.filename} onClick={() => {
      setActivePreview(image.id);
      previewDialog.current?.showModal();
    }}><Image unoptimized src={previews[image.id]} alt={`Private preview of ${image.filename || 'uploaded item photo'}`} width={160} height={120} className="h-24 w-28 rounded object-cover" /></button> : <div aria-label={`${image.filename || 'Uploaded item photo'} preview`} className="flex h-24 w-28 shrink-0 items-center justify-center rounded bg-slate-100 px-2 text-center text-xs text-slate-600">{image.processing_status === 'ready' && image.security_status === 'scanner_approved' ? 'Preview unavailable' : 'Secure preparation in progress'}</div>}<span className="min-w-0 [overflow-wrap:anywhere]">{image.filename || 'Uploaded photo'}<small className="block text-xs text-slate-600">{image.processing_status.replaceAll('_', ' ')}{image.security_status === 'quarantined' ? ' · security review pending' : ''}</small></span><button type="button" disabled={busy} onClick={() => void deleteImage(image)} className="col-span-2 justify-self-start rounded border px-2 py-1 sm:col-span-1 sm:col-start-3">Remove photo</button></li>)}</ul>
    <div className="mt-3 flex flex-wrap gap-2"><button type="button" disabled={busy || images.length === 0 || !images.every(image => image.processing_status === 'ready' && image.security_status === 'scanner_approved')} onClick={() => void startAnalysis()} className="rounded bg-blue-700 px-4 py-2 font-semibold text-white">{busy ? 'Working…' : provider ? 'Analyse uploaded inventory' : 'Analyse uploaded photos'}</button>{analysis && ['pending', 'preparing_images', 'queued', 'processing'].includes(analysis.status) && <button type="button" disabled={busy} onClick={() => void cancelAnalysis()} className="rounded border px-4 py-2">Cancel analysis</button>}{provider && analysis?.status === 'failed' && <button type="button" disabled={busy} onClick={() => { setBusy(true); void api<{ data: Analysis }>(`${base}/inventory-analyses/${analysis.id}/retry`, { method: 'POST', headers, body: '{}' }).then(result => pollAnalysis(result.data)).catch(error => setNotice((error as Error).message)).finally(() => setBusy(false)); }} className="rounded border bg-white px-4 py-2">Retry failed analysis</button>}</div>
    {analysis && <div className="mt-4" aria-live="polite"><h5 className="font-medium">Analysis: {analysis.status.replaceAll('_', ' ')}</h5>{analysis.result_summary?.image_quality_issues?.length ? <p className="mt-2 rounded bg-amber-50 p-3 text-sm">Photo quality suggestions: {analysis.result_summary.image_quality_issues.map(issue => issue.issue.replaceAll('_', ' ')).join(', ')}. Consider uploading a brighter, closer photo if anything is hidden.</p> : null}{analysis.suggestions.length > 0 ? <ul className="mt-2 space-y-3">{analysis.suggestions.map(suggestion => <li key={suggestion.id} className="rounded border bg-white p-3"><form onSubmit={event => void updateSuggestion(suggestion, event)} className="grid gap-3 sm:grid-cols-2">
      <label className="text-sm">Item description<input name="label" required maxLength={180} defaultValue={suggestion.label} className={fieldClass} /></label>
      <label className="text-sm">Quantity<input name="quantity" type="number" min="1" max="10000" required defaultValue={suggestion.quantity} className={fieldClass} /></label>
      {provider && suggestion.measurement_estimate && <p className="rounded bg-blue-50 p-2 text-sm sm:col-span-2">Rough image estimate: {suggestion.measurement_estimate.length_mm ?? '—'} × {suggestion.measurement_estimate.width_mm ?? '—'} × {suggestion.measurement_estimate.height_mm ?? '—'} mm · {suggestion.measurement_estimate.weight_grams ?? '—'} g. Review only; these are not measured values.</p>}
      <label className="flex items-center gap-2 text-sm"><input name="include" type="checkbox" defaultChecked={suggestion.status !== 'excluded'} /> Include in inventory</label>
      {(suggestion.catalogue_item_name || suggestion.candidate_item_ids.length > 0) && <label className="text-sm">Catalogue match<select name="catalogue_item_id" defaultValue={suggestion.catalogue_item_id ?? ''} className={fieldClass}><option value="">Use custom item description</option>{suggestion.catalogue_item_id && <option value={suggestion.catalogue_item_id}>{suggestion.catalogue_item_name ?? 'Current match'}</option>}{suggestion.candidate_item_ids.filter(id => id !== suggestion.catalogue_item_id).map(id => <option key={id} value={id}>Suggested catalogue item · {id}</option>)}</select></label>}
      {provider && <fieldset className="grid grid-cols-2 gap-2 sm:col-span-2"><legend className="text-sm font-medium">Verified measurements, if available</legend>{(['length_mm', 'width_mm', 'height_mm', 'weight_grams'] as const).map(key => <label key={key} className="text-xs">{key.replaceAll('_', ' ')}<input name={key} type="number" min="1" defaultValue={suggestion.customer_measurements?.[key] ?? ''} className={fieldClass} /></label>)}</fieldset>}
      {suggestion.duplicate_group && <label className="text-sm">Duplicate decision<select name="duplicate_resolution" defaultValue={suggestion.duplicate_resolution ?? ''} className={fieldClass}><option value="">Choose whether these photos show the same item</option><option value="same_item">Same item in multiple photos</option><option value="distinct">Separate items</option><option value="exclude">Exclude this suggestion</option></select></label>}
      <p className="text-sm text-slate-600 sm:col-span-2">{suggestion.catalogue_item_name ? `Catalogue match: ${suggestion.catalogue_item_name}` : suggestion.candidate_item_ids.length ? 'Possible catalogue matches are available for provider review.' : 'No confident catalogue match.'}{suggestion.requires_review ? ` Review: ${suggestion.review_reason ?? 'Please check this suggestion.'}` : ''}{!provider && ' No measurements are needed here; the provider checks vehicle suitability before confirming a booking.'}{provider && (suggestion.customer_measurements ? ' Customer supplied measurements recorded.' : ' AI dimensions are not used as measured capacity.')}</p>
      <button disabled={busy} className="justify-self-start rounded border px-3 py-2">Save item review</button></form></li>)}</ul> : ['pending', 'preparing_images', 'queued', 'processing'].includes(analysis.status) ? <p className="text-sm">Analysis is in progress. Select recognition again after uploads finish to refresh.</p> : <p className="text-sm">No suggestions are available. Use the manual item entry below.</p>}
      {(analysis.status === 'completed' || analysis.status === 'requires_review') && <button type="button" disabled={busy || analysis.suggestions.some(item => item.duplicate_group && !item.duplicate_resolution)} onClick={() => void confirm()} className="mt-3 rounded bg-green-700 px-4 py-2 font-semibold text-white">Confirm my item list</button>}
    </div>}
    {notice && <p role="status" className="mt-3 rounded bg-white p-3 text-sm">{notice}</p>}
    {provider ? <details><summary>Add an item manually</summary><form onSubmit={event => void addManualItem(event)} className="mt-4 grid gap-3 rounded border bg-white p-3 sm:grid-cols-2"><h5 className="font-medium sm:col-span-2">Add an item manually</h5><label className="text-sm">Item name<input name="name" required maxLength={180} className={fieldClass} /></label><label className="text-sm">Quantity<input name="quantity" required type="number" min="1" max="10000" defaultValue="1" className={fieldClass} /></label>{(['length_mm', 'width_mm', 'height_mm', 'weight_grams'] as const).map(key => <label key={key} className="text-sm">{key.replaceAll('_', ' ')}<input name={key} type="number" min="1" className={fieldClass} /></label>)}<button disabled={busy} className="justify-self-start rounded border px-3 py-2">Save manual item</button></form></details> : <details className="mt-4 rounded border bg-white p-3"><summary>Prefer to add items manually?</summary><form onSubmit={event => void addManualItem(event)} className="mt-4 grid gap-3 sm:grid-cols-2"><p className="text-sm text-slate-600 sm:col-span-2">Item names and quantities are enough. No measurements needed.</p><label className="text-sm">Item name<input name="name" required maxLength={180} className={fieldClass} /></label><label className="text-sm">Quantity<input name="quantity" required type="number" min="1" max="10000" defaultValue="1" className={fieldClass} /></label><button disabled={busy} className="justify-self-start rounded border px-3 py-2">Add item</button></form></details>}{!provider && !requestInventory?.inventory_confirmed && (manualAdded || (requestInventory?.items.length ?? 0) > 0) && <button type="button" disabled={busy} onClick={() => void confirmManualInventory()} className="mt-3 rounded bg-green-700 px-3 py-2 font-semibold text-white">Confirm item list</button>}
    <p className="mt-2 text-xs text-slate-600">Recognition can be skipped or retried. Manually entered items remain available whenever image processing or the provider is unavailable.</p>
  </section>;
}

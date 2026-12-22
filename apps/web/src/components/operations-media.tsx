'use client';

import Image from 'next/image';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { api, apiBlob } from '@/lib/browser-api';

type ImageRecord = { id: string; scanner_status: string; mime_type: string; width_px: number; height_px: number; created_at: string };

export function OperationsMedia({ organisationId, vehicles, workforce, canManageVehicles, canManageWorkforce }: {
  organisationId: string;
  vehicles: Array<{ id: string; label: string }>;
  workforce: Array<{ id: string; label: string }>;
  canManageVehicles: boolean;
  canManageWorkforce: boolean;
}) {
  return <section className="rounded-xl border p-5" aria-labelledby="operations-media-title">
    <h3 id="operations-media-title" className="text-xl font-semibold">Private vehicle and driver images</h3>
    <p className="mt-1 text-sm text-slate-600">New images stay private while the malware scan runs. Only clean, re-encoded WebP images can be previewed.</p>
    {canManageVehicles && vehicles.length > 0 && <MediaResource organisationId={organisationId} kind="vehicles" label="Vehicle" resources={vehicles} />}
    {canManageWorkforce && workforce.length > 0 && <MediaResource organisationId={organisationId} kind="workforce" label="Driver profile" resources={workforce} />}
    {vehicles.length === 0 && workforce.length === 0 && <p className="mt-3 text-sm">Add a vehicle or workforce profile before uploading an image.</p>}
  </section>;
}

function MediaResource({ organisationId, kind, label, resources }: { organisationId: string; kind: 'vehicles' | 'workforce'; label: string; resources: Array<{ id: string; label: string }> }) {
  const [resourceId, setResourceId] = useState(resources[0]?.id ?? '');
  const [images, setImages] = useState<ImageRecord[]>([]);
  const [previews, setPreviews] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState('');
  const previewsRef = useRef<Record<string, string>>({});
  const base = `/organisations/${encodeURIComponent(organisationId)}/${kind}/${encodeURIComponent(resourceId)}/images`;

  useEffect(() => {
    const controller = new AbortController();
    void api<{ data: ImageRecord[] }>(base, { signal: controller.signal })
      .then((result) => { if (!controller.signal.aborted) setImages(result.data); })
      .catch((error: Error) => { if (!controller.signal.aborted) setNotice(error.message); });
    return () => controller.abort();
  }, [base]);
  useEffect(() => {
    if (!images.some((image) => image.scanner_status === 'pending' || image.scanner_status === 'unavailable')) return;
    const timer = window.setInterval(() => {
      void api<{ data: ImageRecord[] }>(base).then((result) => setImages(result.data)).catch(() => undefined);
    }, 3000);
    return () => window.clearInterval(timer);
  }, [base, images]);
  useEffect(() => () => { Object.values(previewsRef.current).forEach(URL.revokeObjectURL); }, []);

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const file = new FormData(form).get('image');
    if (!(file instanceof File) || file.size === 0) return;
    const data = new FormData(); data.set('image', file);
    try {
      const result = await api<{ data: ImageRecord }>(base, { method: 'POST', body: data });
      setImages((current) => [result.data, ...current.filter((image) => image.id !== result.data.id)]);
      setNotice(result.data.scanner_status === 'pending' ? 'Image quarantined. It will appear after malware scanning finishes.' : 'Image uploaded.');
      form.reset();
    } catch (error) { setNotice((error as Error).message); }
  }

  async function preview(image: ImageRecord) {
    try {
      const blob = await apiBlob(base+'/'+encodeURIComponent(image.id));
      const url = URL.createObjectURL(blob);
      setPreviews((current) => {
        const old = current[image.id]; if (old) URL.revokeObjectURL(old);
        const next = { ...current, [image.id]: url };
        previewsRef.current = next;
        return next;
      });
      setNotice('');
    } catch (error) { setNotice((error as Error).message); }
  }

  async function remove(image: ImageRecord) {
    try {
      await api(`${base}/${encodeURIComponent(image.id)}`, { method: 'DELETE' });
      const old = previews[image.id]; if (old) URL.revokeObjectURL(old);
      setPreviews((current) => { const next = { ...current }; delete next[image.id]; previewsRef.current = next; return next; });
      const result = await api<{ data: ImageRecord[] }>(base); setImages(result.data); setNotice('Image deleted.');
    } catch (error) { setNotice((error as Error).message); }
  }

  return <div className="mt-4 border-t pt-4">
    <label className="block text-sm font-medium">{label}<select value={resourceId} onChange={(event) => setResourceId(event.target.value)} className="mt-1 block w-full rounded border p-2">{resources.map((resource) => <option key={resource.id} value={resource.id}>{resource.label}</option>)}</select></label>
    <form onSubmit={(event) => void upload(event)} className="mt-3 flex flex-wrap items-end gap-3"><label className="text-sm">Image (JPEG, PNG or WebP; up to 10 MB)<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required className="mt-1 block max-w-full" /></label><button className="rounded bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Upload privately</button></form>
    {notice && <p role="status" className="mt-3 text-sm">{notice}</p>}
    <ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{images.map((image) => <li key={image.id} className="rounded border p-3 text-sm"><p>Scan: {image.scanner_status} · {image.width_px}×{image.height_px}</p>{previews[image.id] && <Image src={previews[image.id]} alt={`${label} image`} width={640} height={480} unoptimized className="mt-2 max-h-48 w-full rounded object-contain"/>}<div className="mt-2 flex gap-3">{image.scanner_status === 'clean' && <button type="button" onClick={() => void preview(image)} className="underline">Preview</button>}<button type="button" onClick={() => void remove(image)} className="text-red-700 underline">Delete</button></div></li>)}</ul>
  </div>;
}

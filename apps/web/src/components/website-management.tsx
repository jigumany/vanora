'use client';

import Image from 'next/image';

import { FormEvent, useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/browser-api';

type WebsiteSettings = { brand_name: string | null; service_area_label: string | null; tagline: string | null; headline: string | null; supporting_text: string | null; brand_palette: 'mva_blue_lime' | 'forest_sun' | 'berry_ice' | 'royal_sky'; meta_description: string | null; contact_email: string | null; contact_phone: string | null; whatsapp_phone: string | null; business_address: string | null; opening_hours: string[] | null; social_links: Record<string, string> | null; google_business_profile_url: string | null; about_content: string | null; privacy_content: string | null; terms_content: string | null; status: 'draft' | 'published'; updated_at: string };
type WebsiteDomain = { hostname: string; verified_at: string | null; is_active: boolean };
type WebsiteMedia = { id: string; kind: 'hero' | 'service' | 'fleet' | 'logo'; title: string; alt_text: string; mime_type: string; width_px: number; height_px: number; size_bytes: number; status: string };
type WebsiteReview = { id?: string; author_label: string; body: string; source_label: string; status: 'draft' | 'published' };
type WebsiteService = { id: string; effective_enabled: boolean; website_visible: boolean; website_title: string | null; website_display_order: number; public_description: string | null; service: { name: string }; vehicle_types: Array<{ id: string; name: string; website_title: string | null; website_capacity_label: string | null; website_description: string | null; website_equipment: string[]; website_display_order: number }> };
type WebsiteResponse = { settings: WebsiteSettings | null; domains: WebsiteDomain[]; media: WebsiteMedia[]; reviews: WebsiteReview[] };
const field = 'mt-1 block w-full rounded-md border border-slate-300 p-2 text-sm';

export function WebsiteManagement({ organisationId, permissions }: { organisationId: string; permissions: string[] }) {
  const [website, setWebsite] = useState<WebsiteResponse | null>(null);
  const [services, setServices] = useState<WebsiteService[]>([]);
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const canView = permissions.includes('organisation.website.view');
  const canEdit = permissions.includes('organisation.website.update');
  const canViewServices = permissions.includes('organisation.services.view');
  const canManageServices = permissions.includes('organisation.services.manage');
  const canLoadServices = canViewServices || canManageServices;
  const base = `/organisations/${encodeURIComponent(organisationId)}/website`;
  const refresh = useCallback(async (signal?: AbortSignal) => {
    if (!canView) { setNotice('Website settings are not available to this membership.'); return; }
    try {
      const response = await api<{ data: WebsiteResponse }>(base, { signal });
      if (!signal?.aborted) {
        setWebsite(response.data);
      }
    }
    catch (error) { if (!signal?.aborted) setNotice((error as Error).message); }
  }, [base, canView]);
  useEffect(() => { const controller = new AbortController(); const timer = window.setTimeout(() => void refresh(controller.signal), 0); return () => { window.clearTimeout(timer); controller.abort(); }; }, [refresh]);
  useEffect(() => {
    if (!canLoadServices) return;
    const controller = new AbortController();
    void api<{ data: WebsiteService[] }>(`/organisations/${encodeURIComponent(organisationId)}/services`, { signal: controller.signal })
      .then((response) => { if (!controller.signal.aborted) setServices(response.data); })
      .catch((error) => { if (!controller.signal.aborted) setNotice((error as Error).message); });
    return () => controller.abort();
  }, [canLoadServices, organisationId]);

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const data = new FormData(event.currentTarget); const body: Record<string, unknown> = Object.fromEntries(data.entries());
    const openingHours = String(body.opening_hours_text ?? '').split('\n').map((value) => value.trim()).filter(Boolean);
    const socialLinks = Object.fromEntries(['facebook', 'instagram', 'tiktok', 'linkedin'].map((network) => [network, String(body[`social_${network}`] ?? '').trim()]).filter(([, url]) => url));
    delete body.opening_hours_text;
    for (const network of ['facebook', 'instagram', 'tiktok', 'linkedin']) delete body[`social_${network}`];
    body.opening_hours = openingHours.length ? openingHours : null;
    body.social_links = Object.keys(socialLinks).length ? socialLinks : null;
    body.reviews = (website?.reviews ?? []).map(review => ({...(review.id ? {id: review.id} : {}), author_label: review.author_label, body: review.body, source_label: review.source_label, status: review.status}));
    setBusy(true);
    try { await api(base, { method: 'PATCH', body: JSON.stringify(body) }); setNotice('Website draft saved.'); await refresh(); }
    catch (error) { setNotice((error as Error).message); }
    finally { setBusy(false); }
  }

  async function addDomain(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; const hostname = String(new FormData(form).get('hostname'));
    setBusy(true);
    try {
      const result = await api<{ data: { verification: { type: string; name: string; value: string } } }>(`${base}/domains`, { method: 'POST', body: JSON.stringify({ hostname }) });
      setNotice(`Add a DNS ${result.data.verification.type} record named ${result.data.verification.name} with the supplied verification value. Copy it now: ${result.data.verification.value}`); form.reset(); await refresh();
    } catch (error) { setNotice((error as Error).message); }
    finally { setBusy(false); }
  }

  async function verify(hostname: string) { setBusy(true); try { await api(`${base}/domains/${encodeURIComponent(hostname)}/verify`, { method: 'POST', body: '{}' }); setNotice(`${hostname} is verified.`); await refresh(); } catch (error) { setNotice((error as Error).message); } finally { setBusy(false); } }
  async function remove(hostname: string) { if (!window.confirm(`Remove ${hostname} from this organisation's website?`)) return; setBusy(true); try { await api(`${base}/domains/${encodeURIComponent(hostname)}`, { method: 'DELETE' }); setNotice('Domain removed.'); await refresh(); } catch (error) { setNotice((error as Error).message); } finally { setBusy(false); } }
  async function uploadMedia(event: FormEvent<HTMLFormElement>) { event.preventDefault(); const form=event.currentTarget; const data=new FormData(form); setBusy(true); try { await api(`${base}/media`,{method:'POST',body:data}); setNotice('Image uploaded as a private quarantined derivative. Review it before local preview approval.'); form.reset(); await refresh(); } catch(error) { setNotice((error as Error).message); } finally { setBusy(false); } }
  async function approveMedia(item:WebsiteMedia) { setBusy(true); try { await api(`${base}/media/${encodeURIComponent(item.id)}/approve`,{method:'POST',body:'{}'}); setNotice('Image approved for public website display.'); await refresh(); } catch(error) { setNotice((error as Error).message); } finally { setBusy(false); } }
  async function saveService(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; const data = new FormData(form); const id = String(data.get('service_id'));
    const configuredService = services.find(service => service.id === id);
    const vehicleTypeCards = (configuredService?.vehicle_types ?? []).map(vehicle => ({
      id: vehicle.id, title: String(data.get(`fleet_title_${vehicle.id}`) ?? ''),
      capacity_label: String(data.get(`fleet_capacity_${vehicle.id}`) ?? ''),
      description: String(data.get(`fleet_description_${vehicle.id}`) ?? ''),
      equipment: String(data.get(`fleet_equipment_${vehicle.id}`) ?? '').split(',').map(item => item.trim()).filter(Boolean),
      display_order: Number(data.get(`fleet_order_${vehicle.id}`) || 0),
    }));
    setBusy(true);
    try { await api(`/organisations/${encodeURIComponent(organisationId)}/services/${encodeURIComponent(id)}`, { method: 'PATCH', body: JSON.stringify({ public_description: String(data.get('public_description') || ''), website_title: String(data.get('website_title') || ''), website_display_order: Number(data.get('website_display_order') || 0), website_visible: data.has('website_visible'), vehicle_type_cards: vehicleTypeCards }) }); setNotice('Public service and fleet card guidance updated. Operational service and pricing settings were not changed.'); await refresh(); }
    catch (error) { setNotice((error as Error).message); }
    finally { setBusy(false); }
  }
  async function deleteMedia(item:WebsiteMedia) { if(!window.confirm(`Delete ${item.title}?`))return; setBusy(true); try { await api(`${base}/media/${encodeURIComponent(item.id)}`,{method:'DELETE'}); setNotice('Image deleted.'); await refresh(); } catch(error) { setNotice((error as Error).message); } finally { setBusy(false); } }

  async function saveReview(event: FormEvent<HTMLFormElement>) { event.preventDefault(); const form = event.currentTarget; const data = new FormData(form); const next: WebsiteReview[] = [...(website?.reviews ?? []), { author_label: String(data.get('author_label')), body: String(data.get('body')), source_label: String(data.get('source_label')), status: String(data.get('status')) as 'draft'|'published' }]; setBusy(true); try { await api(base,{method:'PATCH',body:JSON.stringify({reviews:next})}); form.reset(); setNotice('Review copy saved. Only provider approved feedback should be published.'); await refresh(); } catch(error) { setNotice((error as Error).message); } finally { setBusy(false); } }
  async function updateReview(review: WebsiteReview, patch: Partial<WebsiteReview>) { const reviews=(website?.reviews??[]).map(item=>item.id===review.id?{...item,...patch}:item); setBusy(true); try { await api(base,{method:'PATCH',body:JSON.stringify({reviews})}); setNotice('Review status updated.'); await refresh(); } catch(error) { setNotice((error as Error).message); } finally { setBusy(false); } }

  const defaults = website?.settings;
  return <section className="space-y-5 rounded-xl border border-slate-200 bg-white p-5">
    <header><p className="text-xs font-bold uppercase tracking-widest text-blue-700">Website management</p><h2 className="mt-1 text-xl font-semibold">Public website</h2><p className="mt-1 text-sm text-slate-600">Configure company details, draft content and verified website domains. Draft content is not publicly served.</p></header>
    {notice && <p role="status" className="break-words rounded bg-blue-50 p-3 text-sm text-blue-950">{notice}</p>}
    {canEdit && <form key={defaults?.updated_at ?? 'website-settings'} onSubmit={(event) => void save(event)} className="grid gap-3 sm:grid-cols-2">
      <label className="text-sm">Website brand name<input name="brand_name" defaultValue={defaults?.brand_name ?? ''} maxLength={160} className={field}/></label>
      <label className="text-sm">Service area label<input name="service_area_label" defaultValue={defaults?.service_area_label ?? ''} placeholder="Preston & Lancashire" maxLength={160} className={field}/></label>
      <label className="text-sm">Tagline<input name="tagline" defaultValue={defaults?.tagline ?? ''} maxLength={180} className={field}/></label>
      <label className="text-sm">Hero headline<input name="headline" defaultValue={defaults?.headline ?? ''} maxLength={180} className={field}/></label>
      <label className="text-sm sm:col-span-2">Supporting headline<textarea name="supporting_text" defaultValue={defaults?.supporting_text ?? ''} maxLength={500} rows={2} className={field}/></label>
      <label className="text-sm">Accessible colour palette<select name="brand_palette" defaultValue={defaults?.brand_palette ?? 'mva_blue_lime'} className={field}><option value="mva_blue_lime">Electric blue &amp; lime</option><option value="forest_sun">Forest &amp; sun</option><option value="berry_ice">Berry &amp; ice</option><option value="royal_sky">Royal blue &amp; sky</option></select></label>
      <label className="text-sm">Public contact email<input name="contact_email" type="email" defaultValue={defaults?.contact_email ?? ''} className={field}/></label>
      <label className="text-sm">Public telephone<input name="contact_phone" type="tel" defaultValue={defaults?.contact_phone ?? ''} maxLength={40} className={field}/></label>
      <label className="text-sm">WhatsApp number<input name="whatsapp_phone" type="tel" defaultValue={defaults?.whatsapp_phone ?? ''} maxLength={40} className={field}/></label>
      <label className="text-sm">Public business address<textarea name="business_address" defaultValue={defaults?.business_address ?? ''} maxLength={1000} rows={2} className={field}/></label>
      <label className="text-sm">Opening hours (one public line per day)<textarea name="opening_hours_text" defaultValue={(defaults?.opening_hours ?? []).join('\n')} maxLength={1000} rows={3} placeholder="Monday–Friday: 09:00–17:00" className={field}/></label>
      <label className="text-sm">Google Business Profile URL<input name="google_business_profile_url" type="url" defaultValue={defaults?.google_business_profile_url ?? ''} placeholder="https://g.page/..." className={field}/></label>
      {(['facebook','instagram','tiktok','linkedin'] as const).map(network => <label key={network} className="text-sm">{network[0].toUpperCase()+network.slice(1)} profile URL<input name={`social_${network}`} type="url" defaultValue={defaults?.social_links?.[network] ?? ''} placeholder="https://" className={field}/></label>)}
      <label className="text-sm">Search description<textarea name="meta_description" defaultValue={defaults?.meta_description ?? ''} maxLength={320} rows={2} className={field}/></label>
      <label className="text-sm sm:col-span-2">About draft<textarea name="about_content" defaultValue={defaults?.about_content ?? ''} maxLength={10000} rows={3} className={field}/></label>
      <label className="text-sm sm:col-span-2">Privacy information draft<textarea name="privacy_content" defaultValue={defaults?.privacy_content ?? ''} maxLength={20000} rows={3} className={field}/></label>
      <label className="text-sm sm:col-span-2">Terms draft<textarea name="terms_content" defaultValue={defaults?.terms_content ?? ''} maxLength={20000} rows={3} className={field}/></label>
      <label className="text-sm">Publication<select name="status" defaultValue={defaults?.status ?? 'draft'} className={field}><option value="draft">Draft</option><option value="published">Published</option></select></label>
      <div className="flex items-end"><button disabled={busy} className="rounded bg-blue-700 px-4 py-2 font-semibold text-white disabled:opacity-50">Save website settings</button></div>
    </form>}
    {canEdit && defaults && <details className="rounded-lg border border-dashed p-3"><summary className="cursor-pointer font-semibold">Preview saved website draft</summary><div className="mva-site mt-3 overflow-hidden rounded-lg border" data-palette={defaults.brand_palette}><div className="p-5 text-white" style={{backgroundColor: 'var(--mva-blue)'}}><p className="text-sm font-bold uppercase tracking-widest">{defaults.brand_name || 'Your transport company'} · {defaults.service_area_label || 'Service area'}</p><h3 className="mt-3 text-3xl font-black">{defaults.headline || defaults.tagline || 'Moving sorted.'}</h3><p className="mt-2 max-w-xl">{defaults.supporting_text || 'Your supporting website introduction will appear here.'}</p>{defaults.contact_phone&&<p className="mt-3 text-sm">Call {defaults.contact_phone}</p>}</div><div className="grid gap-3 bg-white p-4 sm:grid-cols-2"><section><h4 className="font-bold">Services</h4><ul className="mt-2 space-y-2">{services.filter(service=>service.effective_enabled&&service.website_visible).map(service=><li key={service.id} className="rounded border p-2"><strong>{service.website_title||service.service.name}</strong><p className="text-sm">{service.public_description||'Your service description'}</p></li>)}</ul></section><section><h4 className="font-bold">Approved website photos</h4><div className="mt-2 flex flex-wrap gap-2">{(website?.media??[]).filter(media=>media.status==='approved').map(media=><Image key={media.id} src={`/api/v1${base}/media/${encodeURIComponent(media.id)}/preview`} alt={media.alt_text} width={128} height={96} unoptimized className="h-24 w-32 rounded border object-cover"/>)}</div></section><section className="sm:col-span-2"><h4 className="font-bold">Contact and hours</h4><p className="text-sm">{defaults.contact_email||'Email not configured'} · {defaults.contact_phone||'Telephone not configured'} · {defaults.whatsapp_phone?'WhatsApp configured':'WhatsApp not configured'}</p><p className="text-sm">{defaults.business_address||'Business address not configured'}</p><ul className="mt-1 text-sm">{(defaults.opening_hours??[]).map((hour,index)=><li key={index}>{hour}</li>)}</ul></section></div></div></details>}
    {canEdit && <div className="border-t pt-4"><h3 className="font-semibold">Customer feedback</h3><p className="mt-1 text-sm text-slate-600">Only publish feedback with a verified, documented source and customer permission. Do not add ratings or claim a review platform connection that is not configured.</p><form onSubmit={(event)=>void saveReview(event)} className="mt-3 grid gap-3 sm:grid-cols-2"><label className="text-sm">Customer label<input name="author_label" maxLength={100} required className={field}/></label><label className="text-sm">Source label<input name="source_label" defaultValue="Customer feedback" maxLength={80} required className={field}/></label><label className="text-sm sm:col-span-2">Feedback<textarea name="body" maxLength={2000} rows={3} required className={field}/></label><label className="text-sm">Status<select name="status" defaultValue="draft" className={field}><option value="draft">Draft</option><option value="published">Publish after source and consent review</option></select></label><button disabled={busy} className="justify-self-start rounded border px-4 py-2 text-sm font-semibold">Save feedback</button></form><ul className="mt-3 divide-y">{(website?.reviews??[]).map(review=><li key={review.id} className="flex flex-wrap items-start justify-between gap-3 py-3"><p className="max-w-2xl text-sm"><strong>{review.author_label}</strong> · {review.source_label} · {review.status}<br/>{review.body}</p><button disabled={busy} onClick={()=>void updateReview(review,{status:review.status==='published'?'draft':'published'})} className="rounded border px-3 py-1 text-sm">{review.status==='published'?'Hide':'Publish'}</button></li>)}</ul></div>}
    {canEdit && permissions.includes('organisation.services.manage') && services.length > 0 && <div className="border-t pt-4"><h3 className="font-semibold">Public service and fleet cards</h3><p className="mt-1 text-sm text-slate-600">This controls website display only. Capacity guidance is provider supplied; suitability still uses verified vehicle records and the confirmed inventory.</p><div className="mt-3 grid gap-3 md:grid-cols-2">{services.filter(service => service.effective_enabled).map(service => <form key={service.id} onSubmit={(event)=>void saveService(event)} className="rounded-lg border p-3"><input type="hidden" name="service_id" value={service.id}/><h4 className="font-medium">{service.service.name}</h4><label className="mt-2 block text-sm">Public display title<input name="website_title" defaultValue={service.website_title ?? ''} maxLength={160} className={field}/></label><label className="mt-2 block text-sm">Display order<input name="website_display_order" type="number" min="0" max="1000" defaultValue={service.website_display_order} className={field}/></label><label className="mt-2 block text-sm">Public description<textarea name="public_description" defaultValue={service.public_description ?? ''} maxLength={5000} rows={3} className={field}/></label><label className="mt-2 flex items-center gap-2 text-sm"><input name="website_visible" type="checkbox" defaultChecked={service.website_visible}/>Show on the public website</label>{service.vehicle_types.length > 0 && <fieldset className="mt-3 space-y-3 rounded border p-3"><legend className="px-1 text-sm font-semibold">Public fleet guidance</legend>{service.vehicle_types.map(vehicle => <div key={vehicle.id} className="space-y-2 border-b pb-3 last:border-0"><strong className="text-sm">{vehicle.name}</strong><label className="block text-sm">Public fleet title<input name={`fleet_title_${vehicle.id}`} defaultValue={vehicle.website_title ?? vehicle.name} maxLength={160} className={field}/></label><label className="block text-sm">Customer-friendly capacity label<input name={`fleet_capacity_${vehicle.id}`} defaultValue={vehicle.website_capacity_label ?? ''} maxLength={160} placeholder="Only publish verified, useful guidance" className={field}/></label><label className="block text-sm">Suitable uses and description<textarea name={`fleet_description_${vehicle.id}`} defaultValue={vehicle.website_description ?? ''} maxLength={2000} rows={2} className={field}/></label><label className="block text-sm">Included equipment (comma separated)<input name={`fleet_equipment_${vehicle.id}`} defaultValue={vehicle.website_equipment.join(', ')} maxLength={1000} className={field}/></label><label className="block text-sm">Fleet display order<input name={`fleet_order_${vehicle.id}`} type="number" min="0" max="1000" defaultValue={vehicle.website_display_order} className={field}/></label></div>)}</fieldset>}<button disabled={busy} className="mt-3 rounded border px-3 py-2 text-sm font-semibold">Save service card</button></form>)}</div></div>}
    {canEdit && <div className="border-t pt-4"><h3 className="font-semibold">Verified domains</h3><form onSubmit={(event) => void addDomain(event)} className="mt-3 flex flex-wrap gap-2"><label className="sr-only" htmlFor={`domain-${organisationId}`}>Hostname</label><input id={`domain-${organisationId}`} name="hostname" placeholder="www.example.co.uk" required className="min-w-0 flex-1 rounded border p-2"/><button disabled={busy} className="rounded border px-3 py-2 text-sm font-semibold">Add domain</button></form><p className="mt-2 text-xs text-slate-600">Domains only publish after ownership verification by DNS TXT record.</p><ul className="mt-3 divide-y">{(website?.domains ?? []).map(domain => <li key={domain.hostname} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"><span>{domain.hostname} · {domain.verified_at ? 'verified' : 'verification required'}{domain.is_active ? ' · active' : ''}</span><span className="flex gap-3">{!domain.verified_at && <button disabled={busy} onClick={() => void verify(domain.hostname)} className="underline">Verify DNS</button>}<button disabled={busy} onClick={() => void remove(domain.hostname)} className="text-red-800 underline">Remove</button></span></li>)}</ul></div>}
    {canEdit && <div className="border-t pt-4"><h3 className="font-semibold">Website photographs</h3><p className="mt-1 text-sm text-slate-600">JPEG, PNG or WebP up to 10 MB. Photos are decoded, stripped of original metadata, resized and stored privately. Upload a replacement, preview it, approve it for local publication, then remove the older image. Production publication stays locked until malware scanning is configured.</p><form onSubmit={(event)=>void uploadMedia(event)} className="mt-3 grid gap-3 sm:grid-cols-2"><label className="text-sm">Photo use<select name="kind" className={field}><option value="service">Service card</option><option value="fleet">Fleet card</option><option value="hero">Hero image</option><option value="logo">Business logo</option></select></label><label className="text-sm">Card title<input name="title" placeholder="Use the service or fleet category name to link its card photo" maxLength={160} required className={field}/></label><label className="text-sm sm:col-span-2">Accessible alternative text<input name="alt_text" maxLength={250} required className={field}/></label><label className="text-sm sm:col-span-2">Photo<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required className={field}/></label><button disabled={busy} className="justify-self-start rounded border px-4 py-2 font-semibold sm:col-span-2">Upload photo</button></form><ul className="mt-3 divide-y">{(website?.media??[]).map(item=><li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"><span className="flex items-center gap-3"><Image src={`/api/v1${base}/media/${encodeURIComponent(item.id)}/preview`} alt={item.alt_text} width={96} height={72} unoptimized className="h-[72px] w-24 rounded border object-cover"/><span><strong>{item.title}</strong> · {item.kind} · {item.width_px}×{item.height_px} · {item.status}</span></span><span className="flex gap-3">{item.status==='quarantined'&&<button disabled={busy} onClick={()=>void approveMedia(item)} className="underline">Approve local preview</button>}<button disabled={busy} onClick={()=>void deleteMedia(item)} className="text-red-800 underline">Delete</button></span></li>)}</ul></div>}
  </section>;
}

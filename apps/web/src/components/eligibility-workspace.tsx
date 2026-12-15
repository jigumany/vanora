'use client';

import { FormEvent, useState } from 'react';
import { api } from '@/lib/browser-api';
import { londonDateTimeToIso } from '@/lib/london-time';

type Option = { id: string; label: string };
type ServiceOption = Option & { minimum_crew_size: number };
type Result = { eligible: boolean; reasons: string[]; availability_is_schedule_only: true };

export function EligibilityWorkspace({ organisationId, permissions, services, vehicles, drivers, crew }: { organisationId: string; permissions: string[]; services: ServiceOption[]; vehicles: Option[]; drivers: Option[]; crew: Option[] }) {
  const [result, setResult] = useState<Result | null>(null);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [serviceId, setServiceId] = useState('');
  const [availableCrewIds, setAvailableCrewIds] = useState<string[]>([]);
  if (!permissions.includes('organisation.eligibility.view')) return null;

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const selectedCrew = data.getAll('crew_ids').map(String);
    setAvailableCrewIds(selectedCrew);
    const point = (prefix: string) => ({ longitude: Number(data.get(`${prefix}_longitude`)), latitude: Number(data.get(`${prefix}_latitude`)), postcode: String(data.get(`${prefix}_postcode`)) });
    setBusy(true);
    void api<Result>(`/organisations/${organisationId}/operational-eligibility/check`, { method: 'POST', body: JSON.stringify({ service_id: String(data.get('service_id')), vehicle_id: String(data.get('vehicle_id')), driver_id: String(data.get('driver_id')), crew_ids: selectedCrew, starts_at: londonDateTimeToIso(String(data.get('starts_at'))), ends_at: londonDateTimeToIso(String(data.get('ends_at'))), collection: point('collection'), delivery: point('delivery') }) })
      .then((value) => { setResult(value); setMessage(''); })
      .catch((error) => { setResult(null); setMessage((error as Error).message); })
      .finally(() => setBusy(false));
  }

  return <section className="rounded-xl border p-5"><h3 className="text-xl font-semibold">Operational eligibility</h3><p className="mt-1 text-sm text-slate-600">Checks operational configuration and schedules. It does not reserve a vehicle or driver.</p>
    {message && <p role="alert" className="mt-3 rounded bg-red-50 p-3 text-sm text-red-800">{message}</p>}
    <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-2"><label className="text-sm">Service<select name="service_id" required value={serviceId} onChange={(event) => setServiceId(event.target.value)} className="mt-1 block w-full rounded border p-2"><option value="">Choose a service</option>{services.map((item) => <option key={item.id} value={item.id}>{item.label} (minimum crew {item.minimum_crew_size})</option>)}</select></label><label className="text-sm">Vehicle<select name="vehicle_id" required className="mt-1 block w-full rounded border p-2"><option value="">Choose a vehicle</option>{vehicles.map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}</select></label><label className="text-sm">Driver<select name="driver_id" required className="mt-1 block w-full rounded border p-2"><option value="">Choose a driver</option>{drivers.map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}</select></label>{services.find((service) => service.id === serviceId && service.minimum_crew_size > 1) && <label className="text-sm">Additional loading crew<select name="crew_ids" multiple value={availableCrewIds} onChange={(event) => setAvailableCrewIds(Array.from(event.target.selectedOptions, (option) => option.value))} className="mt-1 block min-h-24 w-full rounded border p-2">{crew.map((item) => <option key={item.id} value={item.id}>{item.label}</option>)}</select><span className="block text-xs text-slate-500">Select loading assistants for this service.</span></label>}<label className="text-sm">Start<input name="starts_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label><label className="text-sm">End<input name="ends_at" type="datetime-local" required className="mt-1 block w-full rounded border p-2" /></label>{(['collection', 'delivery'] as const).map((location) => <fieldset key={location} className="space-y-2 rounded border p-3"><legend className="px-1 text-sm font-semibold capitalize">{location}</legend><label className="block text-sm">Postcode<input name={`${location}_postcode`} required className="mt-1 block w-full rounded border p-2" /></label><div className="grid grid-cols-2 gap-2"><label className="text-sm">Longitude<input name={`${location}_longitude`} type="number" step="any" min="-180" max="180" required className="mt-1 block w-full rounded border p-2" /></label><label className="text-sm">Latitude<input name={`${location}_latitude`} type="number" step="any" min="-90" max="90" required className="mt-1 block w-full rounded border p-2" /></label></div></fieldset>)}<button disabled={busy} className="rounded bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Check eligibility</button>{result && <p role="status" className="self-center text-sm">{result.eligible ? 'Operationally eligible by schedule' : `Ineligible: ${result.reasons.join(', ')}`}</p>}</form>
  </section>;
}

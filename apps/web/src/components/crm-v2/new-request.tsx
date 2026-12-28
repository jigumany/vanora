'use client';

import { useEffect, useRef, useState } from 'react';
import { api } from '@/lib/browser-api';
import { Icon } from './ui';

type Service = { effective_enabled: boolean; service: { id: string; name: string } };
const points = ['collection', 'delivery'] as const;

export function NewRequest({ organisationId, onCreated }: { organisationId: string; onCreated: (id: string) => void }) {
  const dialog = useRef<HTMLDialogElement>(null);
  const [services, setServices] = useState<Service[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const base = '/organisations/' + organisationId;
  useEffect(() => {
    const controller = new AbortController();
    api<{ data: Service[] }>(base + '/services', { signal: controller.signal })
      .then(result => { if (!controller.signal.aborted) setServices(result.data.filter(item => item.effective_enabled)); })
      .catch(() => { if (!controller.signal.aborted) setError('Unable to load services.'); });
    return () => controller.abort();
  }, [base]);
  return <>
    <button className="btn primary" onClick={() => dialog.current?.showModal()}><Icon name="plus"/>New quotation</button>
    <dialog ref={dialog} className="crm-drawer" aria-label="New quotation">
      <header className="drawer-head"><h2>New quotation</h2><button className="icon-btn" aria-label="Close" onClick={() => dialog.current?.close()}><Icon name="close"/></button></header>
      <div className="drawer-body">
        <p>Start a request on behalf of a customer. Add inventory after saving the journey.</p>
        {error && <p role="alert" className="crm-v2-notice is-error">{error}</p>}
        <form className="booking-fields" onSubmit={async event => {
          event.preventDefault();
          const form = event.currentTarget;
          const values = new FormData(form);
          const address = (point: string) => ({ postcode: values.get(point), address_line_1: values.get(point + '_address') });
          const access = (point: string) => ({
            property_type: values.get(point + '_type'), stairs: values.has(point + '_stairs'),
            lift_available: values.has(point + '_lift'), parking_available: values.has(point + '_parking'),
            walking_distance_metres: Number(values.get(point + '_distance')), unknown: values.has(point + '_unknown'),
          });
          setBusy(true);
          setError('');
          try {
            const result = await api<{ data: { id: string } }>(base + '/quote-requests', {
              method: 'POST', body: JSON.stringify({
                channel: 'company_assisted', contact_name: values.get('name'), contact_email: values.get('email'),
                contact_phone: values.get('phone'), transport_service_id: values.get('service'),
                preferred_date: values.get('date') || null, journey: { collection: address('collection'), delivery: address('delivery') },
                collection_access: access('collection'), delivery_access: access('delivery'),
              }),
            });
            form.reset();
            dialog.current?.close();
            onCreated(result.data.id);
          } catch (cause) { setError((cause as Error).message); }
          finally { setBusy(false); }
        }}>
          <label>Customer name<input name="name" required maxLength={160}/></label>
          <label>Email<input type="email" name="email" required maxLength={254}/></label>
          <label>Phone<input type="tel" name="phone" maxLength={40}/></label>
          <label>Preferred date<input type="date" name="date"/></label>
          <label>Service<select required name="service"><option value="">Select a service</option>
            {services.map(({service}) => <option value={service.id} key={service.id}>{service.name}</option>)}
          </select></label>
          {points.map(point => <fieldset key={point} className="sm:col-span-2">
            <legend>{point === 'collection' ? 'Collection' : 'Delivery'}</legend>
            <div className="booking-fields">
              <label>Postcode<input name={point} required maxLength={16}/></label>
              <label>Street address<input name={point + '_address'} maxLength={180}/></label>
              <label>Property<select name={point + '_type'}>{['other','house','flat','office','storage'].map(type => <option key={type}>{type}</option>)}</select></label>
              <label>Walking distance (m)<input name={point + '_distance'} type="number" min="0" max="100000" defaultValue="0" required/></label>
              {['stairs','lift','parking','unknown'].map(field => <label key={field}><input type="checkbox" name={point + '_' + field}/> {field === 'unknown' ? 'Access details unknown' : field}</label>)}
            </div>
          </fieldset>)}
          <button className="btn primary" disabled={busy || !services.length}>Save and review inventory</button>
        </form>
      </div>
    </dialog>
  </>;
}


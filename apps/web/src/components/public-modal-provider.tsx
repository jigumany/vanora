'use client';

import { createContext, useCallback, useContext, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { GuestQuoteWizard } from '@/components/phase04-workspace';
import { api } from '@/lib/browser-api';

type QuoteSeed = { collection?: string; delivery?: string; serviceId?: string; date?: string; window?: string; coverageNotice?: string };
type PublicModalContextValue = { openQuote: (seed?: QuoteSeed) => void; openContact: () => void };
const PublicModalContext = createContext<PublicModalContextValue | null>(null);
export function usePublicModal() {
  const value = useContext(PublicModalContext);
  if (!value) throw new Error('Public modal triggers must be inside PublicModalProvider.');
  return value;
}

type Props = {
  children: ReactNode; hostname: string; providerId: string; businessName: string;
  contactPhone?: string | null; whatsappPhone?: string | null; autoOpenQuote?: boolean;
  autoOpenContact?: boolean; initialServiceId?: string; initialCollection?: string; initialDelivery?: string;
};

export function PublicModalProvider({ children, hostname, providerId, businessName, contactPhone, whatsappPhone, autoOpenQuote = false, autoOpenContact = false, initialServiceId, initialCollection, initialDelivery }: Props) {
  const dialog = useRef<HTMLDialogElement>(null);
  const quoteSuccessTimer = useRef<number | null>(null);
  const [view, setView] = useState<'closed' | 'quote' | 'contact' | 'enquiry'>('closed');
  const [quoteStarted, setQuoteStarted] = useState(false);
  const quoteStartedRef = useRef(false);
  const [seed, setSeed] = useState<QuoteSeed>({ serviceId: initialServiceId, collection: initialCollection, delivery: initialDelivery });
  const [contactNotice, setContactNotice] = useState('');
  const [contactFailed, setContactFailed] = useState(false);
  const [contactBusy, setContactBusy] = useState(false);
  const [quoteSuccessNotice, setQuoteSuccessNotice] = useState('');
  const [quoteComplete, setQuoteComplete] = useState(false);

  const openQuote = useCallback((next: QuoteSeed = {}) => {
    setQuoteComplete(false);
    setQuoteSuccessNotice('');
    if (!quoteStartedRef.current) {
      setSeed({ serviceId: initialServiceId, collection: initialCollection, delivery: initialDelivery, ...next });
      quoteStartedRef.current = true;
      setQuoteStarted(true);
    } else if (Object.keys(next).length) {
      setSeed(current => ({
        ...current,
        collection: current.collection || next.collection,
        delivery: current.delivery || next.delivery,
        serviceId: current.serviceId || next.serviceId,
        date: current.date || next.date,
        window: current.window || next.window,
        coverageNotice: next.coverageNotice ?? current.coverageNotice,
      }));
    }
    setView('quote');
    if (!dialog.current?.open) dialog.current?.showModal();
  }, [initialCollection, initialDelivery, initialServiceId]);

  const openContact = useCallback(() => {
    setContactNotice(''); setContactFailed(false); setView('contact');
    if (!dialog.current?.open) dialog.current?.showModal();
  }, []);
  const close = () => { if (quoteSuccessTimer.current !== null) window.clearTimeout(quoteSuccessTimer.current); quoteSuccessTimer.current = null; dialog.current?.close(); setView('closed'); };
  const finishQuote = () => {
    setQuoteSuccessNotice('Your quotation request was received. The team will follow up by email.');
    setQuoteComplete(true);
    if (quoteSuccessTimer.current !== null) window.clearTimeout(quoteSuccessTimer.current);
    quoteSuccessTimer.current = window.setTimeout(() => {
      dialog.current?.close(); setView('closed'); setQuoteStarted(false); quoteStartedRef.current = false; quoteSuccessTimer.current = null;
    }, 4000);
  };
  const doneQuote = () => {
    if (quoteSuccessTimer.current !== null) window.clearTimeout(quoteSuccessTimer.current);
    quoteSuccessTimer.current = null; dialog.current?.close(); setView('closed'); setQuoteStarted(false); quoteStartedRef.current = false;
  };

  useEffect(() => {
    const timer = window.setTimeout(() => {
      if (autoOpenQuote) openQuote();
      else if (autoOpenContact) openContact();
    }, 0);
    return () => window.clearTimeout(timer);
  }, [autoOpenContact, autoOpenQuote, openContact, openQuote]);

  async function submitEnquiry(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    const email = String(values.get('email') ?? '').trim();
    const phone = String(values.get('phone') ?? '').trim();
    if (!email && !phone) { setContactFailed(true); setContactNotice('Add an email address or telephone number so the team can reply.'); return; }
    setContactBusy(true); setContactNotice(''); setContactFailed(false);
    try {
      await api(`/public/websites/${encodeURIComponent(hostname)}/contact-enquiries`, { method: 'POST', body: JSON.stringify({ name: values.get('name'), email: email || null, phone: phone || null, subject: values.get('subject'), message: values.get('message') }) });
      form.reset(); setContactNotice('Thanks. Your enquiry has been sent to the team.');
    } catch (error) { setContactFailed(true); setContactNotice((error as Error).message || 'We could not send your enquiry. Please try again.'); }
    finally { setContactBusy(false); }
  }

  const phone = contactPhone?.trim() || '';
  const waDigits = (whatsappPhone || '').replace(/\D/g, '');
  const wa = waDigits.startsWith('00') ? waDigits.slice(2) : waDigits.startsWith('0') ? `44${waDigits.slice(1)}` : waDigits;
  const waHref = wa ? `https://wa.me/${wa}?text=${encodeURIComponent(`Hello ${businessName}, I have a question about a move.`)}` : '';
  return <PublicModalContext.Provider value={{ openQuote, openContact }}>
    {children}
    <dialog ref={dialog} className="mva-v2-modal" data-modal-view={view} aria-label={view === 'quote' ? 'Your quotation' : 'Contact the business'} onClose={() => setView('closed')} onClick={event => { if (event.target === dialog.current) close(); }}>
      <div className="mva-v2-panel">
        <header className="mva-v2-header"><div className="mva-v2-brand">{/^man with a van\b/i.test(businessName) ? <span className="mva-v2-wordmark"><strong>MAN WITH<br/>A VAN<i>.</i></strong><small>PRESTON &amp; LANCASHIRE</small></span> : <span>{businessName}</span>}</div><button type="button" aria-label="Close dialog" onClick={close}>×</button></header>
        {quoteStarted && <section className="mva-v2-body" hidden={view !== 'quote'} inert={view !== 'quote'} aria-hidden={view !== 'quote'} aria-label="Quotation request"><div className="mva-v2-quote-layout"><GuestQuoteWizard providerId={providerId} hostname={hostname} initialCollection={seed.collection} initialDelivery={seed.delivery} initialServiceId={seed.serviceId} initialDate={seed.date} initialWindow={seed.window} coverageNotice={seed.coverageNotice} onSuccess={finishQuote} onDone={doneQuote}/>{view !== 'quote' || quoteComplete ? null : <aside className="mva-v2-summary"><p className="mva-v2-eyebrow">YOUR MOVE</p><h2>Details so far</h2><dl><div><dt>Collection</dt><dd>{seed.collection || 'Add your postcode'}</dd></div><div><dt>Delivery</dt><dd>{seed.delivery || 'Add your postcode'}</dd></div><div><dt>Preferred date</dt><dd>{seed.date || 'Flexible'}</dd></div><div><dt>Collection window</dt><dd>{seed.window || 'Choose later'}</dd></div></dl><p className="mva-v2-summary-note">No account or payment is needed to request a quotation. Your details stay with this transport provider.</p></aside>}</div></section>}
        {view === 'contact' && <section className="mva-v2-body mva-contact-v2"><p className="mva-v2-eyebrow">GET IN TOUCH</p><h1>How can we help?</h1><p className="mva-v2-copy">Choose the quickest way to talk with {businessName}.</p><div className="mva-contact-actions">
          <button type="button" onClick={() => openQuote()}><span className="mva-contact-icon" aria-hidden="true">↗</span><strong>Get a quote</strong><small>Tell us about your move and get a quotation.</small><b>Start a quote →</b></button>
          {waHref ? <a href={waHref} target="_blank" rel="noopener noreferrer"><span className="mva-contact-icon" aria-hidden="true">◉</span><strong>WhatsApp</strong><small>Start a chat with the team.</small><b>Open WhatsApp ↗</b></a> : <div aria-disabled="true"><span className="mva-contact-icon" aria-hidden="true">◉</span><strong>WhatsApp</strong><small>WhatsApp is not configured for this business.</small></div>}
          {phone ? <a href={`tel:${phone.replace(/[^+\d]/g, '')}`}><span className="mva-contact-icon" aria-hidden="true">⌕</span><strong>Call us</strong><small>{phone}</small><b>Call now ↗</b></a> : <div aria-disabled="true"><span className="mva-contact-icon" aria-hidden="true">⌕</span><strong>Call us</strong><small>Telephone is not configured for this business.</small></div>}
          <button type="button" onClick={() => { setContactNotice(''); setContactFailed(false); setView('enquiry'); }}><span className="mva-contact-icon" aria-hidden="true">✉</span><strong>Send an enquiry</strong><small>Leave a message and we’ll get back to you.</small><b>Write a message →</b></button>
        </div></section>}
        {view === 'enquiry' && <section className="mva-v2-body mva-contact-v2"><button className="mva-v2-back" type="button" onClick={() => { setView('contact'); setContactNotice(''); }}>← Contact options</button><p className="mva-v2-eyebrow">SEND AN ENQUIRY</p><h1>Tell us what you need.</h1><p className="mva-v2-copy">Add an email address or phone number so the team can reply.</p><form className="mva-enquiry-form" onSubmit={event => void submitEnquiry(event)}><label>Your name<input name="name" autoComplete="name" required maxLength={160}/></label><div className="mva-enquiry-grid"><label>Email address <span>(optional)</span><input name="email" type="email" autoComplete="email" maxLength={254}/></label><label>Telephone <span>(optional)</span><input name="phone" type="tel" autoComplete="tel" maxLength={40}/></label></div><label>What is this about?<select name="subject" required defaultValue=""><option value="" disabled>Choose a subject</option><option>Moving quote</option><option>Single-item delivery</option><option>Existing booking</option><option>Service question</option><option>Other enquiry</option></select></label><label>Your message<textarea name="message" minLength={10} maxLength={5000} required rows={5}/></label>{contactNotice && <p role={contactFailed ? 'alert' : 'status'} className={contactFailed ? 'mva-v2-error' : 'mva-v2-success'}>{contactNotice}</p>}<button className="mva-v2-primary" disabled={contactBusy}>{contactBusy ? 'Sending…' : 'Send enquiry →'}</button></form></section>}
      </div>
    </dialog>
    {quoteSuccessNotice && <div className="mva-v2-persistent-success" role="status" aria-live="polite"><span>{quoteSuccessNotice}</span><button type="button" aria-label="Dismiss notification" onClick={() => setQuoteSuccessNotice('')}>×</button></div>}
  </PublicModalContext.Provider>;
}

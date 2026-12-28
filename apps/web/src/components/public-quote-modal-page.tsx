'use client';

import { useEffect, useRef } from 'react';
import { useRouter } from 'next/navigation';
import { GuestQuoteWizard } from '@/components/phase04-workspace';

type Props = {
  providerId?: string;
  initialServiceId?: string;
  initialCollection?: string;
  initialDelivery?: string;
  contactPhone?: string | null;
  whatsappPhone?: string | null;
  coverageNotice?: string;
};

export function PublicQuoteModalPage(props: Props) {
  const dialog = useRef<HTMLDialogElement>(null);
  const router = useRouter();

  useEffect(() => {
    if (dialog.current && !dialog.current.open) dialog.current.showModal();
  }, []);

  function returnHome() {
    dialog.current?.close();
    router.push('/');
  }

  return <dialog
    ref={dialog}
    className="mva-quote-modal"
    aria-label="Request a transport quotation"
    onCancel={(event) => { event.preventDefault(); returnHome(); }}
  >
    <div className="mva-quote-modal-panel">
      <div className="mva-quote-modal-head">
        <strong>YOUR MOVE, SORTED.</strong>
        <button type="button" aria-label="Close quotation" onClick={returnHome}>×</button>
      </div>
      <div className="mva-quote-modal-body">
        <GuestQuoteWizard {...props} />
      </div>
    </div>
  </dialog>;
}

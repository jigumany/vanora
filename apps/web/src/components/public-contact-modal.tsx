'use client';

import type { ReactNode } from 'react';
import { usePublicModal } from '@/components/public-modal-provider';

export function PublicContactModal({ className = 'mva-button mva-button-white', children }: { hostname?: string; autoOpen?: boolean; className?: string; children?: ReactNode }) {
  const { openContact } = usePublicModal();
  return <button type="button" className={className} onClick={openContact}>{children ?? 'Contact us'}</button>;
}

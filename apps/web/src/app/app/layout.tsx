import type { ReactNode } from 'react';
import { CrmApplicationSession } from '@/components/crm-v2/session';

export default function ApplicationLayout({ children }: { children: ReactNode }) {
  return <CrmApplicationSession>{children}</CrmApplicationSession>;
}

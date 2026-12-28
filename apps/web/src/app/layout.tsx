import type { Metadata } from 'next';
import { CookiePreferences } from '@/components/cookie-preferences';
import './globals.css';
import './v12-reference.css';
import './enterprise.css';
import './crm-v2.css';

export const metadata: Metadata = {
  title: 'Man with a Van | Preston & Lancashire',
  description: 'Moving sorted. No faff. Start a transport quotation for your move.',
  applicationName: 'Vanora',
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="en-GB"><body>{children}<CookiePreferences /></body></html>;
}

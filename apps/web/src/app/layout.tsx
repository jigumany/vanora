import type { Metadata } from 'next';
import { CookiePreferences } from '@/components/cookie-preferences';
import './globals.css';

export const metadata: Metadata = {
  title: 'Man with a Van | Preston & Lancashire',
  description: 'Moving sorted. No faff. Start a transport quotation for your move.',
  applicationName: 'Vanora',
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="en-GB"><body>{children}<CookiePreferences /></body></html>;
}

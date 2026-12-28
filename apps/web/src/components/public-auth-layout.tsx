import type { ReactNode } from 'react';
import { PublicSiteHeader } from '@/components/public-site-header';
import { PublicSiteFooter } from '@/components/public-site-footer';

export function PublicAuthLayout({ children, showSiteChrome = true }: { children: ReactNode; showSiteChrome?: boolean }) {
  return <div className="mva-site mva-auth-site" data-palette="mva_blue_lime">
    {showSiteChrome && <PublicSiteHeader siteName="Man with a Van" serviceAreaLabel="Preston & Lancashire"/>}
    <div className="mva-auth-content">{children}</div>
    {showSiteChrome && <PublicSiteFooter siteName="Man with a Van" serviceAreaLabel="Preston & Lancashire"/>}
  </div>;
}

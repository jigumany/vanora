'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { api } from '@/lib/browser-api';
import { Icon, type IconName } from './ui';
import './design.css';

type Entry = [string, string, IconName, string?];
const groups: [string, Entry[]][] = [
  ['Workspace', [['', 'Overview', 'home']]],
  ['Sales & finance', [
    ['quotations', 'Quotations', 'quote', 'quotations.view'],
    ['customers', 'Customers', 'users', 'customers.view'],
    ['invoices', 'Invoices', 'billing', 'invoices.view'],
  ]],
  ['Operations', [
    ['bookings', 'Bookings & dispatch', 'calendar', 'bookings.view'],
    ['availability', 'Availability', 'clock', 'availability.view'],
    ['drivers', 'Drivers', 'users', 'workforce.view'],
    ['vehicles', 'Vehicles', 'truck', 'vehicles.view'],
  ]],
  ['Communications', [['inbox', 'Inbox', 'billing', 'communications.view']]],
  ['Business management', [
    ['services', 'Services & areas', 'box', 'services.view'],
    ['pricing', 'Pricing', 'price', 'pricing.view'],
    ['website', 'Website & media', 'globe', 'website.view'],
    ['settings', 'Company settings', 'settings', 'profile.update'],
  ]],
];
type Notice = { label: string; count: number; href: string };
const url = (key: string) => key ? '/app/' + key : '/app';

export function CrmShell({ children, user, organisations, activeOrganisationId, permissions, onOrganisationChange }: {
  children: ReactNode; user: string; organisations: { id: string; name: string }[];
  activeOrganisationId: string; permissions: string[]; onOrganisationChange: (id: string) => void;
}) {
  const pathname = usePathname();
  const router = useRouter();
  const [collapsed, collapse] = useState(false);
  const [mobile, openMobile] = useState(false);
  const [query, search] = useState('');
  const [searchOpen, showSearch] = useState(false);
  const [noticeResult, setNoticeResult] = useState<{ organisationId: string; notices: Notice[] } | null>(null);
  const [failedOrganisationId, setFailedOrganisationId] = useState<string | null>(null);
  const [logoutFailed, setLogoutFailed] = useState(false);
  const contentRef = useRef<HTMLElement>(null);
  const routePosition = useRef({ organisationId: activeOrganisationId, pathname });
  const scrollPositions = useRef(new Map<string, number>());
  const scrollTransition = useRef(0);
  const restoreFromHistory = useRef(false);
  const notices = noticeResult?.organisationId === activeOrganisationId ? noticeResult.notices : null;
  const organisation = organisations.find(item => item.id === activeOrganisationId);
  const failed = failedOrganisationId === activeOrganisationId;
  const [name, region] = organisation?.name.split(' — ') ?? [];
  const visible = groups.map(([title, items]) => ({
    title, items: items.filter(([, , , grant]) => !grant || permissions.includes('organisation.' + grant)),
  })).filter(group => group.items.length);
  const links = visible.flatMap(group => group.items);
  const active = links.find(([key]) => pathname === url(key));
  const results = links.filter(([, label]) => label.toLowerCase().includes(query.trim().toLowerCase()));
  const initials = user.split(' ').slice(0, 2).map(word => word[0]).join('').toUpperCase();
  useEffect(() => {
    if (!activeOrganisationId) return;
    const controller = new AbortController();
    api<{ data: { attention: Notice[] } }>('/organisations/' + activeOrganisationId + '/overview', { signal: controller.signal })
      .then(response => { if (!controller.signal.aborted) setNoticeResult({ organisationId: activeOrganisationId, notices: response.data.attention }); })
      .catch(() => { if (!controller.signal.aborted) setFailedOrganisationId(activeOrganisationId); });
    return () => controller.abort();
  }, [activeOrganisationId]);
  useEffect(() => {
    const markHistoryNavigation = () => {
      restoreFromHistory.current = true;
      const path = window.location.pathname;
      const organisationId = routePosition.current.organisationId;
      const position = scrollPositions.current.get(`${organisationId}:${path}`) ?? 0;
      requestAnimationFrame(() => requestAnimationFrame(() => {
        const content = contentRef.current;
        if (content && window.location.pathname === path && routePosition.current.pathname === path) content.scrollTop = position;
      }));
    };
    window.addEventListener('popstate', markHistoryNavigation);
    return () => window.removeEventListener('popstate', markHistoryNavigation);
  }, []);
  useLayoutEffect(() => {
    const transitionId = ++scrollTransition.current;
    const previous = routePosition.current;
    const content = contentRef.current;
    if (previous.organisationId !== activeOrganisationId) {
      scrollPositions.current.clear();
      if (content) content.scrollTop = 0;
    } else if (previous.pathname !== pathname) {
      if (content) {
        const previousKey = `${previous.organisationId}:${previous.pathname}`;
        if (!restoreFromHistory.current && !scrollPositions.current.has(previousKey)) {
          scrollPositions.current.set(previousKey, content.scrollTop);
        }
        const shouldRestore = restoreFromHistory.current;
        const restoredPosition = scrollPositions.current.get(`${activeOrganisationId}:${pathname}`) ?? 0;
        content.scrollTop = 0;
        if (shouldRestore) {
          requestAnimationFrame(() => {
            if (contentRef.current === content && scrollTransition.current === transitionId) content.scrollTop = restoredPosition;
          });
        }
      }
    }
    restoreFromHistory.current = false;
    routePosition.current = { organisationId: activeOrganisationId, pathname };
  }, [activeOrganisationId, pathname]);
  return <div className={'vanora-crm' + (collapsed ? ' collapsed' : '') + (mobile ? ' mobile-open' : '')}
    onClickCapture={event => {
      const target = event.target;
      if (!(target instanceof Element) || (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) return;
      const link = target.closest<HTMLAnchorElement>('a[href^="/app"]');
      if (!link || !contentRef.current) return;
      scrollPositions.current.set(`${activeOrganisationId}:${pathname}`, contentRef.current.scrollTop);
    }}
    onKeyDown={event => { if (event.key === 'Escape') { openMobile(false); search(''); showSearch(false); }
      if ((event.ctrlKey || event.metaKey) && event.key === 'k') {
        event.preventDefault();
        document.getElementById('crm-search')?.focus();
      } }}>
    <div className="shell">
      <aside className="side" aria-label="Workspace navigation">
        <div className="brand"><div className="mark">V</div><div><strong>Vanora</strong><small>Logistics workspace</small></div>
          <button className="mobile-close icon-btn" aria-label="Close menu" onClick={() => openMobile(false)}><Icon name="close"/></button>
        </div>
        {organisation && <div className="tenant">
          <div className="tenant-logo">{name.split(' ').filter(word => word.length > 2).slice(0,2).map(word => word[0]).join('').toUpperCase()}.</div>
          <div className="tenant-text"><b>{name}</b><small>{region ?? 'Organisation'}</small></div><Icon name="down"/>
          <select aria-label="Active organisation" value={activeOrganisationId} onChange={event => { onOrganisationChange(event.target.value); openMobile(false); }}>
            {organisations.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
        </div>}
        <nav aria-label="Company workspace">
          {visible.map(group => <div className="group" key={group.title}>
            <div className="group-title">{group.title}</div>
            {group.items.map(([key, label, icon]) => <Link key={key} href={url(key)} title={label} onClick={() => { openMobile(false); showSearch(false); }}
              className={pathname === url(key) ? 'nav active' : 'nav'} aria-current={pathname === url(key) ? 'page' : undefined}>
              <Icon name={icon}/><span>{label}</span>
              {key === 'quotations' && notices?.some(item => item.href === url(key)) && <span className="count">{notices.filter(item => item.href === url(key)).reduce((sum, item) => sum + item.count, 0)}</span>}
            </Link>)}
          </div>)}
        </nav>
        <div className="sidebar-bottom"><Link className="profile" href="/app/account"><div className="avatar">{initials}</div><div><b>{user}</b><small>Account security</small></div></Link></div>
      </aside>
      {mobile && <button className="mobile-shade" aria-label="Close navigation" onClick={() => openMobile(false)}/>}
      <div className="main" onClick={event => { if (!(event.target as Element).closest(".right")) showSearch(false); }}>
        <header className="top">
          <div className="crumb"><button className="icon-btn" aria-label="Toggle sidebar" onClick={() => window.matchMedia('(max-width:740px)').matches ? openMobile(true) : collapse(!collapsed)}><Icon name="menu"/></button>
            <span>Workspace</span><span>/</span><b>{active?.[1] ?? 'Account security'}</b>
          </div>
          <div className="right" onBlur={event => { if (!event.currentTarget.contains(event.relatedTarget)) showSearch(false); }}>
            <label className="search-top"><Icon name="search"/><input type="search" id="crm-search" aria-label="Search workspace" placeholder="Find a module" onFocus={() => showSearch(true)} onClick={() => showSearch(true)} value={query} onChange={event => { search(event.target.value); showSearch(true); }}/><span className="key">Ctrl K</span></label>
            {searchOpen && <nav className="menu-panel" onBlur={event => { if (!event.currentTarget.contains(event.relatedTarget)) showSearch(false); }}>{results.length ? results.map(([key,label]) => <Link key={key} href={url(key)} onClick={() => { search(''); showSearch(false); }}>{label}</Link>) : 'No matching workspace'}</nav>}
            <details><summary className="icon-btn" aria-label="Notifications"><Icon name="bell"/></summary>
              <div className="menu-panel"><h3>Needs attention</h3>{failed ? 'Notifications unavailable' : !notices ? 'Loading…' : !notices.length ? 'All caught up' : notices.map(item => <Link key={item.label} href={item.href}>{item.label} · {item.count}</Link>)}</div>
            </details>
            <details><summary className="avatar" aria-label="User menu">{initials}</summary>
              <div className="menu-panel"><strong>{user}</strong><Link href="/app/account">Account security</Link>
                {logoutFailed && <p role="alert">Could not sign out. Please try again.</p>}
                <button onClick={() => void api('/auth/logout', { method: 'POST' }).then(() => router.push('/login')).catch(() => setLogoutFailed(true))}>Sign out</button>
              </div>
            </details>
          </div>
        </header>
        <main className="content" id="workspace-main" ref={contentRef} tabIndex={-1}>
          <div className="crm-route-transition" key={`${activeOrganisationId}:${pathname}`}>{children}</div>
        </main>
      </div>
    </div>
  </div>;
}


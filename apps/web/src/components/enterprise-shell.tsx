'use client';

import Link from 'next/link';
import { useState } from 'react';
import { api } from '@/lib/browser-api';
import { usePathname, useRouter } from 'next/navigation';

type LinkItem = { label: string; href: string; permission?: string };
type LinkGroup = { label: string; items: LinkItem[] };
const providerGroups: LinkGroup[] = [
  { label: 'WORKSPACE', items: [{ label: 'Overview', href: '/app' }] },
  { label: 'SALES & FINANCE', items: [
    { label: 'Quotations', href: '/app/quotations', permission: 'organisation.quotations.view' },
    { label: 'Invoices', href: '/app/invoices', permission: 'organisation.invoices.view' },
    { label: 'Customers', href: '/app/customers', permission: 'organisation.customers.view' },
  ] },
  { label: 'COMMUNICATIONS', items: [{ label: 'Inbox', href: '/app/inbox', permission: 'organisation.communications.view' }] },
  { label: 'OPERATIONS', items: [
    { label: 'Bookings & dispatch', href: '/app/bookings', permission: 'organisation.bookings.view' },
    { label: 'Availability', href: '/app/availability', permission: 'organisation.availability.view' },
    { label: 'Drivers', href: '/app/drivers', permission: 'organisation.workforce.view' },
    { label: 'Vehicles', href: '/app/vehicles', permission: 'organisation.vehicles.view' },
  ] },
  { label: 'BUSINESS SETUP', items: [
    { label: 'Services & Areas', href: '/app/services', permission: 'organisation.services.view' },
    { label: 'Pricing', href: '/app/pricing', permission: 'organisation.pricing.view' },
    { label: 'Website & media', href: '/app/website', permission: 'organisation.website.view' },
    { label: 'Company settings', href: '/app/settings', permission: 'organisation.profile.update' },
  ] },
].filter(group => group.items.length > 0);
const platformGroups: LinkGroup[] = [
  { label: 'PLATFORM', items: [{ label: 'Overview', href: '#platform-overview' }] },
  { label: 'COMPANIES & PEOPLE', items: [
    { label: 'Organisations', href: '#platform-organisations', permission: 'platform.organisations.view' },
    { label: 'Verification', href: '#platform-verification', permission: 'platform.organisations.review' },
    { label: 'Users', href: '#platform-users', permission: 'platform.users.view' },
  ] },
  { label: 'OPERATIONS', items: [
    { label: 'Bookings', href: '#platform-bookings', permission: 'platform.bookings.view' },
    { label: 'Websites & domains', href: '#platform-websites', permission: 'platform.websites.view' },
    { label: 'AI usage', href: '#platform-ai-usage', permission: 'platform.intelligence.view' },
    { label: 'System health', href: '#platform-system-health', permission: 'platform.operations.view' },
  ] },
  { label: 'GOVERNANCE', items: [
    { label: 'Audit logs', href: '#platform-audit-logs', permission: 'platform.audit.view' },
    { label: 'Settings', href: '#platform-settings' },
  ] },
];

export function EnterpriseShell({ kind, title, user, organisations, activeOrganisationId, permissions, onOrganisationChange, children }: {
  kind: 'provider' | 'platform'; title: string; user: string; organisations?: Array<{ id: string; name: string }>;
  activeOrganisationId?: string; permissions: string[]; onOrganisationChange?: (id: string) => void; children: React.ReactNode;
}) {
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [workspaceSearch, setWorkspaceSearch] = useState('');
  const router = useRouter();
  const pathname = usePathname();
  const groups = (kind === 'provider' ? providerGroups : platformGroups)
    .map(group => ({ ...group, items: group.items.filter(item => !item.permission || permissions.includes(item.permission)) }))
    .filter(group => group.items.length > 0);
  const visibleLinks = groups.flatMap(group => group.items);
  const searchResults = groups.flatMap(group => group.items
    .filter(item => `${item.label} ${group.label}`.toLowerCase().includes(workspaceSearch.trim().toLowerCase()))
    .map(item => ({ ...item, group: group.label })));
  const hasAdditionalWorkspaceAccess = visibleLinks.some(item => item.label !== 'Overview');
  const logout = () => { void api('/auth/logout', { method: 'POST' }).finally(() => router.push('/login')); };

  return <div className={`enterprise-app ${collapsed ? 'is-collapsed' : ''}`}>
    <aside className={`enterprise-sidebar ${mobileOpen ? 'is-open' : ''}`} aria-label="Workspace navigation">
      <Link className="enterprise-brand" href="/app"><span className="enterprise-brand-mark">V</span><span className="enterprise-brand-text">Vanora <small>LOGISTICS CRM</small></span></Link>
      {organisations?.length ? <label className="enterprise-org"><span>ACTIVE ORGANISATION</span><select aria-label="Active organisation" value={activeOrganisationId ?? ''} onChange={event => onOrganisationChange?.(event.target.value)}>{organisations.map(org => <option key={org.id} value={org.id}>{org.name}</option>)}</select></label> : null}
      <nav className="enterprise-nav" aria-label={kind === 'platform' ? 'Platform administration' : 'Company workspace'}>{groups.map(group => <div className="enterprise-nav-group" key={group.label}><p className="enterprise-nav-label">{group.label}</p>{group.items.map(item => <Link href={item.href} key={item.label} title={collapsed ? item.label : undefined} aria-current={(pathname === item.href && !item.href.startsWith('#')) || (item.href === '/app' && pathname === '/app') || (item.href === '#platform-overview' && pathname === '/platform') ? 'page' : undefined} onClick={() => setMobileOpen(false)}><NavIcon name={item.label} /><span>{item.label}</span></Link>)}</div>)}</nav>
      {!hasAdditionalWorkspaceAccess && !collapsed && <p className="enterprise-access-note">{kind === 'platform' ? 'You currently have access to the overview only. Contact a platform administrator if you need another area.' : 'This role has overview access only. Ask your organisation owner to review your workspace permissions.'}</p>}
      <div className="enterprise-sidebar-bottom"><span className="enterprise-status-dot"/> Workspace services</div>
    </aside>
    {mobileOpen && <button aria-label="Close navigation" className="enterprise-scrim" onClick={() => setMobileOpen(false)}/>}
    <div className="enterprise-main">
      <header className="enterprise-topbar"><div className="enterprise-topbar-start"><button className="enterprise-menu-button" aria-label="Open navigation" onClick={() => setMobileOpen(true)}>☰</button><button className="enterprise-collapse-button" aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'} onClick={() => setCollapsed(value => !value)}>{collapsed ? '→' : '←'}</button><span className="enterprise-breadcrumb">Vanora <span>/</span> {kind === 'platform' ? 'Platform administration' : 'Company workspace'} <span>/</span> <strong>{title}</strong></span></div><div className="enterprise-topbar-end"><div className="enterprise-quick-search"><label className="enterprise-quick-search-field"><svg aria-hidden="true" viewBox="0 0 20 20"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg><input aria-label="Find a workspace" type="search" placeholder="Find a workspace" value={workspaceSearch} onChange={event => setWorkspaceSearch(event.target.value)} onKeyDown={event => { if (event.key === 'Escape') setWorkspaceSearch(''); }} /></label>{workspaceSearch.trim() && <nav className="enterprise-search-results" aria-label="Workspace search results">{searchResults.length ? searchResults.map(item => <Link key={item.href} href={item.href} onClick={() => setWorkspaceSearch('')}><span>{item.label}</span><small>{item.group}</small></Link>) : <p>No matching workspace</p>}</nav>}</div><details className="enterprise-account"><summary className="enterprise-user"><span className="enterprise-user-avatar">{user.trim()[0]?.toUpperCase() ?? 'V'}</span><span className="enterprise-user-name">{user}</span><svg aria-hidden="true" viewBox="0 0 20 20"><path d="m5 7 5 5 5-5"/></svg></summary><nav className="enterprise-account-menu" aria-label="Account menu"><span className="enterprise-account-label">Signed in as</span><strong>{user}</strong><Link href="/app/account">Account security</Link>{kind === 'provider' && permissions.includes('organisation.profile.update') && <Link href="/app/settings">Organisation settings</Link>}<button onClick={logout} className="enterprise-signout">Sign out</button></nav></details></div></header>
      <main className="enterprise-content" id="workspace-main"><h1 className="crm-v2-sr-heading">{title}</h1>{children}</main>
    </div>
  </div>;
}

function NavIcon({ name }: { name: string }) {
  const icons: Record<string, string> = {
    Overview: 'M3 10.5 10 4l7 6.5V17H3z M7 17v-5h6v5', Quotations: 'M5 3h8l3 3v11H5z M13 3v4h4 M8 11h5 M8 14h5',
    Invoices: 'M5 3h10l2 2v14l-3-1.5L10 19l-3-1.5L5 19z M8 8h6 M8 11h6 M8 14h4',
    Customers: 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6 M2 18c0-3 2-5 6-5s6 2 6 5 M15 6a3 3 0 0 1 0 6 M16 13c2 0 3 2 3 4',
    Inbox: 'M3 5h14v11H3z M3 11h4l2 3h3l2-3h3 M6 8h8',
    'Bookings & dispatch': 'M3 6h14v10H3z M6 6V4h8v2 M3 10h14 M7 13h2', Availability: 'M4 4v13h13 M6 13l3-3 3 2 4-5',
    Drivers: 'M7 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6 M2 17c0-3 2-4 5-4s5 1 5 4 M13 6a3 3 0 0 1 0 6 M14 13c2 0 4 1 4 4',
    Vehicles: 'M3 7h10v8H3z M13 10h3l2 2v3h-5 M6 17a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3 M15 17a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3',
    'Services & Areas': 'M3 4h14v12H3z M6 8h8 M6 11h5 M6 14h6',
    Pricing: 'M4 5h12v10H4z M7 8h2 M12 12h2 M7 12h2 M12 8h2', 'Website & media': 'M3 4h14v12H3z M3 7h14 M6 5.5h.1 M8 5.5h.1',
    'Company settings': 'M10 3v2 M10 15v2 M3 10h2 M15 10h2 M5 5l1.5 1.5 M13.5 13.5 15 15 M15 5l-1.5 1.5 M6.5 13.5 5 15 M13 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
    'Account security': 'M10 3 4 5v5c0 4 3 6 6 7 3-1 6-3 6-7V5z M7 10l2 2 4-4',
    Organisations: 'M3 17h14 M5 17V7h10v10 M7 7V4h6v3 M8 10h1 M12 10h1 M8 13h1 M12 13h1', Verification: 'M4 4h12v12H4z M7 10l2 2 4-4', Users: 'M7 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6 M2 17c0-3 2-4 5-4s5 1 5 4 M13 6a3 3 0 0 1 0 6 M14 13c2 0 4 1 4 4',
    Bookings: 'M4 5h12v12H4z M7 3v4 M13 3v4 M4 9h12', 'Websites & domains': 'M3 4h14v12H3z M3 7h14', 'AI usage': 'M10 3 11.5 8.5 17 10l-5.5 1.5L10 17l-1.5-5.5L3 10l5.5-1.5z', 'System health': 'M3 10h3l2-5 4 10 2-5h3', 'Audit logs': 'M4 4h12v12H4z M7 8h6 M7 11h6 M7 14h3', Settings: 'M10 3v2 M10 15v2 M3 10h2 M15 10h2 M7 10a3 3 0 1 0 6 0 3 3 0 0 0-6 0',
  };
  return <svg className="enterprise-nav-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={icons[name] ?? 'M4 4h12v12H4z'} /></svg>;
}

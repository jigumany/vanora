import type { ReactNode } from 'react';
import Link from 'next/link';

const paths={home:'<path d="m3 10 9-7 9 7v10h-6v-6H9v6H3z"/>',
  quote:'<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/>',
  truck:'<path d="M3 5h12v12H3zM15 9h4l3 4v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
  users:'<circle cx="9" cy="7" r="4"/><path d="M2 21v-3a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v3M17 4a4 4 0 0 1 0 8M18 14a5 5 0 0 1 4 5v2"/>',
  billing:'<path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM8 8h8M8 12h8M8 16h4"/>',
  box:'<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 10h18M9 5v5"/>',
  price:'<path d="M3 12 12 3h8l1 8-9 10z"/><circle cx="17" cy="7" r="1"/>',
  globe:'<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
  settings:'<circle cx="12" cy="12" r="3"/><path d="m10 3 4 0 1 3 3 1 3-1 2 4-2 2 0 3 2 2-2 4-3-1-3 1-1 3h-4l-1-3-3-1-3 1-2-4 2-2v-3l-2-2 2-4 3 1 3-1z" transform="translate(1 1) scale(.92)"/>',
  chev:'<path d="m9 6 6 6-6 6"/>',
  down:'<path d="m6 9 6 6 6-6"/>',
  plus:'<path d="M12 5v14M5 12h14"/>',
  search:'<circle cx="10" cy="10" r="6"/><path d="m15 15 5 5"/>',
  menu:'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
  bell:'<path d="M5 9a7 7 0 0 1 14 0v6l2 2H3l2-2zM10 21h4"/>',
  close:'<path d="m6 6 12 12M18 6 6 18"/>',
  check:'<path d="m5 12 4 4L19 6"/>',
  alert:'<path d="m12 3 10 18H2zM12 9v5M12 17h.01"/>',
  clock:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  pound:'<path d="M18 5c-3-4-10-1-10 3v7c0 2-1 4-3 5h14M5 12h10"/>',
  arrow:'<path d="M4 12h15m-6-6 6 6-6 6"/>',
  download:'<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
  route:'<circle cx="5" cy="6" r="2"/><circle cx="19" cy="18" r="2"/><path d="M7 6h7a4 4 0 0 1 0 8H9a4 4 0 0 0 0 8h5"/>',
  help:'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2M12 17h.01"/>',
  external:'<path d="M13 4h7v7m0-7-9 9M10 4H4v16h16v-6"/>'};

export type IconName = keyof typeof paths;
export function Icon({ name }: { name: IconName }) {
  return <svg className="icon" aria-hidden="true" viewBox="0 0 24 24" dangerouslySetInnerHTML={{ __html: paths[name] }} />;
}

export function PageHeader({ title, description, children }: { title: string; description: string; children?: ReactNode }) {
  return <div className="head">
    <div><h1>{title}</h1><p>{description}</p></div>
    <div className="head-actions">{children}</div>
  </div>;
}

export function Action({ href, icon, children, primary }: { href: string; icon?: IconName; children: ReactNode; primary?: boolean }) {
  return <Link href={href} className={primary ? 'btn primary' : 'btn'}>{icon && <Icon name={icon}/>}{children}</Link>;
}

export function StatCard({ label, value, detail, icon, colour = '' }: { label: string; value: ReactNode; detail: string; icon: IconName; colour?: string }) {
  return <div className="card kpi">
    <div className="kpi-top">{label}<span className={'tile ' + colour}><Icon name={icon}/></span></div>
    <strong className="num">{value}</strong><small>{detail}</small>
  </div>;
}

export function Panel({ title, subtitle, action, children }: { title: string; subtitle?: string; action?: ReactNode; children: ReactNode }) {
  return <section className="card">
    <div className="panel-head"><div><h2>{title}</h2>{subtitle && <p>{subtitle}</p>}</div>{action}</div>
    {children}
  </section>;
}

export function DataTable({ headers, rows, empty = 'No records match these filters.' }: { headers: string[]; rows: { id: string; cells: ReactNode[] }[]; empty?: string }) {
  return <div className="table-wrap"><table className="table">
    <thead><tr>{headers.map((label, index) => <th key={index} scope="col">{label}</th>)}</tr></thead>
    <tbody>{rows.length ? rows.map(row => <tr key={row.id}>{row.cells.map((cell, index) => <td key={index}>{cell}</td>)}</tr>) :
      <tr><td colSpan={headers.length} className="empty">{empty}</td></tr>}</tbody>
  </table></div>;
}

export function Badge({ status }: { status: string }) {
  const tone = ['accepted', 'confirmed', 'paid', 'completed', 'active'].includes(status) ? 'green' :
    ['expired', 'cancelled', 'overdue', 'withdrawn'].includes(status) ? 'red' :
    ['draft', 'needs_review', 'awaiting_confirmation', 'submitted'].includes(status) ? 'amber' : 'blue';
  return <span className={'pill ' + tone}>{status.replaceAll('_', ' ')}</span>;
}

export function Search({ value, onChange, placeholder }: { value: string; onChange: (value: string) => void; placeholder: string }) {
  return <label className="field-search"><Icon name="search"/><input type="search" placeholder={placeholder} aria-label={placeholder} value={value} onChange={event => onChange(event.target.value)}/></label>;
}

export function Tabs({ names, current, onChange }: { names: string[]; current: string; onChange: (name: string) => void }) {
  return <div className="tabs">{names.map(name => <button type="button" key={name} aria-pressed={current === name} className={current === name ? 'tab active' : 'tab'} onClick={() => onChange(name)}>{name}</button>)}</div>;
}

export function Pipeline({ stages, selected, onSelect }: { stages: { label: string; count: number; icon: IconName; colour?: string }[]; selected: string; onSelect: (label: string) => void }) {
  return <div className="pipeline">{stages.map(stage => <button key={stage.label} aria-pressed={selected === stage.label} className={selected === stage.label ? 'stage selected' : 'stage'} onClick={() => onSelect(stage.label)}>
    <span className={'tile ' + (stage.colour ?? '')}><Icon name={stage.icon}/></span>
    <span><b>{stage.count}</b><small>{stage.label}</small></span>
  </button>)}</div>;
}

export function money(amount: number | null | undefined, currency = 'GBP') {
  return amount == null ? '—' : new Intl.NumberFormat('en-GB', { style: 'currency', currency }).format(amount / 100);
}


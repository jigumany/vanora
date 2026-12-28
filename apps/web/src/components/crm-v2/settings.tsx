'use client';

import { useRef, useState, type ReactNode } from 'react';
import { Icon, PageHeader, Tabs } from './ui';

export function Sections({ title, description, sections }: {
  title: string; description: string; sections: Record<string, ReactNode>;
}) {
  const names = Object.keys(sections);
  const [active, select] = useState(names[0]);
  const current = names.includes(active) ? active : names[0];
  return <>
    <PageHeader title={title} description={description}/>
    <section className="card setup">
      <Tabs names={names} current={current} onChange={select}/>
      {names.map(name => <div key={name} className="pad" hidden={name !== current}>{sections[name]}</div>)}
    </section>
  </>;
}

export function Drawer({ title, children }: { title: string; children: ReactNode }) {
  const dialog = useRef<HTMLDialogElement>(null);
  return <>
    <button className="btn" type="button" onClick={() => dialog.current?.showModal()}><Icon name="plus"/>{title}</button>
    <dialog className="crm-drawer" ref={dialog} aria-label={title}>
      <header className="drawer-head"><h2>{title}</h2><button className="icon-btn" aria-label="Close" onClick={() => dialog.current?.close()}><Icon name="close"/></button></header>
      <div className="drawer-body">{children}</div>
    </dialog>
  </>;
}


import { getBackendStatus } from '@/lib/api';

export default async function Home() {
  const backend = await getBackendStatus();
  return <main className="mx-auto flex min-h-screen max-w-4xl flex-col justify-center px-6 py-16">
    <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-700">Development environment</p>
    <h1 className="mt-3 text-5xl font-bold tracking-tight">Vanora</h1>
    <p className="mt-4 max-w-xl text-lg text-slate-600">The foundation for a UK logistics platform and transport marketplace.</p>
    <section aria-label="Environment status" className="mt-10 grid gap-4 sm:grid-cols-2">
      <StatusCard label="Environment" value="Development" />
      <StatusCard label="Backend connectivity" value={backend.status === 'ready' ? 'Connected' : 'Unavailable'} good={backend.status === 'ready'} />
    </section>
  </main>;
}

function StatusCard({ label, value, good = true }: { label: string; value: string; good?: boolean }) {
  return <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p className="text-sm text-slate-500">{label}</p><p className={`mt-2 font-semibold ${good ? 'text-emerald-700' : 'text-amber-700'}`}>{value}</p></div>;
}

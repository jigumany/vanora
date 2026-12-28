import { redirect } from 'next/navigation';

export default async function QuotePage({ searchParams }: { searchParams: Promise<{ collection?: string; delivery?: string; service?: string }> }) {
  const params = await searchParams;
  const query = new URLSearchParams({ quote: '1' });
  for (const key of ['collection', 'delivery', 'service'] as const) {
    if (params[key]) query.set(key, params[key]!);
  }

  // Keep old bookmarks and account links working while resolving the provider
  // from the current MVA site host and showing the quote dialog over the home page.
  redirect(`/?${query.toString()}`);
}

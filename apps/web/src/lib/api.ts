export type HealthStatus = { status: 'ok' | 'ready' | 'unavailable' };

export async function getBackendStatus(): Promise<HealthStatus> {
  const baseUrl = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000/api/v1';
  try {
    const response = await fetch(`${baseUrl}/ready`, {
      cache: 'no-store',
      signal: AbortSignal.timeout(5000),
    });
    if (!response.ok) return { status: 'unavailable' };
    return (await response.json()) as HealthStatus;
  } catch {
    return { status: 'unavailable' };
  }
}

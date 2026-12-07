import { afterEach, describe, expect, it, vi } from 'vitest';
import { getBackendStatus } from './api';

describe('health status contract', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('reports a ready backend response', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ status: 'ready' }),
    }));

    await expect(getBackendStatus()).resolves.toEqual({ status: 'ready' });
  });

  it('reports an unavailable backend response', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('request timed out')));

    await expect(getBackendStatus()).resolves.toEqual({ status: 'unavailable' });
  });
});

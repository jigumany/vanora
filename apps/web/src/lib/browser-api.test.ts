import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from './browser-api';

describe('browser API authentication redirects', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('keeps optional customer endpoints on the current public page when signed out', async () => {
    const assign = vi.fn();
    vi.stubGlobal('window', { location: { assign, origin: 'http://localhost:3000' } });
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
      ok: false,
      status: 401,
      json: async () => ({ message: 'Unauthenticated.' }),
    }));

    await expect(api('/customer/quotations', {}, { redirectOnUnauthorized: false })).rejects.toThrow('Unauthenticated.');
    expect(assign).not.toHaveBeenCalled();
  });
});

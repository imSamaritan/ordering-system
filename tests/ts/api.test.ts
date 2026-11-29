import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { apiRequest, getBasePath, getCurrencySymbol } from '../../resources/ts/shared/api.js';

describe('api helpers', () => {
  beforeEach(() => {
    document.head.innerHTML = '';
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('reads base path and currency symbol from meta tags with defaults', () => {
    expect(getBasePath()).toBe('');
    expect(getCurrencySymbol()).toBe('R');

    document.head.innerHTML = `
      <meta name="app-base-path" content="/projects/ordering-system/" />
      <meta name="app-currency-symbol" content="ZAR " />
    `;
    expect(getBasePath()).toBe('/projects/ordering-system');
    expect(getCurrencySymbol()).toBe('ZAR ');
  });

  it('sends JSON headers and same-origin credentials for JSON requests', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ success: true, data: { ok: true } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      })
    );
    vi.stubGlobal('fetch', fetchMock);

    const res = await apiRequest<{ ok: boolean }>('/health', {
      method: 'POST',
      body: JSON.stringify({ ping: true }),
    });

    expect(res.success).toBe(true);
    expect(res.data?.ok).toBe(true);
    expect(fetchMock).toHaveBeenCalledTimes(1);

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('/api/v1/health');
    expect(init.credentials).toBe('same-origin');
    const headers = init.headers as Headers;
    expect(headers.get('Accept')).toBe('application/json');
    expect(headers.get('Content-Type')).toBe('application/json');
  });

  it('omits Content-Type header for FormData bodies and normalizes non-OK responses', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({ message: 'Validation failed', errors: { email: 'Required' } }),
        {
          status: 422,
          headers: { 'Content-Type': 'application/json' },
        }
      )
    );
    vi.stubGlobal('fetch', fetchMock);

    const formData = new FormData();
    formData.append('name', 'Test');
    const res = await apiRequest('/products', { method: 'POST', body: formData });

    const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    const headers = init.headers as Headers;
    expect(headers.has('Content-Type')).toBe(false);
    expect(res.success).toBe(false);
    expect(res.message).toBe('Validation failed');
    expect(res.errors).toEqual({ email: 'Required' });
  });
});

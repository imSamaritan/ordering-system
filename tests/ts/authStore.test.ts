import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createAuthStore } from '../../resources/ts/shared/authStore.js';
import type { User } from '../../resources/ts/types/index.js';

const sampleCustomer: User = {
  id: 42,
  role: 'customer',
  company_name: null,
  contact_name: 'Jane Doe',
  email: 'jane@example.com',
  phone: null,
  location: null,
  email_verified_at: '2026-11-30 12:00:00',
  is_active: true,
};

describe('authStore', () => {
  beforeEach(() => {
    document.head.innerHTML = '';
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it('deduplicates concurrent and repeated init() calls to /auth/session', async () => {
    const fetchMock = vi.fn().mockImplementation(
      () =>
        new Promise<Response>((resolve) => {
          setTimeout(() => {
            resolve(
              new Response(
                JSON.stringify({
                  success: true,
                  data: { authenticated: true, user: sampleCustomer },
                }),
                {
                  status: 200,
                  headers: { 'Content-Type': 'application/json' },
                }
              )
            );
          }, 10);
        })
    );
    vi.stubGlobal('fetch', fetchMock);

    const store = createAuthStore();
    await Promise.all([store.init(), store.init()]);
    await store.init();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(store.user).toEqual(sampleCustomer);
    expect(store.loading).toBe(false);
  });

  it('marks unauthenticated init() complete without firing duplicate requests', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ success: true, data: { authenticated: false, user: null } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      })
    );
    vi.stubGlobal('fetch', fetchMock);

    const store = createAuthStore();
    await store.init();
    await store.init();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(store.user).toBeNull();
    expect(store.loading).toBe(false);
  });

  it('resets initialization state on logout so a subsequent init() re-fetches /auth/session', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ success: true, data: { authenticated: true, user: sampleCustomer } }),
          {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
          }
        )
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ success: true }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        })
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({ success: true, data: { authenticated: false, user: null } }),
          {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
          }
        )
      );
    vi.stubGlobal('fetch', fetchMock);

    const store = createAuthStore();
    await store.init();
    expect(store.user).toEqual(sampleCustomer);

    await store.logout();
    expect(store.user).toBeNull();

    await store.init();
    expect(fetchMock).toHaveBeenCalledTimes(3);
    expect(store.user).toBeNull();
    expect(store.ready).toBe(true);
  });

  it('starts with ready=false until init() resolves when no server-hydrated auth script exists', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ success: true, data: { authenticated: false, user: null } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      })
    );
    vi.stubGlobal('fetch', fetchMock);

    const store = createAuthStore();
    expect(store.ready).toBe(false);
    expect(store.user).toBeNull();

    await store.init();
    expect(store.ready).toBe(true);
    expect(store.user).toBeNull();
  });

  it('hydrates supplier user synchronously from #app-initial-auth so supplier nav renders without storefront/cart flash', () => {
    const script = document.createElement('script');
    script.id = 'app-initial-auth';
    script.type = 'application/json';
    script.textContent = JSON.stringify({
      ...sampleCustomer,
      id: 7,
      role: 'supplier',
      contact_name: 'Supplier Admin',
    });
    document.head.appendChild(script);

    const store = createAuthStore();
    expect(store.ready).toBe(true);
    expect(store.user?.role).toBe('supplier');
    expect(store.user?.id).toBe(7);
  });
});

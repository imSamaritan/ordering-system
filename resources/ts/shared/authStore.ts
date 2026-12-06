import type { User } from '../types/index.js';
import { apiRequest } from './api.js';
import type { CartStore } from './cartStore.js';

export interface AuthStore {
  user: User | null;
  loading: boolean;
  ready: boolean;
  init(): Promise<void>;
  logout(): Promise<void>;
}

function readInitialAuthUser(): User | null {
  if (typeof document === 'undefined') {
    return null;
  }

  const el = document.getElementById('app-initial-auth');
  if (!el || !el.textContent) {
    return null;
  }

  try {
    const parsed: unknown = JSON.parse(el.textContent);
    if (
      parsed &&
      typeof parsed === 'object' &&
      'role' in parsed &&
      typeof (parsed as { role?: unknown }).role === 'string'
    ) {
      return parsed as User;
    }
  } catch {
    // Fall back to /auth/session hydration on malformed payload.
  }

  return null;
}

export function createAuthStore(): AuthStore {
  let initPromise: Promise<void> | null = null;
  let initialized = false;
  const initialUser = readInitialAuthUser();

  return {
    user: initialUser,
    loading: false,
    ready: initialUser !== null,

    async init(): Promise<void> {
      if (initialized) {
        return;
      }
      if (initPromise) {
        return initPromise;
      }

      this.loading = true;
      initPromise = (async () => {
        try {
          const res = await apiRequest<{ authenticated?: boolean; user: User | null }>(
            '/auth/session'
          );
          this.user = res.success && res.data && res.data.user ? res.data.user : null;
          if (this.user?.role === 'supplier') {
            const cart = window.Alpine?.store('cart') as CartStore | undefined;
            cart?.close();
          }
          initialized = true;
        } catch {
          this.user = null;
          initialized = true;
        } finally {
          this.ready = true;
          this.loading = false;
          initPromise = null;
        }
      })();

      return initPromise;
    },

    async logout(): Promise<void> {
      await apiRequest('/auth/logout', { method: 'POST' });
      this.user = null;
      this.ready = true;
      initialized = false;
    },
  };
}

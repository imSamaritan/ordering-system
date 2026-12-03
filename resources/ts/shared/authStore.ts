import type { User } from '../types/index.js';
import { apiRequest } from './api.js';
import type { CartStore } from './cartStore.js';

export interface AuthStore {
  user: User | null;
  loading: boolean;
  init(): Promise<void>;
  logout(): Promise<void>;
}

export function createAuthStore(): AuthStore {
  let initPromise: Promise<void> | null = null;
  let initialized = false;

  return {
    user: null,
    loading: false,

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
          this.loading = false;
          initPromise = null;
        }
      })();

      return initPromise;
    },

    async logout(): Promise<void> {
      await apiRequest('/auth/logout', { method: 'POST' });
      this.user = null;
      initialized = false;
    },
  };
}

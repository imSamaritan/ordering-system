import Alpine from 'alpinejs';
import { createAuthStore } from './authStore.js';
import { cartDrawer } from './cartDrawer.js';
import { createCartStore } from './cartStore.js';
import { createThemeStore } from './themeStore.js';
import { createToastStore } from './toast.js';

declare global {
  interface Window {
    Alpine: typeof Alpine;
  }
}

window.Alpine = Alpine;

Alpine.store('theme', createThemeStore());
Alpine.store('cart', createCartStore());
Alpine.store('auth', createAuthStore());
Alpine.store('toast', createToastStore());
Alpine.data('cartDrawer', cartDrawer);

document.addEventListener('DOMContentLoaded', () => {
  Alpine.start();
});

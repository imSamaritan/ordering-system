import Alpine from 'alpinejs';
import { accountProfilePanel } from './accountProfile.js';
import { createAuthStore } from './authStore.js';
import { cartDrawer } from './cartDrawer.js';
import { createCartStore } from './cartStore.js';
import { createConfirmStore } from './confirmStore.js';
import { emailReportsPanel } from './emailReports.js';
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
Alpine.store('confirm', createConfirmStore());
Alpine.data('cartDrawer', cartDrawer);
Alpine.data('accountProfilePanel', accountProfilePanel);
Alpine.data('emailReportsPanel', emailReportsPanel);

document.addEventListener('DOMContentLoaded', () => {
  Alpine.start();
});

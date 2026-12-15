import { apiRequest, formatCurrency, getBasePath } from './api.js';
import { broadcastSyncSignal } from './liveSync.js';
import { getLocalTodayDateString } from './orderProgress.js';
import type { CartItem, Order, OrderTemplate } from '../types/index.js';

interface PlaceOrderPayload {
  message: string;
  order: Order;
  emails?: {
    customer_sent: boolean;
    supplier_sent: boolean;
  };
}

interface SaveTemplatePayload {
  message: string;
  template: OrderTemplate;
}

export interface CartCategoryGroup {
  categoryId: number;
  slug: string;
  name: string;
  items: CartItem[];
  itemCount: number;
  subtotal: number;
}

export interface CartDrawerComponent {
  orderNotes: string;
  poNumber: string;
  requestedDeliveryDate: string;
  orderOptionsOpen: boolean;
  submittingOrder: boolean;
  checkoutError: string;
  brokenImages: Record<number, boolean>;
  collapsedCategories: Record<string, boolean>;
  saveTemplateOpen: boolean;
  templateName: string;
  savingTemplate: boolean;
  saveTemplateError: string;
  init(): void;
  get minDeliveryDate(): string;
  get filledOrderOptionsCount(): number;
  toggleOrderOptions(): void;
  get groupedItems(): CartCategoryGroup[];
  get allSectionsCollapsed(): boolean;
  get allSectionsExpanded(): boolean;
  isCategoryCollapsed(slug: string): boolean;
  toggleCategory(slug: string): void;
  collapseAllCategories(): void;
  expandAllCategories(): void;
  clearCart(): Promise<void>;
  incrementCartItem(productId: number): void;
  productImageUrl(imagePath: string | null | undefined): string;
  markImageBroken(productId: number): void;
  formatPrice(amount: number): string;
  openSaveTemplateForm(): void;
  closeSaveTemplateForm(): void;
  saveCartAsTemplate(): Promise<void>;
  submitOrder(): Promise<void>;
  loginUrl(): string;
  storefrontUrl(): string;
  savedListsUrl(): string;
  openSavedLists(event: Event): void;
}

export function cartDrawer(): CartDrawerComponent {
  return {
    orderNotes: '',
    poNumber: '',
    requestedDeliveryDate: '',
    orderOptionsOpen: false,
    submittingOrder: false,
    checkoutError: '',
    brokenImages: {},
    collapsedCategories: {},
    saveTemplateOpen: false,
    templateName: '',
    savingTemplate: false,
    saveTemplateError: '',

    init(): void {
      window.addEventListener('cart:set-notes', (event: Event) => {
        const custom = event as CustomEvent<{ notes?: string | null }>;
        if (custom.detail && typeof custom.detail.notes === 'string') {
          this.orderNotes = custom.detail.notes;
        }
      });
    },

    get minDeliveryDate(): string {
      return getLocalTodayDateString();
    },

    get filledOrderOptionsCount(): number {
      let count = 0;
      if (this.poNumber.trim() !== '') {
        count += 1;
      }
      if (this.requestedDeliveryDate.trim() !== '') {
        count += 1;
      }
      if (this.orderNotes.trim() !== '') {
        count += 1;
      }
      return count;
    },

    toggleOrderOptions(): void {
      this.orderOptionsOpen = !this.orderOptionsOpen;
    },

    get groupedItems(): CartCategoryGroup[] {
      const cart = window.Alpine.store('cart');
      if (cart.items.length === 0) {
        return [];
      }

      const groupsMap = new Map<
        string,
        {
          categoryId: number;
          slug: string;
          name: string;
          items: CartItem[];
          subtotalCents: number;
        }
      >();

      for (const item of cart.items) {
        const rawSlug = (item.categorySlug ?? '').trim().toLowerCase();
        const slug = rawSlug !== '' ? rawSlug : 'uncategorized';
        const rawName = (item.categoryName ?? '').trim();
        const name = rawName !== '' ? rawName : 'Other Items';
        const categoryId =
          typeof item.categoryId === 'number' && item.categoryId > 0
            ? item.categoryId
            : Number.MAX_SAFE_INTEGER;
        const lineCents = Math.round(item.unitPrice * item.quantityTenths * 10);

        const existing = groupsMap.get(slug);
        if (existing) {
          existing.items.push(item);
          existing.subtotalCents += lineCents;
          if (categoryId < existing.categoryId) {
            existing.categoryId = categoryId;
          }
        } else {
          groupsMap.set(slug, {
            categoryId,
            slug,
            name,
            items: [item],
            subtotalCents: lineCents,
          });
        }
      }

      return Array.from(groupsMap.values())
        .sort((a, b) => a.categoryId - b.categoryId || a.name.localeCompare(b.name))
        .map((group) => ({
          categoryId: group.categoryId,
          slug: group.slug,
          name: group.name,
          items: group.items,
          itemCount: group.items.length,
          subtotal: group.subtotalCents / 100,
        }));
    },

    get allSectionsCollapsed(): boolean {
      const groups = this.groupedItems;
      return (
        groups.length > 0 && groups.every((group) => Boolean(this.collapsedCategories[group.slug]))
      );
    },

    get allSectionsExpanded(): boolean {
      const groups = this.groupedItems;
      return groups.length > 0 && groups.every((group) => !this.collapsedCategories[group.slug]);
    },

    isCategoryCollapsed(slug: string): boolean {
      return Boolean(this.collapsedCategories[slug]);
    },

    toggleCategory(slug: string): void {
      this.collapsedCategories = {
        ...this.collapsedCategories,
        [slug]: !this.collapsedCategories[slug],
      };
    },

    collapseAllCategories(): void {
      const next: Record<string, boolean> = {};
      for (const group of this.groupedItems) {
        next[group.slug] = true;
      }
      this.collapsedCategories = next;
    },

    expandAllCategories(): void {
      this.collapsedCategories = {};
    },

    async clearCart(): Promise<void> {
      const cart = window.Alpine.store('cart');
      if (cart.items.length > 0) {
        const confirmed = await window.Alpine.store('confirm').ask({
          title: 'Clear Order Cart?',
          message: `Remove all ${cart.items.length} ${cart.items.length === 1 ? 'item' : 'items'} and any draft PO #, delivery date, or notes from your cart?`,
          confirmLabel: 'Clear Cart',
          variant: 'warning',
        });
        if (!confirmed) {
          return;
        }
      }
      cart.clear();
      this.orderNotes = '';
      this.poNumber = '';
      this.requestedDeliveryDate = '';
      this.orderOptionsOpen = false;
      this.collapsedCategories = {};
      this.closeSaveTemplateForm();
    },

    openSaveTemplateForm(): void {
      this.saveTemplateError = '';
      this.templateName = '';
      this.saveTemplateOpen = true;
    },

    closeSaveTemplateForm(): void {
      if (this.savingTemplate) {
        return;
      }
      this.saveTemplateOpen = false;
      this.templateName = '';
      this.saveTemplateError = '';
    },

    async saveCartAsTemplate(): Promise<void> {
      const auth = window.Alpine.store('auth');
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');

      this.saveTemplateError = '';

      if (!auth.user || auth.user.role === 'supplier') {
        this.saveTemplateError = 'Sign in as a customer or company account to save templates.';
        return;
      }

      if (cart.items.length === 0) {
        this.saveTemplateError = 'Add at least one item to your cart before saving.';
        return;
      }

      const trimmedName = this.templateName.trim();
      if (trimmedName === '') {
        this.saveTemplateError = 'Please enter a name for this saved list.';
        return;
      }

      this.savingTemplate = true;
      try {
        const res = await apiRequest<SaveTemplatePayload>('/customer/templates', {
          method: 'POST',
          body: JSON.stringify({
            name: trimmedName,
            default_notes: this.orderNotes.trim() || null,
            items: cart.toOrderItems(),
          }),
        });

        if (!res.success || !res.data?.template) {
          this.saveTemplateError = res.message ?? 'Could not save list.';
          return;
        }

        const saved = res.data.template;
        this.saveTemplateOpen = false;
        this.templateName = '';
        this.saveTemplateError = '';
        toast.push(`Saved list "${saved.name}" created!`, 'success');

        window.dispatchEvent(
          new CustomEvent<{ template: OrderTemplate }>('template:saved', {
            detail: { template: saved },
          })
        );
      } catch {
        this.saveTemplateError = 'Network error while saving list.';
      } finally {
        this.savingTemplate = false;
      }
    },

    incrementCartItem(productId: number): void {
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');
      const ok = cart.incrementById(productId);
      if (!ok) {
        toast.push('Maximum available stock reached for this item.', 'error');
      }
    },

    productImageUrl(imagePath: string | null | undefined): string {
      if (!imagePath) {
        return '';
      }
      const trimmed = imagePath.trim();
      if (trimmed === '') {
        return '';
      }
      if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
        return trimmed;
      }
      return `${getBasePath()}/${trimmed.replace(/^\/+/, '')}`;
    },

    markImageBroken(productId: number): void {
      this.brokenImages[productId] = true;
    },

    formatPrice(amount: number): string {
      return formatCurrency(amount);
    },

    async submitOrder(): Promise<void> {
      const auth = window.Alpine.store('auth');
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');

      this.checkoutError = '';

      if (!auth.user) {
        this.checkoutError = 'Please sign in as a customer or company account to place an order.';
        return;
      }

      if (auth.user.role === 'supplier') {
        this.checkoutError = 'Supplier accounts cannot place storefront orders.';
        return;
      }

      if (cart.items.length === 0) {
        this.checkoutError = 'Your cart is empty.';
        return;
      }

      this.submittingOrder = true;
      try {
        const res = await apiRequest<PlaceOrderPayload>('/orders', {
          method: 'POST',
          body: JSON.stringify({
            items: cart.toOrderItems(),
            notes: this.orderNotes.trim() || null,
            po_number: this.poNumber.trim() || null,
            requested_delivery_date: this.requestedDeliveryDate.trim() || null,
          }),
        });

        if (!res.success || !res.data?.order) {
          this.checkoutError = res.message ?? 'Could not place order. Please review your cart.';
          toast.push(this.checkoutError, 'error');
          return;
        }

        const placedOrder = res.data.order;
        this.orderNotes = '';
        this.poNumber = '';
        this.requestedDeliveryDate = '';
        this.orderOptionsOpen = false;
        this.checkoutError = '';
        this.collapsedCategories = {};
        cart.clear();
        cart.close();
        toast.push(`Order ${placedOrder.order_number} placed!`, 'success');
        broadcastSyncSignal('orders');

        window.dispatchEvent(
          new CustomEvent<{ order: Order }>('order:placed', {
            detail: { order: placedOrder },
          })
        );
      } catch {
        this.checkoutError = 'Network error while submitting your order.';
        toast.push(this.checkoutError, 'error');
      } finally {
        this.submittingOrder = false;
      }
    },

    loginUrl(): string {
      return `${getBasePath()}/login`;
    },

    storefrontUrl(): string {
      return `${getBasePath()}/`;
    },

    savedListsUrl(): string {
      return `${getBasePath()}/dashboard?tab=templates`;
    },

    openSavedLists(event: Event): void {
      const cart = window.Alpine.store('cart');
      const dashboardPath = `${getBasePath()}/dashboard`;
      if (window.location.pathname === dashboardPath) {
        event.preventDefault();
        cart.close();
        window.dispatchEvent(new CustomEvent('open-saved-lists-tab'));
      }
    },
  };
}

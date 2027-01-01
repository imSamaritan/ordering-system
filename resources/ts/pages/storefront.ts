import { apiRequest, formatCurrency, getBasePath } from '../shared/api.js';
import { DECIMAL_STEP_OPTIONS, formatStepLabel, stepToTenths } from '../shared/quantitySteps.js';
import type { Category, Order, Product } from '../types/index.js';

interface CategoriesPayload {
  categories: Category[];
}

interface ProductsPayload {
  products: Product[];
  count: number;
}

export interface StorefrontComponent {
  categories: Category[];
  products: Product[];
  decimalStepOptions: readonly number[];
  loading: boolean;
  loadError: string;
  search: string;
  selectedCategory: string;
  lastOrder: Order | null;
  brokenImages: Record<number, boolean>;
  init(): Promise<void>;
  loadCatalog(): Promise<void>;
  selectCategory(slug: string): void;
  get filteredProducts(): Product[];
  get totalActiveCount(): number;
  imageUrl(product: Product): string;
  markImageBroken(productId: number): void;
  stepFor(product: Product): number;
  setProductStep(product: Product, rawStep: string | number): void;
  formatStepLabel(step: number, unitName?: string): string;
  addOrIncrement(product: Product): void;
  decrementProduct(productId: number): void;
  commitQuantityInput(product: Product, event: Event): void;
  formatPrice(amount: number): string;
  dismissConfirmation(): void;
}

export function storefrontPage(): StorefrontComponent {
  return {
    categories: [],
    products: [],
    decimalStepOptions: DECIMAL_STEP_OPTIONS,
    loading: true,
    loadError: '',
    search: '',
    selectedCategory: 'all',
    lastOrder: null,
    brokenImages: {},

    async init(): Promise<void> {
      window.addEventListener('order:placed', (event: Event) => {
        const customEvent = event as CustomEvent<{ order?: Order }>;
        if (customEvent.detail?.order) {
          this.lastOrder = customEvent.detail.order;
        }
        void this.loadCatalog();
      });

      await this.loadCatalog();
    },

    async loadCatalog(): Promise<void> {
      this.loading = true;
      this.loadError = '';

      try {
        const [catRes, prodRes] = await Promise.all([
          apiRequest<CategoriesPayload>('/categories'),
          apiRequest<ProductsPayload>('/products'),
        ]);

        if (catRes.success && catRes.data) {
          this.categories = catRes.data.categories;
        }
        if (prodRes.success && prodRes.data) {
          this.products = prodRes.data.products;
          const cart = window.Alpine.store('cart');
          cart.syncProductMetadata(this.products);
        } else {
          this.loadError = prodRes.message ?? 'Unable to load catalog.';
        }
      } catch {
        this.loadError = 'Network error while loading fresh produce catalog.';
      } finally {
        this.loading = false;
      }
    },

    selectCategory(slug: string): void {
      this.selectedCategory = slug;
    },

    get filteredProducts(): Product[] {
      const q = this.search.trim().toLowerCase();
      return this.products.filter((p) => {
        if (this.selectedCategory !== 'all' && p.category_slug !== this.selectedCategory) {
          return false;
        }
        if (q !== '') {
          const hay = `${p.description} ${p.sku} ${p.category_name ?? ''}`.toLowerCase();
          return hay.includes(q);
        }
        return true;
      });
    },

    get totalActiveCount(): number {
      return this.products.length;
    },

    imageUrl(product: Product): string {
      if (!product.image_path) {
        return '';
      }
      const base = getBasePath();
      const rel = product.image_path.replace(/^\/+/, '');
      return `${base}/${rel}`;
    },

    markImageBroken(productId: number): void {
      this.brokenImages[productId] = true;
    },

    stepFor(product: Product): number {
      const cart = window.Alpine.store('cart');
      return cart.getStep(product.id, Boolean(product.allow_decimal), product.step_size);
    },

    setProductStep(product: Product, rawStep: string | number): void {
      const cart = window.Alpine.store('cart');
      cart.setStep(product.id, Number(rawStep), Boolean(product.allow_decimal));
    },

    formatStepLabel(step: number, unitName?: string): string {
      return formatStepLabel(step, unitName ?? 'Unit');
    },

    addOrIncrement(product: Product): void {
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');

      if (product.stock_quantity <= 0) {
        toast.push(`${product.description} is currently out of stock.`, 'error');
        return;
      }

      const allowDecimal = Boolean(product.allow_decimal);
      const beforeTenths = Math.round(cart.quantityOf(product.id) * 10);
      const stepTenths = stepToTenths(this.stepFor(product), allowDecimal);
      const added = cart.increment(product);
      if (!added) {
        toast.push(
          `Maximum available stock reached for ${product.description} (${cart.formatQuantity(product.stock_quantity, allowDecimal)} ${product.unit_name ?? 'Unit'}).`,
          'error'
        );
        return;
      }

      const afterTenths = Math.round(cart.quantityOf(product.id) * 10);
      if (afterTenths < beforeTenths + stepTenths) {
        toast.push(
          `Adjusted ${product.description} to maximum available stock (${cart.formatQuantity(afterTenths / 10, allowDecimal)} ${product.unit_name ?? 'Unit'}).`,
          'info'
        );
      }
    },

    decrementProduct(productId: number): void {
      const cart = window.Alpine.store('cart');
      cart.decrement(productId);
    },

    commitQuantityInput(product: Product, event: Event): void {
      const input = event.target as HTMLInputElement | null;
      if (!input) {
        return;
      }
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');
      const allowDecimal = Boolean(product.allow_decimal);
      const result = cart.setQuantity(product, input.value);

      if (result.status === 'removed') {
        return;
      }

      if (result.status === 'invalid') {
        input.value = cart.formatQuantity(result.quantity, allowDecimal);
        return;
      }

      if (result.status === 'out_of_stock') {
        input.value = cart.formatQuantity(result.quantity, allowDecimal);
        toast.push(`${product.description} is currently out of stock.`, 'error');
        return;
      }

      input.value = cart.formatQuantity(result.quantity, allowDecimal);
      if (result.status === 'clamped') {
        toast.push(
          `Adjusted ${product.description} to maximum available stock (${cart.formatQuantity(result.quantity, allowDecimal)} ${product.unit_name ?? 'Unit'}).`,
          'info'
        );
      }
    },

    formatPrice(amount: number): string {
      return formatCurrency(amount);
    },

    dismissConfirmation(): void {
      this.lastOrder = null;
    },
  };
}

document.addEventListener('alpine:init', () => {
  window.Alpine.data('storefrontPage', storefrontPage);
});

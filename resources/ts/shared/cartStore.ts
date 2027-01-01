import type { CartItem, Product } from '../types/index.js';
import { popModalHistory, pushModalHistory } from './modalHistory.js';
import {
  clampTenthsToStock,
  DEFAULT_DECIMAL_STEP,
  DEFAULT_INTEGER_STEP,
  normalizeStep,
  parseQuantityInputToTenths,
  stepToTenths,
} from './quantitySteps.js';

const STORAGE_KEY = 'ordering_system_cart_v1';
const STEP_STORAGE_KEY = 'ordering_system_cart_steps_v1';
const CART_MODAL_HISTORY_ID = 'global:cart-drawer';

export interface CartOrderItemPayload {
  product_id: number;
  quantity: number;
}

export type CartQuantityUpdateStatus =
  'updated' | 'clamped' | 'removed' | 'invalid' | 'out_of_stock';

export interface CartQuantityUpdateResult {
  status: CartQuantityUpdateStatus;
  quantity: number;
  maxStock?: number;
}

export interface CartStore {
  items: CartItem[];
  selectedSteps: Record<number, number>;
  isOpen: boolean;
  init(): void;
  persist(): void;
  persistSteps(): void;
  open(): void;
  close(): void;
  toggle(): void;
  getStep(productId: number, allowDecimal: boolean, fallbackStep?: number): number;
  setStep(productId: number, step: number, allowDecimal: boolean): number;
  increment(product: Product): boolean;
  incrementById(productId: number, maxStock?: number): boolean;
  setQuantity(
    productOrId: Product | number,
    rawValue: string | number,
    maxStock?: number
  ): CartQuantityUpdateResult;
  addBulkItems(items: CartItem[], mode: 'merge' | 'replace'): void;
  syncProductMetadata(products: Product[]): void;
  decrement(productId: number): void;
  remove(productId: number): void;
  clear(): void;
  quantityOf(productId: number): number;
  formatQuantity(quantity: number, allowDecimal: boolean): string;
  lineTotal(item: CartItem): number;
  toOrderItems(): CartOrderItemPayload[];
  get totalItems(): number;
  get subtotal(): number;
}

export function createCartStore(): CartStore {
  return {
    items: [],
    selectedSteps: {},
    isOpen: false,

    init(): void {
      try {
        const rawSteps = window.localStorage.getItem(STEP_STORAGE_KEY);
        if (rawSteps) {
          const parsedSteps = JSON.parse(rawSteps) as unknown;
          if (parsedSteps && typeof parsedSteps === 'object' && !Array.isArray(parsedSteps)) {
            const restored: Record<number, number> = {};
            for (const [key, val] of Object.entries(parsedSteps as Record<string, unknown>)) {
              const id = Number(key);
              if (Number.isInteger(id) && id > 0 && typeof val === 'number' && val > 0) {
                restored[id] = normalizeStep(val, true);
              }
            }
            this.selectedSteps = restored;
          }
        }
      } catch {
        this.selectedSteps = {};
      }

      try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (raw) {
          const parsed = JSON.parse(raw) as unknown;
          if (Array.isArray(parsed)) {
            this.items = (parsed as CartItem[]).filter(
              (item) =>
                item &&
                typeof item.productId === 'number' &&
                typeof item.quantityTenths === 'number' &&
                item.quantityTenths > 0
            );
            for (const item of this.items) {
              if (item.allowDecimal && typeof item.stepSize === 'number' && item.stepSize > 0) {
                if (this.selectedSteps[item.productId] === undefined) {
                  this.selectedSteps[item.productId] = normalizeStep(item.stepSize, true);
                } else {
                  item.stepSize = this.selectedSteps[item.productId] ?? DEFAULT_DECIMAL_STEP;
                }
              }
            }
          }
        }
      } catch {
        this.items = [];
      }
    },

    persist(): void {
      try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(this.items));
      } catch {
        // Ignore storage quota errors
      }
    },

    persistSteps(): void {
      try {
        window.localStorage.setItem(STEP_STORAGE_KEY, JSON.stringify(this.selectedSteps));
      } catch {
        // Ignore storage quota errors
      }
    },

    open(): void {
      if (this.isOpen) {
        return;
      }
      this.isOpen = true;
      pushModalHistory(CART_MODAL_HISTORY_ID, () => {
        this.isOpen = false;
      });
    },

    close(): void {
      if (!this.isOpen) {
        return;
      }
      this.isOpen = false;
      popModalHistory(CART_MODAL_HISTORY_ID);
    },

    toggle(): void {
      if (this.isOpen) {
        this.close();
      } else {
        this.open();
      }
    },

    getStep(productId: number, allowDecimal: boolean, fallbackStep?: number): number {
      if (!allowDecimal) {
        return DEFAULT_INTEGER_STEP;
      }
      const stored = this.selectedSteps[productId];
      if (typeof stored === 'number' && Number.isFinite(stored) && stored > 0) {
        return normalizeStep(stored, true);
      }
      const existing = this.items.find((i) => i.productId === productId);
      if (existing && typeof existing.stepSize === 'number' && existing.stepSize > 0) {
        return normalizeStep(existing.stepSize, true);
      }
      if (typeof fallbackStep === 'number' && Number.isFinite(fallbackStep) && fallbackStep > 0) {
        return normalizeStep(fallbackStep, true);
      }
      return DEFAULT_DECIMAL_STEP;
    },

    setStep(productId: number, step: number, allowDecimal: boolean): number {
      const normalized = normalizeStep(step, allowDecimal);
      if (allowDecimal) {
        this.selectedSteps = {
          ...this.selectedSteps,
          [productId]: normalized,
        };
        this.persistSteps();
      }
      const existing = this.items.find((i) => i.productId === productId);
      if (existing) {
        existing.stepSize = normalized;
        this.persist();
      }
      return normalized;
    },

    increment(product: Product): boolean {
      const allowDecimal = Boolean(product.allow_decimal);
      const activeStep = this.getStep(product.id, allowDecimal, product.step_size);
      const stepTenths = stepToTenths(activeStep, allowDecimal);
      const existing = this.items.find((i) => i.productId === product.id);
      const currentTenths = existing?.quantityTenths ?? 0;
      const { tenths: maxTenths } = clampTenthsToStock(
        Number.MAX_SAFE_INTEGER,
        product.stock_quantity,
        allowDecimal
      );

      if (maxTenths <= 0 || currentTenths >= maxTenths) {
        return false;
      }

      const nextTenths = Math.min(currentTenths + stepTenths, maxTenths);

      if (existing) {
        existing.quantityTenths = nextTenths;
        existing.stepSize = activeStep;
        existing.unitPrice = product.unit_price;
        existing.maxStock = product.stock_quantity;
        existing.imagePath = product.image_path;
        existing.categoryId = product.category_id;
        existing.categorySlug = product.category_slug;
        existing.categoryName = product.category_name;
      } else {
        this.items.push({
          productId: product.id,
          categoryId: product.category_id,
          categorySlug: product.category_slug,
          categoryName: product.category_name,
          sku: product.sku,
          description: product.description,
          unitName: product.unit_name ?? 'Unit',
          allowDecimal,
          stepSize: activeStep,
          unitPrice: product.unit_price,
          quantityTenths: nextTenths,
          imagePath: product.image_path,
          maxStock: product.stock_quantity,
        });
      }
      this.persist();
      return true;
    },

    incrementById(productId: number, maxStock?: number): boolean {
      const existing = this.items.find((i) => i.productId === productId);
      if (!existing) {
        return false;
      }
      const activeStep = this.getStep(productId, existing.allowDecimal, existing.stepSize);
      const stepTenths = stepToTenths(activeStep, existing.allowDecimal);
      const resolvedMaxStock = maxStock ?? existing.maxStock;
      const desiredTenths = existing.quantityTenths + stepTenths;

      if (resolvedMaxStock !== undefined) {
        const { tenths: maxTenths } = clampTenthsToStock(
          Number.MAX_SAFE_INTEGER,
          resolvedMaxStock,
          existing.allowDecimal
        );
        if (maxTenths <= 0 || existing.quantityTenths >= maxTenths) {
          return false;
        }
        existing.quantityTenths = Math.min(desiredTenths, maxTenths);
      } else {
        existing.quantityTenths = desiredTenths;
      }

      existing.stepSize = activeStep;
      this.persist();
      return true;
    },

    setQuantity(
      productOrId: Product | number,
      rawValue: string | number,
      maxStock?: number
    ): CartQuantityUpdateResult {
      const isProduct = typeof productOrId !== 'number';
      const productId = isProduct ? productOrId.id : productOrId;
      const existing = this.items.find((i) => i.productId === productId);

      if (!isProduct && !existing) {
        return { status: 'invalid', quantity: 0 };
      }

      const allowDecimal = isProduct
        ? Boolean(productOrId.allow_decimal)
        : Boolean(existing?.allowDecimal);
      const currentQuantity = existing ? existing.quantityTenths / 10 : 0;

      const parsedTenths = parseQuantityInputToTenths(String(rawValue), allowDecimal);
      if (parsedTenths === null) {
        return { status: 'invalid', quantity: currentQuantity };
      }

      if (parsedTenths === 0) {
        if (existing) {
          this.remove(productId);
        }
        return { status: 'removed', quantity: 0 };
      }

      const resolvedMaxStock =
        maxStock ?? (isProduct ? productOrId.stock_quantity : existing?.maxStock);
      const { tenths: clampedTenths, clamped } = clampTenthsToStock(
        parsedTenths,
        resolvedMaxStock,
        allowDecimal
      );

      if (clampedTenths <= 0) {
        return {
          status: 'out_of_stock',
          quantity: currentQuantity,
          maxStock: resolvedMaxStock,
        };
      }

      const activeStep = this.getStep(
        productId,
        allowDecimal,
        isProduct ? productOrId.step_size : existing?.stepSize
      );

      if (existing) {
        existing.quantityTenths = clampedTenths;
        existing.stepSize = activeStep;
        if (isProduct) {
          existing.unitPrice = productOrId.unit_price;
          existing.maxStock = productOrId.stock_quantity;
          existing.imagePath = productOrId.image_path;
          existing.categoryId = productOrId.category_id;
          existing.categorySlug = productOrId.category_slug;
          existing.categoryName = productOrId.category_name;
        }
      } else if (isProduct) {
        this.items.push({
          productId: productOrId.id,
          categoryId: productOrId.category_id,
          categorySlug: productOrId.category_slug,
          categoryName: productOrId.category_name,
          sku: productOrId.sku,
          description: productOrId.description,
          unitName: productOrId.unit_name ?? 'Unit',
          allowDecimal,
          stepSize: activeStep,
          unitPrice: productOrId.unit_price,
          quantityTenths: clampedTenths,
          imagePath: productOrId.image_path,
          maxStock: productOrId.stock_quantity,
        });
      }

      this.persist();
      return {
        status: clamped ? 'clamped' : 'updated',
        quantity: clampedTenths / 10,
        maxStock: resolvedMaxStock,
      };
    },

    addBulkItems(items: CartItem[], mode: 'merge' | 'replace'): void {
      if (mode === 'replace') {
        this.items = [];
      }

      for (const incoming of items) {
        if (!incoming || incoming.quantityTenths <= 0) {
          continue;
        }

        const stepTenths = incoming.allowDecimal ? 1 : 10;
        let maxTenths: number | undefined;
        if (incoming.maxStock !== undefined) {
          const rawStockTenths = Math.floor(Math.round(incoming.maxStock * 10 * 100) / 100);
          maxTenths = incoming.allowDecimal ? rawStockTenths : Math.floor(rawStockTenths / 10) * 10;
        }

        const normalizedIncomingTenths = incoming.allowDecimal
          ? Math.max(1, Math.round(incoming.quantityTenths))
          : Math.max(10, Math.round(incoming.quantityTenths / 10) * 10);

        const existing = this.items.find((i) => i.productId === incoming.productId);
        if (existing) {
          let combinedTenths = existing.quantityTenths + normalizedIncomingTenths;
          if (maxTenths !== undefined) {
            combinedTenths = Math.min(combinedTenths, maxTenths);
          }
          if (combinedTenths >= stepTenths) {
            existing.quantityTenths = combinedTenths;
            existing.sku = incoming.sku;
            existing.description = incoming.description;
            existing.unitName = incoming.unitName;
            existing.allowDecimal = incoming.allowDecimal;
            existing.stepSize = incoming.stepSize;
            existing.unitPrice = incoming.unitPrice;
            existing.imagePath = incoming.imagePath;
            if (incoming.categoryId !== undefined) {
              existing.categoryId = incoming.categoryId;
            }
            if (incoming.categorySlug !== undefined) {
              existing.categorySlug = incoming.categorySlug;
            }
            if (incoming.categoryName !== undefined) {
              existing.categoryName = incoming.categoryName;
            }
            if (incoming.maxStock !== undefined) {
              existing.maxStock = incoming.maxStock;
            }
          }
        } else {
          let targetTenths = normalizedIncomingTenths;
          if (maxTenths !== undefined) {
            targetTenths = Math.min(targetTenths, maxTenths);
          }
          if (targetTenths >= stepTenths) {
            this.items.push({
              ...incoming,
              quantityTenths: targetTenths,
            });
          }
        }
      }

      this.persist();
    },

    syncProductMetadata(products: Product[]): void {
      if (this.items.length === 0 || products.length === 0) {
        return;
      }

      const productById = new Map<number, Product>();
      for (const product of products) {
        productById.set(product.id, product);
      }

      let changed = false;
      for (const item of this.items) {
        const product = productById.get(item.productId);
        if (!product) {
          continue;
        }
        if (item.categoryId !== product.category_id) {
          item.categoryId = product.category_id;
          changed = true;
        }
        if (product.category_slug && item.categorySlug !== product.category_slug) {
          item.categorySlug = product.category_slug;
          changed = true;
        }
        if (product.category_name && item.categoryName !== product.category_name) {
          item.categoryName = product.category_name;
          changed = true;
        }
      }

      if (changed) {
        this.persist();
      }
    },

    decrement(productId: number): void {
      const idx = this.items.findIndex((i) => i.productId === productId);
      if (idx === -1) {
        return;
      }
      const item = this.items[idx];
      if (!item) {
        return;
      }
      const activeStep = this.getStep(productId, item.allowDecimal, item.stepSize);
      const stepTenths = stepToTenths(activeStep, item.allowDecimal);
      item.quantityTenths -= stepTenths;
      if (item.quantityTenths <= 0) {
        this.items.splice(idx, 1);
      }
      this.persist();
    },

    remove(productId: number): void {
      this.items = this.items.filter((i) => i.productId !== productId);
      this.persist();
    },

    clear(): void {
      this.items = [];
      this.persist();
    },

    quantityOf(productId: number): number {
      const item = this.items.find((i) => i.productId === productId);
      return item ? item.quantityTenths / 10 : 0;
    },

    formatQuantity(quantity: number, allowDecimal: boolean): string {
      return allowDecimal ? quantity.toFixed(1) : String(Math.round(quantity));
    },

    lineTotal(item: CartItem): number {
      return Math.round(item.unitPrice * item.quantityTenths * 10) / 100;
    },

    toOrderItems(): CartOrderItemPayload[] {
      return this.items.map((item) => ({
        product_id: item.productId,
        quantity: item.quantityTenths / 10,
      }));
    },

    get totalItems(): number {
      return this.items.length;
    },

    get subtotal(): number {
      const cents = this.items.reduce(
        (sum, item) => sum + Math.round(item.unitPrice * item.quantityTenths * 10),
        0
      );
      return cents / 100;
    },
  };
}

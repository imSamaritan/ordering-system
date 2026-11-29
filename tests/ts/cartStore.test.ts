import { beforeEach, describe, expect, it } from 'vitest';
import { createCartStore } from '../../resources/ts/shared/cartStore.js';
import type { CartItem, Product } from '../../resources/ts/types/index.js';

function makeProduct(overrides: Partial<Product> = {}): Product {
  return {
    id: 1,
    category_id: 1,
    category_slug: 'vegetables',
    category_name: 'Vegetables',
    sku: 'VEG-001',
    slug: 'fresh-tomatoes',
    description: 'Fresh Tomatoes',
    unit_id: 1,
    unit_name: 'kg',
    allow_decimal: true,
    step_size: 0.1,
    unit_price: 25.0,
    stock_quantity: 5.0,
    image_path: '/assets/images/tomatoes.jpg',
    is_active: true,
    ...overrides,
  };
}

describe('createCartStore', () => {
  beforeEach(() => {
    window.localStorage.clear();
  });

  it('increments decimal and integer products and enforces stock caps', () => {
    const store = createCartStore();
    const decimalProduct = makeProduct({ id: 1, allow_decimal: true, stock_quantity: 0.2 });
    const intProduct = makeProduct({
      id: 2,
      sku: 'BOX-001',
      allow_decimal: false,
      step_size: 1,
      unit_price: 100,
      stock_quantity: 1,
    });

    expect(store.increment(decimalProduct)).toBe(true);
    expect(store.increment(decimalProduct)).toBe(true);
    expect(store.increment(decimalProduct)).toBe(false);
    expect(store.quantityOf(1)).toBeCloseTo(0.2);

    expect(store.increment(intProduct)).toBe(true);
    expect(store.increment(intProduct)).toBe(false);
    expect(store.quantityOf(2)).toBe(1);
    expect(store.totalItems).toBe(2);
  });

  it('decrements, removes, and computes subtotal and order payloads', () => {
    const store = createCartStore();
    const product = makeProduct({
      id: 10,
      allow_decimal: false,
      unit_price: 40,
      stock_quantity: 5,
    });

    store.increment(product);
    store.increment(product);
    expect(store.subtotal).toBe(80);
    expect(store.toOrderItems()).toEqual([{ product_id: 10, quantity: 2 }]);

    store.decrement(10);
    expect(store.quantityOf(10)).toBe(1);

    store.decrement(10);
    expect(store.quantityOf(10)).toBe(0);
    expect(store.items).toHaveLength(0);
  });

  it('persists cart items and recovers gracefully from corrupt localStorage', () => {
    const store = createCartStore();
    store.increment(
      makeProduct({ id: 7, allow_decimal: false, unit_price: 15, stock_quantity: 3 })
    );

    const reloaded = createCartStore();
    reloaded.init();
    expect(reloaded.quantityOf(7)).toBe(1);

    window.localStorage.setItem('ordering_system_cart_v1', '{not valid json');
    const broken = createCartStore();
    broken.init();
    expect(broken.items).toEqual([]);
  });

  it('supports merge and replace modes in addBulkItems', () => {
    const store = createCartStore();
    const baseItem: CartItem = {
      productId: 5,
      categoryId: 1,
      categorySlug: 'fruit',
      categoryName: 'Fruit',
      sku: 'FRT-005',
      description: 'Apples',
      unitName: 'kg',
      allowDecimal: false,
      stepSize: 1,
      unitPrice: 30,
      quantityTenths: 10,
      imagePath: null,
      maxStock: 5,
    };

    store.addBulkItems([baseItem], 'replace');
    expect(store.quantityOf(5)).toBe(1);

    store.addBulkItems([{ ...baseItem, quantityTenths: 20 }], 'merge');
    expect(store.quantityOf(5)).toBe(3);

    store.addBulkItems([{ ...baseItem, productId: 9, quantityTenths: 10 }], 'replace');
    expect(store.quantityOf(5)).toBe(0);
    expect(store.quantityOf(9)).toBe(1);
  });
});

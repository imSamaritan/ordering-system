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

  it('syncs pre-add custom kg steps into CartItem and applies them to increment and decrement', () => {
    const store = createCartStore();
    const potatoes = makeProduct({
      id: 20,
      description: 'Potatoes',
      allow_decimal: true,
      stock_quantity: 200,
    });
    const butternut = makeProduct({
      id: 21,
      description: 'Butternut',
      allow_decimal: true,
      stock_quantity: 50,
    });

    // Select 10 kg before adding potatoes
    expect(store.setStep(20, 10, true)).toBe(10);
    expect(store.getStep(20, true)).toBe(10);
    expect(store.increment(potatoes)).toBe(true);
    expect(store.quantityOf(20)).toBeCloseTo(10);
    expect(store.items.find((i) => i.productId === 20)?.stepSize).toBe(10);

    // Increment via incrementById (Cart Drawer) with synced 10 kg step
    expect(store.incrementById(20)).toBe(true);
    expect(store.quantityOf(20)).toBeCloseTo(20);

    // Select 6.5 kg for butternut
    store.setStep(21, 6.5, true);
    expect(store.increment(butternut)).toBe(true);
    expect(store.increment(butternut)).toBe(true);
    expect(store.quantityOf(21)).toBeCloseTo(13);

    store.decrement(21);
    expect(store.quantityOf(21)).toBeCloseTo(6.5);

    // Verify step persistence across reload
    const reloaded = createCartStore();
    reloaded.init();
    expect(reloaded.getStep(20, true)).toBe(10);
    expect(reloaded.getStep(21, true)).toBe(6.5);
  });

  it('clamps large step increments at max stock and supports direct setQuantity updates', () => {
    const store = createCartStore();
    const potatoes = makeProduct({
      id: 30,
      description: 'Potatoes',
      allow_decimal: true,
      stock_quantity: 25,
    });

    store.setStep(30, 20, true);
    expect(store.increment(potatoes)).toBe(true);
    expect(store.quantityOf(30)).toBeCloseTo(20);

    // Next +20 kg clamps to 25.0 kg instead of rejecting
    expect(store.increment(potatoes)).toBe(true);
    expect(store.quantityOf(30)).toBeCloseTo(25);

    // Already at max stock => returns false
    expect(store.increment(potatoes)).toBe(false);
    expect(store.incrementById(30)).toBe(false);

    // Direct numeric typing: exact, clamped, invalid revert, zero removal
    expect(store.setQuantity(potatoes, '15.5')).toEqual({
      status: 'updated',
      quantity: 15.5,
      maxStock: 25,
    });
    expect(store.quantityOf(30)).toBeCloseTo(15.5);

    expect(store.setQuantity(30, '150')).toEqual({
      status: 'clamped',
      quantity: 25,
      maxStock: 25,
    });
    expect(store.quantityOf(30)).toBeCloseTo(25);

    expect(store.setQuantity(30, 'not-a-number')).toEqual({
      status: 'invalid',
      quantity: 25,
    });
    expect(store.quantityOf(30)).toBeCloseTo(25);

    expect(store.setQuantity(30, '0')).toEqual({
      status: 'removed',
      quantity: 0,
    });
    expect(store.quantityOf(30)).toBe(0);
    expect(store.items).toHaveLength(0);
  });
});

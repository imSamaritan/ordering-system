import { describe, expect, it } from 'vitest';
import {
  addOrIncrementTemplateItem,
  calculateTemplateEstimatedTotal,
  createEditableTemplateItemFromProduct,
  defaultTemplateQuantityTenths,
  filterPickerProducts,
  findTemplateItemByProductId,
  type EditableTemplateItem,
} from '../../resources/ts/shared/templateProductPicker.js';
import type { Product } from '../../resources/ts/types/index.js';

const SAMPLE_PRODUCTS: Product[] = [
  {
    id: 1,
    category_id: 1,
    category_name: 'Vegetables',
    category_slug: 'vegetables',
    unit_id: 1,
    unit_name: 'kg',
    allow_decimal: true,
    step_size: 0.1,
    sku: 'VEG-TOM-001',
    slug: 'roma-tomatoes',
    description: 'Roma Tomatoes',
    image_path: 'assets/images/products/roma-tomatoes.png',
    unit_price: 28.5,
    stock_quantity: 45,
    is_active: true,
  },
  {
    id: 2,
    category_id: 2,
    category_name: 'Fruits',
    category_slug: 'fruits',
    unit_id: 2,
    unit_name: 'Unit',
    allow_decimal: false,
    step_size: 1,
    sku: 'FRU-APP-002',
    slug: 'red-apples-pack',
    description: 'Red Apples 1kg Pack',
    image_path: null,
    unit_price: 34.0,
    stock_quantity: 0,
    is_active: true,
  },
  {
    id: 3,
    category_id: 1,
    category_name: 'Vegetables',
    category_slug: 'vegetables',
    unit_id: 1,
    unit_name: 'kg',
    allow_decimal: true,
    step_size: 0.1,
    sku: 'VEG-POT-003',
    slug: 'washed-potatoes',
    description: 'Washed Potatoes',
    image_path: null,
    unit_price: 18.0,
    stock_quantity: 120,
    is_active: true,
  },
];

describe('templateProductPicker', () => {
  it('returns matching default step tenths for decimal and integer units', () => {
    expect(defaultTemplateQuantityTenths(true)).toBe(1);
    expect(defaultTemplateQuantityTenths(false)).toBe(10);
  });

  it('filters catalog products by category slug and multi-token search query', () => {
    expect(filterPickerProducts(SAMPLE_PRODUCTS, '', '')).toHaveLength(3);
    expect(filterPickerProducts(SAMPLE_PRODUCTS, '', 'all')).toHaveLength(3);

    const vegOnly = filterPickerProducts(SAMPLE_PRODUCTS, '', 'vegetables');
    expect(vegOnly.map((p) => p.id)).toEqual([1, 3]);

    const multiToken = filterPickerProducts(SAMPLE_PRODUCTS, 'red pack', '');
    expect(multiToken.map((p) => p.id)).toEqual([2]);

    const skuMatch = filterPickerProducts(SAMPLE_PRODUCTS, 'veg-pot', 'vegetables');
    expect(skuMatch.map((p) => p.id)).toEqual([3]);

    const noMatch = filterPickerProducts(SAMPLE_PRODUCTS, 'mango', '');
    expect(noMatch).toEqual([]);
  });

  it('creates editable template items including out-of-stock active products', () => {
    const outOfStockItem = createEditableTemplateItemFromProduct(SAMPLE_PRODUCTS[1]!);
    expect(outOfStockItem).toEqual({
      product_id: 2,
      description: 'Red Apples 1kg Pack',
      unit_name: 'Unit',
      allow_decimal: false,
      unit_price: 34.0,
      stock_quantity: 0,
      is_active: true,
      quantityTenths: 10,
    });
  });

  it('adds new items and increments existing items immutably', () => {
    const initial: EditableTemplateItem[] = [];
    const afterFirst = addOrIncrementTemplateItem(initial, SAMPLE_PRODUCTS[0]!);
    expect(initial).toHaveLength(0);
    expect(afterFirst).toHaveLength(1);
    expect(afterFirst[0]?.quantityTenths).toBe(1);

    const afterSecond = addOrIncrementTemplateItem(afterFirst, SAMPLE_PRODUCTS[0]!);
    expect(afterFirst[0]?.quantityTenths).toBe(1);
    expect(afterSecond).toHaveLength(1);
    expect(afterSecond[0]?.quantityTenths).toBe(2);

    const afterThird = addOrIncrementTemplateItem(afterSecond, SAMPLE_PRODUCTS[1]!);
    expect(afterThird).toHaveLength(2);
    expect(findTemplateItemByProductId(afterThird, 2)?.quantityTenths).toBe(10);
    expect(findTemplateItemByProductId(afterThird, 999)).toBeNull();
  });

  it('calculates estimated total in cents and excludes inactive items', () => {
    const items: EditableTemplateItem[] = [
      {
        product_id: 1,
        description: 'Roma Tomatoes',
        unit_name: 'kg',
        allow_decimal: true,
        unit_price: 28.5,
        stock_quantity: 45,
        is_active: true,
        quantityTenths: 15, // 1.5 kg => R42.75
      },
      {
        product_id: 2,
        description: 'Red Apples 1kg Pack',
        unit_name: 'Unit',
        allow_decimal: false,
        unit_price: 34.0,
        stock_quantity: 0,
        is_active: true,
        quantityTenths: 20, // 2 Units => R68.00
      },
      {
        product_id: 99,
        description: 'Discontinued Item',
        unit_name: 'Unit',
        allow_decimal: false,
        unit_price: 500.0,
        stock_quantity: 0,
        is_active: false,
        quantityTenths: 10, // ignored because inactive
      },
    ];

    expect(calculateTemplateEstimatedTotal(items)).toBe(110.75);
  });
});

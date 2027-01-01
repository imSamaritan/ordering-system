import type { Product } from '../types/index.js';
import {
  DEFAULT_DECIMAL_STEP,
  DEFAULT_INTEGER_STEP,
  normalizeStep,
  parseQuantityInputToTenths,
  stepToTenths,
} from './quantitySteps.js';

export interface EditableTemplateItem {
  product_id: number;
  description: string;
  unit_name: string;
  allow_decimal: boolean;
  stepSize: number;
  unit_price: number;
  stock_quantity: number;
  is_active: boolean;
  quantityTenths: number;
}

export interface TemplateQuantityUpdateResult {
  items: EditableTemplateItem[];
  status: 'updated' | 'removed' | 'invalid';
  quantity: number;
}

/**
 * Default initial quantity (in integer tenths) when adding a catalog product to a saved list.
 * Matches cartStore step increments: 0.1 kg (1 tenth) for decimal produce, 1 Unit (10 tenths) for integers.
 */
export function defaultTemplateQuantityTenths(allowDecimal: boolean): number {
  return allowDecimal ? 1 : 10;
}

/**
 * Filter active catalog products client-side by category slug and whitespace-tokenized search query.
 */
export function filterPickerProducts(
  products: readonly Product[],
  query: string,
  categorySlug: string
): Product[] {
  const normalizedCategory = categorySlug.trim().toLowerCase();
  const tokens = query
    .trim()
    .toLowerCase()
    .split(/\s+/)
    .filter((token) => token !== '');

  return products.filter((product) => {
    if (normalizedCategory !== '' && normalizedCategory !== 'all') {
      const productSlug = (product.category_slug ?? '').toLowerCase();
      if (productSlug !== normalizedCategory) {
        return false;
      }
    }

    if (tokens.length === 0) {
      return true;
    }

    const haystack = [
      product.description,
      product.sku,
      product.category_name ?? '',
      product.unit_name ?? '',
    ]
      .join(' ')
      .toLowerCase();

    return tokens.every((token) => haystack.includes(token));
  });
}

/**
 * Convert a catalog Product into an EditableTemplateItem with default initial quantity.
 */
export function createEditableTemplateItemFromProduct(product: Product): EditableTemplateItem {
  const allowDecimal = Boolean(product.allow_decimal);
  const stepSize = allowDecimal
    ? normalizeStep(product.step_size ?? DEFAULT_DECIMAL_STEP, true)
    : DEFAULT_INTEGER_STEP;

  return {
    product_id: product.id,
    description: product.description,
    unit_name: product.unit_name ?? 'Unit',
    allow_decimal: allowDecimal,
    stepSize,
    unit_price: Number(product.unit_price),
    stock_quantity: Number(product.stock_quantity),
    is_active: Boolean(product.is_active),
    quantityTenths: defaultTemplateQuantityTenths(allowDecimal),
  };
}

/**
 * Add a catalog product to an editable template list, or increment its quantity by one active step if already present.
 */
export function addOrIncrementTemplateItem(
  items: readonly EditableTemplateItem[],
  product: Product
): EditableTemplateItem[] {
  const existingIndex = items.findIndex((item) => item.product_id === product.id);
  if (existingIndex === -1) {
    return [...items, createEditableTemplateItemFromProduct(product)];
  }

  return items.map((item, idx) => {
    if (idx !== existingIndex) {
      return item;
    }
    const stepTenths = stepToTenths(item.stepSize, item.allow_decimal);
    return {
      ...item,
      unit_price: Number(product.unit_price),
      stock_quantity: Number(product.stock_quantity),
      is_active: Boolean(product.is_active),
      quantityTenths: item.quantityTenths + stepTenths,
    };
  });
}

/**
 * Update the active step size for an item in an editable template list.
 */
export function setTemplateItemStep(
  items: readonly EditableTemplateItem[],
  productId: number,
  rawStep: number
): EditableTemplateItem[] {
  return items.map((item) => {
    if (item.product_id !== productId) {
      return item;
    }
    return {
      ...item,
      stepSize: normalizeStep(rawStep, item.allow_decimal),
    };
  });
}

/**
 * Parse and apply a direct numeric quantity input to an editable template item.
 * Typing 0 removes the item; invalid input leaves items unchanged.
 */
export function setTemplateItemQuantity(
  items: readonly EditableTemplateItem[],
  productId: number,
  rawValue: string | number
): TemplateQuantityUpdateResult {
  const target = items.find((item) => item.product_id === productId);
  if (!target) {
    return { items: [...items], status: 'invalid', quantity: 0 };
  }

  const parsedTenths = parseQuantityInputToTenths(String(rawValue), target.allow_decimal);
  if (parsedTenths === null) {
    return {
      items: [...items],
      status: 'invalid',
      quantity: target.quantityTenths / 10,
    };
  }

  if (parsedTenths === 0) {
    return {
      items: items.filter((item) => item.product_id !== productId),
      status: 'removed',
      quantity: 0,
    };
  }

  return {
    items: items.map((item) =>
      item.product_id === productId ? { ...item, quantityTenths: parsedTenths } : item
    ),
    status: 'updated',
    quantity: parsedTenths / 10,
  };
}

export function findTemplateItemByProductId(
  items: readonly EditableTemplateItem[],
  productId: number
): EditableTemplateItem | null {
  return items.find((item) => item.product_id === productId) ?? null;
}

export function calculateTemplateEstimatedTotal(items: readonly EditableTemplateItem[]): number {
  let cents = 0;
  for (const item of items) {
    if (!item.is_active) {
      continue;
    }
    cents += Math.round(item.unit_price * item.quantityTenths * 10);
  }
  return cents / 100;
}

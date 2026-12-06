import type { Product } from '../types/index.js';

export interface EditableTemplateItem {
  product_id: number;
  description: string;
  unit_name: string;
  allow_decimal: boolean;
  unit_price: number;
  stock_quantity: number;
  is_active: boolean;
  quantityTenths: number;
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

  return {
    product_id: product.id,
    description: product.description,
    unit_name: product.unit_name ?? 'Unit',
    allow_decimal: allowDecimal,
    unit_price: Number(product.unit_price),
    stock_quantity: Number(product.stock_quantity),
    is_active: Boolean(product.is_active),
    quantityTenths: defaultTemplateQuantityTenths(allowDecimal),
  };
}

/**
 * Add a catalog product to an editable template list, or increment its quantity by one step if already present.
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
    const stepTenths = defaultTemplateQuantityTenths(item.allow_decimal);
    return {
      ...item,
      unit_price: Number(product.unit_price),
      stock_quantity: Number(product.stock_quantity),
      is_active: Boolean(product.is_active),
      quantityTenths: item.quantityTenths + stepTenths,
    };
  });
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

export const CUSTOMER_PER_PAGE_OPTIONS = [5, 10, 15, 25] as const;
export const DEFAULT_CUSTOMER_PER_PAGE = 10;
export const CUSTOMER_PER_PAGE_STORAGE_KEY = 'ordering_customer_orders_per_page';

export type PaginationItem =
  { type: 'page'; page: number; key: string } | { type: 'ellipsis'; key: string };

/**
 * Builds a compact list of page numbers and ellipsis markers for pagination bars.
 * Guarantees unique keys for Alpine x-for rendering even when two ellipses appear.
 */
export function buildPaginationItems(currentPage: number, totalPages: number): PaginationItem[] {
  if (!Number.isFinite(totalPages) || totalPages <= 0) {
    return [];
  }

  const safeTotal = Math.floor(totalPages);
  const safeCurrent = Math.min(safeTotal, Math.max(1, Math.floor(currentPage || 1)));

  if (safeTotal <= 7) {
    const items: PaginationItem[] = [];
    for (let page = 1; page <= safeTotal; page += 1) {
      items.push({ type: 'page', page, key: `p-${page}` });
    }
    return items;
  }

  const items: PaginationItem[] = [{ type: 'page', page: 1, key: 'p-1' }];

  let windowStart = Math.max(2, safeCurrent - 1);
  let windowEnd = Math.min(safeTotal - 1, safeCurrent + 1);

  if (safeCurrent <= 3) {
    windowStart = 2;
    windowEnd = 4;
  } else if (safeCurrent >= safeTotal - 2) {
    windowStart = safeTotal - 3;
    windowEnd = safeTotal - 1;
  }

  if (windowStart > 2) {
    items.push({ type: 'ellipsis', key: 'ellipsis-left' });
  }

  for (let page = windowStart; page <= windowEnd; page += 1) {
    items.push({ type: 'page', page, key: `p-${page}` });
  }

  if (windowEnd < safeTotal - 1) {
    items.push({ type: 'ellipsis', key: 'ellipsis-right' });
  }

  items.push({ type: 'page', page: safeTotal, key: `p-${safeTotal}` });

  return items;
}

export function loadSavedPerPage(
  storageKey: string,
  allowed: readonly number[],
  fallback: number
): number {
  try {
    const raw = window.localStorage.getItem(storageKey);
    if (!raw) {
      return fallback;
    }
    const parsed = Number.parseInt(raw, 10);
    return allowed.includes(parsed) ? parsed : fallback;
  } catch {
    return fallback;
  }
}

export function savePerPage(storageKey: string, perPage: number): void {
  try {
    window.localStorage.setItem(storageKey, String(perPage));
  } catch {
    // Ignore storage quota or privacy-mode errors.
  }
}

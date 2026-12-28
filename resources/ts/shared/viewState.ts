export const SUPPLIER_QUEUE_STATUS_STORAGE_KEY = 'fresh_produce_supplier_queue_status';
export const CUSTOMER_ACTIVE_TAB_STORAGE_KEY = 'fresh_produce_customer_dashboard_tab';
export const CUSTOMER_STATUS_FILTER_STORAGE_KEY = 'fresh_produce_customer_status_filter';

export const VALID_SUPPLIER_QUEUE_STATUSES = [
  'all',
  'pending',
  'received',
  'in_progress',
  'shipping',
] as const;
export type SupplierQueueStatusFilter = (typeof VALID_SUPPLIER_QUEUE_STATUSES)[number];

export const VALID_CUSTOMER_TABS = [
  'orders',
  'templates',
  'insights',
  'email-reports',
  'profile',
] as const;
export type CustomerDashboardTab = (typeof VALID_CUSTOMER_TABS)[number];

export const VALID_CUSTOMER_STATUS_FILTERS = [
  'all',
  'open',
  'pending',
  'received',
  'in_progress',
  'shipping',
  'delivered',
  'declined',
  'cancelled',
  'complete_and_declined',
] as const;
export type CustomerOrderStatusFilter = (typeof VALID_CUSTOMER_STATUS_FILTERS)[number];

function isAllowedOption<T extends string>(
  value: string | null,
  allowed: readonly T[]
): value is T {
  if (value === null) {
    return false;
  }
  return (allowed as readonly string[]).includes(value);
}

/**
 * Resolve an option from the current URL query string first, then localStorage,
 * falling back to the provided default when neither holds a valid value.
 */
export function loadPersistedOption<T extends string>(
  storageKey: string,
  allowed: readonly T[],
  fallback: T,
  urlParamName?: string
): T {
  if (typeof window === 'undefined') {
    return fallback;
  }

  if (urlParamName) {
    try {
      const params = new URLSearchParams(window.location.search);
      const rawParam = params.get(urlParamName);
      const normalizedParam = rawParam !== null ? rawParam.trim().toLowerCase() : null;
      if (isAllowedOption(normalizedParam, allowed)) {
        savePersistedOption(storageKey, normalizedParam);
        return normalizedParam;
      }
    } catch {
      // Ignore malformed location state and fall back to storage.
    }
  }

  try {
    const rawSaved = window.localStorage.getItem(storageKey);
    const normalizedSaved = rawSaved !== null ? rawSaved.trim().toLowerCase() : null;
    if (isAllowedOption(normalizedSaved, allowed)) {
      return normalizedSaved;
    }
  } catch {
    // Ignore storage access errors (private browsing / disabled storage).
  }

  return fallback;
}

/**
 * Safely persist a string option in localStorage.
 */
export function savePersistedOption(storageKey: string, value: string): void {
  if (typeof window === 'undefined') {
    return;
  }

  try {
    window.localStorage.setItem(storageKey, value);
  } catch {
    // Ignore storage quota / privacy mode errors.
  }
}

/**
 * Update a single query parameter in the browser URL without triggering navigation.
 * Removes the parameter when it matches the default value to keep URLs tidy.
 */
export function syncUrlQueryParam(paramName: string, value: string, defaultValue: string): void {
  if (
    typeof window === 'undefined' ||
    !window.history ||
    typeof window.history.replaceState !== 'function'
  ) {
    return;
  }

  try {
    const url = new URL(window.location.href);
    if (value === defaultValue || value === '') {
      url.searchParams.delete(paramName);
    } else {
      url.searchParams.set(paramName, value);
    }
    const nextUrl = `${url.pathname}${url.search}${url.hash}`;
    const currentUrl = `${window.location.pathname}${window.location.search}${window.location.hash}`;
    if (nextUrl !== currentUrl) {
      window.history.replaceState(window.history.state, '', nextUrl);
    }
  } catch {
    // Ignore invalid URL environments (e.g. opaque origins).
  }
}

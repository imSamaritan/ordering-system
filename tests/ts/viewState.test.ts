import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
  CUSTOMER_ACTIVE_TAB_STORAGE_KEY,
  CUSTOMER_STATUS_FILTER_STORAGE_KEY,
  loadPersistedOption,
  savePersistedOption,
  SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
  syncUrlQueryParam,
  VALID_CUSTOMER_STATUS_FILTERS,
  VALID_CUSTOMER_TABS,
  VALID_SUPPLIER_QUEUE_STATUSES,
} from '../../resources/ts/shared/viewState.js';

describe('viewState persistence helpers', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState({}, '', '/dashboard');
  });

  afterEach(() => {
    window.localStorage.clear();
    window.history.replaceState({}, '', '/');
  });

  it('persists and restores supplier order queue status pills across reloads', () => {
    expect(
      loadPersistedOption(
        SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
        VALID_SUPPLIER_QUEUE_STATUSES,
        'all',
        'status'
      )
    ).toBe('all');

    savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'in_progress');
    expect(
      loadPersistedOption(
        SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
        VALID_SUPPLIER_QUEUE_STATUSES,
        'all',
        'status'
      )
    ).toBe('in_progress');

    savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'received');
    expect(
      loadPersistedOption(
        SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
        VALID_SUPPLIER_QUEUE_STATUSES,
        'all',
        'status'
      )
    ).toBe('received');

    savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'pending');
    expect(
      loadPersistedOption(
        SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
        VALID_SUPPLIER_QUEUE_STATUSES,
        'all',
        'status'
      )
    ).toBe('pending');
  });

  it('prefers valid URL query params over localStorage and syncs them into storage', () => {
    savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'pending');
    window.history.replaceState({}, '', '/supplier?status=received');

    const resolved = loadPersistedOption(
      SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
      VALID_SUPPLIER_QUEUE_STATUSES,
      'all',
      'status'
    );

    expect(resolved).toBe('received');
    expect(window.localStorage.getItem(SUPPLIER_QUEUE_STATUS_STORAGE_KEY)).toBe('received');
  });

  it('falls back safely when URL or localStorage contains invalid values', () => {
    window.localStorage.setItem(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'invalid_status');
    window.history.replaceState({}, '', '/supplier?status=bogus');

    const resolved = loadPersistedOption(
      SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
      VALID_SUPPLIER_QUEUE_STATUSES,
      'all',
      'status'
    );

    expect(resolved).toBe('all');
  });

  it('persists and restores customer dashboard tabs and status pills', () => {
    savePersistedOption(CUSTOMER_ACTIVE_TAB_STORAGE_KEY, 'profile');
    savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, 'declined');

    expect(
      loadPersistedOption(CUSTOMER_ACTIVE_TAB_STORAGE_KEY, VALID_CUSTOMER_TABS, 'orders', 'tab')
    ).toBe('profile');
    expect(
      loadPersistedOption(
        CUSTOMER_STATUS_FILTER_STORAGE_KEY,
        VALID_CUSTOMER_STATUS_FILTERS,
        'all',
        'status'
      )
    ).toBe('declined');

    savePersistedOption(CUSTOMER_ACTIVE_TAB_STORAGE_KEY, 'email-reports');
    savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, 'delivered');

    expect(
      loadPersistedOption(CUSTOMER_ACTIVE_TAB_STORAGE_KEY, VALID_CUSTOMER_TABS, 'orders', 'tab')
    ).toBe('email-reports');
    expect(
      loadPersistedOption(
        CUSTOMER_STATUS_FILTER_STORAGE_KEY,
        VALID_CUSTOMER_STATUS_FILTERS,
        'all',
        'status'
      )
    ).toBe('delivered');
  });

  it('syncs and clears individual URL query params while preserving others', () => {
    window.history.replaceState({}, '', '/dashboard');

    syncUrlQueryParam('tab', 'insights', 'orders');
    expect(window.location.search).toBe('?tab=insights');

    syncUrlQueryParam('status', 'open', 'all');
    expect(window.location.search).toBe('?tab=insights&status=open');

    syncUrlQueryParam('tab', 'orders', 'orders');
    expect(window.location.search).toBe('?status=open');

    syncUrlQueryParam('status', 'all', 'all');
    expect(window.location.search).toBe('');
  });
});

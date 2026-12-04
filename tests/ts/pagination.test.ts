import { afterEach, describe, expect, it } from 'vitest';
import {
  buildPaginationItems,
  CUSTOMER_PER_PAGE_OPTIONS,
  CUSTOMER_PER_PAGE_STORAGE_KEY,
  DEFAULT_CUSTOMER_PER_PAGE,
  loadSavedPerPage,
  savePerPage,
} from '../../resources/ts/shared/pagination.js';

describe('pagination helper', () => {
  afterEach(() => {
    window.localStorage.clear();
  });

  it('returns empty array for zero or negative total pages', () => {
    expect(buildPaginationItems(1, 0)).toEqual([]);
    expect(buildPaginationItems(1, -3)).toEqual([]);
  });

  it('returns all pages without ellipses when total pages <= 7', () => {
    expect(buildPaginationItems(2, 5)).toEqual([
      { type: 'page', page: 1, key: 'p-1' },
      { type: 'page', page: 2, key: 'p-2' },
      { type: 'page', page: 3, key: 'p-3' },
      { type: 'page', page: 4, key: 'p-4' },
      { type: 'page', page: 5, key: 'p-5' },
    ]);
  });

  it('adds trailing ellipsis when current page is near start', () => {
    expect(buildPaginationItems(2, 12)).toEqual([
      { type: 'page', page: 1, key: 'p-1' },
      { type: 'page', page: 2, key: 'p-2' },
      { type: 'page', page: 3, key: 'p-3' },
      { type: 'page', page: 4, key: 'p-4' },
      { type: 'ellipsis', key: 'ellipsis-right' },
      { type: 'page', page: 12, key: 'p-12' },
    ]);
  });

  it('adds leading and trailing ellipses when current page is in the middle', () => {
    expect(buildPaginationItems(6, 12)).toEqual([
      { type: 'page', page: 1, key: 'p-1' },
      { type: 'ellipsis', key: 'ellipsis-left' },
      { type: 'page', page: 5, key: 'p-5' },
      { type: 'page', page: 6, key: 'p-6' },
      { type: 'page', page: 7, key: 'p-7' },
      { type: 'ellipsis', key: 'ellipsis-right' },
      { type: 'page', page: 12, key: 'p-12' },
    ]);
  });

  it('adds leading ellipsis when current page is near end', () => {
    expect(buildPaginationItems(11, 12)).toEqual([
      { type: 'page', page: 1, key: 'p-1' },
      { type: 'ellipsis', key: 'ellipsis-left' },
      { type: 'page', page: 9, key: 'p-9' },
      { type: 'page', page: 10, key: 'p-10' },
      { type: 'page', page: 11, key: 'p-11' },
      { type: 'page', page: 12, key: 'p-12' },
    ]);
  });

  it('persists and validates rows-per-page preference in localStorage', () => {
    expect(
      loadSavedPerPage(
        CUSTOMER_PER_PAGE_STORAGE_KEY,
        CUSTOMER_PER_PAGE_OPTIONS,
        DEFAULT_CUSTOMER_PER_PAGE
      )
    ).toBe(10);

    savePerPage(CUSTOMER_PER_PAGE_STORAGE_KEY, 25);
    expect(
      loadSavedPerPage(
        CUSTOMER_PER_PAGE_STORAGE_KEY,
        CUSTOMER_PER_PAGE_OPTIONS,
        DEFAULT_CUSTOMER_PER_PAGE
      )
    ).toBe(25);

    window.localStorage.setItem(CUSTOMER_PER_PAGE_STORAGE_KEY, '999');
    expect(
      loadSavedPerPage(
        CUSTOMER_PER_PAGE_STORAGE_KEY,
        CUSTOMER_PER_PAGE_OPTIONS,
        DEFAULT_CUSTOMER_PER_PAGE
      )
    ).toBe(10);
  });
});

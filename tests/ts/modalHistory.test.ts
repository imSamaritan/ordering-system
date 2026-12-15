import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  isModalHistoryActive,
  popModalHistory,
  pushModalHistory,
} from '../../resources/ts/shared/modalHistory.js';

describe('modalHistory mobile back-button guard', () => {
  afterEach(() => {
    // Clean up any open modal entries without triggering browser back
    while (isModalHistoryActive()) {
      window.dispatchEvent(new PopStateEvent('popstate'));
    }
    vi.restoreAllMocks();
  });

  it('pushes synthetic history state and dismisses the active modal on popstate', () => {
    const pushSpy = vi.spyOn(window.history, 'pushState');
    const onBack = vi.fn();

    pushModalHistory('test:edit-template', onBack);

    expect(pushSpy).toHaveBeenCalledTimes(1);
    expect(isModalHistoryActive('test:edit-template')).toBe(true);

    window.dispatchEvent(new PopStateEvent('popstate'));

    expect(onBack).toHaveBeenCalledTimes(1);
    expect(isModalHistoryActive('test:edit-template')).toBe(false);
  });

  it('dismisses nested modals in LIFO order on consecutive back presses', () => {
    const closeParent = vi.fn();
    const closeChild = vi.fn();

    pushModalHistory('test:order-detail', closeParent);
    pushModalHistory('test:cancel-order', closeChild);

    window.dispatchEvent(new PopStateEvent('popstate'));
    expect(closeChild).toHaveBeenCalledTimes(1);
    expect(closeParent).not.toHaveBeenCalled();
    expect(isModalHistoryActive('test:order-detail')).toBe(true);

    window.dispatchEvent(new PopStateEvent('popstate'));
    expect(closeParent).toHaveBeenCalledTimes(1);
    expect(isModalHistoryActive()).toBe(false);
  });

  it('calls history.back() on UI close and ignores the resulting synthetic popstate', () => {
    const backSpy = vi.spyOn(window.history, 'back').mockImplementation(() => {
      window.dispatchEvent(new PopStateEvent('popstate'));
    });
    const onBack = vi.fn();

    pushModalHistory('test:product-modal', onBack);
    popModalHistory('test:product-modal');

    expect(backSpy).toHaveBeenCalledTimes(1);
    expect(onBack).not.toHaveBeenCalled();
    expect(isModalHistoryActive('test:product-modal')).toBe(false);
  });
});

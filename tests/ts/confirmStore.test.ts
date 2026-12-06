import { describe, expect, it } from 'vitest';
import { createConfirmStore } from '../../resources/ts/shared/confirmStore.js';

describe('createConfirmStore', () => {
  it('initializes closed with sensible defaults', () => {
    const store = createConfirmStore();

    expect(store.open).toBe(false);
    expect(store.title).toBe('');
    expect(store.message).toBe('');
    expect(store.confirmLabel).toBe('Confirm');
    expect(store.cancelLabel).toBe('Cancel');
    expect(store.variant).toBe('primary');
  });

  it('opens with provided options and resolves true on accept()', async () => {
    const store = createConfirmStore();

    const promise = store.ask({
      title: 'Decline Order ORD-1001?',
      message: 'Reserved stock will be restored.',
      confirmLabel: 'Decline Order',
      cancelLabel: 'Keep Order',
      variant: 'danger',
    });

    expect(store.open).toBe(true);
    expect(store.title).toBe('Decline Order ORD-1001?');
    expect(store.message).toBe('Reserved stock will be restored.');
    expect(store.confirmLabel).toBe('Decline Order');
    expect(store.cancelLabel).toBe('Keep Order');
    expect(store.variant).toBe('danger');

    store.accept();

    expect(store.open).toBe(false);
    await expect(promise).resolves.toBe(true);
  });

  it('resolves false on cancel() and applies default labels and primary variant', async () => {
    const store = createConfirmStore();

    const promise = store.ask({
      title: 'Confirm Action',
      message: 'Proceed with this operation?',
    });

    expect(store.open).toBe(true);
    expect(store.confirmLabel).toBe('Confirm');
    expect(store.cancelLabel).toBe('Cancel');
    expect(store.variant).toBe('primary');

    store.cancel();

    expect(store.open).toBe(false);
    await expect(promise).resolves.toBe(false);
  });

  it('safely resolves a previous pending dialog to false when ask() is called again', async () => {
    const store = createConfirmStore();

    const first = store.ask({
      title: 'First Dialog',
      message: 'First message',
      variant: 'warning',
    });
    const second = store.ask({
      title: 'Second Dialog',
      message: 'Second message',
      variant: 'danger',
    });

    await expect(first).resolves.toBe(false);
    expect(store.open).toBe(true);
    expect(store.title).toBe('Second Dialog');
    expect(store.variant).toBe('danger');

    store.accept();
    await expect(second).resolves.toBe(true);
    expect(store.open).toBe(false);
  });
});

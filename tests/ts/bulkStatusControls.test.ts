import { describe, expect, it } from 'vitest';
import {
  canBulkTransitionOrder,
  computeBulkStatusContext,
} from '../../resources/ts/shared/bulkStatusControls.js';

describe('bulkStatusControls', () => {
  it('returns empty context when no orders are selected', () => {
    const ctx = computeBulkStatusContext([]);
    expect(ctx.selectedCount).toBe(0);
    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions).toEqual([]);
    expect(ctx.hint).toBe('');
  });

  it('shows only Mark Received when all selected orders are pending', () => {
    const ctx = computeBulkStatusContext([
      { id: 1, status: 'pending' },
      { id: 2, status: 'pending' },
    ]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['received']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Received']);
    expect(ctx.actions[0]?.eligibleOrderIds).toEqual([1, 2]);
  });

  it('shows only Mark Picking when all selected orders are received', () => {
    const ctx = computeBulkStatusContext([
      { id: 10, status: 'received' },
      { id: 11, status: 'received' },
    ]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['in_progress']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Picking']);
  });

  it('shows only Mark Shipping when all selected orders are in_progress (Picking)', () => {
    const ctx = computeBulkStatusContext([{ id: 20, status: 'in_progress' }]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['shipping']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Shipping']);
  });

  it('shows only Mark Delivered when all selected orders are shipping', () => {
    const ctx = computeBulkStatusContext([{ id: 25, status: 'shipping' }]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['delivered']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Delivered']);
  });

  it('annotates exact single-step eligible counts for mixed pending + received + picking + shipping selections', () => {
    const ctx = computeBulkStatusContext([
      { id: 1, status: 'pending' },
      { id: 2, status: 'received' },
      { id: 3, status: 'received' },
      { id: 4, status: 'in_progress' },
      { id: 5, status: 'shipping' },
    ]);

    expect(ctx.isMixed).toBe(true);
    expect(ctx.allTerminal).toBe(false);
    expect(
      ctx.actions.map((a) => ({
        status: a.status,
        label: a.label,
        eligible: a.eligibleCount,
        skipped: a.skippedCount,
      }))
    ).toEqual([
      { status: 'received', label: 'Mark Received (1)', eligible: 1, skipped: 4 },
      { status: 'in_progress', label: 'Mark Picking (2)', eligible: 2, skipped: 3 },
      { status: 'shipping', label: 'Mark Shipping (1)', eligible: 1, skipped: 4 },
      { status: 'delivered', label: 'Mark Delivered (1)', eligible: 1, skipped: 4 },
    ]);
    expect(ctx.actions[0]?.eligibleOrderIds).toEqual([1]);
    expect(ctx.actions[1]?.eligibleOrderIds).toEqual([2, 3]);
    expect(ctx.actions[2]?.eligibleOrderIds).toEqual([4]);
    expect(ctx.actions[3]?.eligibleOrderIds).toEqual([5]);
  });

  it('omits Mark Received and Mark Delivered when mixed selection contains only received and in_progress orders', () => {
    const ctx = computeBulkStatusContext([
      { id: 2, status: 'received' },
      { id: 3, status: 'in_progress' },
      { id: 4, status: 'in_progress' },
    ]);

    expect(ctx.isMixed).toBe(true);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Picking (1)', 'Mark Shipping (2)']);
  });

  it('rejects skipping stages in canBulkTransitionOrder', () => {
    expect(canBulkTransitionOrder('pending', 'in_progress')).toBe(false);
    expect(canBulkTransitionOrder('pending', 'shipping')).toBe(false);
    expect(canBulkTransitionOrder('pending', 'delivered')).toBe(false);
    expect(canBulkTransitionOrder('received', 'shipping')).toBe(false);
    expect(canBulkTransitionOrder('received', 'delivered')).toBe(false);
    expect(canBulkTransitionOrder('in_progress', 'delivered')).toBe(false);
  });

  it('defensively returns no actions and a clear hint if only terminal statuses are passed', () => {
    const ctx = computeBulkStatusContext([
      { id: 30, status: 'delivered' },
      { id: 31, status: 'declined' },
      { id: 32, status: 'cancelled' },
    ]);

    expect(ctx.allTerminal).toBe(true);
    expect(ctx.actions).toEqual([]);
    expect(ctx.hint).not.toBe('');
    expect(canBulkTransitionOrder('delivered', 'delivered')).toBe(false);
    expect(canBulkTransitionOrder('cancelled', 'received')).toBe(false);
  });
});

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

  it('shows Received, In Progress, and Delivered without counts when all selected orders are pending', () => {
    const ctx = computeBulkStatusContext([
      { id: 1, status: 'pending' },
      { id: 2, status: 'pending' },
    ]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['received', 'in_progress', 'delivered']);
    expect(ctx.actions.map((a) => a.label)).toEqual([
      'Mark Received',
      'Mark In Progress',
      'Mark Delivered',
    ]);
    expect(ctx.actions[0]?.eligibleOrderIds).toEqual([1, 2]);
  });

  it('shows only In Progress and Delivered when all selected orders are received', () => {
    const ctx = computeBulkStatusContext([
      { id: 10, status: 'received' },
      { id: 11, status: 'received' },
    ]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['in_progress', 'delivered']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark In Progress', 'Mark Delivered']);
  });

  it('shows only Delivered when all selected orders are in_progress', () => {
    const ctx = computeBulkStatusContext([{ id: 20, status: 'in_progress' }]);

    expect(ctx.isMixed).toBe(false);
    expect(ctx.allTerminal).toBe(false);
    expect(ctx.actions.map((a) => a.status)).toEqual(['delivered']);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark Delivered']);
  });

  it('annotates exact eligible counts for mixed pending + received + in_progress selections', () => {
    const ctx = computeBulkStatusContext([
      { id: 1, status: 'pending' },
      { id: 2, status: 'received' },
      { id: 3, status: 'received' },
      { id: 4, status: 'in_progress' },
      { id: 5, status: 'in_progress' },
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
      { status: 'in_progress', label: 'Mark In Progress (3)', eligible: 3, skipped: 2 },
      { status: 'delivered', label: 'Mark Delivered (5)', eligible: 5, skipped: 0 },
    ]);
    expect(ctx.actions[0]?.eligibleOrderIds).toEqual([1]);
    expect(ctx.actions[1]?.eligibleOrderIds).toEqual([1, 2, 3]);
    expect(ctx.actions[2]?.eligibleOrderIds).toEqual([1, 2, 3, 4, 5]);
  });

  it('omits Mark Received when mixed selection contains only received and in_progress orders', () => {
    const ctx = computeBulkStatusContext([
      { id: 2, status: 'received' },
      { id: 3, status: 'in_progress' },
      { id: 4, status: 'in_progress' },
    ]);

    expect(ctx.isMixed).toBe(true);
    expect(ctx.actions.map((a) => a.label)).toEqual(['Mark In Progress (1)', 'Mark Delivered (3)']);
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

import { describe, expect, it } from 'vitest';
import {
  buildOrderProgress,
  canDownloadPackingSlip,
  getDeliveryUrgency,
  getDeliveryUrgencyBadgeClass,
  getDeliveryUrgencyLabel,
  getLocalTodayDateString,
} from '../../resources/ts/shared/orderProgress.js';
import type { Order } from '../../resources/ts/types/index.js';

function makeOrder(overrides: Partial<Order> = {}): Order {
  return {
    id: 101,
    order_number: 'ORD-20261129-1001',
    user_id: 7,
    status: 'pending',
    total_amount: 250,
    notes: null,
    po_number: 'PO-2026-42',
    requested_delivery_date: '2026-12-02',
    ordered_at: '2026-11-29 08:00:00',
    received_at: null,
    delivered_at: null,
    cancelled_at: null,
    status_history: [
      {
        id: 1,
        old_status: null,
        new_status: 'pending',
        note: 'Order placed by customer.',
        changed_at: '2026-11-29 08:00:00',
        changed_by_name: 'Buyer',
        changed_by_role: 'company',
      },
    ],
    ...overrides,
  };
}

describe('orderProgress helpers', () => {
  it('formats local date as YYYY-MM-DD', () => {
    const sample = new Date(2026, 10, 5, 14, 30, 0);
    expect(getLocalTodayDateString(sample)).toBe('2026-11-05');
  });

  it('marks pending as current and remaining steps as upcoming', () => {
    const progress = buildOrderProgress(makeOrder({ status: 'pending' }));
    expect(progress.terminalStatus).toBeNull();
    expect(progress.completedConnectors).toBe(0);
    expect(progress.steps.map((s) => s.state)).toEqual([
      'current',
      'upcoming',
      'upcoming',
      'upcoming',
      'upcoming',
    ]);
    expect(progress.steps.map((s) => s.label)).toEqual([
      'Pending',
      'Received',
      'Picking',
      'Shipping',
      'Delivered',
    ]);
    expect(progress.steps[0]?.timestamp).toBe('2026-11-29 08:00:00');
    expect(progress.steps[1]?.timestamp).toBeNull();
  });

  it('fills all 4 steps cleanly when delivered directly from pending without a skipped state', () => {
    const progress = buildOrderProgress(
      makeOrder({
        status: 'delivered',
        received_at: '2026-11-29 12:00:00',
        delivered_at: '2026-11-29 12:00:00',
        status_history: [
          {
            id: 1,
            old_status: null,
            new_status: 'pending',
            note: 'Order placed by customer.',
            changed_at: '2026-11-29 08:00:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
          {
            id: 2,
            old_status: 'pending',
            new_status: 'delivered',
            note: 'Delivered directly.',
            changed_at: '2026-11-29 12:00:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
        ],
      })
    );

    expect(progress.terminalStatus).toBeNull();
    expect(progress.completedConnectors).toBe(4);
    expect(progress.steps.map((s) => s.state)).toEqual([
      'completed',
      'completed',
      'completed',
      'completed',
      'completed',
    ]);
    expect(progress.steps[2]?.timestamp).toBeNull();
    expect(progress.steps[3]?.timestamp).toBeNull();
    expect(progress.steps[4]?.timestamp).toBe('2026-11-29 12:00:00');
  });

  it('populates in_progress timestamp from status_history', () => {
    const progress = buildOrderProgress(
      makeOrder({
        status: 'in_progress',
        received_at: '2026-11-29 09:00:00',
        status_history: [
          {
            id: 1,
            old_status: null,
            new_status: 'pending',
            note: null,
            changed_at: '2026-11-29 08:00:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
          {
            id: 2,
            old_status: 'pending',
            new_status: 'received',
            note: null,
            changed_at: '2026-11-29 09:00:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
          {
            id: 3,
            old_status: 'received',
            new_status: 'in_progress',
            note: 'Packing crate.',
            changed_at: '2026-11-29 10:15:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
        ],
      })
    );

    expect(progress.completedConnectors).toBe(2);
    expect(progress.steps.map((s) => s.state)).toEqual([
      'completed',
      'completed',
      'current',
      'upcoming',
      'upcoming',
    ]);
    expect(progress.steps[2]?.timestamp).toBe('2026-11-29 10:15:00');
  });

  it('populates shipping timestamp from status_history', () => {
    const progress = buildOrderProgress(
      makeOrder({
        status: 'shipping',
        received_at: '2026-11-29 09:00:00',
        status_history: [
          {
            id: 1,
            old_status: null,
            new_status: 'pending',
            note: null,
            changed_at: '2026-11-29 08:00:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
          {
            id: 2,
            old_status: 'pending',
            new_status: 'received',
            note: null,
            changed_at: '2026-11-29 09:00:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
          {
            id: 3,
            old_status: 'received',
            new_status: 'in_progress',
            note: 'Picking crate.',
            changed_at: '2026-11-29 10:15:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
          {
            id: 4,
            old_status: 'in_progress',
            new_status: 'shipping',
            note: 'Loaded on van.',
            changed_at: '2026-11-29 11:00:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
        ],
      })
    );

    expect(progress.completedConnectors).toBe(3);
    expect(progress.steps.map((s) => s.state)).toEqual([
      'completed',
      'completed',
      'completed',
      'current',
      'upcoming',
    ]);
    expect(progress.steps[3]?.timestamp).toBe('2026-11-29 11:00:00');
  });

  it('captures terminal metadata for cancelled and declined orders', () => {
    const cancelled = buildOrderProgress(
      makeOrder({
        status: 'cancelled',
        cancelled_at: '2026-11-29 08:30:00',
        status_history: [
          {
            id: 1,
            old_status: null,
            new_status: 'pending',
            note: null,
            changed_at: '2026-11-29 08:00:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
          {
            id: 2,
            old_status: 'pending',
            new_status: 'cancelled',
            note: 'Duplicate order',
            changed_at: '2026-11-29 08:30:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
        ],
      })
    );

    expect(cancelled.terminalStatus).toBe('cancelled');
    expect(cancelled.terminalLabel).toBe('Order Cancelled');
    expect(cancelled.terminalTimestamp).toBe('2026-11-29 08:30:00');
    expect(cancelled.terminalNote).toBe('Duplicate order');
    expect(cancelled.steps.map((s) => s.state)).toEqual([
      'completed',
      'upcoming',
      'upcoming',
      'upcoming',
      'upcoming',
    ]);

    const declined = buildOrderProgress(
      makeOrder({
        status: 'declined',
        received_at: '2026-11-29 09:00:00',
        status_history: [
          {
            id: 1,
            old_status: null,
            new_status: 'pending',
            note: null,
            changed_at: '2026-11-29 08:00:00',
            changed_by_name: 'Buyer',
            changed_by_role: 'company',
          },
          {
            id: 2,
            old_status: 'pending',
            new_status: 'received',
            note: null,
            changed_at: '2026-11-29 09:00:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
          {
            id: 3,
            old_status: 'received',
            new_status: 'declined',
            note: 'Out of stock on farm.',
            changed_at: '2026-11-29 09:45:00',
            changed_by_name: 'Supplier',
            changed_by_role: 'supplier',
          },
        ],
      })
    );

    expect(declined.terminalStatus).toBe('declined');
    expect(declined.terminalLabel).toBe('Order Declined');
    expect(declined.terminalTimestamp).toBe('2026-11-29 09:45:00');
    expect(declined.terminalNote).toBe('Out of stock on farm.');
    expect(declined.steps.map((s) => s.state)).toEqual([
      'completed',
      'completed',
      'upcoming',
      'upcoming',
      'upcoming',
    ]);
  });

  it('classifies delivery urgency for open orders and ignores final-stage orders', () => {
    const today = '2026-12-06';

    expect(
      getDeliveryUrgency(
        makeOrder({ status: 'pending', requested_delivery_date: '2026-12-05' }),
        today
      )
    ).toBe('overdue');
    expect(
      getDeliveryUrgency(
        makeOrder({ status: 'received', requested_delivery_date: '2026-12-06' }),
        today
      )
    ).toBe('today');
    expect(
      getDeliveryUrgency(
        makeOrder({ status: 'in_progress', requested_delivery_date: '2026-12-07' }),
        today
      )
    ).toBe('tomorrow');
    expect(
      getDeliveryUrgency(
        makeOrder({ status: 'pending', requested_delivery_date: '2026-12-08' }),
        today
      )
    ).toBeNull();
    expect(
      getDeliveryUrgency(makeOrder({ status: 'pending', requested_delivery_date: null }), today)
    ).toBeNull();

    // Final-stage orders never show urgency badges even if date is in the past
    for (const status of ['delivered', 'declined', 'cancelled'] as const) {
      expect(
        getDeliveryUrgency(makeOrder({ status, requested_delivery_date: '2026-12-01' }), today)
      ).toBeNull();
    }

    expect(getDeliveryUrgencyLabel('overdue')).toBe('Overdue');
    expect(getDeliveryUrgencyLabel('today')).toBe('Due Today');
    expect(getDeliveryUrgencyLabel('tomorrow')).toBe('Due Tomorrow');
    expect(getDeliveryUrgencyLabel(null)).toBe('');
    expect(getDeliveryUrgencyBadgeClass('overdue')).toContain('bg-red-100');
    expect(getDeliveryUrgencyBadgeClass('today')).toContain('bg-amber-100');
    expect(getDeliveryUrgencyBadgeClass('tomorrow')).toContain('bg-sky-100');
    expect(getDeliveryUrgencyBadgeClass(null)).toBe('');
  });

  it('allows packing slip download strictly for pending, received, in_progress, and shipping orders', () => {
    expect(canDownloadPackingSlip(makeOrder({ status: 'pending' }))).toBe(true);
    expect(canDownloadPackingSlip(makeOrder({ status: 'received' }))).toBe(true);
    expect(canDownloadPackingSlip(makeOrder({ status: 'in_progress' }))).toBe(true);
    expect(canDownloadPackingSlip(makeOrder({ status: 'shipping' }))).toBe(true);

    expect(canDownloadPackingSlip(makeOrder({ status: 'delivered' }))).toBe(false);
    expect(canDownloadPackingSlip(makeOrder({ status: 'declined' }))).toBe(false);
    expect(canDownloadPackingSlip(makeOrder({ status: 'cancelled' }))).toBe(false);
    expect(canDownloadPackingSlip(null)).toBe(false);
    expect(canDownloadPackingSlip(undefined)).toBe(false);
  });
});

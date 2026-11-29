import type {
  Order,
  OrderProgressStep,
  OrderProgressSummary,
  OrderStatusHistoryEntry,
} from '../types/index.js';

const LINEAR_STEPS: ReadonlyArray<{
  key: OrderProgressStep['key'];
  label: string;
}> = [
  { key: 'pending', label: 'Pending' },
  { key: 'received', label: 'Received' },
  { key: 'in_progress', label: 'In Progress' },
  { key: 'delivered', label: 'Delivered' },
];

/**
 * Returns the local calendar date in YYYY-MM-DD format for `<input type="date" min="...">`.
 */
export function getLocalTodayDateString(now: Date = new Date()): string {
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function findHistoryEntry(
  history: OrderStatusHistoryEntry[],
  status: OrderStatusHistoryEntry['new_status']
): OrderStatusHistoryEntry | null {
  for (let i = history.length - 1; i >= 0; i -= 1) {
    const entry = history[i];
    if (entry && entry.new_status === status) {
      return entry;
    }
  }
  return null;
}

/**
 * Builds the 4-step fulfillment progress model for an order.
 *
 * - For linear statuses (`pending` -> `received` -> `in_progress` -> `delivered`),
 *   all milestones up to the active stage are filled cleanly (no "skipped" gap state).
 * - For terminal statuses (`declined` / `cancelled`), milestones reached before
 *   termination stay completed and a terminal banner carries the exact timestamp/note.
 */
export function buildOrderProgress(order: Order): OrderProgressSummary {
  const history = order.status_history ?? [];

  const receivedHistory = findHistoryEntry(history, 'received');
  const inProgressHistory = findHistoryEntry(history, 'in_progress');
  const deliveredHistory = findHistoryEntry(history, 'delivered');

  const timestamps: Record<OrderProgressStep['key'], string | null> = {
    pending: order.ordered_at || null,
    received: order.received_at ?? receivedHistory?.changed_at ?? null,
    in_progress: inProgressHistory?.changed_at ?? null,
    delivered: order.delivered_at ?? deliveredHistory?.changed_at ?? null,
  };

  if (order.status === 'declined' || order.status === 'cancelled') {
    const terminalEntry = findHistoryEntry(history, order.status);
    const terminalTimestamp =
      order.status === 'cancelled'
        ? (order.cancelled_at ?? terminalEntry?.changed_at ?? null)
        : (terminalEntry?.changed_at ?? null);

    let lastReachedIndex = 0;
    if (timestamps.in_progress !== null) {
      lastReachedIndex = 2;
    } else if (timestamps.received !== null) {
      lastReachedIndex = 1;
    }

    const steps: OrderProgressStep[] = LINEAR_STEPS.map((step, index) => ({
      key: step.key,
      label: step.label,
      state: index <= lastReachedIndex ? 'completed' : 'upcoming',
      timestamp: index <= lastReachedIndex ? timestamps[step.key] : null,
    }));

    return {
      steps,
      completedConnectors: lastReachedIndex,
      terminalStatus: order.status,
      terminalLabel: order.status === 'declined' ? 'Order Declined' : 'Order Cancelled',
      terminalTimestamp,
      terminalNote: terminalEntry?.note ?? null,
    };
  }

  const activeIndex = LINEAR_STEPS.findIndex((step) => step.key === order.status);
  const resolvedIndex = activeIndex >= 0 ? activeIndex : 0;

  const steps: OrderProgressStep[] = LINEAR_STEPS.map((step, index) => {
    let state: OrderProgressStep['state'];
    if (order.status === 'delivered') {
      state = 'completed';
    } else if (index < resolvedIndex) {
      state = 'completed';
    } else if (index === resolvedIndex) {
      state = 'current';
    } else {
      state = 'upcoming';
    }

    return {
      key: step.key,
      label: step.label,
      state,
      timestamp: index <= resolvedIndex ? timestamps[step.key] : null,
    };
  });

  return {
    steps,
    completedConnectors: resolvedIndex,
    terminalStatus: null,
    terminalLabel: null,
    terminalTimestamp: null,
    terminalNote: null,
  };
}

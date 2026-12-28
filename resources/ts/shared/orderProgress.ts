import type {
  DeliveryUrgency,
  Order,
  OrderProgressStep,
  OrderProgressSummary,
  OrderStatusHistoryEntry,
} from '../types/index.js';

const OPEN_FULFILLMENT_STATUSES: ReadonlySet<Order['status']> = new Set([
  'pending',
  'received',
  'in_progress',
  'shipping',
]);

const LINEAR_STEPS: ReadonlyArray<{
  key: OrderProgressStep['key'];
  label: string;
}> = [
  { key: 'pending', label: 'Pending' },
  { key: 'received', label: 'Received' },
  { key: 'in_progress', label: 'Picking' },
  { key: 'shipping', label: 'Shipping' },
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
 * Builds the 5-step fulfillment progress model for an order.
 *
 * - For linear statuses (`pending` -> `received` -> `in_progress` [Picking] -> `shipping` -> `delivered`),
 *   all milestones up to the active stage are filled cleanly (no "skipped" gap state).
 * - For terminal statuses (`declined` / `cancelled`), milestones reached before
 *   termination stay completed and a terminal banner carries the exact timestamp/note.
 */
export function buildOrderProgress(order: Order): OrderProgressSummary {
  const history = order.status_history ?? [];

  const receivedHistory = findHistoryEntry(history, 'received');
  const inProgressHistory = findHistoryEntry(history, 'in_progress');
  const shippingHistory = findHistoryEntry(history, 'shipping');
  const deliveredHistory = findHistoryEntry(history, 'delivered');

  const timestamps: Record<OrderProgressStep['key'], string | null> = {
    pending: order.ordered_at || null,
    received: order.received_at ?? receivedHistory?.changed_at ?? null,
    in_progress: inProgressHistory?.changed_at ?? null,
    shipping: shippingHistory?.changed_at ?? null,
    delivered: order.delivered_at ?? deliveredHistory?.changed_at ?? null,
  };

  if (order.status === 'declined' || order.status === 'cancelled') {
    const terminalEntry = findHistoryEntry(history, order.status);
    const terminalTimestamp =
      order.status === 'cancelled'
        ? (order.cancelled_at ?? terminalEntry?.changed_at ?? null)
        : (terminalEntry?.changed_at ?? null);

    let lastReachedIndex = 0;
    if (timestamps.shipping !== null) {
      lastReachedIndex = 3;
    } else if (timestamps.in_progress !== null) {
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

/**
 * Packing slips are only available for active fulfillment stages
 * (`pending`, `received`, `in_progress`). Final-stage orders
 * (`delivered`, `declined`, `cancelled`) do not expose packing slips.
 */
export function canDownloadPackingSlip(order: Pick<Order, 'status'> | null | undefined): boolean {
  if (!order) {
    return false;
  }
  return OPEN_FULFILLMENT_STATUSES.has(order.status);
}

function parseYmdToUtcMs(ymd: string): number | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd.trim());
  if (!match) {
    return null;
  }
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  const date = new Date(Date.UTC(year, month - 1, day));
  if (
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() !== month - 1 ||
    date.getUTCDate() !== day
  ) {
    return null;
  }
  return date.getTime();
}

/**
 * Classifies delivery urgency for open orders (`pending`, `received`, `in_progress`)
 * that have a valid `requested_delivery_date` (`YYYY-MM-DD`).
 */
export function getDeliveryUrgency(
  order: Pick<Order, 'status' | 'requested_delivery_date'> | null | undefined,
  todayYmd?: string
): DeliveryUrgency | null {
  if (!order || !OPEN_FULFILLMENT_STATUSES.has(order.status)) {
    return null;
  }

  const requestedDate = order.requested_delivery_date?.trim() ?? '';
  if (!requestedDate) {
    return null;
  }

  const deliveryMs = parseYmdToUtcMs(requestedDate);
  const todayMs = parseYmdToUtcMs(todayYmd ?? getLocalTodayDateString());
  if (deliveryMs === null || todayMs === null) {
    return null;
  }

  const diffDays = Math.round((deliveryMs - todayMs) / 86_400_000);
  if (diffDays < 0) {
    return 'overdue';
  }
  if (diffDays === 0) {
    return 'today';
  }
  if (diffDays === 1) {
    return 'tomorrow';
  }
  return null;
}

export function getDeliveryUrgencyLabel(urgency: DeliveryUrgency | null): string {
  switch (urgency) {
    case 'overdue':
      return 'Overdue';
    case 'today':
      return 'Due Today';
    case 'tomorrow':
      return 'Due Tomorrow';
    default:
      return '';
  }
}

export function getDeliveryUrgencyBadgeClass(urgency: DeliveryUrgency | null): string {
  switch (urgency) {
    case 'overdue':
      return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-900';
    case 'today':
      return 'bg-amber-100 text-amber-900 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-900';
    case 'tomorrow':
      return 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-900';
    default:
      return '';
  }
}

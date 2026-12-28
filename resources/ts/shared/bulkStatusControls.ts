import type { OrderStatus } from '../types/index.js';

export type BulkTargetStatus = 'received' | 'in_progress' | 'shipping' | 'delivered';

export interface BulkOrderSummary {
  id: number;
  status: OrderStatus;
}

export interface BulkStatusAction {
  status: BulkTargetStatus;
  baseLabel: string;
  label: string;
  statusLabel: string;
  eligibleCount: number;
  skippedCount: number;
  eligibleOrderIds: number[];
  buttonClass: string;
}

export interface BulkStatusContext {
  selectedCount: number;
  distinctStatuses: OrderStatus[];
  isMixed: boolean;
  allTerminal: boolean;
  actions: BulkStatusAction[];
  hint: string;
}

const BULK_ALLOWED_TRANSITIONS: Record<OrderStatus, readonly BulkTargetStatus[]> = {
  pending: ['received'],
  received: ['in_progress'],
  in_progress: ['shipping'],
  shipping: ['delivered'],
  delivered: [],
  declined: [],
  cancelled: [],
};

const BULK_ACTION_DEFINITIONS: ReadonlyArray<{
  status: BulkTargetStatus;
  baseLabel: string;
  statusLabel: string;
  buttonClass: string;
}> = [
  {
    status: 'received',
    baseLabel: 'Mark Received',
    statusLabel: 'Received',
    buttonClass:
      'rounded-lg bg-amber-600 hover:bg-amber-500 text-white px-3 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50',
  },
  {
    status: 'in_progress',
    baseLabel: 'Mark Picking',
    statusLabel: 'Picking',
    buttonClass:
      'rounded-lg bg-blue-700 hover:bg-blue-600 text-white px-3 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50',
  },
  {
    status: 'shipping',
    baseLabel: 'Mark Shipping',
    statusLabel: 'Shipping',
    buttonClass:
      'rounded-lg bg-indigo-700 hover:bg-indigo-600 text-white px-3 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50',
  },
  {
    status: 'delivered',
    baseLabel: 'Mark Delivered',
    statusLabel: 'Delivered',
    buttonClass:
      'rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white px-3 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50',
  },
];

export function canBulkTransitionOrder(
  fromStatus: OrderStatus,
  targetStatus: BulkTargetStatus
): boolean {
  const allowed = BULK_ALLOWED_TRANSITIONS[fromStatus] ?? [];
  return allowed.includes(targetStatus);
}

/**
 * Computes the context-aware bulk status actions for the supplier Orders Queue
 * under strict single-step linear progression (`pending` -> `received` -> `in_progress` [Picking] -> `shipping` -> `delivered`).
 *
 * - Homogeneous `pending` -> Received
 * - Homogeneous `received` -> Picking
 * - Homogeneous `in_progress` -> Shipping
 * - Homogeneous `shipping` -> Delivered
 * - Mixed statuses -> only targets with >= 1 eligible order, annotated with exact eligible counts
 * - Defensive fallback: if only terminal rows are passed, returns no forward actions + a clear hint
 */
export function computeBulkStatusContext(
  selectedOrders: ReadonlyArray<BulkOrderSummary>
): BulkStatusContext {
  const selectedCount = selectedOrders.length;
  if (selectedCount === 0) {
    return {
      selectedCount: 0,
      distinctStatuses: [],
      isMixed: false,
      allTerminal: false,
      actions: [],
      hint: '',
    };
  }

  const distinctStatuses: OrderStatus[] = [];
  for (const order of selectedOrders) {
    if (!distinctStatuses.includes(order.status)) {
      distinctStatuses.push(order.status);
    }
  }

  const isMixed = distinctStatuses.length > 1;
  const actions: BulkStatusAction[] = [];

  for (const def of BULK_ACTION_DEFINITIONS) {
    const eligibleOrderIds: number[] = [];
    for (const order of selectedOrders) {
      if (canBulkTransitionOrder(order.status, def.status)) {
        eligibleOrderIds.push(order.id);
      }
    }

    if (eligibleOrderIds.length === 0) {
      continue;
    }

    const eligibleCount = eligibleOrderIds.length;
    const skippedCount = selectedCount - eligibleCount;
    const showCount = isMixed || skippedCount > 0;

    actions.push({
      status: def.status,
      baseLabel: def.baseLabel,
      label: showCount ? `${def.baseLabel} (${eligibleCount})` : def.baseLabel,
      statusLabel: def.statusLabel,
      eligibleCount,
      skippedCount,
      eligibleOrderIds,
      buttonClass: def.buttonClass,
    });
  }

  const allTerminal = actions.length === 0;
  const hint = allTerminal
    ? 'Selected orders are already completed or closed and cannot be moved forward.'
    : '';

  return {
    selectedCount,
    distinctStatuses,
    isMixed,
    allTerminal,
    actions,
    hint,
  };
}

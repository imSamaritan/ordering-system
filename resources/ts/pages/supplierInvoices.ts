import { apiRequest, formatCurrency, getBasePath } from '../shared/api.js';
import {
  DATE_PRESET_OPTIONS,
  computeDatePresetRange,
  detectActiveDatePreset,
  type DatePresetId,
  type DatePresetOption,
} from '../shared/datePresets.js';
import {
  createLiveSyncController,
  DEFAULT_POLL_INTERVAL_MS,
  fetchSyncEndpoint,
  formatSyncStatusTime,
  type LiveSyncController,
  type LiveSyncStatus,
  type SupplierSyncPayload,
} from '../shared/liveSync.js';
import { buildOrderProgress } from '../shared/orderProgress.js';
import { popModalHistory, pushModalHistory } from '../shared/modalHistory.js';
import { syncUrlQueryParam } from '../shared/viewState.js';
import type {
  Order,
  OrderItem,
  OrderProgressSummary,
  OrderSortDir,
  OrdersPagination,
  SupplierInvoiceTab,
  SupplierOrderSortBy,
  SupplierOrdersStatusCounts,
  SupplierOrdersSummary,
} from '../types/index.js';

interface SupplierOrdersPayload {
  orders: Order[];
  summary: SupplierOrdersSummary;
  status_counts: SupplierOrdersStatusCounts;
  pagination: OrdersPagination;
}

interface OrderDetailPayload {
  order: Order;
}

interface InvoiceTabOption {
  id: SupplierInvoiceTab;
  label: string;
}

const INVOICE_TABS: readonly InvoiceTabOption[] = [
  { id: 'delivered', label: 'Delivered' },
  { id: 'declined', label: 'Declined' },
  { id: 'cancelled', label: 'Cancelled' },
];

const EMPTY_SUMMARY: SupplierOrdersSummary = {
  count: 0,
  active_revenue: 0,
  delivered_revenue: 0,
  pending_count: 0,
  received_count: 0,
  in_progress_count: 0,
  shipping_count: 0,
  delivered_count: 0,
  declined_count: 0,
  cancelled_count: 0,
  overdue_count: 0,
  due_today_count: 0,
  due_tomorrow_count: 0,
  upcoming_7d_count: 0,
};

const EMPTY_STATUS_COUNTS: SupplierOrdersStatusCounts = {
  all: 0,
  pending: 0,
  received: 0,
  in_progress: 0,
  shipping: 0,
  delivered: 0,
  declined: 0,
  cancelled: 0,
};

const EMPTY_PAGINATION: OrdersPagination = {
  page: 1,
  per_page: 15,
  total: 0,
  total_pages: 0,
  paginated: true,
};

function normalizeInvoiceTab(tab: unknown): SupplierInvoiceTab {
  if (tab === 'declined' || tab === 'cancelled') {
    return tab;
  }
  return 'delivered';
}

function defaultSortForTab(tab: SupplierInvoiceTab): SupplierOrderSortBy {
  switch (tab) {
    case 'declined':
      return 'updated_at';
    case 'cancelled':
      return 'cancelled_at';
    default:
      return 'delivered_at';
  }
}

export interface SupplierInvoicesComponent {
  activeInvoiceTab: SupplierInvoiceTab;
  invoiceTabs: readonly InvoiceTabOption[];
  datePresetOptions: readonly DatePresetOption[];

  invoices: Order[];
  invoiceSummary: SupplierOrdersSummary;
  invoiceStatusCounts: SupplierOrdersStatusCounts;
  pagination: OrdersPagination;
  invoicesLoading: boolean;
  invoicesError: string;

  buyerSearch: string;
  orderNumber: string;
  poNumber: string;
  productSearch: string;
  dateFrom: string;
  dateTo: string;
  sortBy: SupplierOrderSortBy;
  sortDir: OrderSortDir;
  page: number;
  perPage: number;

  // Read-only Order Detail modal
  orderModalOpen: boolean;
  orderModalLoading: boolean;
  orderModalError: string;
  activeOrder: Order | null;

  // Live Sync state
  syncStatus: LiveSyncStatus;
  syncPaused: boolean;
  lastSyncedLabel: string;
  highlightedOrderIds: number[];

  init(): Promise<void>;
  destroy(): void;
  toggleLiveSync(): void;
  manualRefresh(): Promise<void>;
  isOrderHighlighted(orderId: number): boolean;

  selectInvoiceTab(tab: SupplierInvoiceTab): Promise<void>;
  loadInvoices(resetPage?: boolean, silent?: boolean): Promise<void>;
  applyDatePreset(preset: DatePresetId): Promise<void>;
  isDatePresetActive(preset: DatePresetId): boolean;
  clearFilters(): Promise<void>;
  toggleSort(column: SupplierOrderSortBy): Promise<void>;
  sortIndicator(column: SupplierOrderSortBy): string;
  goToPage(page: number): Promise<void>;
  pageStart(): number;
  pageEnd(): number;
  invoiceTabCount(tab: SupplierInvoiceTab): number;
  invoiceTabButtonClass(tab: SupplierInvoiceTab): string;
  activeTabLabel(): string;
  activeTabValueLabel(): string;
  activeTimestampLabel(): string;
  activeTimestampSortKey(): SupplierOrderSortBy;
  orderFinalizedAt(order: Order): string;
  averageInvoiceValue(): number;

  openOrderModal(orderId: number): Promise<void>;
  closeOrderModal(): void;
  downloadInvoicesCsv(detail: 'summary' | 'items'): void;
  downloadInvoicesPdf(): void;

  formatPrice(amount: number): string;
  formatQty(item: OrderItem): string;
  statusLabel(status: string): string;
  statusBadgeClass(status: string): string;
  readonly activeOrderProgress: OrderProgressSummary | null;
}

export function supplierInvoicesPage(
  initialTab: SupplierInvoiceTab = 'delivered'
): SupplierInvoicesComponent {
  let syncController: LiveSyncController | null = null;

  return {
    activeInvoiceTab: initialTab,
    invoiceTabs: INVOICE_TABS,
    datePresetOptions: DATE_PRESET_OPTIONS,

    invoices: [],
    invoiceSummary: { ...EMPTY_SUMMARY },
    invoiceStatusCounts: { ...EMPTY_STATUS_COUNTS },
    pagination: { ...EMPTY_PAGINATION },
    invoicesLoading: false,
    invoicesError: '',

    buyerSearch: '',
    orderNumber: '',
    poNumber: '',
    productSearch: '',
    dateFrom: '',
    dateTo: '',
    sortBy: defaultSortForTab(initialTab),
    sortDir: 'desc',
    page: 1,
    perPage: 15,

    orderModalOpen: false,
    orderModalLoading: false,
    orderModalError: '',
    activeOrder: null,

    syncStatus: 'idle',
    syncPaused: false,
    lastSyncedLabel: '',
    highlightedOrderIds: [],

    async init(): Promise<void> {
      const urlParams = new URLSearchParams(window.location.search);
      const tabFromUrl = urlParams.get('tab');
      if (tabFromUrl !== null) {
        this.activeInvoiceTab = normalizeInvoiceTab(tabFromUrl);
        this.sortBy = defaultSortForTab(this.activeInvoiceTab);
      }

      await this.loadInvoices(false);

      const deepLinkOrderRaw = urlParams.get('order');
      const deepLinkOrderId = deepLinkOrderRaw !== null ? Number(deepLinkOrderRaw) : 0;
      if (Number.isInteger(deepLinkOrderId) && deepLinkOrderId > 0) {
        syncUrlQueryParam('order', '', '');
        void this.openOrderModal(deepLinkOrderId);
      }

      const highlightOrder = (orderId: number): void => {
        if (!this.highlightedOrderIds.includes(orderId)) {
          this.highlightedOrderIds = [...this.highlightedOrderIds, orderId];
        }
        window.setTimeout(() => {
          this.highlightedOrderIds = this.highlightedOrderIds.filter((id) => id !== orderId);
        }, 4500);
      };

      syncController = createLiveSyncController<SupplierSyncPayload>({
        intervalMs: DEFAULT_POLL_INTERVAL_MS,
        fetchState: () => fetchSyncEndpoint<SupplierSyncPayload>('/supplier/sync'),
        onStatusChange: (status, lastSyncedAt) => {
          this.syncStatus = status;
          this.syncPaused = syncController?.isPaused() ?? false;
          if (lastSyncedAt) {
            this.lastSyncedLabel = formatSyncStatusTime(lastSyncedAt);
          }
        },
        onChange: async (next, prev) => {
          if (next.orders_version === prev.orders_version) {
            return;
          }

          await this.loadInvoices(false, true);

          if (
            next.latest_event &&
            (next.latest_event.new_status === 'delivered' ||
              next.latest_event.new_status === 'declined' ||
              next.latest_event.new_status === 'cancelled')
          ) {
            highlightOrder(next.latest_event.order_id);
          }
        },
      });

      syncController.start();
    },

    destroy(): void {
      syncController?.stop();
      syncController = null;
    },

    toggleLiveSync(): void {
      if (!syncController) {
        return;
      }
      if (syncController.isPaused()) {
        syncController.resume();
        this.syncPaused = false;
      } else {
        syncController.pause();
        this.syncPaused = true;
      }
    },

    async manualRefresh(): Promise<void> {
      const tasks: Array<Promise<void>> = [this.loadInvoices(false, true)];
      if (syncController) {
        tasks.push(syncController.checkNow());
      }
      await Promise.all(tasks);
    },

    isOrderHighlighted(orderId: number): boolean {
      return this.highlightedOrderIds.includes(orderId);
    },

    async selectInvoiceTab(tab: SupplierInvoiceTab): Promise<void> {
      if (this.activeInvoiceTab === tab) {
        return;
      }
      this.activeInvoiceTab = tab;
      this.sortBy = defaultSortForTab(tab);
      this.sortDir = 'desc';

      const base = getBasePath();
      const targetUrl = `${base}/supplier/orders/invoices?tab=${tab}`;
      const currentUrl = `${window.location.pathname}${window.location.search}`;
      if (currentUrl !== targetUrl) {
        window.history.replaceState(window.history.state, '', targetUrl);
      }

      await this.loadInvoices(true);
    },

    async loadInvoices(resetPage = false, silent = false): Promise<void> {
      if (resetPage) {
        this.page = 1;
      }

      if (!silent) {
        this.invoicesLoading = true;
        this.invoicesError = '';
      }

      const params = new URLSearchParams();
      params.set('scope', 'invoices');
      params.set('status', this.activeInvoiceTab);
      if (this.buyerSearch.trim() !== '') {
        params.set('buyer_search', this.buyerSearch.trim());
      }
      if (this.orderNumber.trim() !== '') {
        params.set('order_number', this.orderNumber.trim());
      }
      if (this.poNumber.trim() !== '') {
        params.set('po_number', this.poNumber.trim());
      }
      if (this.productSearch.trim() !== '') {
        params.set('product_search', this.productSearch.trim());
      }
      if (this.dateFrom.trim() !== '') {
        params.set('date_from', this.dateFrom.trim());
      }
      if (this.dateTo.trim() !== '') {
        params.set('date_to', this.dateTo.trim());
      }
      params.set('sort_by', this.sortBy);
      params.set('sort_dir', this.sortDir);
      params.set('page', String(this.page));
      params.set('per_page', String(this.perPage));

      try {
        const res = await apiRequest<SupplierOrdersPayload>(
          `/supplier/orders?${params.toString()}`
        );
        if (!res.success || !res.data) {
          if (!silent) {
            this.invoicesError = res.message ?? 'Unable to load order invoices.';
            this.invoices = [];
            this.invoiceSummary = { ...EMPTY_SUMMARY };
            this.invoiceStatusCounts = { ...EMPTY_STATUS_COUNTS };
            this.pagination = { ...EMPTY_PAGINATION };
          }
          return;
        }

        this.invoices = res.data.orders;
        this.invoiceSummary = res.data.summary;
        this.invoiceStatusCounts = res.data.status_counts;
        this.pagination = res.data.pagination;
        this.page = res.data.pagination.page;
        this.invoicesError = '';
      } catch {
        if (!silent) {
          this.invoicesError = 'Network error while loading order invoices.';
        }
      } finally {
        if (!silent) {
          this.invoicesLoading = false;
        }
      }
    },

    async applyDatePreset(preset: DatePresetId): Promise<void> {
      const range = computeDatePresetRange(preset);
      this.dateFrom = range.dateFrom;
      this.dateTo = range.dateTo;
      await this.loadInvoices(true);
    },

    isDatePresetActive(preset: DatePresetId): boolean {
      return detectActiveDatePreset(this.dateFrom, this.dateTo) === preset;
    },

    async clearFilters(): Promise<void> {
      this.buyerSearch = '';
      this.orderNumber = '';
      this.poNumber = '';
      this.productSearch = '';
      this.dateFrom = '';
      this.dateTo = '';
      this.sortBy = defaultSortForTab(this.activeInvoiceTab);
      this.sortDir = 'desc';
      await this.loadInvoices(true);
    },

    async toggleSort(column: SupplierOrderSortBy): Promise<void> {
      if (this.sortBy === column) {
        this.sortDir = this.sortDir === 'desc' ? 'asc' : 'desc';
      } else {
        this.sortBy = column;
        this.sortDir = 'desc';
      }
      await this.loadInvoices(true);
    },

    sortIndicator(column: SupplierOrderSortBy): string {
      if (this.sortBy !== column) {
        return '';
      }
      return this.sortDir === 'asc' ? '↑' : '↓';
    },

    async goToPage(page: number): Promise<void> {
      if (page < 1 || (this.pagination.total_pages > 0 && page > this.pagination.total_pages)) {
        return;
      }
      this.page = page;
      await this.loadInvoices(false);
    },

    pageStart(): number {
      if (this.pagination.total === 0) {
        return 0;
      }
      return (this.pagination.page - 1) * this.pagination.per_page + 1;
    },

    pageEnd(): number {
      return Math.min(this.pagination.page * this.pagination.per_page, this.pagination.total);
    },

    invoiceTabCount(tab: SupplierInvoiceTab): number {
      switch (tab) {
        case 'declined':
          return this.invoiceStatusCounts.declined;
        case 'cancelled':
          return this.invoiceStatusCounts.cancelled;
        default:
          return this.invoiceStatusCounts.delivered;
      }
    },

    invoiceTabButtonClass(tab: SupplierInvoiceTab): string {
      if (this.activeInvoiceTab !== tab) {
        return 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800';
      }
      switch (tab) {
        case 'declined':
          return 'bg-red-700 dark:bg-red-600 text-white border-red-700 dark:border-red-600';
        case 'cancelled':
          return 'bg-slate-700 dark:bg-slate-600 text-white border-slate-700 dark:border-slate-600';
        default:
          return 'bg-emerald-800 dark:bg-emerald-600 text-white border-emerald-800 dark:border-emerald-600';
      }
    },

    activeTabLabel(): string {
      switch (this.activeInvoiceTab) {
        case 'declined':
          return 'Declined';
        case 'cancelled':
          return 'Cancelled';
        default:
          return 'Delivered';
      }
    },

    activeTabValueLabel(): string {
      switch (this.activeInvoiceTab) {
        case 'declined':
          return 'Declined Value';
        case 'cancelled':
          return 'Cancelled Value';
        default:
          return 'Delivered Revenue';
      }
    },

    activeTimestampLabel(): string {
      switch (this.activeInvoiceTab) {
        case 'declined':
          return 'Declined';
        case 'cancelled':
          return 'Cancelled';
        default:
          return 'Delivered';
      }
    },

    activeTimestampSortKey(): SupplierOrderSortBy {
      return defaultSortForTab(this.activeInvoiceTab);
    },

    orderFinalizedAt(order: Order): string {
      if (order.status === 'delivered') {
        return order.delivered_at ?? order.updated_at ?? order.ordered_at;
      }
      if (order.status === 'cancelled') {
        return order.cancelled_at ?? order.updated_at ?? order.ordered_at;
      }
      return order.updated_at ?? order.ordered_at;
    },

    averageInvoiceValue(): number {
      if (this.invoiceSummary.count <= 0) {
        return 0;
      }
      return this.invoiceSummary.active_revenue / this.invoiceSummary.count;
    },

    async openOrderModal(orderId: number): Promise<void> {
      this.orderModalOpen = true;
      pushModalHistory('supplier:invoice-detail', () => {
        this.closeOrderModal();
      });
      this.orderModalLoading = true;
      this.orderModalError = '';
      this.activeOrder = null;

      try {
        const res = await apiRequest<OrderDetailPayload>(`/supplier/orders/${orderId}`);
        if (!res.success || !res.data?.order) {
          this.orderModalError = res.message ?? 'Unable to load invoice details.';
          return;
        }
        this.activeOrder = res.data.order;
      } catch {
        this.orderModalError = 'Network error while loading invoice details.';
      } finally {
        this.orderModalLoading = false;
      }
    },

    closeOrderModal(): void {
      this.orderModalOpen = false;
      popModalHistory('supplier:invoice-detail');
      this.activeOrder = null;
      this.orderModalError = '';
    },

    formatPrice(amount: number): string {
      return formatCurrency(amount);
    },

    formatQty(item: OrderItem): string {
      const unit = item.unit_name_snapshot || 'Unit';
      if (unit.toLowerCase() === 'kg') {
        return `${item.quantity.toFixed(1)} kg`;
      }
      return `${Math.round(item.quantity)} ${unit}`;
    },

    statusLabel(status: string): string {
      switch (status) {
        case 'delivered':
          return 'Delivered';
        case 'declined':
          return 'Declined';
        case 'cancelled':
          return 'Cancelled';
        case 'shipping':
          return 'Shipping';
        case 'in_progress':
          return 'Picking';
        case 'received':
          return 'Received';
        default:
          return 'Pending';
      }
    },

    statusBadgeClass(status: string): string {
      switch (status) {
        case 'delivered':
          return 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80';
        case 'declined':
          return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/70 dark:text-red-300 dark:border-red-800/80';
        case 'cancelled':
          return 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-800/80 dark:text-slate-300 dark:border-slate-700';
        case 'shipping':
          return 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/70 dark:text-indigo-300 dark:border-indigo-800/80';
        case 'in_progress':
          return 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-950/70 dark:text-blue-300 dark:border-blue-800/80';
        case 'received':
          return 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/70 dark:text-amber-300 dark:border-amber-800/80';
        default:
          return 'bg-stone-100 text-stone-700 border-stone-200 dark:bg-stone-800 dark:text-stone-300 dark:border-stone-700';
      }
    },

    get activeOrderProgress(): OrderProgressSummary | null {
      return this.activeOrder ? buildOrderProgress(this.activeOrder) : null;
    },

    downloadInvoicesCsv(detail: 'summary' | 'items'): void {
      const toast = window.Alpine.store('toast');
      if (this.dateFrom && this.dateTo && this.dateFrom > this.dateTo) {
        toast.push('Start date cannot be later than end date.', 'error');
        return;
      }

      const params = new URLSearchParams();
      params.set('detail', detail);
      params.set('scope', 'invoices');
      params.set('status', this.activeInvoiceTab);
      if (this.buyerSearch.trim() !== '') {
        params.set('buyer_search', this.buyerSearch.trim());
      }
      if (this.orderNumber.trim() !== '') {
        params.set('order_number', this.orderNumber.trim());
      }
      if (this.poNumber.trim() !== '') {
        params.set('po_number', this.poNumber.trim());
      }
      if (this.productSearch.trim() !== '') {
        params.set('product_search', this.productSearch.trim());
      }
      if (this.dateFrom !== '') {
        params.set('date_from', this.dateFrom);
      }
      if (this.dateTo !== '') {
        params.set('date_to', this.dateTo);
      }
      params.set('sort_by', this.sortBy);
      params.set('sort_dir', this.sortDir);

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/csv?${params.toString()}`);
    },

    downloadInvoicesPdf(): void {
      const toast = window.Alpine.store('toast');
      if (this.dateFrom && this.dateTo && this.dateFrom > this.dateTo) {
        toast.push('Start date cannot be later than end date.', 'error');
        return;
      }

      const params = new URLSearchParams();
      params.set('mode', 'statement');
      params.set('scope', 'invoices');
      params.set('status', this.activeInvoiceTab);
      if (this.buyerSearch.trim() !== '') {
        params.set('buyer_search', this.buyerSearch.trim());
      }
      if (this.orderNumber.trim() !== '') {
        params.set('order_number', this.orderNumber.trim());
      }
      if (this.poNumber.trim() !== '') {
        params.set('po_number', this.poNumber.trim());
      }
      if (this.productSearch.trim() !== '') {
        params.set('product_search', this.productSearch.trim());
      }
      if (this.dateFrom !== '') {
        params.set('date_from', this.dateFrom);
      }
      if (this.dateTo !== '') {
        params.set('date_to', this.dateTo);
      }
      params.set('sort_by', this.sortBy);
      params.set('sort_dir', this.sortDir);

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/pdf?${params.toString()}`);
    },
  };
}

document.addEventListener('alpine:init', () => {
  window.Alpine.data('supplierInvoicesPage', (tab?: unknown) =>
    supplierInvoicesPage(normalizeInvoiceTab(tab))
  );
});

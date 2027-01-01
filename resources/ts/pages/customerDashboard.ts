import { apiRequest, formatCurrency, getBasePath } from '../shared/api.js';
import {
  broadcastSyncSignal,
  createLiveSyncController,
  DEFAULT_POLL_INTERVAL_MS,
  fetchSyncEndpoint,
  formatSyncStatusTime,
  type CustomerSyncPayload,
  type LiveSyncController,
  type LiveSyncStatus,
} from '../shared/liveSync.js';
import {
  computeBarWidthPercent,
  computeDatePresetRange,
  DATE_PRESET_OPTIONS,
  detectActiveDatePreset,
  type DatePresetId,
  type DatePresetOption,
} from '../shared/datePresets.js';
import { buildOrderProgress, getLocalTodayDateString } from '../shared/orderProgress.js';
import { popModalHistory, pushModalHistory } from '../shared/modalHistory.js';
import {
  buildPaginationItems,
  CUSTOMER_PER_PAGE_OPTIONS,
  CUSTOMER_PER_PAGE_STORAGE_KEY,
  DEFAULT_CUSTOMER_PER_PAGE,
  loadSavedPerPage,
  savePerPage,
  type PaginationItem,
} from '../shared/pagination.js';
import {
  DECIMAL_STEP_OPTIONS,
  DEFAULT_DECIMAL_STEP,
  DEFAULT_INTEGER_STEP,
  formatStepLabel as formatQuantityStepLabel,
  stepToTenths,
} from '../shared/quantitySteps.js';
import {
  addOrIncrementTemplateItem,
  calculateTemplateEstimatedTotal,
  filterPickerProducts,
  findTemplateItemByProductId,
  setTemplateItemQuantity,
  setTemplateItemStep,
  type EditableTemplateItem,
} from '../shared/templateProductPicker.js';
import {
  CUSTOMER_ACTIVE_TAB_STORAGE_KEY,
  CUSTOMER_STATUS_FILTER_STORAGE_KEY,
  loadPersistedOption,
  savePersistedOption,
  syncUrlQueryParam,
  VALID_CUSTOMER_STATUS_FILTERS,
  VALID_CUSTOMER_TABS,
} from '../shared/viewState.js';
import type {
  AnalyticsTimeframe,
  AnalyticsTopProduct,
  CartItem,
  Category,
  CustomerAnalyticsPayload,
  CustomerOrdersSummary,
  CustomerOrderStatusCounts,
  Order,
  OrderItem,
  OrderProgressSummary,
  OrderSortBy,
  OrderSortDir,
  OrdersPagination,
  OrderTemplate,
  OrderTemplateItem,
  OrderTemplateLoadItem,
  OrderTemplateLoadPayload,
  Product,
  ReorderPreviewItem,
  ReorderPreviewPayload,
} from '../types/index.js';

interface CustomerOrdersPayload {
  orders: Order[];
  summary: CustomerOrdersSummary;
  status_counts?: CustomerOrderStatusCounts;
  pagination?: OrdersPagination;
}

interface StatusPillOption {
  id: string;
  label: string;
}

interface ActiveFilterChip {
  key: 'status' | 'date_range' | 'order_number' | 'po_number' | 'product_search';
  label: string;
}

interface CustomerOrderDetailPayload {
  order: Order;
}

interface CustomerOrderMutationPayload {
  message: string;
  order: Order;
}

interface TemplatesListPayload {
  templates: OrderTemplate[];
}

interface TemplateMutationPayload {
  message: string;
  template: OrderTemplate;
}

interface CatalogProductsPayload {
  products: Product[];
  count: number;
}

interface CatalogCategoriesPayload {
  categories: Category[];
}

const EMPTY_SUMMARY: CustomerOrdersSummary = {
  count: 0,
  total_spend: 0,
  delivered_count: 0,
  delivered_spend: 0,
  declined_count: 0,
  declined_total: 0,
  cancelled_count: 0,
  cancelled_total: 0,
  pending_count: 0,
  received_count: 0,
  in_progress_count: 0,
  shipping_count: 0,
};

const EMPTY_PAGINATION: OrdersPagination = {
  page: 1,
  per_page: DEFAULT_CUSTOMER_PER_PAGE,
  total: 0,
  total_pages: 0,
  paginated: true,
};

const EMPTY_STATUS_COUNTS: CustomerOrderStatusCounts = {
  all: 0,
  open: 0,
  pending: 0,
  received: 0,
  in_progress: 0,
  shipping: 0,
  delivered: 0,
  declined: 0,
  cancelled: 0,
};

const CUSTOMER_STATUS_PILLS: readonly StatusPillOption[] = [
  { id: 'all', label: 'All' },
  { id: 'open', label: 'Open' },
  { id: 'delivered', label: 'Delivered' },
  { id: 'declined', label: 'Declined' },
  { id: 'cancelled', label: 'Cancelled' },
];

export interface CustomerDashboardComponent {
  activeTab: 'orders' | 'templates' | 'insights' | 'email-reports' | 'profile';
  orders: Order[];
  summary: CustomerOrdersSummary;
  statusCounts: CustomerOrderStatusCounts;
  statusPills: readonly StatusPillOption[];
  perPageOptions: readonly number[];
  pagination: OrdersPagination;
  currentPage: number;
  perPage: number;
  selectedOrderIds: number[];
  loading: boolean;
  loadError: string;
  dateFrom: string;
  dateTo: string;
  orderNumberFilter: string;
  poNumberFilter: string;
  productSearchFilter: string;
  statusFilter: string;
  sortBy: OrderSortBy;
  sortDir: OrderSortDir;
  datePresets: readonly DatePresetOption[];
  analytics: CustomerAnalyticsPayload | null;
  analyticsTimeframe: AnalyticsTimeframe;
  analyticsLoading: boolean;
  analyticsError: string;
  detailModalOpen: boolean;
  detailLoading: boolean;
  detailError: string;
  detailModalStale: boolean;
  activeOrder: Order | null;
  syncStatus: LiveSyncStatus;
  syncPaused: boolean;
  lastSyncedLabel: string;
  highlightedOrderIds: number[];
  reorderingOrderId: number | null;
  reorderChoiceModalOpen: boolean;
  pendingReorderPreview: ReorderPreviewPayload | null;
  editingNotes: boolean;
  notesDraft: string;
  poNumberDraft: string;
  requestedDeliveryDateDraft: string;
  savingNotes: boolean;
  cancelModalOpen: boolean;
  cancelReason: string;
  cancellingOrder: boolean;
  templates: OrderTemplate[];
  templatesLoading: boolean;
  templatesError: string;
  loadingTemplateId: number | null;
  saveOrderTemplateModalOpen: boolean;
  saveOrderTemplateName: string;
  saveOrderTemplateNotes: string;
  savingOrderTemplate: boolean;
  saveOrderTemplateError: string;
  editTemplateModalOpen: boolean;
  templateModalMode: 'create' | 'edit';
  editingTemplateId: number | null;
  editTemplateName: string;
  editTemplateNotes: string;
  editTemplateItems: EditableTemplateItem[];
  savingTemplateEdit: boolean;
  editTemplateError: string;
  pickerOpen: boolean;
  pickerProducts: Product[];
  pickerCategories: Category[];
  pickerLoaded: boolean;
  pickerLoading: boolean;
  pickerError: string;
  pickerSearch: string;
  pickerCategory: string;
  deleteTemplateModalOpen: boolean;
  deletingTemplate: OrderTemplate | null;
  deletingTemplateBusy: boolean;
  init(): Promise<void>;
  destroy(): void;
  setTab(tab: 'orders' | 'templates' | 'insights' | 'email-reports' | 'profile'): void;
  toggleLiveSync(): void;
  manualRefresh(): Promise<void>;
  reloadActiveOrder(): Promise<void>;
  isOrderHighlighted(orderId: number): boolean;
  loadOrders(silent?: boolean): Promise<void>;
  loadTemplates(): Promise<void>;
  loadAnalytics(timeframe?: AnalyticsTimeframe): Promise<void>;
  setAnalyticsTimeframe(timeframe: AnalyticsTimeframe): Promise<void>;
  applyFilters(): Promise<void>;
  resetFilters(): Promise<void>;
  scheduleFilterSearch(): void;
  selectStatusFilter(status: string): Promise<void>;
  statusPillCount(statusId: string): number;
  statusPillClass(statusId: string): string;
  get activeFilterChips(): ActiveFilterChip[];
  clearFilterChip(key: ActiveFilterChip['key']): Promise<void>;
  applyDatePreset(preset: DatePresetId): Promise<void>;
  get activeDatePreset(): DatePresetId | null;
  toggleSort(column: OrderSortBy): Promise<void>;
  get mobileSortValue(): string;
  setMobileSort(value: string): Promise<void>;
  goToPage(page: number): Promise<void>;
  setPerPage(value: string | number): Promise<void>;
  get visiblePageItems(): PaginationItem[];
  get pageStartIndex(): number;
  get pageEndIndex(): number;
  get maxMonthlySpend(): number;
  monthlyBarWidth(amount: number): string;
  categoryBarWidth(sharePercent: number): string;
  addTopProductToCart(item: AnalyticsTopProduct): void;
  resolveProductImage(path: string | null): string;
  formatAnalyticsQty(item: AnalyticsTopProduct): string;
  isSelected(orderId: number): boolean;
  toggleSelection(orderId: number): void;
  get allSelected(): boolean;
  toggleSelectAll(): void;
  get selectedCount(): number;
  get selectedTotalSpend(): number;
  get activePipelineCount(): number;
  get editTemplateEstimatedTotal(): number;
  get minDeliveryDate(): string;
  get activeOrderProgress(): OrderProgressSummary | null;
  openOrderDetail(orderId: number): Promise<void>;
  closeOrderDetail(): void;
  startEditingNotes(): void;
  cancelEditingNotes(): void;
  saveOrderNotes(): Promise<void>;
  openCancelModal(): void;
  closeCancelModal(): void;
  confirmCancelOrder(): Promise<void>;
  openSaveOrderTemplateModal(): void;
  closeSaveOrderTemplateModal(): void;
  submitSaveOrderTemplate(): Promise<void>;
  openCreateTemplateModal(): void;
  openEditTemplateModal(template: OrderTemplate): void;
  closeEditTemplateModal(): void;
  loadPickerCatalog(force?: boolean): Promise<void>;
  togglePickerPanel(): void;
  get filteredPickerProducts(): Product[];
  getPickerItemInTemplate(productId: number): EditableTemplateItem | null;
  isProductInEditTemplate(productId: number): boolean;
  decimalStepOptions: readonly number[];
  formatStepLabel(step: number, unitName?: string): string;
  formatPickerItemQty(productId: number): string;
  formatPickerItemQtyValue(productId: number): string;
  addProductToEditTemplate(product: Product): void;
  setEditTemplateItemStep(productId: number, rawStep: string | number): void;
  commitEditTemplateItemQuantity(productId: number, event: Event): void;
  incrementEditTemplateItem(productId: number): void;
  decrementEditTemplateItem(productId: number): void;
  removeEditTemplateItem(productId: number): void;
  saveEditedTemplate(): Promise<void>;
  openDeleteTemplateModal(template: OrderTemplate): void;
  closeDeleteTemplateModal(): void;
  confirmDeleteTemplate(): Promise<void>;
  loadTemplateIntoCart(templateId: number): Promise<void>;
  formatTemplateItemQty(
    item: Pick<OrderTemplateItem, 'quantity' | 'unit_name' | 'allow_decimal'>
  ): string;
  formatEditableItemQty(item: EditableTemplateItem): string;
  formatEditableQtyValue(item: EditableTemplateItem): string;
  reorderOrder(orderId: number): Promise<void>;
  confirmReorder(mode: 'merge' | 'replace'): void;
  cancelReorderChoice(): void;
  applyReorder(preview: ReorderPreviewPayload, mode: 'merge' | 'replace'): void;
  statementPdfUrl(mode: 'statement' | 'selected' | 'single', singleOrderId?: number): string;
  statementCsvUrl(detail: 'summary' | 'items', scope: 'filtered' | 'selected'): string;
  formatPrice(amount: number): string;
  formatQty(item: OrderItem): string;
  statusLabel(status: string): string;
  statusBadgeClass(status: string): string;
}

export function customerDashboardPage(): CustomerDashboardComponent {
  let syncController: LiveSyncController | null = null;
  let suppressSyncToastUntil = 0;
  let searchDebounceTimer: number | null = null;

  const suppressOwnSyncToast = (): void => {
    suppressSyncToastUntil = Date.now() + 2500;
  };

  const clearSearchDebounce = (): void => {
    if (searchDebounceTimer !== null) {
      window.clearTimeout(searchDebounceTimer);
      searchDebounceTimer = null;
    }
  };

  const initialPerPage = loadSavedPerPage(
    CUSTOMER_PER_PAGE_STORAGE_KEY,
    CUSTOMER_PER_PAGE_OPTIONS,
    DEFAULT_CUSTOMER_PER_PAGE
  );

  const initialTab = loadPersistedOption(
    CUSTOMER_ACTIVE_TAB_STORAGE_KEY,
    VALID_CUSTOMER_TABS,
    'orders',
    'tab'
  );

  const initialStatusFilter = loadPersistedOption(
    CUSTOMER_STATUS_FILTER_STORAGE_KEY,
    VALID_CUSTOMER_STATUS_FILTERS,
    'all',
    'status'
  );

  return {
    activeTab: initialTab,
    orders: [],
    summary: { ...EMPTY_SUMMARY },
    statusCounts: { ...EMPTY_STATUS_COUNTS },
    statusPills: CUSTOMER_STATUS_PILLS,
    perPageOptions: CUSTOMER_PER_PAGE_OPTIONS,
    pagination: { ...EMPTY_PAGINATION, per_page: initialPerPage },
    currentPage: 1,
    perPage: initialPerPage,
    selectedOrderIds: [],
    loading: true,
    loadError: '',
    dateFrom: '',
    dateTo: '',
    orderNumberFilter: '',
    poNumberFilter: '',
    productSearchFilter: '',
    statusFilter: initialStatusFilter,
    sortBy: 'ordered_at',
    sortDir: 'desc',
    datePresets: DATE_PRESET_OPTIONS,
    analytics: null,
    analyticsTimeframe: '6m',
    analyticsLoading: false,
    analyticsError: '',
    detailModalOpen: false,
    detailLoading: false,
    detailError: '',
    detailModalStale: false,
    activeOrder: null,
    syncStatus: 'idle',
    syncPaused: false,
    lastSyncedLabel: '',
    highlightedOrderIds: [],
    reorderingOrderId: null,
    reorderChoiceModalOpen: false,
    pendingReorderPreview: null,
    editingNotes: false,
    notesDraft: '',
    poNumberDraft: '',
    requestedDeliveryDateDraft: '',
    savingNotes: false,
    cancelModalOpen: false,
    cancelReason: '',
    cancellingOrder: false,
    templates: [],
    templatesLoading: false,
    templatesError: '',
    loadingTemplateId: null,
    saveOrderTemplateModalOpen: false,
    saveOrderTemplateName: '',
    saveOrderTemplateNotes: '',
    savingOrderTemplate: false,
    saveOrderTemplateError: '',
    editTemplateModalOpen: false,
    decimalStepOptions: DECIMAL_STEP_OPTIONS,
    templateModalMode: 'edit',
    editingTemplateId: null,
    editTemplateName: '',
    editTemplateNotes: '',
    editTemplateItems: [],
    savingTemplateEdit: false,
    editTemplateError: '',
    pickerOpen: false,
    pickerProducts: [],
    pickerCategories: [],
    pickerLoaded: false,
    pickerLoading: false,
    pickerError: '',
    pickerSearch: '',
    pickerCategory: '',
    deleteTemplateModalOpen: false,
    deletingTemplate: null,
    deletingTemplateBusy: false,

    async init(): Promise<void> {
      window.addEventListener('order:placed', () => {
        suppressOwnSyncToast();
        void this.loadOrders(true);
        if (this.analytics !== null || this.activeTab === 'insights') {
          void this.loadAnalytics();
        }
        void syncController?.checkNow();
      });
      window.addEventListener('template:saved', () => {
        void this.loadTemplates();
      });
      window.addEventListener('customer-dashboard:open-order', (event: Event) => {
        const custom = event as CustomEvent<{ orderId?: number }>;
        const targetOrderId = Number(custom.detail?.orderId ?? 0);
        if (Number.isInteger(targetOrderId) && targetOrderId > 0) {
          this.setTab('orders');
          void this.openOrderDetail(targetOrderId);
        }
      });

      if (this.activeTab !== 'orders') {
        syncUrlQueryParam('status', '', '');
      }
      syncUrlQueryParam('tab', this.activeTab, 'orders');
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', this.statusFilter, 'all');
      }

      if (this.activeTab === 'email-reports') {
        window.setTimeout(() => {
          window.dispatchEvent(new CustomEvent('email-reports-tab-activated'));
        }, 0);
      } else if (this.activeTab === 'profile') {
        window.setTimeout(() => {
          window.dispatchEvent(new CustomEvent('profile-tab-activated'));
        }, 0);
      }

      const initialLoads: Array<Promise<void>> = [this.loadOrders(), this.loadTemplates()];
      if (this.activeTab === 'insights') {
        initialLoads.push(this.loadAnalytics());
      }
      await Promise.all(initialLoads);

      const deepLinkOrderRaw = new URLSearchParams(window.location.search).get('order');
      const deepLinkOrderId = deepLinkOrderRaw !== null ? Number(deepLinkOrderRaw) : 0;
      if (Number.isInteger(deepLinkOrderId) && deepLinkOrderId > 0) {
        syncUrlQueryParam('order', '', '');
        if (this.activeTab !== 'orders') {
          this.setTab('orders');
        }
        void this.openOrderDetail(deepLinkOrderId);
      }

      const highlightOrder = (orderId: number): void => {
        if (!this.highlightedOrderIds.includes(orderId)) {
          this.highlightedOrderIds = [...this.highlightedOrderIds, orderId];
        }
        window.setTimeout(() => {
          this.highlightedOrderIds = this.highlightedOrderIds.filter((id) => id !== orderId);
        }, 4500);
      };

      syncController = createLiveSyncController<CustomerSyncPayload>({
        intervalMs: DEFAULT_POLL_INTERVAL_MS,
        fetchState: () => fetchSyncEndpoint<CustomerSyncPayload>('/customer/orders/sync'),
        onStatusChange: (status, lastSyncedAt) => {
          this.syncStatus = status;
          this.syncPaused = syncController?.isPaused() ?? false;
          if (lastSyncedAt) {
            this.lastSyncedLabel = formatSyncStatusTime(lastSyncedAt);
          }
        },
        onChange: async (next, prev) => {
          const shouldToast = Date.now() > suppressSyncToastUntil;
          const toast = window.Alpine.store('toast');

          const refreshes: Array<Promise<void>> = [this.loadOrders(true)];
          if (this.analytics !== null || this.activeTab === 'insights') {
            refreshes.push(this.loadAnalytics());
          }
          if (this.detailModalOpen && this.activeOrder) {
            if (
              this.editingNotes ||
              this.savingNotes ||
              this.cancelModalOpen ||
              this.cancellingOrder
            ) {
              this.detailModalStale = true;
            } else {
              refreshes.push(this.reloadActiveOrder());
            }
          }

          if (next.latest_event) {
            highlightOrder(next.latest_event.order_id);
          }

          if (shouldToast) {
            if (
              next.latest_event &&
              next.latest_event.history_id !== prev.latest_event?.history_id
            ) {
              if (next.latest_event.old_status === null) {
                toast.push(`Order ${next.latest_event.order_number} placed.`, 'info');
              } else {
                toast.push(
                  `Order ${next.latest_event.order_number} is now ${this.statusLabel(next.latest_event.new_status)}.`,
                  'info'
                );
              }
            } else {
              toast.push('Your order list was updated.', 'info');
            }
          }

          await Promise.all(refreshes);
        },
      });

      syncController.start();
    },

    destroy(): void {
      clearSearchDebounce();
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
      const refreshes: Array<Promise<void>> = [this.loadOrders(true)];
      if (this.activeTab === 'insights' || this.analytics !== null) {
        refreshes.push(this.loadAnalytics());
      } else if (this.activeTab === 'templates') {
        refreshes.push(this.loadTemplates());
      } else if (this.activeTab === 'email-reports') {
        window.dispatchEvent(new CustomEvent('email-reports:refresh'));
      }
      if (this.detailModalOpen && this.activeOrder && !this.editingNotes && !this.savingNotes) {
        refreshes.push(this.reloadActiveOrder());
      }
      if (syncController) {
        refreshes.push(syncController.checkNow());
      }
      await Promise.all(refreshes);
    },

    async reloadActiveOrder(): Promise<void> {
      if (!this.activeOrder) {
        return;
      }
      try {
        const res = await apiRequest<CustomerOrderDetailPayload>(
          `/customer/orders/${this.activeOrder.id}`
        );
        if (res.success && res.data?.order) {
          this.activeOrder = res.data.order;
          this.detailModalStale = false;
        }
      } catch {
        // Keep current modal content on transient network failure.
      }
    },

    isOrderHighlighted(orderId: number): boolean {
      return this.highlightedOrderIds.includes(orderId);
    },

    setTab(tab: 'orders' | 'templates' | 'insights' | 'email-reports' | 'profile'): void {
      const normalizedTab = (VALID_CUSTOMER_TABS as readonly string[]).includes(tab)
        ? tab
        : 'orders';
      this.activeTab = normalizedTab;
      savePersistedOption(CUSTOMER_ACTIVE_TAB_STORAGE_KEY, normalizedTab);
      if (normalizedTab !== 'orders') {
        syncUrlQueryParam('status', '', '');
      }
      syncUrlQueryParam('tab', normalizedTab, 'orders');
      if (normalizedTab === 'orders') {
        syncUrlQueryParam('status', this.statusFilter, 'all');
        void this.loadOrders(true);
      } else if (normalizedTab === 'templates') {
        void this.loadTemplates();
      } else if (
        normalizedTab === 'insights' &&
        this.analytics === null &&
        !this.analyticsLoading
      ) {
        void this.loadAnalytics();
      } else if (normalizedTab === 'email-reports') {
        window.dispatchEvent(new CustomEvent('email-reports-tab-activated'));
      } else if (normalizedTab === 'profile') {
        window.dispatchEvent(new CustomEvent('profile-tab-activated'));
      }
    },

    async loadAnalytics(timeframe?: AnalyticsTimeframe): Promise<void> {
      const targetTimeframe = timeframe ?? this.analyticsTimeframe;
      this.analyticsTimeframe = targetTimeframe;
      this.analyticsLoading = true;
      this.analyticsError = '';

      try {
        const res = await apiRequest<CustomerAnalyticsPayload>(
          `/customer/analytics?timeframe=${encodeURIComponent(targetTimeframe)}`
        );
        if (!res.success || !res.data) {
          this.analyticsError = res.message ?? 'Unable to load spend analytics.';
          this.analytics = null;
          return;
        }
        this.analytics = res.data;
      } catch {
        this.analyticsError = 'Network error while loading spend analytics.';
        this.analytics = null;
      } finally {
        this.analyticsLoading = false;
      }
    },

    async setAnalyticsTimeframe(timeframe: AnalyticsTimeframe): Promise<void> {
      if (this.analyticsTimeframe === timeframe && this.analytics !== null) {
        return;
      }
      await this.loadAnalytics(timeframe);
    },

    async loadTemplates(): Promise<void> {
      this.templatesLoading = true;
      this.templatesError = '';
      try {
        const res = await apiRequest<TemplatesListPayload>('/customer/templates');
        if (!res.success || !res.data) {
          this.templatesError = res.message ?? 'Unable to load your saved lists.';
          this.templates = [];
          return;
        }
        this.templates = res.data.templates;
      } catch {
        this.templatesError = 'Network error while loading your saved lists.';
        this.templates = [];
      } finally {
        this.templatesLoading = false;
      }
    },

    async loadOrders(silent = false): Promise<void> {
      if (!silent) {
        this.loading = true;
        this.loadError = '';
      }

      const params = new URLSearchParams();
      if (this.dateFrom.trim() !== '') {
        params.set('date_from', this.dateFrom.trim());
      }
      if (this.dateTo.trim() !== '') {
        params.set('date_to', this.dateTo.trim());
      }
      if (this.orderNumberFilter.trim() !== '') {
        params.set('order_number', this.orderNumberFilter.trim());
      }
      if (this.poNumberFilter.trim() !== '') {
        params.set('po_number', this.poNumberFilter.trim());
      }
      if (this.productSearchFilter.trim() !== '') {
        params.set('product_search', this.productSearchFilter.trim());
      }
      if (this.statusFilter !== '' && this.statusFilter !== 'all') {
        params.set('status', this.statusFilter);
      }
      params.set('sort_by', this.sortBy);
      params.set('sort_dir', this.sortDir);
      params.set('page', String(this.currentPage));
      params.set('per_page', String(this.perPage));

      const qs = params.toString();
      const path = qs !== '' ? `/customer/orders?${qs}` : '/customer/orders';

      try {
        const res = await apiRequest<CustomerOrdersPayload>(path);
        if (!res.success || !res.data) {
          if (!silent) {
            this.loadError = res.message ?? 'Unable to load your orders.';
            this.orders = [];
            this.summary = { ...EMPTY_SUMMARY };
            this.pagination = { ...EMPTY_PAGINATION, per_page: this.perPage };
            this.selectedOrderIds = [];
          }
          return;
        }

        const prevOrderIds = new Set(this.orders.map((o) => o.id));
        const prevSelected = new Set(this.selectedOrderIds);

        this.orders = res.data.orders;
        this.summary = res.data.summary;
        this.statusCounts = res.data.status_counts ?? {
          all: res.data.summary.count,
          open:
            res.data.summary.pending_count +
            res.data.summary.received_count +
            res.data.summary.in_progress_count +
            res.data.summary.shipping_count,
          pending: res.data.summary.pending_count,
          received: res.data.summary.received_count,
          in_progress: res.data.summary.in_progress_count,
          shipping: res.data.summary.shipping_count,
          delivered: res.data.summary.delivered_count,
          declined: res.data.summary.declined_count,
          cancelled: res.data.summary.cancelled_count,
        };
        this.loadError = '';
        this.pagination = res.data.pagination ?? {
          page: 1,
          per_page: this.orders.length,
          total: this.orders.length,
          total_pages: this.orders.length > 0 ? 1 : 0,
          paginated: false,
        };
        this.currentPage = this.pagination.page;

        const includeExcludedByDefault =
          this.statusFilter === 'declined' ||
          this.statusFilter === 'cancelled' ||
          this.statusFilter === 'complete_and_declined';

        if (silent) {
          // Preserve the user's current checkbox selection on silent refreshes,
          // and auto-select brand-new eligible orders that just appeared on this page.
          this.selectedOrderIds = this.orders
            .filter((o) => {
              if (prevOrderIds.has(o.id)) {
                return prevSelected.has(o.id);
              }
              return (
                includeExcludedByDefault || (o.status !== 'declined' && o.status !== 'cancelled')
              );
            })
            .map((o) => o.id);
        } else {
          // Default to selecting active/completed invoices on the current page; exclude declined and
          // cancelled unless the user explicitly filtered for them (or manually selects checkboxes).
          this.selectedOrderIds = includeExcludedByDefault
            ? this.orders.map((o) => o.id)
            : this.orders
                .filter((o) => o.status !== 'declined' && o.status !== 'cancelled')
                .map((o) => o.id);
        }
      } catch {
        if (!silent) {
          this.loadError = 'Network error while loading your order history.';
          this.orders = [];
          this.summary = { ...EMPTY_SUMMARY };
          this.pagination = { ...EMPTY_PAGINATION, per_page: this.perPage };
          this.selectedOrderIds = [];
        }
      } finally {
        if (!silent) {
          this.loading = false;
        }
      }
    },

    async applyFilters(): Promise<void> {
      clearSearchDebounce();
      if (this.dateFrom !== '' && this.dateTo !== '' && this.dateFrom > this.dateTo) {
        const toast = window.Alpine.store('toast');
        toast.push('Start date cannot be later than end date.', 'error');
        return;
      }
      const normalizedStatus = (VALID_CUSTOMER_STATUS_FILTERS as readonly string[]).includes(
        this.statusFilter
      )
        ? this.statusFilter
        : 'all';
      this.statusFilter = normalizedStatus;
      savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, normalizedStatus);
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', normalizedStatus, 'all');
      }
      this.currentPage = 1;
      await this.loadOrders();
    },

    async resetFilters(): Promise<void> {
      clearSearchDebounce();
      this.dateFrom = '';
      this.dateTo = '';
      this.orderNumberFilter = '';
      this.poNumberFilter = '';
      this.productSearchFilter = '';
      this.statusFilter = 'all';
      savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, 'all');
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', 'all', 'all');
      }
      this.sortBy = 'ordered_at';
      this.sortDir = 'desc';
      this.currentPage = 1;
      await this.loadOrders();
    },

    scheduleFilterSearch(): void {
      clearSearchDebounce();
      searchDebounceTimer = window.setTimeout(() => {
        searchDebounceTimer = null;
        void this.applyFilters();
      }, 300);
    },

    async selectStatusFilter(status: string): Promise<void> {
      clearSearchDebounce();
      const normalizedStatus = (VALID_CUSTOMER_STATUS_FILTERS as readonly string[]).includes(status)
        ? status
        : 'all';
      savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, normalizedStatus);
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', normalizedStatus, 'all');
      }
      if (this.statusFilter === normalizedStatus) {
        return;
      }
      this.statusFilter = normalizedStatus;
      this.currentPage = 1;
      await this.loadOrders();
    },

    statusPillCount(statusId: string): number {
      switch (statusId) {
        case 'all':
          return this.statusCounts.all;
        case 'open':
          return this.statusCounts.open;
        case 'delivered':
          return this.statusCounts.delivered;
        case 'declined':
          return this.statusCounts.declined;
        case 'cancelled':
          return this.statusCounts.cancelled;
        default:
          return 0;
      }
    },

    statusPillClass(statusId: string): string {
      const isActive = this.statusFilter === statusId;
      if (isActive) {
        if (statusId === 'declined') {
          return 'bg-red-700 text-white border-red-700 dark:bg-red-600 dark:border-red-600';
        }
        if (statusId === 'cancelled') {
          return 'bg-slate-700 text-white border-slate-700 dark:bg-slate-600 dark:border-slate-600';
        }
        return 'bg-emerald-700 text-white border-emerald-700 dark:bg-emerald-600 dark:border-emerald-600';
      }
      return 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800';
    },

    get activeFilterChips(): ActiveFilterChip[] {
      const chips: ActiveFilterChip[] = [];
      if (this.statusFilter !== '' && this.statusFilter !== 'all') {
        const labelMap: Record<string, string> = {
          open: 'Open Orders',
          complete_and_declined: 'Delivered & Declined',
          pending: 'Pending',
          received: 'Received',
          in_progress: 'Picking',
          shipping: 'Shipping',
          delivered: 'Delivered',
          declined: 'Declined',
          cancelled: 'Cancelled',
        };
        chips.push({
          key: 'status',
          label: `Status: ${labelMap[this.statusFilter] ?? this.statusFilter}`,
        });
      }
      if (this.dateFrom.trim() !== '' || this.dateTo.trim() !== '') {
        const rangeLabel =
          this.dateFrom && this.dateTo
            ? `${this.dateFrom} → ${this.dateTo}`
            : this.dateFrom
              ? `From ${this.dateFrom}`
              : `Until ${this.dateTo}`;
        chips.push({ key: 'date_range', label: `Date: ${rangeLabel}` });
      }
      if (this.orderNumberFilter.trim() !== '') {
        chips.push({ key: 'order_number', label: `Order #: ${this.orderNumberFilter.trim()}` });
      }
      if (this.poNumberFilter.trim() !== '') {
        chips.push({ key: 'po_number', label: `PO #: ${this.poNumberFilter.trim()}` });
      }
      if (this.productSearchFilter.trim() !== '') {
        chips.push({ key: 'product_search', label: `Item: ${this.productSearchFilter.trim()}` });
      }
      return chips;
    },

    async clearFilterChip(key: ActiveFilterChip['key']): Promise<void> {
      clearSearchDebounce();
      if (key === 'status') {
        this.statusFilter = 'all';
        savePersistedOption(CUSTOMER_STATUS_FILTER_STORAGE_KEY, 'all');
        if (this.activeTab === 'orders') {
          syncUrlQueryParam('status', 'all', 'all');
        }
      } else if (key === 'date_range') {
        this.dateFrom = '';
        this.dateTo = '';
      } else if (key === 'order_number') {
        this.orderNumberFilter = '';
      } else if (key === 'po_number') {
        this.poNumberFilter = '';
      } else if (key === 'product_search') {
        this.productSearchFilter = '';
      }
      this.currentPage = 1;
      await this.loadOrders();
    },

    async applyDatePreset(preset: DatePresetId): Promise<void> {
      const range = computeDatePresetRange(preset);
      this.dateFrom = range.dateFrom;
      this.dateTo = range.dateTo;
      this.currentPage = 1;
      await this.loadOrders();
    },

    get activeDatePreset(): DatePresetId | null {
      return detectActiveDatePreset(this.dateFrom, this.dateTo);
    },

    async toggleSort(column: OrderSortBy): Promise<void> {
      if (this.sortBy === column) {
        this.sortDir = this.sortDir === 'desc' ? 'asc' : 'desc';
      } else {
        this.sortBy = column;
        this.sortDir = column === 'status' ? 'asc' : 'desc';
      }
      this.currentPage = 1;
      await this.loadOrders();
    },

    get mobileSortValue(): string {
      return `${this.sortBy}:${this.sortDir}`;
    },

    async setMobileSort(value: string): Promise<void> {
      const [col, dir] = value.split(':');
      if (
        (col === 'ordered_at' || col === 'total_amount' || col === 'status') &&
        (dir === 'asc' || dir === 'desc')
      ) {
        this.sortBy = col;
        this.sortDir = dir;
        this.currentPage = 1;
        await this.loadOrders();
      }
    },

    async goToPage(page: number): Promise<void> {
      if (page < 1 || (this.pagination.total_pages > 0 && page > this.pagination.total_pages)) {
        return;
      }
      if (page === this.currentPage) {
        return;
      }
      this.currentPage = page;
      await this.loadOrders();
    },

    async setPerPage(value: string | number): Promise<void> {
      const parsed = typeof value === 'number' ? value : Number.parseInt(value, 10);
      if (
        !CUSTOMER_PER_PAGE_OPTIONS.includes(parsed as (typeof CUSTOMER_PER_PAGE_OPTIONS)[number])
      ) {
        return;
      }
      if (this.perPage === parsed) {
        return;
      }
      this.perPage = parsed;
      savePerPage(CUSTOMER_PER_PAGE_STORAGE_KEY, parsed);
      this.currentPage = 1;
      await this.loadOrders();
    },

    get visiblePageItems(): PaginationItem[] {
      return buildPaginationItems(this.pagination.page, this.pagination.total_pages);
    },

    get pageStartIndex(): number {
      if (this.pagination.total === 0 || this.orders.length === 0) {
        return 0;
      }
      return (this.pagination.page - 1) * this.pagination.per_page + 1;
    },

    get pageEndIndex(): number {
      if (this.pagination.total === 0 || this.orders.length === 0) {
        return 0;
      }
      return Math.min(
        this.pagination.total,
        (this.pagination.page - 1) * this.pagination.per_page + this.orders.length
      );
    },

    get maxMonthlySpend(): number {
      if (!this.analytics || this.analytics.monthly_trend.length === 0) {
        return 0;
      }
      let max = 0;
      for (const point of this.analytics.monthly_trend) {
        if (point.total_spend > max) {
          max = point.total_spend;
        }
      }
      return max;
    },

    monthlyBarWidth(amount: number): string {
      return `${computeBarWidthPercent(amount, this.maxMonthlySpend)}%`;
    },

    categoryBarWidth(sharePercent: number): string {
      const clamped = Math.min(100, Math.max(0, sharePercent));
      return `${clamped}%`;
    },

    addTopProductToCart(item: AnalyticsTopProduct): void {
      const toast = window.Alpine.store('toast');
      if (!item.can_add_to_cart || item.current_unit_price === null) {
        toast.push(`${item.description} is currently unavailable.`, 'info');
        return;
      }

      const cart = window.Alpine.store('cart');
      const added = cart.increment({
        id: item.product_id,
        category_id: item.category_id ?? 0,
        category_slug: item.category_slug ?? 'uncategorized',
        category_name: item.category_name ?? 'Other Items',
        unit_id: 0,
        unit_name: item.unit_name,
        allow_decimal: item.allow_decimal,
        step_size: item.step_size,
        sku: `PROD-${item.product_id}`,
        slug: `product-${item.product_id}`,
        description: item.description,
        image_path: item.image_path,
        unit_price: item.current_unit_price,
        stock_quantity: item.stock_quantity,
        is_active: item.is_active,
      });

      if (!added) {
        toast.push(
          `Maximum available stock for ${item.description} is already in your cart.`,
          'info'
        );
        return;
      }

      const stepLabel = item.allow_decimal ? `0.1 ${item.unit_name}` : `1 ${item.unit_name}`;
      toast.push(`Added ${stepLabel} of ${item.description} to your cart.`, 'success');
    },

    resolveProductImage(path: string | null): string {
      if (!path) {
        return '';
      }
      if (/^https?:\/\//i.test(path)) {
        return path;
      }
      const clean = path.startsWith('/') ? path : `/${path}`;
      return `${getBasePath()}${clean}`;
    },

    formatAnalyticsQty(item: AnalyticsTopProduct): string {
      if (item.allow_decimal || item.unit_name.toLowerCase() === 'kg') {
        return `${item.total_quantity.toFixed(1)} ${item.unit_name}`;
      }
      return `${Math.round(item.total_quantity)} ${item.unit_name}`;
    },

    isSelected(orderId: number): boolean {
      return this.selectedOrderIds.includes(orderId);
    },

    toggleSelection(orderId: number): void {
      if (this.isSelected(orderId)) {
        this.selectedOrderIds = this.selectedOrderIds.filter((id) => id !== orderId);
      } else {
        this.selectedOrderIds = [...this.selectedOrderIds, orderId];
      }
    },

    get allSelected(): boolean {
      return this.orders.length > 0 && this.selectedOrderIds.length === this.orders.length;
    },

    toggleSelectAll(): void {
      if (this.allSelected) {
        this.selectedOrderIds = [];
      } else {
        this.selectedOrderIds = this.orders.map((o) => o.id);
      }
    },

    get selectedCount(): number {
      return this.selectedOrderIds.length;
    },

    get selectedTotalSpend(): number {
      if (this.selectedOrderIds.length === 0) {
        return 0;
      }
      const selectedSet = new Set(this.selectedOrderIds);
      let cents = 0;
      for (const order of this.orders) {
        if (selectedSet.has(order.id)) {
          cents += Math.round(order.total_amount * 100);
        }
      }
      return cents / 100;
    },

    get activePipelineCount(): number {
      return (
        this.summary.pending_count +
        this.summary.received_count +
        this.summary.in_progress_count +
        this.summary.shipping_count
      );
    },

    get editTemplateEstimatedTotal(): number {
      return calculateTemplateEstimatedTotal(this.editTemplateItems);
    },

    get filteredPickerProducts(): Product[] {
      return filterPickerProducts(this.pickerProducts, this.pickerSearch, this.pickerCategory);
    },

    get minDeliveryDate(): string {
      return getLocalTodayDateString();
    },

    get activeOrderProgress(): OrderProgressSummary | null {
      if (!this.activeOrder) {
        return null;
      }
      return buildOrderProgress(this.activeOrder);
    },

    async openOrderDetail(orderId: number): Promise<void> {
      this.detailModalOpen = true;
      pushModalHistory('customer:order-detail', () => {
        this.closeOrderDetail();
      });
      this.detailLoading = true;
      this.detailError = '';
      this.detailModalStale = false;
      this.activeOrder = null;
      this.editingNotes = false;
      this.notesDraft = '';
      this.poNumberDraft = '';
      this.requestedDeliveryDateDraft = '';
      this.cancelModalOpen = false;
      this.cancelReason = '';

      try {
        const res = await apiRequest<CustomerOrderDetailPayload>(`/customer/orders/${orderId}`);
        if (!res.success || !res.data?.order) {
          this.detailError = res.message ?? 'Could not load order details.';
          return;
        }
        this.activeOrder = res.data.order;
      } catch {
        this.detailError = 'Network error while fetching order details.';
      } finally {
        this.detailLoading = false;
      }
    },

    closeOrderDetail(): void {
      popModalHistory('customer:save-order-template');
      popModalHistory('customer:cancel-order');
      popModalHistory('customer:order-detail');
      this.detailModalOpen = false;
      this.detailModalStale = false;
      this.activeOrder = null;
      this.detailError = '';
      this.editingNotes = false;
      this.notesDraft = '';
      this.poNumberDraft = '';
      this.requestedDeliveryDateDraft = '';
      this.cancelModalOpen = false;
      this.cancelReason = '';
      this.saveOrderTemplateModalOpen = false;
      this.saveOrderTemplateName = '';
      this.saveOrderTemplateNotes = '';
      this.saveOrderTemplateError = '';
    },

    openSaveOrderTemplateModal(): void {
      if (!this.activeOrder) {
        return;
      }
      this.saveOrderTemplateName = '';
      this.saveOrderTemplateNotes = this.activeOrder.notes ?? '';
      this.saveOrderTemplateError = '';
      this.saveOrderTemplateModalOpen = true;
      pushModalHistory('customer:save-order-template', () => {
        this.closeSaveOrderTemplateModal();
      });
    },

    closeSaveOrderTemplateModal(): void {
      if (this.savingOrderTemplate) {
        return;
      }
      this.saveOrderTemplateModalOpen = false;
      popModalHistory('customer:save-order-template');
      this.saveOrderTemplateName = '';
      this.saveOrderTemplateNotes = '';
      this.saveOrderTemplateError = '';
    },

    async submitSaveOrderTemplate(): Promise<void> {
      if (!this.activeOrder || this.savingOrderTemplate) {
        return;
      }

      const trimmedName = this.saveOrderTemplateName.trim();
      if (trimmedName === '') {
        this.saveOrderTemplateError = 'Please enter a name for this saved list.';
        return;
      }

      const toast = window.Alpine.store('toast');
      this.savingOrderTemplate = true;
      this.saveOrderTemplateError = '';

      try {
        const res = await apiRequest<TemplateMutationPayload>('/customer/templates', {
          method: 'POST',
          body: JSON.stringify({
            name: trimmedName,
            default_notes: this.saveOrderTemplateNotes.trim() || null,
            order_id: this.activeOrder.id,
          }),
        });

        if (!res.success || !res.data?.template) {
          this.saveOrderTemplateError = res.message ?? 'Could not save this order as a template.';
          return;
        }

        const saved = res.data.template;
        this.saveOrderTemplateModalOpen = false;
        popModalHistory('customer:save-order-template');
        this.saveOrderTemplateName = '';
        this.saveOrderTemplateNotes = '';
        toast.push(`Saved list "${saved.name}" created!`, 'success');
        await this.loadTemplates();
      } catch {
        this.saveOrderTemplateError = 'Network error while saving list.';
      } finally {
        this.savingOrderTemplate = false;
      }
    },

    async loadPickerCatalog(force = false): Promise<void> {
      if (this.pickerLoading) {
        return;
      }
      if (this.pickerLoaded && !force) {
        return;
      }

      this.pickerLoading = true;
      this.pickerError = '';

      try {
        const [productsRes, categoriesRes] = await Promise.all([
          apiRequest<CatalogProductsPayload>('/products'),
          apiRequest<CatalogCategoriesPayload>('/categories'),
        ]);

        if (!productsRes.success || !productsRes.data) {
          this.pickerError = productsRes.message ?? 'Could not load catalog products.';
          return;
        }

        this.pickerProducts = productsRes.data.products;
        this.pickerCategories =
          categoriesRes.success && categoriesRes.data ? categoriesRes.data.categories : [];
        this.pickerLoaded = true;
      } catch {
        this.pickerError = 'Network error while loading catalog products.';
      } finally {
        this.pickerLoading = false;
      }
    },

    togglePickerPanel(): void {
      this.pickerOpen = !this.pickerOpen;
      if (this.pickerOpen && (!this.pickerLoaded || this.pickerError !== '')) {
        void this.loadPickerCatalog(true);
      }
    },

    getPickerItemInTemplate(productId: number): EditableTemplateItem | null {
      return findTemplateItemByProductId(this.editTemplateItems, productId);
    },

    isProductInEditTemplate(productId: number): boolean {
      return findTemplateItemByProductId(this.editTemplateItems, productId) !== null;
    },

    formatStepLabel(step: number, unitName?: string): string {
      return formatQuantityStepLabel(step, unitName ?? 'Unit');
    },

    formatPickerItemQty(productId: number): string {
      const item = findTemplateItemByProductId(this.editTemplateItems, productId);
      if (!item) {
        return '';
      }
      return this.formatEditableItemQty(item);
    },

    formatPickerItemQtyValue(productId: number): string {
      const item = findTemplateItemByProductId(this.editTemplateItems, productId);
      if (!item) {
        return '';
      }
      return this.formatEditableQtyValue(item);
    },

    addProductToEditTemplate(product: Product): void {
      this.editTemplateItems = addOrIncrementTemplateItem(this.editTemplateItems, product);
      this.editTemplateError = '';
    },

    setEditTemplateItemStep(productId: number, rawStep: string | number): void {
      this.editTemplateItems = setTemplateItemStep(
        this.editTemplateItems,
        productId,
        Number(rawStep)
      );
    },

    commitEditTemplateItemQuantity(productId: number, event: Event): void {
      const input = event.target as HTMLInputElement | null;
      if (!input) {
        return;
      }
      const target = findTemplateItemByProductId(this.editTemplateItems, productId);
      if (!target) {
        return;
      }
      const result = setTemplateItemQuantity(this.editTemplateItems, productId, input.value);
      if (result.status === 'invalid') {
        input.value = this.formatEditableQtyValue(target);
        return;
      }
      this.editTemplateItems = result.items;
      this.editTemplateError = '';
      if (result.status === 'updated') {
        const updated = findTemplateItemByProductId(this.editTemplateItems, productId);
        if (updated) {
          input.value = this.formatEditableQtyValue(updated);
        }
      }
    },

    openCreateTemplateModal(): void {
      this.templateModalMode = 'create';
      this.editingTemplateId = null;
      this.editTemplateName = '';
      this.editTemplateNotes = '';
      this.editTemplateItems = [];
      this.editTemplateError = '';
      this.pickerSearch = '';
      this.pickerCategory = '';
      this.pickerOpen = true;
      this.editTemplateModalOpen = true;
      pushModalHistory('customer:edit-template', () => {
        this.closeEditTemplateModal();
      });
      void this.loadPickerCatalog();
    },

    openEditTemplateModal(template: OrderTemplate): void {
      this.templateModalMode = 'edit';
      this.editingTemplateId = template.id;
      this.editTemplateName = template.name;
      this.editTemplateNotes = template.default_notes ?? '';
      this.editTemplateItems = template.items.map((item) => ({
        product_id: item.product_id,
        description: item.description,
        unit_name: item.unit_name,
        allow_decimal: Boolean(item.allow_decimal),
        stepSize: item.allow_decimal ? DEFAULT_DECIMAL_STEP : DEFAULT_INTEGER_STEP,
        unit_price: item.unit_price,
        stock_quantity: item.stock_quantity,
        is_active: Boolean(item.is_active),
        quantityTenths: Math.max(item.allow_decimal ? 1 : 10, Math.round(item.quantity * 10)),
      }));
      this.editTemplateError = '';
      this.pickerSearch = '';
      this.pickerCategory = '';
      this.pickerOpen = false;
      this.editTemplateModalOpen = true;
      pushModalHistory('customer:edit-template', () => {
        this.closeEditTemplateModal();
      });
      void this.loadPickerCatalog();
    },

    closeEditTemplateModal(): void {
      if (this.savingTemplateEdit) {
        return;
      }
      this.editTemplateModalOpen = false;
      popModalHistory('customer:edit-template');
      this.templateModalMode = 'edit';
      this.editingTemplateId = null;
      this.editTemplateName = '';
      this.editTemplateNotes = '';
      this.editTemplateItems = [];
      this.editTemplateError = '';
      this.pickerOpen = false;
      this.pickerSearch = '';
      this.pickerCategory = '';
    },

    incrementEditTemplateItem(productId: number): void {
      const target = this.editTemplateItems.find((i) => i.product_id === productId);
      if (!target) {
        return;
      }
      const stepTenths = stepToTenths(target.stepSize, target.allow_decimal);
      target.quantityTenths += stepTenths;
    },

    decrementEditTemplateItem(productId: number): void {
      const target = this.editTemplateItems.find((i) => i.product_id === productId);
      if (!target) {
        return;
      }
      const stepTenths = stepToTenths(target.stepSize, target.allow_decimal);
      const minTenths = target.allow_decimal ? 1 : 10;
      if (target.quantityTenths > minTenths) {
        target.quantityTenths = Math.max(minTenths, target.quantityTenths - stepTenths);
      }
    },

    removeEditTemplateItem(productId: number): void {
      this.editTemplateError = '';
      this.editTemplateItems = this.editTemplateItems.filter((i) => i.product_id !== productId);
    },

    async saveEditedTemplate(): Promise<void> {
      if (this.savingTemplateEdit) {
        return;
      }
      const isCreateMode = this.templateModalMode === 'create';
      if (!isCreateMode && this.editingTemplateId === null) {
        return;
      }

      const trimmedName = this.editTemplateName.trim();
      if (trimmedName === '') {
        this.editTemplateError = 'Template name is required.';
        return;
      }
      if (this.editTemplateItems.length === 0) {
        this.editTemplateError = 'A saved list must contain at least one item.';
        return;
      }

      const toast = window.Alpine.store('toast');
      this.savingTemplateEdit = true;
      this.editTemplateError = '';

      try {
        const endpoint = isCreateMode
          ? '/customer/templates'
          : `/customer/templates/${this.editingTemplateId}`;
        const method = isCreateMode ? 'POST' : 'PATCH';
        const res = await apiRequest<TemplateMutationPayload>(endpoint, {
          method,
          body: JSON.stringify({
            name: trimmedName,
            default_notes: this.editTemplateNotes.trim() || null,
            items: this.editTemplateItems.map((item) => ({
              product_id: item.product_id,
              quantity: Number((item.quantityTenths / 10).toFixed(2)),
            })),
          }),
        });

        if (!res.success || !res.data?.template) {
          this.editTemplateError =
            res.message ??
            (isCreateMode ? 'Could not create saved list.' : 'Could not update saved list.');
          return;
        }

        this.editTemplateModalOpen = false;
        popModalHistory('customer:edit-template');
        this.templateModalMode = 'edit';
        this.editingTemplateId = null;
        this.editTemplateItems = [];
        this.pickerOpen = false;
        this.pickerSearch = '';
        this.pickerCategory = '';
        toast.push(
          res.data.message || (isCreateMode ? 'Saved list created.' : 'Saved list updated.'),
          'success'
        );
        await this.loadTemplates();
      } catch {
        this.editTemplateError = isCreateMode
          ? 'Network error while creating saved list.'
          : 'Network error while updating saved list.';
      } finally {
        this.savingTemplateEdit = false;
      }
    },

    openDeleteTemplateModal(template: OrderTemplate): void {
      this.deletingTemplate = template;
      this.deleteTemplateModalOpen = true;
      pushModalHistory('customer:delete-template', () => {
        this.closeDeleteTemplateModal();
      });
    },

    closeDeleteTemplateModal(): void {
      if (this.deletingTemplateBusy) {
        return;
      }
      this.deleteTemplateModalOpen = false;
      popModalHistory('customer:delete-template');
      this.deletingTemplate = null;
    },

    async confirmDeleteTemplate(): Promise<void> {
      if (!this.deletingTemplate || this.deletingTemplateBusy) {
        return;
      }

      const toast = window.Alpine.store('toast');
      this.deletingTemplateBusy = true;

      try {
        const res = await apiRequest<{ message: string }>(
          `/customer/templates/${this.deletingTemplate.id}`,
          { method: 'DELETE' }
        );

        if (!res.success) {
          toast.push(res.message ?? 'Could not delete saved list.', 'error');
          return;
        }

        const deletedName = this.deletingTemplate.name;
        this.deleteTemplateModalOpen = false;
        popModalHistory('customer:delete-template');
        this.deletingTemplate = null;
        toast.push(`Deleted saved list "${deletedName}".`, 'success');
        await this.loadTemplates();
      } catch {
        toast.push('Network error while deleting saved list.', 'error');
      } finally {
        this.deletingTemplateBusy = false;
      }
    },

    async loadTemplateIntoCart(templateId: number): Promise<void> {
      if (this.loadingTemplateId !== null) {
        return;
      }

      const toast = window.Alpine.store('toast');
      const cart = window.Alpine.store('cart');
      this.loadingTemplateId = templateId;

      try {
        const res = await apiRequest<OrderTemplateLoadPayload>(
          `/customer/templates/${templateId}/load`,
          { method: 'POST' }
        );

        if (!res.success || !res.data) {
          toast.push(res.message ?? 'Could not load saved list.', 'error');
          return;
        }

        const payload = res.data;
        if (!payload.summary.can_load) {
          toast.push(
            `None of the items in "${payload.template_name}" are currently in stock.`,
            'error'
          );
          return;
        }

        const toCartItem = (item: OrderTemplateLoadItem): CartItem => ({
          productId: item.product_id,
          categoryId: item.category_id,
          categorySlug: item.category_slug,
          categoryName: item.category_name,
          sku: item.sku,
          description: item.description,
          unitName: item.unit_name || 'Unit',
          allowDecimal: Boolean(item.allow_decimal),
          stepSize: item.step_size || (item.allow_decimal ? 0.1 : 1),
          unitPrice: item.unit_price,
          quantityTenths: Math.round(item.suggested_quantity * 10),
          imagePath: item.image_path,
          maxStock: item.stock_quantity,
        });

        const hadItemsInCart = cart.totalItems > 0;
        const loadItems = [...payload.available, ...payload.adjusted].map(toCartItem);
        cart.addBulkItems(loadItems, 'merge');

        if (payload.default_notes && payload.default_notes.trim() !== '') {
          window.dispatchEvent(
            new CustomEvent<{ notes: string }>('cart:set-notes', {
              detail: { notes: payload.default_notes.trim() },
            })
          );
        }

        const notes: string[] = [];
        if (payload.summary.adjusted_count > 0) {
          notes.push(`${payload.summary.adjusted_count} qty adjusted to stock`);
        }
        if (payload.summary.unavailable_count > 0) {
          notes.push(`${payload.summary.unavailable_count} unavailable skipped`);
        }

        const verb = hadItemsInCart ? 'Merged' : 'Loaded';
        const baseMsg = `${verb} ${loadItems.length} item(s) from "${payload.template_name}" into your cart.`;
        const fullMsg = notes.length > 0 ? `${baseMsg} (${notes.join('; ')})` : baseMsg;
        const toastType =
          payload.summary.adjusted_count > 0 || payload.summary.unavailable_count > 0
            ? 'info'
            : 'success';

        toast.push(fullMsg, toastType);
        cart.open();
      } catch {
        toast.push('Network error while loading saved list.', 'error');
      } finally {
        this.loadingTemplateId = null;
      }
    },

    formatTemplateItemQty(
      item: Pick<OrderTemplateItem, 'quantity' | 'unit_name' | 'allow_decimal'>
    ): string {
      const unit = item.unit_name || 'Unit';
      if (item.allow_decimal) {
        return `${item.quantity.toFixed(1)} ${unit}`;
      }
      return `${Math.round(item.quantity)} ${unit}`;
    },

    formatEditableItemQty(item: EditableTemplateItem): string {
      const qty = item.quantityTenths / 10;
      if (item.allow_decimal) {
        return `${qty.toFixed(1)} ${item.unit_name}`;
      }
      return `${Math.round(qty)} ${item.unit_name}`;
    },

    formatEditableQtyValue(item: EditableTemplateItem): string {
      const qty = item.quantityTenths / 10;
      if (item.allow_decimal) {
        return qty.toFixed(1);
      }
      return String(Math.round(qty));
    },

    startEditingNotes(): void {
      if (!this.activeOrder || this.activeOrder.status !== 'pending') {
        return;
      }
      this.notesDraft = this.activeOrder.notes ?? '';
      this.poNumberDraft = this.activeOrder.po_number ?? '';
      this.requestedDeliveryDateDraft = this.activeOrder.requested_delivery_date ?? '';
      this.editingNotes = true;
    },

    cancelEditingNotes(): void {
      this.editingNotes = false;
      this.notesDraft = '';
      this.poNumberDraft = '';
      this.requestedDeliveryDateDraft = '';
    },

    async saveOrderNotes(): Promise<void> {
      if (!this.activeOrder || this.savingNotes || this.activeOrder.status !== 'pending') {
        return;
      }

      const toast = window.Alpine.store('toast');
      this.savingNotes = true;

      try {
        const res = await apiRequest<CustomerOrderMutationPayload>(
          `/customer/orders/${this.activeOrder.id}/details`,
          {
            method: 'PATCH',
            body: JSON.stringify({
              notes: this.notesDraft.trim(),
              po_number: this.poNumberDraft.trim() || null,
              requested_delivery_date: this.requestedDeliveryDateDraft.trim() || null,
            }),
          }
        );

        if (!res.success || !res.data?.order) {
          toast.push(res.message ?? 'Could not update order details.', 'error');
          return;
        }

        this.activeOrder = res.data.order;
        this.detailModalStale = false;
        this.editingNotes = false;
        this.notesDraft = '';
        this.poNumberDraft = '';
        this.requestedDeliveryDateDraft = '';
        toast.push(res.data.message || 'Order details updated.', 'success');
        suppressOwnSyncToast();
        broadcastSyncSignal('orders');
        void syncController?.checkNow();

        const updatedOrder = res.data.order;
        this.orders = this.orders.map((o) =>
          o.id === updatedOrder.id
            ? {
                ...o,
                notes: updatedOrder.notes,
                po_number: updatedOrder.po_number ?? null,
                requested_delivery_date: updatedOrder.requested_delivery_date ?? null,
              }
            : o
        );
      } catch {
        toast.push('Network error while updating order details.', 'error');
      } finally {
        this.savingNotes = false;
      }
    },

    openCancelModal(): void {
      if (!this.activeOrder || this.activeOrder.status !== 'pending') {
        return;
      }
      this.cancelReason = '';
      this.cancelModalOpen = true;
      pushModalHistory('customer:cancel-order', () => {
        this.closeCancelModal();
      });
    },

    closeCancelModal(): void {
      if (this.cancellingOrder) {
        return;
      }
      this.cancelModalOpen = false;
      popModalHistory('customer:cancel-order');
      this.cancelReason = '';
    },

    async confirmCancelOrder(): Promise<void> {
      if (!this.activeOrder || this.cancellingOrder || this.activeOrder.status !== 'pending') {
        return;
      }

      const toast = window.Alpine.store('toast');
      this.cancellingOrder = true;

      try {
        const res = await apiRequest<CustomerOrderMutationPayload>(
          `/customer/orders/${this.activeOrder.id}/cancel`,
          {
            method: 'POST',
            body: JSON.stringify({
              reason: this.cancelReason.trim(),
            }),
          }
        );

        if (!res.success || !res.data?.order) {
          toast.push(res.message ?? 'Could not cancel this order.', 'error');
          return;
        }

        this.activeOrder = res.data.order;
        this.detailModalStale = false;
        this.cancelModalOpen = false;
        popModalHistory('customer:cancel-order');
        this.cancelReason = '';
        this.editingNotes = false;
        this.notesDraft = '';
        toast.push(res.data.message || 'Order cancelled.', 'success');
        suppressOwnSyncToast();
        broadcastSyncSignal('orders');
        await this.loadOrders(true);
        void syncController?.checkNow();
      } catch {
        toast.push('Network error while cancelling order.', 'error');
      } finally {
        this.cancellingOrder = false;
      }
    },

    async reorderOrder(orderId: number): Promise<void> {
      if (this.reorderingOrderId !== null) {
        return;
      }

      const toast = window.Alpine.store('toast');
      const cart = window.Alpine.store('cart');
      this.reorderingOrderId = orderId;

      try {
        const res = await apiRequest<ReorderPreviewPayload>(`/customer/orders/${orderId}/reorder`);
        if (!res.success || !res.data) {
          toast.push(res.message ?? 'Could not validate items for reorder.', 'error');
          return;
        }

        const preview = res.data;
        if (!preview.summary.can_reorder) {
          toast.push(
            `None of the items from ${preview.order_number} are currently available to reorder.`,
            'error'
          );
          return;
        }

        if (cart.totalItems > 0) {
          this.pendingReorderPreview = preview;
          this.reorderChoiceModalOpen = true;
          pushModalHistory('customer:reorder-choice', () => {
            this.cancelReorderChoice();
          });
          return;
        }

        this.applyReorder(preview, 'replace');
      } catch {
        toast.push('Network error while preparing your reorder.', 'error');
      } finally {
        this.reorderingOrderId = null;
      }
    },

    confirmReorder(mode: 'merge' | 'replace'): void {
      if (!this.pendingReorderPreview) {
        this.cancelReorderChoice();
        return;
      }
      const preview = this.pendingReorderPreview;
      this.reorderChoiceModalOpen = false;
      popModalHistory('customer:reorder-choice');
      this.pendingReorderPreview = null;
      this.applyReorder(preview, mode);
    },

    cancelReorderChoice(): void {
      this.reorderChoiceModalOpen = false;
      popModalHistory('customer:reorder-choice');
      this.pendingReorderPreview = null;
    },

    applyReorder(preview: ReorderPreviewPayload, mode: 'merge' | 'replace'): void {
      const cart = window.Alpine.store('cart');
      const toast = window.Alpine.store('toast');

      const toCartItem = (item: ReorderPreviewItem): CartItem => ({
        productId: item.product_id,
        categoryId: item.category_id,
        categorySlug: item.category_slug,
        categoryName: item.category_name,
        sku: item.sku,
        description: item.description,
        unitName: item.unit_name || 'Unit',
        allowDecimal: Boolean(item.allow_decimal),
        stepSize: item.step_size || (item.allow_decimal ? 0.1 : 1),
        unitPrice: item.unit_price,
        quantityTenths: Math.round(item.suggested_quantity * 10),
        imagePath: item.image_path,
        maxStock: item.stock_quantity,
      });

      const reorderItems = [...preview.available, ...preview.adjusted].map(toCartItem);
      cart.addBulkItems(reorderItems, mode);

      const notes: string[] = [];
      if (preview.summary.adjusted_count > 0) {
        notes.push(`${preview.summary.adjusted_count} qty adjusted to stock`);
      }
      if (preview.summary.unavailable_count > 0) {
        notes.push(`${preview.summary.unavailable_count} unavailable skipped`);
      }
      if (preview.summary.price_changed_count > 0) {
        notes.push(`${preview.summary.price_changed_count} updated to current price`);
      }

      const verb = mode === 'merge' ? 'Merged' : 'Loaded';
      const baseMsg = `${verb} ${reorderItems.length} item(s) from ${preview.order_number} into your cart.`;
      const fullMsg = notes.length > 0 ? `${baseMsg} (${notes.join('; ')})` : baseMsg;
      const toastType =
        preview.summary.adjusted_count > 0 ||
        preview.summary.unavailable_count > 0 ||
        preview.summary.price_changed_count > 0
          ? 'info'
          : 'success';

      toast.push(fullMsg, toastType);

      if (this.detailModalOpen) {
        this.closeOrderDetail();
      }
      cart.open();
    },

    statementPdfUrl(mode: 'statement' | 'selected' | 'single', singleOrderId?: number): string {
      const base = `${getBasePath()}/api/v1/customer/reports/pdf`;
      const params = new URLSearchParams();

      if (mode === 'single' && singleOrderId) {
        params.set('order_ids', String(singleOrderId));
      } else if (mode === 'selected') {
        if (this.selectedOrderIds.length > 0) {
          params.set('order_ids', this.selectedOrderIds.join(','));
        }
        if (this.dateFrom.trim() !== '') {
          params.set('date_from', this.dateFrom.trim());
        }
        if (this.dateTo.trim() !== '') {
          params.set('date_to', this.dateTo.trim());
        }
      } else {
        // Complete / Delivered & Declined statement
        params.set('status', 'complete_and_declined');
        if (this.dateFrom.trim() !== '') {
          params.set('date_from', this.dateFrom.trim());
        }
        if (this.dateTo.trim() !== '') {
          params.set('date_to', this.dateTo.trim());
        }
        if (this.orderNumberFilter.trim() !== '') {
          params.set('order_number', this.orderNumberFilter.trim());
        }
        if (this.poNumberFilter.trim() !== '') {
          params.set('po_number', this.poNumberFilter.trim());
        }
        if (this.productSearchFilter.trim() !== '') {
          params.set('product_search', this.productSearchFilter.trim());
        }
      }

      const qs = params.toString();
      return qs !== '' ? `${base}?${qs}` : base;
    },

    statementCsvUrl(detail: 'summary' | 'items', scope: 'filtered' | 'selected'): string {
      const base = `${getBasePath()}/api/v1/customer/reports/csv`;
      const params = new URLSearchParams();
      params.set('detail', detail);

      if (scope === 'selected' && this.selectedOrderIds.length > 0) {
        params.set('order_ids', this.selectedOrderIds.join(','));
      } else {
        if (this.dateFrom.trim() !== '') {
          params.set('date_from', this.dateFrom.trim());
        }
        if (this.dateTo.trim() !== '') {
          params.set('date_to', this.dateTo.trim());
        }
        if (this.orderNumberFilter.trim() !== '') {
          params.set('order_number', this.orderNumberFilter.trim());
        }
        if (this.poNumberFilter.trim() !== '') {
          params.set('po_number', this.poNumberFilter.trim());
        }
        if (this.productSearchFilter.trim() !== '') {
          params.set('product_search', this.productSearchFilter.trim());
        }
        if (this.statusFilter !== '' && this.statusFilter !== 'all') {
          params.set('status', this.statusFilter);
        }
      }

      params.set('sort_by', this.sortBy);
      params.set('sort_dir', this.sortDir);

      return `${base}?${params.toString()}`;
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
  };
}

document.addEventListener('alpine:init', () => {
  window.Alpine.data('customerDashboardPage', customerDashboardPage);
});

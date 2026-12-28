import { apiRequest, formatCurrency, getBasePath } from '../shared/api.js';
import {
  computeBulkStatusContext,
  type BulkStatusContext,
  type BulkTargetStatus,
} from '../shared/bulkStatusControls.js';
import {
  broadcastSyncSignal,
  createLiveSyncController,
  DEFAULT_POLL_INTERVAL_MS,
  fetchSyncEndpoint,
  formatSyncStatusTime,
  type LiveSyncController,
  type LiveSyncStatus,
  type SupplierSyncPayload,
} from '../shared/liveSync.js';
import {
  computeBarWidthPercent,
  DATE_PRESET_OPTIONS,
  computeDatePresetRange,
  detectActiveDatePreset,
  type DatePresetId,
  type DatePresetOption,
} from '../shared/datePresets.js';
import {
  buildOrderProgress,
  canDownloadPackingSlip,
  getDeliveryUrgency,
  getDeliveryUrgencyBadgeClass,
  getDeliveryUrgencyLabel,
} from '../shared/orderProgress.js';
import { popModalHistory, pushModalHistory } from '../shared/modalHistory.js';
import {
  loadPersistedOption,
  savePersistedOption,
  SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
  syncUrlQueryParam,
  VALID_SUPPLIER_QUEUE_STATUSES,
} from '../shared/viewState.js';
import type {
  AnalyticsTimeframe,
  BuyerActivityFilter,
  BuyerRoleFilter,
  BuyerSortBy,
  Category,
  DeliverySchedulePreset,
  DeliveryUrgency,
  InventorySortBy,
  InventoryStockFilter,
  Order,
  OrderItem,
  OrderProgressSummary,
  OrderSortDir,
  OrderStatus,
  OrdersPagination,
  Product,
  SupplierAnalyticsPayload,
  SupplierAnalyticsTopBuyer,
  SupplierBulkStatusPayload,
  SupplierCompaniesSummary,
  SupplierCompanyCard,
  SupplierInventorySummary,
  SupplierOrderSortBy,
  SupplierOrdersStatusCounts,
  SupplierOrdersSummary,
  SupplierTab,
  Unit,
} from '../types/index.js';

interface SupplierOrdersPayload {
  orders: Order[];
  summary: SupplierOrdersSummary;
  status_counts: SupplierOrdersStatusCounts;
  pagination: OrdersPagination;
}

interface SupplierCompaniesPayload {
  companies: SupplierCompanyCard[];
  summary: SupplierCompaniesSummary;
}

interface CompanyOrdersPayload {
  company: SupplierCompanyCard;
  orders: Order[];
}

interface CompanyStatusMutationPayload {
  message: string;
  company: SupplierCompanyCard;
}

interface OrderDetailPayload {
  order: Order;
}

interface OrderStatusUpdatePayload {
  message: string;
  order: Order;
  email_sent: boolean;
}

interface SupplierProductsPayload {
  products: Product[];
  categories: Category[];
  units: Unit[];
  summary: SupplierInventorySummary;
}

interface ProductMutationPayload {
  message: string;
  product: Product;
}

interface ProductDeletePayload {
  message: string;
  action: 'deleted' | 'deactivated';
  product?: Product;
  deleted_id?: number;
}

interface ProductImageUploadPayload {
  message: string;
  image_path: string;
  filename: string;
  mime_type: string;
  size: number;
  width: number;
  height: number;
}

export const MAX_PRODUCT_IMAGE_BYTES = 5 * 1024 * 1024;
export const ALLOWED_PRODUCT_IMAGE_TYPES = new Set([
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/gif',
]);

export function validateProductImageFile(file: Pick<File, 'type' | 'size'>): string | null {
  if (file.size <= 0) {
    return 'Selected image file is empty.';
  }
  if (file.size > MAX_PRODUCT_IMAGE_BYTES) {
    return 'Image file size must not exceed 5 MB.';
  }
  if (file.type !== '' && !ALLOWED_PRODUCT_IMAGE_TYPES.has(file.type.toLowerCase())) {
    return 'Unsupported image format. Please choose a PNG, JPG, WebP, or GIF image.';
  }
  return null;
}

interface ProductFormState {
  id: number | null;
  description: string;
  category_id: string;
  unit_id: string;
  sku: string;
  unit_price: string;
  stock_quantity: string;
  image_path: string;
  is_active: boolean;
}

interface DeliveryScheduleOption {
  id: DeliverySchedulePreset;
  label: string;
}

interface StatusPillOption {
  id: string;
  label: string;
}

const DELIVERY_SCHEDULE_OPTIONS: readonly DeliveryScheduleOption[] = [
  { id: 'all', label: 'All Delivery Dates' },
  { id: 'overdue', label: 'Overdue' },
  { id: 'due_today', label: 'Due Today' },
  { id: 'due_tomorrow', label: 'Due Tomorrow' },
  { id: 'upcoming_7d', label: 'Next 7 Days' },
];

const QUEUE_STATUS_PILLS: readonly StatusPillOption[] = [
  { id: 'all', label: 'All Open' },
  { id: 'pending', label: 'Pending' },
  { id: 'received', label: 'Received' },
  { id: 'in_progress', label: 'Picking' },
  { id: 'shipping', label: 'Shipping' },
];

const EMPTY_ORDERS_SUMMARY: SupplierOrdersSummary = {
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

const EMPTY_COMPANIES_SUMMARY: SupplierCompaniesSummary = {
  total_companies: 0,
  total_orders: 0,
  pending_orders: 0,
  in_progress_orders: 0,
  delivered_orders: 0,
  total_revenue: 0,
};

const EMPTY_INVENTORY_SUMMARY: SupplierInventorySummary = {
  total: 0,
  active: 0,
  inactive: 0,
  low_stock: 0,
  out_of_stock: 0,
};

const ALLOWED_TRANSITIONS: Record<OrderStatus, OrderStatus[]> = {
  pending: ['received', 'declined'],
  received: ['in_progress', 'declined'],
  in_progress: ['shipping', 'declined'],
  shipping: ['delivered', 'declined'],
  delivered: [],
  declined: [],
  cancelled: [],
};

const MODAL_LINEAR_STATUS_ACTIONS: readonly OrderStatus[] = [
  'received',
  'in_progress',
  'shipping',
  'delivered',
  'declined',
];

const LINEAR_STAGE_ORDER: readonly OrderStatus[] = [
  'pending',
  'received',
  'in_progress',
  'shipping',
  'delivered',
];

function createEmptyProductForm(): ProductFormState {
  return {
    id: null,
    description: '',
    category_id: '',
    unit_id: '',
    sku: '',
    unit_price: '0.00',
    stock_quantity: '100',
    image_path: '',
    is_active: true,
  };
}

function normalizeTab(tab: unknown): SupplierTab {
  if (tab === 'companies' || tab === 'insights' || tab === 'inventory' || tab === 'profile') {
    return tab;
  }
  return 'orders';
}

export interface SupplierDashboardComponent {
  activeTab: SupplierTab;

  // Unified Orders Queue state
  queueOrders: Order[];
  queueSummary: SupplierOrdersSummary;
  queueStatusCounts: SupplierOrdersStatusCounts;
  queuePagination: OrdersPagination;
  queueLoading: boolean;
  queueError: string;
  queueLoaded: boolean;
  queueStatusFilter: string;
  queueDeliverySchedule: DeliverySchedulePreset;
  queueDateFrom: string;
  queueDateTo: string;
  queueBuyerSearch: string;
  queueOrderNumber: string;
  queuePoNumber: string;
  queueProductSearch: string;
  queueSortBy: SupplierOrderSortBy;
  queueSortDir: OrderSortDir;
  queuePage: number;
  queuePerPage: number;
  selectedQueueOrderIds: number[];
  bulkNote: string;
  bulkUpdating: boolean;
  datePresetOptions: readonly DatePresetOption[];
  deliveryScheduleOptions: readonly DeliveryScheduleOption[];
  queueStatusPills: readonly StatusPillOption[];

  // Companies & Orders state
  companies: SupplierCompanyCard[];
  companiesSummary: SupplierCompaniesSummary;
  companiesLoading: boolean;
  companiesError: string;
  companiesLoaded: boolean;
  companySearch: string;
  companyRoleFilter: BuyerRoleFilter;
  companyActivityFilter: BuyerActivityFilter;
  companySortBy: BuyerSortBy;
  companySortDir: OrderSortDir;
  togglingCompanyId: number | null;

  // Selected Company Orders drawer/panel state
  selectedCompany: SupplierCompanyCard | null;
  companyOrders: Order[];
  companyOrdersLoading: boolean;
  companyOrdersError: string;
  companyOrderStatusFilter: string;
  companyOrderNumberFilter: string;
  companyPoNumberFilter: string;

  // Order Detail & Status transition modal state
  orderModalOpen: boolean;
  orderModalLoading: boolean;
  orderModalError: string;
  orderModalStale: boolean;
  activeOrder: Order | null;
  statusNote: string;
  updatingStatus: boolean;

  // Live Sync state
  syncStatus: LiveSyncStatus;
  syncPaused: boolean;
  lastSyncedLabel: string;
  highlightedOrderIds: number[];

  // Inventory CRUD state
  products: Product[];
  categories: Category[];
  units: Unit[];
  inventorySummary: SupplierInventorySummary;
  inventoryLoading: boolean;
  inventoryError: string;
  inventoryLoaded: boolean;
  productSearch: string;
  productCategoryFilter: string;
  productStatusFilter: string;
  productStockFilter: InventoryStockFilter;
  productSortBy: InventorySortBy;
  productSortDir: OrderSortDir;

  // Quick inline stock & price edit state
  inlineEditProductId: number | null;
  inlineEditPrice: string;
  inlineEditStock: string;
  savingInlineProductId: number | null;

  // Add/Edit Product modal state
  productModalOpen: boolean;
  productForm: ProductFormState;
  productFormErrors: Record<string, string>;
  savingProduct: boolean;
  uploadingProductImage: boolean;
  productImageUploadError: string;
  productImageDragging: boolean;
  deletingProductId: number | null;

  // Insights / Analytics state
  analytics: SupplierAnalyticsPayload | null;
  analyticsTimeframe: AnalyticsTimeframe;
  analyticsLoading: boolean;
  analyticsError: string;
  analyticsLoaded: boolean;

  init(): Promise<void>;
  destroy(): void;
  switchTab(tab: SupplierTab): Promise<void>;
  toggleLiveSync(): void;
  manualRefresh(): Promise<void>;
  reloadActiveOrder(): Promise<void>;
  isOrderHighlighted(orderId: number): boolean;

  // Unified Orders Queue methods
  loadOrdersQueue(resetPage?: boolean, silent?: boolean): Promise<void>;
  selectQueueStatus(status: string): Promise<void>;
  selectDeliverySchedule(preset: DeliverySchedulePreset): Promise<void>;
  applyQueueDatePreset(preset: DatePresetId): Promise<void>;
  isQueueDatePresetActive(preset: DatePresetId): boolean;
  clearQueueFilters(): Promise<void>;
  toggleQueueSort(column: SupplierOrderSortBy): Promise<void>;
  queueSortIndicator(column: SupplierOrderSortBy): string;
  goToQueuePage(page: number): Promise<void>;
  queuePageStart(): number;
  queuePageEnd(): number;
  queueStatusCount(statusId: string): number;
  isQueueOrderSelected(orderId: number): boolean;
  toggleQueueOrderSelection(orderId: number): void;
  allQueuePageSelected(): boolean;
  toggleSelectAllQueuePage(): void;
  clearQueueSelection(): void;
  selectedQueueActiveRevenue(): number;
  bulkStatusContext(): BulkStatusContext;
  applyBulkStatus(targetStatus: BulkTargetStatus): Promise<void>;

  // Companies methods
  loadCompanies(silent?: boolean): Promise<void>;
  clearCompanyFilters(): Promise<void>;
  toggleCompanyActive(company: SupplierCompanyCard): Promise<void>;
  openCompanyDetails(company: SupplierCompanyCard): Promise<void>;
  closeCompanyDetails(): void;
  loadCompanyOrders(silent?: boolean): Promise<void>;

  // Order detail & status methods
  openOrderModal(orderId: number): Promise<void>;
  closeOrderModal(): void;
  allowedNextStatuses(status: string): OrderStatus[];
  modalStatusActions(status: string): readonly OrderStatus[];
  canTransitionOrderTo(currentStatus: string, targetStatus: OrderStatus): boolean;
  statusActionTooltip(currentStatus: string, targetStatus: OrderStatus): string;
  transitionOrder(nextStatus: OrderStatus): Promise<void>;

  // Inventory CRUD methods
  loadInventory(silent?: boolean): Promise<void>;
  setProductStockFilter(filter: InventoryStockFilter): Promise<void>;
  toggleProductSortDir(): Promise<void>;
  startInlineProductEdit(product: Product): void;
  cancelInlineProductEdit(): void;
  saveInlineProductEdit(product: Product): Promise<void>;
  downloadInventoryCsv(): void;
  openCreateProductModal(): void;
  openEditProductModal(product: Product): void;
  closeProductModal(): void;
  triggerProductImagePicker(): void;
  handleProductImageFileChange(event: Event): Promise<void>;
  handleProductImageDrop(event: DragEvent): Promise<void>;
  uploadProductImage(file: File): Promise<void>;
  clearProductImage(): void;
  saveProduct(): Promise<void>;
  toggleProductActive(product: Product): Promise<void>;
  deleteProduct(product: Product): Promise<void>;

  // Insights / Analytics methods
  loadAnalytics(silent?: boolean): Promise<void>;
  setAnalyticsTimeframe(timeframe: AnalyticsTimeframe): Promise<void>;
  monthlyBarWidth(value: number): string;
  categoryBarWidth(sharePercent: number): string;
  formatAnalyticsQty(quantity: number, unitName: string, allowDecimal: boolean): string;
  editAnalyticsProduct(productId: number): Promise<void>;
  viewTopBuyerOrders(buyer: SupplierAnalyticsTopBuyer): Promise<void>;

  // Helpers
  formatPrice(amount: number): string;
  formatQty(item: OrderItem): string;
  productImageUrl(imagePath: string | null): string;
  statusLabel(status: string): string;
  statusBadgeClass(status: string): string;
  transitionButtonClass(status: OrderStatus): string;
  readonly activeOrderProgress: OrderProgressSummary | null;
  deliveryUrgency(order: Order | null | undefined): DeliveryUrgency | null;
  deliveryUrgencyLabel(order: Order | null | undefined): string;
  deliveryUrgencyBadgeClass(order: Order | null | undefined): string;
  canDownloadPackingSlip(order: Order | null | undefined): boolean;
  packingSlipUrl(orderId: number): string;
  downloadPackingSlip(order: Order | null | undefined): void;
  downloadQueueCsv(detail: 'summary' | 'items' | 'picklist'): void;
  downloadQueuePdf(mode: 'statement' | 'picklist'): void;
  downloadCompanyPdf(): void;
  downloadCompanyCsv(detail: 'summary' | 'items'): void;
}

export function supplierDashboardPage(
  initialTab: SupplierTab = 'orders'
): SupplierDashboardComponent {
  let syncController: LiveSyncController | null = null;
  let suppressSyncToastUntil = 0;

  const suppressOwnSyncToast = (): void => {
    suppressSyncToastUntil = Date.now() + 2500;
  };

  const initialQueueStatus = loadPersistedOption(
    SUPPLIER_QUEUE_STATUS_STORAGE_KEY,
    VALID_SUPPLIER_QUEUE_STATUSES,
    'all',
    'status'
  );

  return {
    activeTab: initialTab,

    queueOrders: [],
    queueSummary: { ...EMPTY_ORDERS_SUMMARY },
    queueStatusCounts: { ...EMPTY_STATUS_COUNTS },
    queuePagination: { ...EMPTY_PAGINATION },
    queueLoading: false,
    queueError: '',
    queueLoaded: false,
    queueStatusFilter: initialQueueStatus,
    queueDeliverySchedule: 'all',
    queueDateFrom: '',
    queueDateTo: '',
    queueBuyerSearch: '',
    queueOrderNumber: '',
    queuePoNumber: '',
    queueProductSearch: '',
    queueSortBy: 'ordered_at',
    queueSortDir: 'desc',
    queuePage: 1,
    queuePerPage: 15,
    selectedQueueOrderIds: [],
    bulkNote: '',
    bulkUpdating: false,
    datePresetOptions: DATE_PRESET_OPTIONS,
    deliveryScheduleOptions: DELIVERY_SCHEDULE_OPTIONS,
    queueStatusPills: QUEUE_STATUS_PILLS,

    companies: [],
    companiesSummary: { ...EMPTY_COMPANIES_SUMMARY },
    companiesLoading: false,
    companiesError: '',
    companiesLoaded: false,
    companySearch: '',
    companyRoleFilter: 'all',
    companyActivityFilter: 'all',
    companySortBy: 'orders',
    companySortDir: 'desc',
    togglingCompanyId: null,

    selectedCompany: null,
    companyOrders: [],
    companyOrdersLoading: false,
    companyOrdersError: '',
    companyOrderStatusFilter: 'all',
    companyOrderNumberFilter: '',
    companyPoNumberFilter: '',

    orderModalOpen: false,
    orderModalLoading: false,
    orderModalError: '',
    orderModalStale: false,
    activeOrder: null,
    statusNote: '',
    updatingStatus: false,

    syncStatus: 'idle',
    syncPaused: false,
    lastSyncedLabel: '',
    highlightedOrderIds: [],

    products: [],
    categories: [],
    units: [],
    inventorySummary: { ...EMPTY_INVENTORY_SUMMARY },
    inventoryLoading: false,
    inventoryError: '',
    inventoryLoaded: false,
    productSearch: '',
    productCategoryFilter: 'all',
    productStatusFilter: 'all',
    productStockFilter: 'all',
    productSortBy: 'category',
    productSortDir: 'asc',
    inlineEditProductId: null,
    inlineEditPrice: '',
    inlineEditStock: '',
    savingInlineProductId: null,

    productModalOpen: false,
    productForm: createEmptyProductForm(),
    productFormErrors: {},
    savingProduct: false,
    uploadingProductImage: false,
    productImageUploadError: '',
    productImageDragging: false,
    deletingProductId: null,

    analytics: null,
    analyticsTimeframe: '6m',
    analyticsLoading: false,
    analyticsError: '',
    analyticsLoaded: false,

    async init(): Promise<void> {
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', this.queueStatusFilter, 'all');
      } else if (this.activeTab === 'profile') {
        window.setTimeout(() => {
          window.dispatchEvent(new CustomEvent('profile-tab-activated'));
        }, 0);
      }

      if (this.activeTab === 'inventory') {
        await Promise.all([this.loadInventory(), this.loadOrdersQueue(false)]);
      } else if (this.activeTab === 'companies') {
        await this.loadCompanies();
      } else if (this.activeTab === 'insights') {
        await this.loadAnalytics();
      } else {
        await this.loadOrdersQueue(false);
      }

      const deepLinkOrderRaw = new URLSearchParams(window.location.search).get('order');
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
          const ordersChanged = next.orders_version !== prev.orders_version;
          const inventoryChanged = next.inventory_version !== prev.inventory_version;
          const shouldToast = Date.now() > suppressSyncToastUntil;
          const toast = window.Alpine.store('toast');

          const refreshes: Array<Promise<void>> = [];

          if (ordersChanged) {
            if (this.queueLoaded || this.activeTab === 'orders') {
              refreshes.push(this.loadOrdersQueue(false, true));
            }
            if (this.companiesLoaded || this.activeTab === 'companies') {
              refreshes.push(this.loadCompanies(true));
            }
            if (this.analyticsLoaded || this.activeTab === 'insights') {
              refreshes.push(this.loadAnalytics(true));
            }
            if (this.selectedCompany) {
              refreshes.push(this.loadCompanyOrders(true));
            }
            if (this.orderModalOpen && this.activeOrder) {
              if (this.statusNote.trim() !== '' || this.updatingStatus) {
                this.orderModalStale = true;
              } else {
                refreshes.push(this.reloadActiveOrder());
              }
            }

            if (next.latest_event) {
              highlightOrder(next.latest_event.order_id);
            }

            if (shouldToast) {
              const newCount = next.total_orders - prev.total_orders;
              if (newCount > 0) {
                if (newCount === 1 && next.latest_event && next.latest_event.old_status === null) {
                  const buyer = next.latest_event.buyer_name
                    ? ` from ${next.latest_event.buyer_name}`
                    : '';
                  toast.push(`New order ${next.latest_event.order_number}${buyer}`, 'info');
                } else {
                  toast.push(
                    `${newCount} new ${newCount === 1 ? 'order' : 'orders'} arrived in your queue.`,
                    'info'
                  );
                }
              } else if (
                next.latest_event &&
                next.latest_event.history_id !== prev.latest_event?.history_id
              ) {
                toast.push(
                  `Order ${next.latest_event.order_number} is now ${this.statusLabel(next.latest_event.new_status)}.`,
                  'info'
                );
              } else {
                toast.push('Order queue updated with new changes.', 'info');
              }
            }
          }

          if (inventoryChanged) {
            if (
              (this.inventoryLoaded || this.activeTab === 'inventory') &&
              !this.productModalOpen &&
              !this.savingProduct
            ) {
              refreshes.push(this.loadInventory(true));
            }
            if ((this.analyticsLoaded || this.activeTab === 'insights') && !ordersChanged) {
              refreshes.push(this.loadAnalytics(true));
            }
            if (!ordersChanged && shouldToast) {
              toast.push('Inventory catalog updated.', 'info');
            }
          }

          if (refreshes.length > 0) {
            await Promise.all(refreshes);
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
      const refreshes: Array<Promise<void>> = [];
      if (this.activeTab === 'orders') {
        refreshes.push(this.loadOrdersQueue(false, true));
      } else if (this.activeTab === 'companies') {
        refreshes.push(this.loadCompanies(true));
        if (this.selectedCompany) {
          refreshes.push(this.loadCompanyOrders(true));
        }
      } else if (this.activeTab === 'insights') {
        refreshes.push(this.loadAnalytics(true));
      } else if (this.activeTab === 'inventory') {
        refreshes.push(this.loadInventory(true));
      }
      if (this.orderModalOpen && this.activeOrder && !this.updatingStatus) {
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
        const res = await apiRequest<OrderDetailPayload>(`/supplier/orders/${this.activeOrder.id}`);
        if (res.success && res.data?.order) {
          this.activeOrder = res.data.order;
          this.orderModalStale = false;
        }
      } catch {
        // Keep current modal content if silent refresh fails transiently.
      }
    },

    isOrderHighlighted(orderId: number): boolean {
      return this.highlightedOrderIds.includes(orderId);
    },

    async switchTab(tab: SupplierTab): Promise<void> {
      this.activeTab = tab;
      const base = getBasePath();
      let targetUrl =
        this.queueStatusFilter !== 'all'
          ? `${base}/supplier?status=${encodeURIComponent(this.queueStatusFilter)}`
          : `${base}/supplier`;
      if (tab === 'inventory') {
        targetUrl = `${base}/supplier/inventory`;
      } else if (tab === 'companies' || tab === 'insights' || tab === 'profile') {
        targetUrl = `${base}/supplier?tab=${tab}`;
      }
      const currentUrl = `${window.location.pathname}${window.location.search}`;
      if (currentUrl !== targetUrl) {
        window.history.replaceState(window.history.state, '', targetUrl);
      }

      if (tab === 'orders') {
        await this.loadOrdersQueue(false, this.queueLoaded);
      } else if (tab === 'companies') {
        await this.loadCompanies(this.companiesLoaded);
      } else if (tab === 'insights') {
        await this.loadAnalytics(this.analyticsLoaded);
      } else if (tab === 'inventory') {
        await this.loadInventory(this.inventoryLoaded);
      } else if (tab === 'profile') {
        window.dispatchEvent(new CustomEvent('profile-tab-activated'));
      }
    },

    async loadOrdersQueue(resetPage = false, silent = false): Promise<void> {
      if (resetPage) {
        this.queuePage = 1;
      }

      if (!silent) {
        this.queueLoading = true;
        this.queueError = '';
      }

      const params = new URLSearchParams();
      params.set('scope', 'queue');
      if (this.queueStatusFilter !== 'all') {
        params.set('status', this.queueStatusFilter);
      }
      if (this.queueDeliverySchedule !== 'all') {
        params.set('delivery_schedule', this.queueDeliverySchedule);
      }
      if (this.queueDateFrom.trim() !== '') {
        params.set('date_from', this.queueDateFrom.trim());
      }
      if (this.queueDateTo.trim() !== '') {
        params.set('date_to', this.queueDateTo.trim());
      }
      if (this.queueBuyerSearch.trim() !== '') {
        params.set('buyer_search', this.queueBuyerSearch.trim());
      }
      if (this.queueOrderNumber.trim() !== '') {
        params.set('order_number', this.queueOrderNumber.trim());
      }
      if (this.queuePoNumber.trim() !== '') {
        params.set('po_number', this.queuePoNumber.trim());
      }
      if (this.queueProductSearch.trim() !== '') {
        params.set('product_search', this.queueProductSearch.trim());
      }
      params.set('sort_by', this.queueSortBy);
      params.set('sort_dir', this.queueSortDir);
      params.set('page', String(this.queuePage));
      params.set('per_page', String(this.queuePerPage));

      try {
        const res = await apiRequest<SupplierOrdersPayload>(
          `/supplier/orders?${params.toString()}`
        );
        if (!res.success || !res.data) {
          if (!silent) {
            this.queueError = res.message ?? 'Unable to load incoming orders queue.';
            this.queueOrders = [];
            this.queueSummary = { ...EMPTY_ORDERS_SUMMARY };
            this.queueStatusCounts = { ...EMPTY_STATUS_COUNTS };
            this.queuePagination = { ...EMPTY_PAGINATION };
            this.selectedQueueOrderIds = [];
          }
          return;
        }

        this.queueOrders = res.data.orders;
        this.queueSummary = res.data.summary;
        this.queueStatusCounts = res.data.status_counts;
        this.queuePagination = res.data.pagination;
        this.queuePage = res.data.pagination.page;
        this.queueLoaded = true;
        this.queueError = '';

        // Retain only selections that remain visible on the current page
        const visibleIds = new Set(this.queueOrders.map((o) => o.id));
        this.selectedQueueOrderIds = this.selectedQueueOrderIds.filter((id) => visibleIds.has(id));
      } catch {
        if (!silent) {
          this.queueError = 'Network error while loading incoming orders.';
        }
      } finally {
        if (!silent) {
          this.queueLoading = false;
        }
      }
    },

    async selectQueueStatus(status: string): Promise<void> {
      const normalized = (VALID_SUPPLIER_QUEUE_STATUSES as readonly string[]).includes(status)
        ? status
        : 'all';
      this.queueStatusFilter = normalized;
      savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, normalized);
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', normalized, 'all');
      }
      this.selectedQueueOrderIds = [];
      await this.loadOrdersQueue(true);
    },

    async selectDeliverySchedule(preset: DeliverySchedulePreset): Promise<void> {
      this.queueDeliverySchedule = preset;
      this.selectedQueueOrderIds = [];
      await this.loadOrdersQueue(true);
    },

    async applyQueueDatePreset(preset: DatePresetId): Promise<void> {
      const range = computeDatePresetRange(preset);
      this.queueDateFrom = range.dateFrom;
      this.queueDateTo = range.dateTo;
      await this.loadOrdersQueue(true);
    },

    isQueueDatePresetActive(preset: DatePresetId): boolean {
      return detectActiveDatePreset(this.queueDateFrom, this.queueDateTo) === preset;
    },

    async clearQueueFilters(): Promise<void> {
      this.queueStatusFilter = 'all';
      savePersistedOption(SUPPLIER_QUEUE_STATUS_STORAGE_KEY, 'all');
      if (this.activeTab === 'orders') {
        syncUrlQueryParam('status', 'all', 'all');
      }
      this.queueDeliverySchedule = 'all';
      this.queueDateFrom = '';
      this.queueDateTo = '';
      this.queueBuyerSearch = '';
      this.queueOrderNumber = '';
      this.queuePoNumber = '';
      this.queueProductSearch = '';
      this.queueSortBy = 'ordered_at';
      this.queueSortDir = 'desc';
      this.selectedQueueOrderIds = [];
      await this.loadOrdersQueue(true);
    },

    async toggleQueueSort(column: SupplierOrderSortBy): Promise<void> {
      if (this.queueSortBy === column) {
        this.queueSortDir = this.queueSortDir === 'desc' ? 'asc' : 'desc';
      } else {
        this.queueSortBy = column;
        this.queueSortDir = column === 'requested_delivery_date' ? 'asc' : 'desc';
      }
      await this.loadOrdersQueue(true);
    },

    queueSortIndicator(column: SupplierOrderSortBy): string {
      if (this.queueSortBy !== column) {
        return '';
      }
      return this.queueSortDir === 'asc' ? '↑' : '↓';
    },

    async goToQueuePage(page: number): Promise<void> {
      if (
        page < 1 ||
        (this.queuePagination.total_pages > 0 && page > this.queuePagination.total_pages)
      ) {
        return;
      }
      this.queuePage = page;
      this.selectedQueueOrderIds = [];
      await this.loadOrdersQueue(false);
    },

    queuePageStart(): number {
      if (this.queuePagination.total === 0) {
        return 0;
      }
      return (this.queuePagination.page - 1) * this.queuePagination.per_page + 1;
    },

    queuePageEnd(): number {
      return Math.min(
        this.queuePagination.page * this.queuePagination.per_page,
        this.queuePagination.total
      );
    },

    queueStatusCount(statusId: string): number {
      const counts = this.queueStatusCounts;
      switch (statusId) {
        case 'pending':
          return counts.pending;
        case 'received':
          return counts.received;
        case 'in_progress':
          return counts.in_progress;
        case 'shipping':
          return counts.shipping;
        case 'delivered':
          return counts.delivered;
        case 'declined':
          return counts.declined;
        case 'cancelled':
          return counts.cancelled;
        default:
          return counts.all;
      }
    },

    isQueueOrderSelected(orderId: number): boolean {
      return this.selectedQueueOrderIds.includes(orderId);
    },

    toggleQueueOrderSelection(orderId: number): void {
      if (this.selectedQueueOrderIds.includes(orderId)) {
        this.selectedQueueOrderIds = this.selectedQueueOrderIds.filter((id) => id !== orderId);
      } else {
        this.selectedQueueOrderIds = [...this.selectedQueueOrderIds, orderId];
      }
    },

    allQueuePageSelected(): boolean {
      if (this.queueOrders.length === 0) {
        return false;
      }
      return this.queueOrders.every((o) => this.selectedQueueOrderIds.includes(o.id));
    },

    toggleSelectAllQueuePage(): void {
      if (this.allQueuePageSelected()) {
        this.selectedQueueOrderIds = [];
      } else {
        this.selectedQueueOrderIds = this.queueOrders.map((o) => o.id);
      }
    },

    clearQueueSelection(): void {
      this.selectedQueueOrderIds = [];
      this.bulkNote = '';
    },

    selectedQueueActiveRevenue(): number {
      if (this.selectedQueueOrderIds.length === 0) {
        return this.queueSummary.active_revenue;
      }
      const includeExcluded =
        this.queueStatusFilter === 'declined' || this.queueStatusFilter === 'cancelled';
      const selectedSet = new Set(this.selectedQueueOrderIds);
      let cents = 0;
      for (const order of this.queueOrders) {
        if (!selectedSet.has(order.id)) {
          continue;
        }
        const isExcluded = order.status === 'declined' || order.status === 'cancelled';
        if (includeExcluded || !isExcluded) {
          cents += Math.round(order.total_amount * 100);
        }
      }
      return Math.round(cents) / 100;
    },

    bulkStatusContext(): BulkStatusContext {
      if (this.selectedQueueOrderIds.length === 0) {
        return computeBulkStatusContext([]);
      }
      const selectedSet = new Set(this.selectedQueueOrderIds);
      const selectedOrders = this.queueOrders.filter((order) => selectedSet.has(order.id));
      return computeBulkStatusContext(selectedOrders);
    },

    async applyBulkStatus(targetStatus: BulkTargetStatus): Promise<void> {
      if (this.bulkUpdating || this.selectedQueueOrderIds.length === 0) {
        return;
      }

      const toast = window.Alpine.store('toast');
      const ctx = this.bulkStatusContext();
      const action = ctx.actions.find((item) => item.status === targetStatus);
      if (!action || action.eligibleCount === 0) {
        toast.push('None of the selected orders are eligible for that status change.', 'info');
        return;
      }

      const count = action.eligibleCount;
      if (count > 15) {
        toast.push(
          'You can update at most 15 orders in a single bulk action. Please process in smaller batches.',
          'error'
        );
        return;
      }

      const label = action.statusLabel;
      const title =
        action.skippedCount > 0
          ? `Mark ${count} of ${ctx.selectedCount} Selected Orders as ${label}?`
          : `Mark ${count} ${count === 1 ? 'Order' : 'Orders'} as ${label}?`;
      const message =
        action.skippedCount > 0
          ? `This will update ${count} eligible ${count === 1 ? 'order' : 'orders'} to "${label}" and notify each buyer by email. ${action.skippedCount} ineligible ${action.skippedCount === 1 ? 'order' : 'orders'} will remain unchanged.`
          : `This will update ${count} selected ${count === 1 ? 'order' : 'orders'} to "${label}" and notify each buyer by email.`;

      const confirmed = await window.Alpine.store('confirm').ask({
        title,
        message,
        confirmLabel: `Mark ${label}`,
        variant: 'primary',
      });
      if (!confirmed) {
        return;
      }

      this.bulkUpdating = true;

      try {
        const res = await apiRequest<SupplierBulkStatusPayload>('/supplier/orders/bulk-status', {
          method: 'POST',
          body: JSON.stringify({
            order_ids: action.eligibleOrderIds,
            status: targetStatus,
            note: this.bulkNote.trim(),
          }),
        });

        if (!res.success || !res.data) {
          toast.push(res.message ?? 'Bulk status update failed.', 'error');
          return;
        }

        const updatedCount = res.data.summary.updated_count;
        toast.push(res.data.message, updatedCount > 0 ? 'success' : 'info');
        this.selectedQueueOrderIds = [];
        this.bulkNote = '';
        suppressOwnSyncToast();
        broadcastSyncSignal('orders');

        const refreshes: Array<Promise<void>> = [this.loadOrdersQueue(false)];
        if (this.companiesLoaded) {
          refreshes.push(this.loadCompanies(true));
        }
        if (this.selectedCompany) {
          refreshes.push(this.loadCompanyOrders(true));
        }
        if (syncController) {
          refreshes.push(syncController.checkNow());
        }
        await Promise.all(refreshes);
      } catch {
        toast.push('Network error during bulk status update.', 'error');
      } finally {
        this.bulkUpdating = false;
      }
    },

    async loadCompanies(silent = false): Promise<void> {
      if (!silent) {
        this.companiesLoading = true;
        this.companiesError = '';
      }

      const params = new URLSearchParams();
      if (this.companySearch.trim() !== '') {
        params.set('search', this.companySearch.trim());
      }
      if (this.companyRoleFilter !== 'all') {
        params.set('role', this.companyRoleFilter);
      }
      if (this.companyActivityFilter !== 'all') {
        params.set('activity', this.companyActivityFilter);
      }
      params.set('sort_by', this.companySortBy);
      params.set('sort_dir', this.companySortBy === 'name' ? 'asc' : this.companySortDir);
      const qs = params.toString();
      const path = qs !== '' ? `/supplier/companies?${qs}` : '/supplier/companies';

      try {
        const res = await apiRequest<SupplierCompaniesPayload>(path);
        if (!res.success || !res.data) {
          if (!silent) {
            this.companiesError = res.message ?? 'Unable to load customer and company accounts.';
            this.companies = [];
            this.companiesSummary = { ...EMPTY_COMPANIES_SUMMARY };
          }
          return;
        }
        this.companies = res.data.companies;
        this.companiesSummary = res.data.summary;
        this.companiesLoaded = true;
        this.companiesError = '';

        // Refresh selectedCompany card stats if open
        if (this.selectedCompany) {
          const updated = this.companies.find((c) => c.id === this.selectedCompany?.id);
          if (updated) {
            this.selectedCompany = updated;
          }
        }
      } catch {
        if (!silent) {
          this.companiesError = 'Network error while loading companies.';
        }
      } finally {
        if (!silent) {
          this.companiesLoading = false;
        }
      }
    },

    async clearCompanyFilters(): Promise<void> {
      this.companySearch = '';
      this.companyRoleFilter = 'all';
      this.companyActivityFilter = 'all';
      this.companySortBy = 'orders';
      this.companySortDir = 'desc';
      await this.loadCompanies();
    },

    async toggleCompanyActive(company: SupplierCompanyCard): Promise<void> {
      if (this.togglingCompanyId !== null) {
        return;
      }
      const nextActive = !company.is_active;
      const detail = nextActive
        ? 'They will be able to sign in and place new orders again.'
        : 'They will be blocked from signing in and placing new orders until reactivated.';
      const confirmed = await window.Alpine.store('confirm').ask({
        title: nextActive ? 'Reactivate Buyer Account?' : 'Suspend Buyer Account?',
        message: `Are you sure you want to ${nextActive ? 'reactivate' : 'suspend'} "${company.display_name}"? ${detail}`,
        confirmLabel: nextActive ? 'Reactivate' : 'Suspend Account',
        variant: nextActive ? 'primary' : 'danger',
      });
      if (!confirmed) {
        return;
      }

      this.togglingCompanyId = company.id;
      const toast = window.Alpine.store('toast');

      try {
        const res = await apiRequest<CompanyStatusMutationPayload>(
          `/supplier/companies/${company.id}/status`,
          {
            method: 'PATCH',
            body: JSON.stringify({ is_active: nextActive }),
          }
        );

        if (!res.success || !res.data?.company) {
          toast.push(res.message ?? 'Could not update buyer account status.', 'error');
          return;
        }

        toast.push(res.data.message, 'success');
        if (this.selectedCompany && this.selectedCompany.id === company.id) {
          this.selectedCompany = res.data.company;
        }
        await this.loadCompanies(true);
      } catch {
        toast.push('Network error while updating buyer account status.', 'error');
      } finally {
        this.togglingCompanyId = null;
      }
    },

    async openCompanyDetails(company: SupplierCompanyCard): Promise<void> {
      this.selectedCompany = company;
      this.companyOrderStatusFilter = 'all';
      this.companyOrderNumberFilter = '';
      this.companyPoNumberFilter = '';

      // Wait for Alpine to mount the Order History panel, then smoothly position it for the active viewport
      window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
          const panel = document.getElementById('supplier-company-order-history');
          if (!panel) {
            return;
          }
          const header = document.querySelector('header');
          const headerHeight = header ? header.getBoundingClientRect().height : 64;
          const viewportWidth = window.innerWidth;
          const topGap = viewportWidth < 640 ? 12 : viewportWidth < 1024 ? 16 : 20;
          const targetTop = Math.max(
            0,
            window.scrollY + panel.getBoundingClientRect().top - headerHeight - topGap
          );
          const prefersReducedMotion =
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

          window.scrollTo({
            top: targetTop,
            behavior: prefersReducedMotion ? 'auto' : 'smooth',
          });
        });
      });

      await this.loadCompanyOrders();
    },

    closeCompanyDetails(): void {
      this.selectedCompany = null;
      this.companyOrders = [];
      this.companyOrdersError = '';
    },

    async loadCompanyOrders(silent = false): Promise<void> {
      if (!this.selectedCompany) {
        return;
      }

      if (!silent) {
        this.companyOrdersLoading = true;
        this.companyOrdersError = '';
      }

      const params = new URLSearchParams();
      if (this.companyOrderStatusFilter !== 'all') {
        params.set('status', this.companyOrderStatusFilter);
      }
      if (this.companyOrderNumberFilter.trim() !== '') {
        params.set('order_number', this.companyOrderNumberFilter.trim());
      }
      if (this.companyPoNumberFilter.trim() !== '') {
        params.set('po_number', this.companyPoNumberFilter.trim());
      }
      const qs = params.toString();
      const basePath = `/supplier/companies/${this.selectedCompany.id}/orders`;
      const path = qs !== '' ? `${basePath}?${qs}` : basePath;

      try {
        const res = await apiRequest<CompanyOrdersPayload>(path);
        if (!res.success || !res.data) {
          if (!silent) {
            this.companyOrdersError = res.message ?? 'Unable to load orders for this account.';
            this.companyOrders = [];
          }
          return;
        }
        this.selectedCompany = res.data.company;
        this.companyOrders = res.data.orders;
        this.companyOrdersError = '';
      } catch {
        if (!silent) {
          this.companyOrdersError = 'Network error while loading company orders.';
        }
      } finally {
        if (!silent) {
          this.companyOrdersLoading = false;
        }
      }
    },

    async openOrderModal(orderId: number): Promise<void> {
      this.orderModalOpen = true;
      pushModalHistory('supplier:order-detail', () => {
        this.closeOrderModal();
      });
      this.orderModalLoading = true;
      this.orderModalError = '';
      this.orderModalStale = false;
      this.activeOrder = null;
      this.statusNote = '';

      try {
        const res = await apiRequest<OrderDetailPayload>(`/supplier/orders/${orderId}`);
        if (!res.success || !res.data?.order) {
          this.orderModalError = res.message ?? 'Unable to load order details.';
          return;
        }
        this.activeOrder = res.data.order;
      } catch {
        this.orderModalError = 'Network error while loading order details.';
      } finally {
        this.orderModalLoading = false;
      }
    },

    closeOrderModal(): void {
      this.orderModalOpen = false;
      popModalHistory('supplier:order-detail');
      this.orderModalStale = false;
      this.activeOrder = null;
      this.orderModalError = '';
      this.statusNote = '';
    },

    allowedNextStatuses(status: string): OrderStatus[] {
      return ALLOWED_TRANSITIONS[status as OrderStatus] ?? [];
    },

    modalStatusActions(status: string): readonly OrderStatus[] {
      return this.allowedNextStatuses(status).length > 0 ? MODAL_LINEAR_STATUS_ACTIONS : [];
    },

    canTransitionOrderTo(currentStatus: string, targetStatus: OrderStatus): boolean {
      return this.allowedNextStatuses(currentStatus).includes(targetStatus);
    },

    statusActionTooltip(currentStatus: string, targetStatus: OrderStatus): string {
      if (this.canTransitionOrderTo(currentStatus, targetStatus)) {
        return '';
      }
      const currentIdx = LINEAR_STAGE_ORDER.indexOf(currentStatus as OrderStatus);
      const targetIdx = LINEAR_STAGE_ORDER.indexOf(targetStatus);
      if (currentIdx >= 0 && targetIdx >= 0 && targetIdx <= currentIdx) {
        return 'Stage already completed';
      }
      return 'Complete the previous fulfillment stage first';
    },

    async transitionOrder(nextStatus: OrderStatus): Promise<void> {
      if (
        !this.activeOrder ||
        this.updatingStatus ||
        !this.canTransitionOrderTo(this.activeOrder.status, nextStatus)
      ) {
        return;
      }

      if (nextStatus === 'declined') {
        const confirmed = await window.Alpine.store('confirm').ask({
          title: `Decline Order ${this.activeOrder.order_number}?`,
          message:
            'Reserved stock will be restored to inventory and the buyer will be notified by email.',
          confirmLabel: 'Decline Order',
          variant: 'danger',
        });
        if (!confirmed) {
          return;
        }
      }

      this.updatingStatus = true;
      const toast = window.Alpine.store('toast');

      try {
        const res = await apiRequest<OrderStatusUpdatePayload>(
          `/supplier/orders/${this.activeOrder.id}/status`,
          {
            method: 'PATCH',
            body: JSON.stringify({
              status: nextStatus,
              note: this.statusNote.trim(),
            }),
          }
        );

        if (!res.success || !res.data?.order) {
          toast.push(res.message ?? 'Unable to update order status.', 'error');
          return;
        }

        this.activeOrder = res.data.order;
        this.orderModalStale = false;
        this.statusNote = '';
        toast.push(res.data.message, 'success');
        suppressOwnSyncToast();
        broadcastSyncSignal('orders');

        const refreshes: Array<Promise<void>> = [];
        if (this.queueLoaded) {
          refreshes.push(this.loadOrdersQueue(false, true));
        }
        if (this.selectedCompany) {
          refreshes.push(this.loadCompanyOrders(true));
        }
        if (this.companiesLoaded) {
          refreshes.push(this.loadCompanies(true));
        }
        if (this.inventoryLoaded && nextStatus === 'declined') {
          refreshes.push(this.loadInventory(true));
        }
        if (syncController) {
          refreshes.push(syncController.checkNow());
        }
        await Promise.all(refreshes);
      } catch {
        toast.push('Network error while updating order status.', 'error');
      } finally {
        this.updatingStatus = false;
      }
    },

    async loadInventory(silent = false): Promise<void> {
      if (!silent) {
        this.inventoryLoading = true;
        this.inventoryError = '';
      }

      const params = new URLSearchParams();
      if (this.productCategoryFilter !== 'all') {
        params.set('category', this.productCategoryFilter);
      }
      if (this.productStatusFilter !== 'all') {
        params.set('status', this.productStatusFilter);
      }
      if (this.productStockFilter !== 'all') {
        params.set('stock_filter', this.productStockFilter);
      }
      if (this.productSearch.trim() !== '') {
        params.set('search', this.productSearch.trim());
      }
      params.set('sort_by', this.productSortBy);
      params.set('sort_dir', this.productSortDir);
      const qs = params.toString();
      const path = qs !== '' ? `/supplier/products?${qs}` : '/supplier/products';

      try {
        const res = await apiRequest<SupplierProductsPayload>(path);
        if (!res.success || !res.data) {
          if (!silent) {
            this.inventoryError = res.message ?? 'Unable to load product inventory.';
          }
          return;
        }

        this.products = res.data.products;
        this.categories = res.data.categories;
        this.units = res.data.units;
        this.inventorySummary = res.data.summary;
        this.inventoryLoaded = true;
        this.inventoryError = '';
      } catch {
        if (!silent) {
          this.inventoryError = 'Network error while loading inventory.';
        }
      } finally {
        if (!silent) {
          this.inventoryLoading = false;
        }
      }
    },

    async setProductStockFilter(filter: InventoryStockFilter): Promise<void> {
      this.productStockFilter = this.productStockFilter === filter ? 'all' : filter;
      await this.loadInventory();
    },

    async toggleProductSortDir(): Promise<void> {
      this.productSortDir = this.productSortDir === 'asc' ? 'desc' : 'asc';
      await this.loadInventory();
    },

    startInlineProductEdit(product: Product): void {
      this.inlineEditProductId = product.id;
      this.inlineEditPrice = product.unit_price.toFixed(2);
      this.inlineEditStock = String(product.stock_quantity);
    },

    cancelInlineProductEdit(): void {
      this.inlineEditProductId = null;
      this.inlineEditPrice = '';
      this.inlineEditStock = '';
    },

    async saveInlineProductEdit(product: Product): Promise<void> {
      if (this.savingInlineProductId !== null) {
        return;
      }

      const toast = window.Alpine.store('toast');
      const parsedPrice = Number(this.inlineEditPrice);
      const parsedStock = Number(this.inlineEditStock);

      if (!Number.isFinite(parsedPrice) || parsedPrice < 0 || parsedPrice > 999999.99) {
        toast.push('Enter a valid non-negative ZAR price.', 'error');
        return;
      }
      if (!Number.isFinite(parsedStock) || parsedStock < 0 || parsedStock > 999999.99) {
        toast.push('Enter a valid non-negative stock quantity.', 'error');
        return;
      }

      this.savingInlineProductId = product.id;
      try {
        const res = await apiRequest<ProductMutationPayload>(`/supplier/products/${product.id}`, {
          method: 'PATCH',
          body: JSON.stringify({
            unit_price: parsedPrice,
            stock_quantity: parsedStock,
          }),
        });

        if (!res.success || !res.data?.product) {
          toast.push(res.message ?? 'Could not update product price and stock.', 'error');
          return;
        }

        toast.push(`Updated ${res.data.product.description}.`, 'success');
        this.cancelInlineProductEdit();
        suppressOwnSyncToast();
        broadcastSyncSignal('inventory');
        const refreshJobs: Array<Promise<void>> = [this.loadInventory(true)];
        if (this.analyticsLoaded || this.activeTab === 'insights') {
          refreshJobs.push(this.loadAnalytics(true));
        }
        await Promise.all(refreshJobs);
        void syncController?.checkNow();
      } catch {
        toast.push('Network error while saving inline product edit.', 'error');
      } finally {
        this.savingInlineProductId = null;
      }
    },

    downloadInventoryCsv(): void {
      const params = new URLSearchParams();
      if (this.productCategoryFilter !== 'all') {
        params.set('category', this.productCategoryFilter);
      }
      if (this.productStatusFilter !== 'all') {
        params.set('status', this.productStatusFilter);
      }
      if (this.productStockFilter !== 'all') {
        params.set('stock_filter', this.productStockFilter);
      }
      if (this.productSearch.trim() !== '') {
        params.set('search', this.productSearch.trim());
      }
      params.set('sort_by', this.productSortBy);
      params.set('sort_dir', this.productSortDir);

      window.location.assign(`${getBasePath()}/api/v1/supplier/products/csv?${params.toString()}`);
    },

    openCreateProductModal(): void {
      const form = createEmptyProductForm();
      const firstCategory = this.categories[0];
      if (firstCategory) {
        form.category_id = String(firstCategory.id);
      }
      const firstUnit = this.units[0];
      if (firstUnit) {
        form.unit_id = String(firstUnit.id);
      }
      this.productForm = form;
      this.productFormErrors = {};
      this.uploadingProductImage = false;
      this.productImageUploadError = '';
      this.productImageDragging = false;
      const input = document.getElementById('prod-image-file') as HTMLInputElement | null;
      if (input) {
        input.value = '';
      }
      this.productModalOpen = true;
      pushModalHistory('supplier:product-modal', () => {
        this.closeProductModal();
      });
    },

    openEditProductModal(product: Product): void {
      this.productForm = {
        id: product.id,
        description: product.description,
        category_id: String(product.category_id),
        unit_id: String(product.unit_id),
        sku: product.sku,
        unit_price: product.unit_price.toFixed(2),
        stock_quantity: String(product.stock_quantity),
        image_path: product.image_path ?? '',
        is_active: product.is_active,
      };
      this.productFormErrors = {};
      this.uploadingProductImage = false;
      this.productImageUploadError = '';
      this.productImageDragging = false;
      const input = document.getElementById('prod-image-file') as HTMLInputElement | null;
      if (input) {
        input.value = '';
      }
      this.productModalOpen = true;
      pushModalHistory('supplier:product-modal', () => {
        this.closeProductModal();
      });
    },

    closeProductModal(): void {
      this.productModalOpen = false;
      popModalHistory('supplier:product-modal');
      this.productFormErrors = {};
      this.uploadingProductImage = false;
      this.productImageUploadError = '';
      this.productImageDragging = false;
      const input = document.getElementById('prod-image-file') as HTMLInputElement | null;
      if (input) {
        input.value = '';
      }
    },

    triggerProductImagePicker(): void {
      if (this.uploadingProductImage || this.savingProduct) {
        return;
      }
      const input = document.getElementById('prod-image-file') as HTMLInputElement | null;
      input?.click();
    },

    async handleProductImageFileChange(event: Event): Promise<void> {
      const input = event.target as HTMLInputElement | null;
      const file = input?.files?.[0] ?? null;
      if (!file) {
        return;
      }
      await this.uploadProductImage(file);
      if (input) {
        input.value = '';
      }
    },

    async handleProductImageDrop(event: DragEvent): Promise<void> {
      this.productImageDragging = false;
      const file = event.dataTransfer?.files?.[0] ?? null;
      if (!file) {
        return;
      }
      await this.uploadProductImage(file);
    },

    async uploadProductImage(file: File): Promise<void> {
      if (this.uploadingProductImage) {
        return;
      }

      this.productImageUploadError = '';
      if (this.productFormErrors.image_path) {
        const nextErrors = { ...this.productFormErrors };
        delete nextErrors.image_path;
        this.productFormErrors = nextErrors;
      }

      const validationError = validateProductImageFile(file);
      if (validationError !== null) {
        this.productImageUploadError = validationError;
        window.Alpine.store('toast').push(validationError, 'error');
        return;
      }

      this.uploadingProductImage = true;
      const toast = window.Alpine.store('toast');

      try {
        const formData = new FormData();
        formData.append('image', file);
        const descriptionHint = this.productForm.description.trim();
        if (descriptionHint !== '') {
          formData.append('description', descriptionHint);
        }

        const res = await apiRequest<ProductImageUploadPayload>('/supplier/products/image', {
          method: 'POST',
          body: formData,
        });

        if (!res.success || !res.data?.image_path) {
          const message = res.errors?.image ?? res.message ?? 'Could not upload product image.';
          this.productImageUploadError = message;
          toast.push(message, 'error');
          return;
        }

        this.productForm.image_path = res.data.image_path;
        this.productImageUploadError = '';
        toast.push(res.data.message ?? 'Product image uploaded.', 'success');
      } catch {
        this.productImageUploadError = 'Network error while uploading product image.';
        toast.push(this.productImageUploadError, 'error');
      } finally {
        this.uploadingProductImage = false;
      }
    },

    clearProductImage(): void {
      this.productForm.image_path = '';
      this.productImageUploadError = '';
      const input = document.getElementById('prod-image-file') as HTMLInputElement | null;
      if (input) {
        input.value = '';
      }
    },

    async saveProduct(): Promise<void> {
      if (this.savingProduct || this.uploadingProductImage) {
        return;
      }

      this.savingProduct = true;
      this.productFormErrors = {};
      const toast = window.Alpine.store('toast');

      const isEdit = this.productForm.id !== null;
      const endpoint = isEdit ? `/supplier/products/${this.productForm.id}` : '/supplier/products';
      const method = isEdit ? 'PATCH' : 'POST';

      const payload: Record<string, unknown> = {
        description: this.productForm.description.trim(),
        category_id: Number(this.productForm.category_id),
        unit_id: Number(this.productForm.unit_id),
        unit_price: Number(this.productForm.unit_price),
        stock_quantity: Number(this.productForm.stock_quantity),
        image_path: this.productForm.image_path.trim(),
        is_active: this.productForm.is_active,
      };
      if (this.productForm.sku.trim() !== '') {
        payload.sku = this.productForm.sku.trim();
      }

      try {
        const res = await apiRequest<ProductMutationPayload>(endpoint, {
          method,
          body: JSON.stringify(payload),
        });

        if (!res.success) {
          this.productFormErrors = res.errors ?? {};
          toast.push(res.message ?? 'Could not save product.', 'error');
          return;
        }

        toast.push(res.data?.message ?? 'Product saved.', 'success');
        this.productModalOpen = false;
        popModalHistory('supplier:product-modal');
        suppressOwnSyncToast();
        broadcastSyncSignal('inventory');
        const refreshJobs: Array<Promise<void>> = [this.loadInventory(true)];
        if (this.analyticsLoaded || this.activeTab === 'insights') {
          refreshJobs.push(this.loadAnalytics(true));
        }
        await Promise.all(refreshJobs);
        void syncController?.checkNow();
      } catch {
        toast.push('Network error while saving product.', 'error');
      } finally {
        this.savingProduct = false;
      }
    },

    async toggleProductActive(product: Product): Promise<void> {
      const toast = window.Alpine.store('toast');
      try {
        const res = await apiRequest<ProductMutationPayload>(`/supplier/products/${product.id}`, {
          method: 'PATCH',
          body: JSON.stringify({ is_active: !product.is_active }),
        });

        if (!res.success || !res.data?.product) {
          toast.push(res.message ?? 'Could not update product status.', 'error');
          return;
        }

        toast.push(
          `${res.data.product.description} is now ${res.data.product.is_active ? 'active' : 'inactive'}.`,
          'success'
        );
        suppressOwnSyncToast();
        broadcastSyncSignal('inventory');
        await this.loadInventory(true);
        void syncController?.checkNow();
      } catch {
        toast.push('Network error while updating product visibility.', 'error');
      }
    },

    async deleteProduct(product: Product): Promise<void> {
      const confirmed = await window.Alpine.store('confirm').ask({
        title: `Delete "${product.description}"?`,
        message:
          'If this product appears on past invoices, it will be deactivated instead of permanently removed.',
        confirmLabel: 'Delete Product',
        variant: 'danger',
      });
      if (!confirmed) {
        return;
      }

      this.deletingProductId = product.id;
      const toast = window.Alpine.store('toast');

      try {
        const res = await apiRequest<ProductDeletePayload>(`/supplier/products/${product.id}`, {
          method: 'DELETE',
        });

        if (!res.success || !res.data) {
          toast.push(res.message ?? 'Could not delete product.', 'error');
          return;
        }

        toast.push(res.data.message, res.data.action === 'deleted' ? 'success' : 'info');
        suppressOwnSyncToast();
        broadcastSyncSignal('inventory');
        await this.loadInventory(true);
        void syncController?.checkNow();
      } catch {
        toast.push('Network error while deleting product.', 'error');
      } finally {
        this.deletingProductId = null;
      }
    },

    async loadAnalytics(silent = false): Promise<void> {
      if (!silent) {
        this.analyticsLoading = true;
        this.analyticsError = '';
      }

      try {
        const res = await apiRequest<SupplierAnalyticsPayload>(
          `/supplier/analytics?timeframe=${encodeURIComponent(this.analyticsTimeframe)}`
        );
        if (!res.success || !res.data) {
          if (!silent) {
            this.analyticsError = res.message ?? 'Unable to load supplier analytics.';
          }
          return;
        }
        this.analytics = res.data;
        this.analyticsError = '';
        this.analyticsLoaded = true;
      } catch {
        if (!silent) {
          this.analyticsError = 'Network error while loading supplier analytics.';
        }
      } finally {
        if (!silent) {
          this.analyticsLoading = false;
        }
      }
    },

    async setAnalyticsTimeframe(timeframe: AnalyticsTimeframe): Promise<void> {
      if (this.analyticsTimeframe === timeframe && this.analyticsLoaded) {
        return;
      }
      this.analyticsTimeframe = timeframe;
      await this.loadAnalytics(false);
    },

    monthlyBarWidth(value: number): string {
      if (!this.analytics || this.analytics.monthly_trend.length === 0) {
        return '0%';
      }
      const maxVal = Math.max(...this.analytics.monthly_trend.map((pt) => pt.total_revenue), 0);
      return `${computeBarWidthPercent(value, maxVal)}%`;
    },

    categoryBarWidth(sharePercent: number): string {
      return `${computeBarWidthPercent(sharePercent, 100)}%`;
    },

    formatAnalyticsQty(quantity: number, unitName: string, allowDecimal: boolean): string {
      const unit = unitName || 'Unit';
      if (allowDecimal || unit.toLowerCase() === 'kg') {
        return `${quantity.toFixed(1)} ${unit}`;
      }
      return `${Math.round(quantity)} ${unit}`;
    },

    async editAnalyticsProduct(productId: number): Promise<void> {
      if (!this.inventoryLoaded || this.products.length === 0) {
        await this.loadInventory(false);
      }
      const product = this.products.find((p) => p.id === productId);
      if (!product) {
        window.Alpine.store('toast').push(
          'Product could not be found in the current inventory list.',
          'error'
        );
        return;
      }
      this.openEditProductModal(product);
    },

    async viewTopBuyerOrders(buyer: SupplierAnalyticsTopBuyer): Promise<void> {
      await this.switchTab('companies');
      if (!this.companiesLoaded || this.companies.length === 0) {
        await this.loadCompanies(false);
      }
      const existing = this.companies.find((c) => c.id === buyer.user_id);
      if (existing) {
        await this.openCompanyDetails(existing);
        return;
      }
      await this.openCompanyDetails({
        id: buyer.user_id,
        role: buyer.role === 'company' ? 'company' : 'customer',
        company_name: buyer.company_name,
        contact_name: buyer.contact_name,
        display_name: buyer.display_name,
        email: buyer.email,
        phone: null,
        location: buyer.location,
        email_verified_at: null,
        is_active: true,
        total_orders: buyer.order_count,
        pending_orders: 0,
        received_orders: 0,
        in_progress_orders: 0,
        delivered_orders: buyer.delivered_count,
        declined_orders: 0,
        cancelled_orders: 0,
        total_spend: buyer.total_revenue,
        last_ordered_at: buyer.last_ordered_at,
      });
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

    productImageUrl(imagePath: string | null): string {
      if (!imagePath) {
        return '';
      }
      if (imagePath.startsWith('http://') || imagePath.startsWith('https://')) {
        return imagePath;
      }
      return `${getBasePath()}/${imagePath.replace(/^\/+/, '')}`;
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

    transitionButtonClass(status: OrderStatus): string {
      switch (status) {
        case 'delivered':
          return 'bg-emerald-700 hover:bg-emerald-600 text-white';
        case 'declined':
          return 'bg-red-600 hover:bg-red-500 text-white';
        case 'shipping':
          return 'bg-indigo-700 hover:bg-indigo-600 text-white';
        case 'in_progress':
          return 'bg-blue-700 hover:bg-blue-600 text-white';
        default:
          return 'bg-amber-600 hover:bg-amber-500 text-white';
      }
    },

    get activeOrderProgress(): OrderProgressSummary | null {
      return this.activeOrder ? buildOrderProgress(this.activeOrder) : null;
    },

    deliveryUrgency(order: Order | null | undefined): DeliveryUrgency | null {
      return getDeliveryUrgency(order);
    },

    deliveryUrgencyLabel(order: Order | null | undefined): string {
      return getDeliveryUrgencyLabel(getDeliveryUrgency(order));
    },

    deliveryUrgencyBadgeClass(order: Order | null | undefined): string {
      return getDeliveryUrgencyBadgeClass(getDeliveryUrgency(order));
    },

    canDownloadPackingSlip(order: Order | null | undefined): boolean {
      return canDownloadPackingSlip(order);
    },

    packingSlipUrl(orderId: number): string {
      return `${getBasePath()}/api/v1/supplier/orders/${orderId}/packing-slip`;
    },

    downloadPackingSlip(order: Order | null | undefined): void {
      if (!order || !canDownloadPackingSlip(order)) {
        return;
      }
      window.location.assign(`${getBasePath()}/api/v1/supplier/orders/${order.id}/packing-slip`);
    },

    downloadQueueCsv(detail: 'summary' | 'items' | 'picklist'): void {
      const toast = window.Alpine.store('toast');
      if (this.queueDateFrom && this.queueDateTo && this.queueDateFrom > this.queueDateTo) {
        toast.push('Start date cannot be later than end date.', 'error');
        return;
      }

      const params = new URLSearchParams();
      params.set('detail', detail);
      params.set('scope', 'queue');
      if (this.selectedQueueOrderIds.length > 0) {
        params.set('order_ids', this.selectedQueueOrderIds.join(','));
      } else {
        if (this.queueStatusFilter !== 'all') {
          params.set('status', this.queueStatusFilter);
        }
        if (this.queueDeliverySchedule !== 'all') {
          params.set('delivery_schedule', this.queueDeliverySchedule);
        }
        if (this.queueBuyerSearch.trim() !== '') {
          params.set('buyer_search', this.queueBuyerSearch.trim());
        }
        if (this.queueOrderNumber.trim() !== '') {
          params.set('order_number', this.queueOrderNumber.trim());
        }
        if (this.queuePoNumber.trim() !== '') {
          params.set('po_number', this.queuePoNumber.trim());
        }
        if (this.queueProductSearch.trim() !== '') {
          params.set('product_search', this.queueProductSearch.trim());
        }
        if (this.queueDateFrom !== '') {
          params.set('date_from', this.queueDateFrom);
        }
        if (this.queueDateTo !== '') {
          params.set('date_to', this.queueDateTo);
        }
      }
      params.set('sort_by', this.queueSortBy);
      params.set('sort_dir', this.queueSortDir);

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/csv?${params.toString()}`);
    },

    downloadQueuePdf(mode: 'statement' | 'picklist'): void {
      const toast = window.Alpine.store('toast');
      if (this.queueDateFrom && this.queueDateTo && this.queueDateFrom > this.queueDateTo) {
        toast.push('Start date cannot be later than end date.', 'error');
        return;
      }

      const params = new URLSearchParams();
      params.set('mode', mode);
      params.set('scope', 'queue');
      if (this.selectedQueueOrderIds.length > 0) {
        params.set('order_ids', this.selectedQueueOrderIds.join(','));
      } else {
        if (this.queueStatusFilter !== 'all') {
          params.set('status', this.queueStatusFilter);
        }
        if (this.queueDeliverySchedule !== 'all') {
          params.set('delivery_schedule', this.queueDeliverySchedule);
        }
        if (this.queueBuyerSearch.trim() !== '') {
          params.set('buyer_search', this.queueBuyerSearch.trim());
        }
        if (this.queueOrderNumber.trim() !== '') {
          params.set('order_number', this.queueOrderNumber.trim());
        }
        if (this.queuePoNumber.trim() !== '') {
          params.set('po_number', this.queuePoNumber.trim());
        }
        if (this.queueProductSearch.trim() !== '') {
          params.set('product_search', this.queueProductSearch.trim());
        }
        if (this.queueDateFrom !== '') {
          params.set('date_from', this.queueDateFrom);
        }
        if (this.queueDateTo !== '') {
          params.set('date_to', this.queueDateTo);
        }
      }
      params.set('sort_by', this.queueSortBy);
      params.set('sort_dir', this.queueSortDir);

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/pdf?${params.toString()}`);
    },

    downloadCompanyPdf(): void {
      if (!this.selectedCompany) {
        return;
      }
      const params = new URLSearchParams();
      params.set('mode', 'statement');
      params.set('buyer_id', String(this.selectedCompany.id));
      if (this.companyOrderStatusFilter !== 'all') {
        params.set('status', this.companyOrderStatusFilter);
      }
      if (this.companyOrderNumberFilter.trim() !== '') {
        params.set('order_number', this.companyOrderNumberFilter.trim());
      }
      if (this.companyPoNumberFilter.trim() !== '') {
        params.set('po_number', this.companyPoNumberFilter.trim());
      }

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/pdf?${params.toString()}`);
    },

    downloadCompanyCsv(detail: 'summary' | 'items'): void {
      if (!this.selectedCompany) {
        return;
      }
      const params = new URLSearchParams();
      params.set('detail', detail);
      params.set('buyer_id', String(this.selectedCompany.id));
      if (this.companyOrderStatusFilter !== 'all') {
        params.set('status', this.companyOrderStatusFilter);
      }
      if (this.companyOrderNumberFilter.trim() !== '') {
        params.set('order_number', this.companyOrderNumberFilter.trim());
      }
      if (this.companyPoNumberFilter.trim() !== '') {
        params.set('po_number', this.companyPoNumberFilter.trim());
      }

      window.location.assign(`${getBasePath()}/api/v1/supplier/reports/csv?${params.toString()}`);
    },
  };
}

document.addEventListener('alpine:init', () => {
  window.Alpine.data('supplierDashboardPage', (tab?: unknown) =>
    supplierDashboardPage(normalizeTab(tab))
  );
});

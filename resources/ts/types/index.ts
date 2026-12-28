export type UserRole = 'customer' | 'company' | 'supplier';

export type BuiltinThemeMode = 'light' | 'dark' | 'system';

export type ThemeModeId = BuiltinThemeMode | (string & {});

export type ColorScheme = 'light' | 'dark';

export interface ThemeDefinition {
  id: ThemeModeId;
  label: string;
  shortLabel: string;
  description: string;
  colorScheme: ColorScheme | 'system';
  icon: 'sun' | 'moon' | 'monitor' | 'palette';
}

export type OrderStatus =
  'pending' | 'received' | 'in_progress' | 'shipping' | 'delivered' | 'declined' | 'cancelled';

export interface User {
  id: number;
  role: UserRole;
  company_name: string | null;
  contact_name: string;
  email: string;
  phone: string | null;
  location: string | null;
  email_verified_at: string | null;
  is_active: boolean;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  sort_order: number;
  product_count?: number;
}

export interface Unit {
  id: number;
  name: string;
  allow_decimal: boolean;
  step_size: number;
}

export interface Product {
  id: number;
  category_id: number;
  category_name?: string;
  category_slug?: string;
  unit_id: number;
  unit_name?: string;
  allow_decimal?: boolean;
  step_size?: number;
  sku: string;
  slug: string;
  description: string;
  image_path: string | null;
  unit_price: number;
  stock_quantity: number;
  is_active: boolean;
}

export interface CartItem {
  productId: number;
  categoryId?: number;
  categorySlug?: string;
  categoryName?: string;
  sku: string;
  description: string;
  unitName: string;
  allowDecimal: boolean;
  stepSize: number;
  unitPrice: number;
  /** Stored as integer tenths (e.g. 1.3 kg => 13, 2 Unit => 20) to avoid float drift */
  quantityTenths: number;
  imagePath: string | null;
  maxStock?: number;
}

export interface OrderItem {
  id: number;
  product_id: number;
  product_name_snapshot: string;
  unit_name_snapshot: string;
  unit_price_snapshot: number;
  quantity: number;
  line_total: number;
}

export interface OrderStatusHistoryEntry {
  id: number;
  old_status: OrderStatus | null;
  new_status: OrderStatus;
  note: string | null;
  changed_at: string;
  changed_by_name: string | null;
  changed_by_role: UserRole | null;
}

export interface OrderCustomerSummary {
  id: number;
  company_name: string | null;
  contact_name: string;
  email: string;
  phone: string | null;
  location: string | null;
}

export interface Order {
  id: number;
  order_number: string;
  user_id: number;
  status: OrderStatus;
  total_amount: number;
  notes: string | null;
  po_number?: string | null;
  requested_delivery_date?: string | null;
  ordered_at: string;
  received_at: string | null;
  delivered_at: string | null;
  cancelled_at?: string | null;
  updated_at?: string | null;
  item_count?: number;
  items?: OrderItem[];
  status_history?: OrderStatusHistoryEntry[];
  customer?: OrderCustomerSummary;
}

export type OrderProgressStepState = 'completed' | 'current' | 'upcoming';

export type DeliveryUrgency = 'overdue' | 'today' | 'tomorrow';

export interface OrderProgressStep {
  key: 'pending' | 'received' | 'in_progress' | 'shipping' | 'delivered';
  label: string;
  state: OrderProgressStepState;
  timestamp: string | null;
}

export interface OrderProgressSummary {
  steps: OrderProgressStep[];
  completedConnectors: number;
  terminalStatus: 'declined' | 'cancelled' | null;
  terminalLabel: string | null;
  terminalTimestamp: string | null;
  terminalNote: string | null;
}

export interface SupplierCompanyCard {
  id: number;
  role: UserRole;
  company_name: string | null;
  contact_name: string;
  display_name: string;
  email: string;
  phone: string | null;
  location: string | null;
  email_verified_at: string | null;
  is_active: boolean;
  total_orders: number;
  pending_orders: number;
  received_orders: number;
  in_progress_orders: number;
  shipping_orders?: number;
  delivered_orders: number;
  declined_orders: number;
  cancelled_orders?: number;
  total_spend: number;
  last_ordered_at: string | null;
}

export interface SupplierCompaniesSummary {
  total_companies: number;
  active_companies?: number;
  suspended_companies?: number;
  total_orders: number;
  pending_orders: number;
  in_progress_orders: number;
  shipping_orders?: number;
  delivered_orders: number;
  total_revenue: number;
}

export interface SupplierInventorySummary {
  total: number;
  active: number;
  inactive: number;
  low_stock: number;
  out_of_stock: number;
}

export type InventoryStockFilter = 'all' | 'low_stock' | 'out_of_stock';
export type InventorySortBy = 'category' | 'description' | 'unit_price' | 'stock_quantity';
export type BuyerRoleFilter = 'all' | 'company' | 'customer';
export type BuyerActivityFilter = 'all' | 'pending' | 'active' | 'inactive';
export type BuyerSortBy = 'orders' | 'spend' | 'name' | 'last_ordered' | 'pending';

export type SupplierTab = 'orders' | 'companies' | 'insights' | 'inventory' | 'profile';

export type SupplierInvoiceTab = 'delivered' | 'declined' | 'cancelled';

export type SupplierOrderSortBy =
  | 'ordered_at'
  | 'requested_delivery_date'
  | 'delivered_at'
  | 'cancelled_at'
  | 'updated_at'
  | 'total_amount'
  | 'status';

export type DeliverySchedulePreset =
  'all' | 'overdue' | 'due_today' | 'due_tomorrow' | 'upcoming_7d';

export interface SupplierOrdersSummary {
  count: number;
  active_revenue: number;
  delivered_revenue: number;
  pending_count: number;
  received_count: number;
  in_progress_count: number;
  shipping_count: number;
  delivered_count: number;
  declined_count: number;
  cancelled_count: number;
  overdue_count: number;
  due_today_count: number;
  due_tomorrow_count: number;
  upcoming_7d_count: number;
}

export interface SupplierOrdersStatusCounts {
  all: number;
  pending: number;
  received: number;
  in_progress: number;
  shipping: number;
  delivered: number;
  declined: number;
  cancelled: number;
}

export interface SupplierBulkStatusPayload {
  message: string;
  updated: Array<{
    id: number;
    order_number: string;
    status: OrderStatus;
    email_sent: boolean;
  }>;
  skipped: Array<{
    order_id: number;
    reason: string;
  }>;
  summary: {
    requested: number;
    updated_count: number;
    skipped_count: number;
    emails_sent: number;
  };
}

export interface CustomerOrdersSummary {
  count: number;
  total_spend: number;
  delivered_count: number;
  delivered_spend: number;
  declined_count: number;
  declined_total: number;
  cancelled_count: number;
  cancelled_total: number;
  pending_count: number;
  received_count: number;
  in_progress_count: number;
  shipping_count: number;
}

export interface CustomerOrderStatusCounts {
  all: number;
  open: number;
  pending: number;
  received: number;
  in_progress: number;
  shipping: number;
  delivered: number;
  declined: number;
  cancelled: number;
}

export interface ReorderPreviewItem {
  product_id: number;
  category_id?: number;
  category_slug?: string;
  category_name?: string;
  sku: string;
  description: string;
  unit_name: string;
  allow_decimal: boolean;
  step_size: number;
  image_path: string | null;
  unit_price: number;
  previous_unit_price: number;
  price_changed: boolean;
  price_delta: number;
  stock_quantity: number;
  ordered_quantity: number;
  suggested_quantity: number;
  reason?: string;
}

export interface ReorderUnavailableItem {
  product_id: number;
  description: string;
  unit_name: string;
  ordered_quantity: number;
  previous_unit_price: number;
  reason: string;
}

export interface ReorderPreviewSummary {
  total_items: number;
  available_count: number;
  adjusted_count: number;
  unavailable_count: number;
  price_changed_count: number;
  can_reorder: boolean;
}

export interface ReorderPreviewPayload {
  order_id: number;
  order_number: string;
  available: ReorderPreviewItem[];
  adjusted: ReorderPreviewItem[];
  unavailable: ReorderUnavailableItem[];
  summary: ReorderPreviewSummary;
}

export type OrderTemplateItemStatus = 'available' | 'adjusted' | 'unavailable';

export interface OrderTemplateItem {
  id: number;
  product_id: number;
  category_id: number;
  category_slug: string;
  category_name: string;
  sku: string;
  description: string;
  unit_name: string;
  allow_decimal: boolean;
  step_size: number;
  image_path: string | null;
  unit_price: number;
  stock_quantity: number;
  is_active: boolean;
  quantity: number;
  suggested_quantity: number;
  line_total: number;
  status: OrderTemplateItemStatus;
  status_reason: string | null;
}

export interface OrderTemplateAvailability {
  available_count: number;
  adjusted_count: number;
  unavailable_count: number;
  can_load: boolean;
}

export interface OrderTemplate {
  id: number;
  name: string;
  default_notes: string | null;
  created_at: string | null;
  updated_at: string | null;
  item_count: number;
  estimated_total: number;
  availability: OrderTemplateAvailability;
  items: OrderTemplateItem[];
}

export interface OrderTemplateLoadItem {
  product_id: number;
  category_id?: number;
  category_slug?: string;
  category_name?: string;
  sku: string;
  description: string;
  unit_name: string;
  allow_decimal: boolean;
  step_size: number;
  image_path: string | null;
  unit_price: number;
  stock_quantity: number;
  requested_quantity: number;
  suggested_quantity: number;
  reason?: string;
}

export interface OrderTemplateLoadUnavailableItem {
  product_id: number;
  description: string;
  unit_name: string;
  requested_quantity: number;
  reason: string;
}

export interface OrderTemplateLoadPayload {
  template_id: number;
  template_name: string;
  default_notes: string | null;
  available: OrderTemplateLoadItem[];
  adjusted: OrderTemplateLoadItem[];
  unavailable: OrderTemplateLoadUnavailableItem[];
  summary: {
    total_items: number;
    available_count: number;
    adjusted_count: number;
    unavailable_count: number;
    estimated_total: number;
    can_load: boolean;
  };
}

export type OrderSortBy = 'ordered_at' | 'total_amount' | 'status';

export type OrderSortDir = 'asc' | 'desc';

export interface OrdersPagination {
  page: number;
  per_page: number;
  total: number;
  total_pages: number;
  paginated: boolean;
}

export type AnalyticsTimeframe = '6m' | '12m' | 'all';

export interface AnalyticsTotals {
  total_spend: number;
  delivered_spend: number;
  open_spend: number;
  order_count: number;
  average_order_value: number;
}

export interface AnalyticsMonthlyPoint {
  month: string;
  label: string;
  delivered_spend: number;
  open_spend: number;
  total_spend: number;
  order_count: number;
}

export interface AnalyticsCategoryBreakdown {
  category_id: number;
  category_name: string;
  category_slug: string;
  total_spend: number;
  total_quantity: number;
  order_count: number;
  share_percent: number;
}

export interface AnalyticsTopProduct {
  product_id: number;
  description: string;
  unit_name: string;
  total_quantity: number;
  total_spend: number;
  order_count: number;
  current_unit_price: number | null;
  stock_quantity: number;
  image_path: string | null;
  is_active: boolean;
  allow_decimal: boolean;
  step_size: number;
  category_id: number | null;
  category_slug: string | null;
  category_name: string | null;
  can_add_to_cart: boolean;
}

export interface CustomerAnalyticsPayload {
  timeframe: AnalyticsTimeframe;
  totals: AnalyticsTotals;
  monthly_trend: AnalyticsMonthlyPoint[];
  category_breakdown: AnalyticsCategoryBreakdown[];
  top_products: AnalyticsTopProduct[];
}

export interface SupplierAnalyticsTotals {
  active_revenue: number;
  delivered_revenue: number;
  open_revenue: number;
  active_order_count: number;
  delivered_order_count: number;
  open_order_count: number;
  declined_order_count: number;
  cancelled_order_count: number;
  total_order_count: number;
  average_order_value: number;
  fulfillment_rate: number;
  cancellation_decline_rate: number;
}

export interface SupplierAnalyticsMonthlyPoint {
  month: string;
  label: string;
  delivered_revenue: number;
  open_revenue: number;
  total_revenue: number;
  order_count: number;
}

export interface SupplierAnalyticsCategoryBreakdown {
  category_id: number;
  category_name: string;
  category_slug: string;
  total_revenue: number;
  total_quantity: number;
  order_count: number;
  share_percent: number;
}

export interface SupplierAnalyticsTopProduct {
  product_id: number;
  description: string;
  unit_name: string;
  total_quantity: number;
  total_revenue: number;
  order_count: number;
  current_unit_price: number | null;
  stock_quantity: number;
  image_path: string | null;
  is_active: boolean;
  allow_decimal: boolean;
  step_size: number;
  category_id: number | null;
  category_slug: string | null;
  category_name: string | null;
}

export interface SupplierAnalyticsTopBuyer {
  user_id: number;
  role: string;
  company_name: string | null;
  contact_name: string;
  display_name: string;
  email: string;
  location: string | null;
  total_revenue: number;
  delivered_revenue: number;
  open_revenue: number;
  order_count: number;
  delivered_count: number;
  last_ordered_at: string | null;
}

export interface SupplierAnalyticsLowStockItem {
  product_id: number;
  description: string;
  unit_name: string;
  category_name: string | null;
  image_path: string | null;
  current_unit_price: number;
  stock_quantity: number;
  allow_decimal: boolean;
  step_size: number;
  total_quantity_ordered: number;
  total_revenue: number;
  order_count: number;
}

export interface SupplierAnalyticsPayload {
  timeframe: AnalyticsTimeframe;
  totals: SupplierAnalyticsTotals;
  monthly_trend: SupplierAnalyticsMonthlyPoint[];
  category_breakdown: SupplierAnalyticsCategoryBreakdown[];
  top_products: SupplierAnalyticsTopProduct[];
  top_buyers: SupplierAnalyticsTopBuyer[];
  low_stock_demand: SupplierAnalyticsLowStockItem[];
}

export type EmailReportStatusFilter = 'all' | 'sent' | 'failed';
export type EmailReportAudienceFilter = 'all' | 'supplier' | 'customer';

export interface EmailReportStatusCounts {
  all: number;
  sent: number;
  failed: number;
}

export interface EmailReportAudienceCounts {
  all: number;
  supplier: number;
  customer: number;
}

export interface EmailNotificationLog {
  id: number;
  order_id: number | null;
  order_number: string | null;
  order_status?: OrderStatus | null;
  recipient_email: string;
  email_type: string;
  subject: string;
  status: 'sent' | 'failed';
  error_message?: string | null;
  sent_at: string;
  audience?: 'supplier' | 'customer';
  buyer_name?: string | null;
  buyer_email?: string | null;
}

export interface NotificationPagination {
  page: number;
  per_page: number;
  total: number;
  total_pages: number;
}

export interface AccountProfilePayload {
  user: User;
  notifications: EmailNotificationLog[];
  pagination: NotificationPagination;
  timezone_label: string;
}

export interface EmailReportsPayload {
  user: User;
  notifications: EmailNotificationLog[];
  status_counts: EmailReportStatusCounts;
  audience?: EmailReportAudienceFilter;
  audience_counts?: EmailReportAudienceCounts;
  pagination: NotificationPagination;
  timezone_label: string;
}

export interface ApiResponse<T> {
  success: boolean;
  data?: T;
  message?: string;
  errors?: Record<string, string>;
}

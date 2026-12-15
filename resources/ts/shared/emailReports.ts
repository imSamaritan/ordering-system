import type {
  EmailNotificationLog,
  EmailReportAudienceCounts,
  EmailReportAudienceFilter,
  EmailReportStatusCounts,
  EmailReportStatusFilter,
  EmailReportsPayload,
  NotificationPagination,
  User,
  UserRole,
} from '../types/index.js';
import { formatEmailTypeLabel, getEmailTypeBadgeClass } from './accountProfile.js';
import { apiRequest, getBasePath } from './api.js';

export interface EmailReportStatusTab {
  id: EmailReportStatusFilter;
  label: string;
}

export interface EmailReportAudienceTab {
  id: EmailReportAudienceFilter;
  label: string;
}

export interface EmailReportsComponent {
  loaded: boolean;
  loading: boolean;
  reportsLoading: boolean;
  loadError: string;
  profileUser: User | null;
  timezoneLabel: string;

  statusFilter: EmailReportStatusFilter;
  statusTabs: readonly EmailReportStatusTab[];
  statusCounts: EmailReportStatusCounts;

  audienceFilter: EmailReportAudienceFilter;
  audienceTabs: readonly EmailReportAudienceTab[];
  audienceCounts: EmailReportAudienceCounts;

  searchQuery: string;

  notifications: EmailNotificationLog[];
  pagination: NotificationPagination;

  readonly accountRole: UserRole;
  readonly isCompanyAccount: boolean;
  readonly isSupplierAccount: boolean;
  readonly roleBadgeLabel: string;
  readonly pageStartIndex: number;
  readonly pageEndIndex: number;

  init(): void;
  loadReports(page?: number, showFullLoader?: boolean): Promise<void>;
  selectStatus(status: EmailReportStatusFilter): Promise<void>;
  selectAudience(audience: EmailReportAudienceFilter): Promise<void>;
  applySearch(): Promise<void>;
  clearSearch(): Promise<void>;
  goToPage(page: number): Promise<void>;
  changePerPage(perPage: number): Promise<void>;
  statusCount(status: EmailReportStatusFilter): number;
  statusTabButtonClass(status: EmailReportStatusFilter): string;
  audienceCount(audience: EmailReportAudienceFilter): number;
  audienceTabButtonClass(audience: EmailReportAudienceFilter): string;
  activeStatusLabel(): string;
  formatEmailType(emailType: string): string;
  emailTypeBadgeClass(emailType: string): string;
  notificationStatusClass(status: string): string;
  formatSentAt(sentAt: string): string;
  getDocumentUrl(item: EmailNotificationLog): string | null;
  getDocumentLabel(item: EmailNotificationLog): string;
  openNotificationDocument(item: EmailNotificationLog, event?: Event): void;
  formatAudienceLabel(item: EmailNotificationLog): string;
  audienceBadgeClass(item: EmailNotificationLog): string;
}

const STATUS_TABS: readonly EmailReportStatusTab[] = [
  { id: 'all', label: 'All' },
  { id: 'sent', label: 'Sent' },
  { id: 'failed', label: 'Failed' },
];

const AUDIENCE_TABS: readonly EmailReportAudienceTab[] = [
  { id: 'all', label: 'All Emails' },
  { id: 'supplier', label: 'Supplier Alerts' },
  { id: 'customer', label: 'Customer Notifications' },
];

const EMPTY_STATUS_COUNTS: EmailReportStatusCounts = {
  all: 0,
  sent: 0,
  failed: 0,
};

const EMPTY_AUDIENCE_COUNTS: EmailReportAudienceCounts = {
  all: 0,
  supplier: 0,
  customer: 0,
};

const EMPTY_PAGINATION: NotificationPagination = {
  page: 1,
  per_page: 10,
  total: 0,
  total_pages: 1,
};

const INVOICE_STATUSES = new Set(['delivered', 'declined', 'cancelled']);

function normalizeStatusFilter(status: unknown): EmailReportStatusFilter {
  if (status === 'sent' || status === 'failed') {
    return status;
  }
  return 'all';
}

function normalizeAudienceFilter(audience: unknown): EmailReportAudienceFilter {
  if (audience === 'supplier' || audience === 'customer') {
    return audience;
  }
  return 'all';
}

export function emailReportsPanel(
  initialStatus: unknown = 'all',
  autoLoad: unknown = false,
  syncUrl: unknown = false,
  initialAudience: unknown = 'all'
): EmailReportsComponent {
  const initialNormalized = normalizeStatusFilter(initialStatus);
  const initialAudienceNormalized = normalizeAudienceFilter(initialAudience);
  const shouldAutoLoad = autoLoad === true;
  const shouldSyncUrl = syncUrl === true;

  const syncSupplierEmailReportsUrl = (
    status: EmailReportStatusFilter,
    audience: EmailReportAudienceFilter
  ): void => {
    if (!shouldSyncUrl) {
      return;
    }
    const base = getBasePath();
    const params = new URLSearchParams();
    if (status !== 'all') {
      params.set('status', status);
    }
    if (audience !== 'all') {
      params.set('audience', audience);
    }
    const query = params.toString();
    const targetUrl =
      query !== '' ? `${base}/supplier/email-reports?${query}` : `${base}/supplier/email-reports`;
    const currentUrl = `${window.location.pathname}${window.location.search}`;
    if (currentUrl !== targetUrl) {
      window.history.replaceState(window.history.state, '', targetUrl);
    }
  };

  return {
    loaded: false,
    loading: false,
    reportsLoading: false,
    loadError: '',
    profileUser: null,
    timezoneLabel: 'SAST',

    statusFilter: initialNormalized,
    statusTabs: STATUS_TABS,
    statusCounts: { ...EMPTY_STATUS_COUNTS },

    audienceFilter: initialAudienceNormalized,
    audienceTabs: AUDIENCE_TABS,
    audienceCounts: { ...EMPTY_AUDIENCE_COUNTS },

    searchQuery: '',

    notifications: [],
    pagination: { ...EMPTY_PAGINATION },

    get accountRole(): UserRole {
      const storeUser = window.Alpine?.store('auth')?.user;
      return this.profileUser?.role ?? storeUser?.role ?? 'customer';
    },

    get isCompanyAccount(): boolean {
      return this.accountRole === 'company';
    },

    get isSupplierAccount(): boolean {
      return this.accountRole === 'supplier';
    },

    get roleBadgeLabel(): string {
      if (this.accountRole === 'supplier') {
        return 'Supplier Account';
      }
      if (this.accountRole === 'company') {
        return 'Company Buyer';
      }
      return 'Individual Customer';
    },

    get pageStartIndex(): number {
      if (this.pagination.total === 0) {
        return 0;
      }
      return (this.pagination.page - 1) * this.pagination.per_page + 1;
    },

    get pageEndIndex(): number {
      if (this.pagination.total === 0) {
        return 0;
      }
      return Math.min(this.pagination.page * this.pagination.per_page, this.pagination.total);
    },

    init(): void {
      const authUser = window.Alpine?.store('auth')?.user;
      if (authUser) {
        this.profileUser = authUser;
      }

      if (shouldAutoLoad) {
        void this.loadReports(1, true);
      }

      window.addEventListener('email-reports-tab-activated', () => {
        if (!this.loaded && !this.loading) {
          void this.loadReports(1, true);
        }
      });

      window.addEventListener('email-reports:refresh', () => {
        if (this.loaded || shouldAutoLoad) {
          void this.loadReports(this.pagination.page, false);
        }
      });
    },

    async loadReports(page?: number, showFullLoader = false): Promise<void> {
      const targetPage = page ?? this.pagination.page;
      if (showFullLoader) {
        this.loading = true;
      } else {
        this.reportsLoading = true;
      }
      this.loadError = '';

      try {
        const params = new URLSearchParams();
        params.set('status', this.statusFilter);
        if (this.isSupplierAccount || shouldSyncUrl) {
          params.set('audience', this.audienceFilter);
        }
        params.set('page', String(Math.max(1, targetPage)));
        params.set('per_page', String(this.pagination.per_page));
        const trimmedSearch = this.searchQuery.trim();
        if (trimmedSearch !== '') {
          params.set('search', trimmedSearch);
        }

        const res = await apiRequest<EmailReportsPayload>(
          `/profile/email-reports?${params.toString()}`
        );
        if (!res.success || !res.data) {
          this.loadError = res.message ?? 'Could not load email status reports.';
          return;
        }

        this.profileUser = res.data.user;
        this.notifications = res.data.notifications ?? [];
        this.statusCounts = res.data.status_counts ?? { ...EMPTY_STATUS_COUNTS };
        if (res.data.audience_counts) {
          this.audienceCounts = res.data.audience_counts;
        }
        if (res.data.audience) {
          this.audienceFilter = normalizeAudienceFilter(res.data.audience);
        }
        this.pagination = res.data.pagination ?? { ...EMPTY_PAGINATION };
        this.timezoneLabel = res.data.timezone_label || 'SAST';
        this.loaded = true;

        const authStore = window.Alpine?.store('auth');
        if (authStore) {
          authStore.user = res.data.user;
        }
      } catch {
        this.loadError = 'Network error while loading email status reports.';
      } finally {
        this.loading = false;
        this.reportsLoading = false;
      }
    },

    async selectStatus(status: EmailReportStatusFilter): Promise<void> {
      const normalized = normalizeStatusFilter(status);
      if (this.statusFilter === normalized && this.loaded) {
        return;
      }
      this.statusFilter = normalized;
      syncSupplierEmailReportsUrl(this.statusFilter, this.audienceFilter);
      await this.loadReports(1, false);
    },

    async selectAudience(audience: EmailReportAudienceFilter): Promise<void> {
      const normalized = normalizeAudienceFilter(audience);
      if (this.audienceFilter === normalized && this.loaded) {
        return;
      }
      this.audienceFilter = normalized;
      syncSupplierEmailReportsUrl(this.statusFilter, this.audienceFilter);
      await this.loadReports(1, false);
    },

    async applySearch(): Promise<void> {
      await this.loadReports(1, false);
    },

    async clearSearch(): Promise<void> {
      if (this.searchQuery === '') {
        return;
      }
      this.searchQuery = '';
      await this.loadReports(1, false);
    },

    async goToPage(page: number): Promise<void> {
      if (page < 1 || page > this.pagination.total_pages || page === this.pagination.page) {
        return;
      }
      await this.loadReports(page, false);
    },

    async changePerPage(perPage: number): Promise<void> {
      this.pagination.per_page = perPage;
      await this.loadReports(1, false);
    },

    statusCount(status: EmailReportStatusFilter): number {
      if (status === 'sent') {
        return this.statusCounts.sent;
      }
      if (status === 'failed') {
        return this.statusCounts.failed;
      }
      return this.statusCounts.all;
    },

    statusTabButtonClass(status: EmailReportStatusFilter): string {
      const isActive = this.statusFilter === status;
      if (!isActive) {
        return 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800';
      }
      if (status === 'failed') {
        return 'bg-red-700 dark:bg-red-600 text-white border-red-700 dark:border-red-600';
      }
      if (status === 'sent') {
        return 'bg-emerald-800 dark:bg-emerald-600 text-white border-emerald-800 dark:border-emerald-600';
      }
      return 'bg-stone-900 dark:bg-emerald-600 text-white border-stone-900 dark:border-emerald-600';
    },

    audienceCount(audience: EmailReportAudienceFilter): number {
      if (audience === 'supplier') {
        return this.audienceCounts.supplier;
      }
      if (audience === 'customer') {
        return this.audienceCounts.customer;
      }
      return this.audienceCounts.all;
    },

    audienceTabButtonClass(audience: EmailReportAudienceFilter): string {
      const isActive = this.audienceFilter === audience;
      if (!isActive) {
        return 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800';
      }
      if (audience === 'customer') {
        return 'bg-sky-700 dark:bg-sky-600 text-white border-sky-700 dark:border-sky-600';
      }
      if (audience === 'supplier') {
        return 'bg-emerald-800 dark:bg-emerald-600 text-white border-emerald-800 dark:border-emerald-600';
      }
      return 'bg-stone-900 dark:bg-stone-100 text-white dark:text-stone-900 border-stone-900 dark:border-stone-100';
    },

    activeStatusLabel(): string {
      if (this.statusFilter === 'sent') {
        return 'Sent';
      }
      if (this.statusFilter === 'failed') {
        return 'Failed';
      }
      return 'All';
    },

    formatEmailType(emailType: string): string {
      return formatEmailTypeLabel(emailType);
    },

    emailTypeBadgeClass(emailType: string): string {
      return getEmailTypeBadgeClass(emailType);
    },

    notificationStatusClass(status: string): string {
      if (status === 'sent') {
        return 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/80';
      }
      return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-800/80';
    },

    formatSentAt(sentAt: string): string {
      if (!sentAt) {
        return '—';
      }
      return `${sentAt} ${this.timezoneLabel}`;
    },

    getDocumentUrl(item: EmailNotificationLog): string | null {
      if (!item.order_id) {
        return null;
      }
      const base = getBasePath();
      if (this.isSupplierAccount) {
        if (item.order_status && INVOICE_STATUSES.has(item.order_status)) {
          return `${base}/supplier/orders/invoices?tab=${encodeURIComponent(item.order_status)}&order=${item.order_id}`;
        }
        return `${base}/supplier?tab=orders&order=${item.order_id}`;
      }
      return `${base}/dashboard?order=${item.order_id}`;
    },

    getDocumentLabel(item: EmailNotificationLog): string {
      if (this.isSupplierAccount && item.order_status && INVOICE_STATUSES.has(item.order_status)) {
        return 'View Invoice';
      }
      return 'View Order';
    },

    openNotificationDocument(item: EmailNotificationLog, event?: Event): void {
      if (!item.order_id) {
        return;
      }

      if (event instanceof MouseEvent) {
        if (
          event.metaKey ||
          event.ctrlKey ||
          event.shiftKey ||
          event.altKey ||
          event.button !== 0
        ) {
          return;
        }
      }

      if (!this.isSupplierAccount) {
        event?.preventDefault();
        window.dispatchEvent(
          new CustomEvent('customer-dashboard:open-order', {
            detail: { orderId: item.order_id },
          })
        );
        return;
      }

      const url = this.getDocumentUrl(item);
      if (url) {
        event?.preventDefault();
        window.location.assign(url);
      }
    },

    formatAudienceLabel(item: EmailNotificationLog): string {
      return item.audience === 'customer' ? 'To Buyer' : 'To Supplier';
    },

    audienceBadgeClass(item: EmailNotificationLog): string {
      if (item.audience === 'customer') {
        return 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800/80';
      }
      return 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/80';
    },
  };
}

import type {
  EmailNotificationLog,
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
  applySearch(): Promise<void>;
  clearSearch(): Promise<void>;
  goToPage(page: number): Promise<void>;
  changePerPage(perPage: number): Promise<void>;
  statusCount(status: EmailReportStatusFilter): number;
  statusTabButtonClass(status: EmailReportStatusFilter): string;
  activeStatusLabel(): string;
  formatEmailType(emailType: string): string;
  emailTypeBadgeClass(emailType: string): string;
  notificationStatusClass(status: string): string;
  formatSentAt(sentAt: string): string;
}

const STATUS_TABS: readonly EmailReportStatusTab[] = [
  { id: 'all', label: 'All' },
  { id: 'sent', label: 'Sent' },
  { id: 'failed', label: 'Failed' },
];

const EMPTY_STATUS_COUNTS: EmailReportStatusCounts = {
  all: 0,
  sent: 0,
  failed: 0,
};

const EMPTY_PAGINATION: NotificationPagination = {
  page: 1,
  per_page: 10,
  total: 0,
  total_pages: 1,
};

function normalizeStatusFilter(status: unknown): EmailReportStatusFilter {
  if (status === 'sent' || status === 'failed') {
    return status;
  }
  return 'all';
}

export function emailReportsPanel(
  initialStatus: unknown = 'all',
  autoLoad: unknown = false,
  syncUrl: unknown = false
): EmailReportsComponent {
  const initialNormalized = normalizeStatusFilter(initialStatus);
  const shouldAutoLoad = autoLoad === true;
  const shouldSyncUrl = syncUrl === true;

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

      if (shouldSyncUrl) {
        const base = getBasePath();
        const targetUrl =
          normalized === 'all'
            ? `${base}/supplier/email-reports`
            : `${base}/supplier/email-reports?status=${normalized}`;
        const currentUrl = `${window.location.pathname}${window.location.search}`;
        if (currentUrl !== targetUrl) {
          window.history.replaceState({}, '', targetUrl);
        }
      }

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
  };
}

import type {
  AccountProfilePayload,
  EmailNotificationLog,
  NotificationPagination,
  User,
  UserRole,
} from '../types/index.js';
import { apiRequest } from './api.js';

export interface ProfileFormState {
  company_name: string;
  contact_name: string;
  phone: string;
  location: string;
}

export interface PasswordFormState {
  current_password: string;
  new_password: string;
  confirm_password: string;
}

export interface AccountProfileComponent {
  loaded: boolean;
  loading: boolean;
  loadError: string;
  profileUser: User | null;
  timezoneLabel: string;

  profileForm: ProfileFormState;
  profileErrors: Record<string, string>;
  profileSaving: boolean;

  passwordForm: PasswordFormState;
  passwordErrors: Record<string, string>;
  passwordSaving: boolean;

  notifications: EmailNotificationLog[];
  notificationsLoading: boolean;
  pagination: NotificationPagination;

  readonly accountRole: UserRole;
  readonly isCompanyAccount: boolean;
  readonly isSupplierAccount: boolean;
  readonly roleBadgeLabel: string;
  readonly profileSectionTitle: string;
  readonly profileSectionSubtitle: string;
  readonly companyFieldLabel: string;
  readonly locationFieldLabel: string;
  readonly locationFieldPlaceholder: string;
  readonly pageStartIndex: number;
  readonly pageEndIndex: number;

  init(): void;
  loadProfile(page?: number, showFullLoader?: boolean): Promise<void>;
  syncFormFromUser(user: User): void;
  saveProfile(): Promise<void>;
  changePassword(): Promise<void>;
  goToPage(page: number): Promise<void>;
  changePerPage(perPage: number): Promise<void>;
  formatEmailType(emailType: string): string;
  emailTypeBadgeClass(emailType: string): string;
  notificationStatusClass(status: string): string;
  formatSentAt(sentAt: string): string;
}

const EMPTY_PAGINATION: NotificationPagination = {
  page: 1,
  per_page: 10,
  total: 0,
  total_pages: 1,
};

const EMAIL_TYPE_LABELS: Record<string, string> = {
  order_confirmation: 'Order Confirmation',
  supplier_order_alert: 'New Order Alert',
  order_status_update: 'Order Status Update',
  order_cancelled: 'Order Cancelled',
  supplier_order_cancelled: 'Buyer Cancellation',
  order_cancelled_customer: 'Order Cancelled',
  order_cancelled_supplier: 'Buyer Cancellation',
  email_verification: 'Email Verification',
  password_reset: 'Password Reset',
  password_changed: 'Password Changed',
};

export function formatEmailTypeLabel(emailType: string): string {
  const normalized = emailType.trim().toLowerCase();
  const known = EMAIL_TYPE_LABELS[normalized];
  if (known !== undefined) {
    return known;
  }

  return normalized
    .split('_')
    .filter((part) => part.length > 0)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(' ');
}

export function getEmailTypeBadgeClass(emailType: string): string {
  const normalized = emailType.trim().toLowerCase();
  if (normalized === 'password_changed' || normalized === 'password_reset') {
    return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/80';
  }
  if (
    normalized === 'order_cancelled' ||
    normalized === 'supplier_order_cancelled' ||
    normalized === 'order_cancelled_customer' ||
    normalized === 'order_cancelled_supplier'
  ) {
    return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-800/80';
  }
  if (normalized === 'order_confirmation' || normalized === 'supplier_order_alert') {
    return 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/80';
  }
  if (normalized === 'order_status_update') {
    return 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800/80';
  }

  return 'bg-stone-100 text-stone-700 border-stone-200 dark:bg-stone-800 dark:text-stone-300 dark:border-stone-700';
}

export function accountProfilePanel(): AccountProfileComponent {
  return {
    loaded: false,
    loading: false,
    loadError: '',
    profileUser: null,
    timezoneLabel: 'SAST',

    profileForm: {
      company_name: '',
      contact_name: '',
      phone: '',
      location: '',
    },
    profileErrors: {},
    profileSaving: false,

    passwordForm: {
      current_password: '',
      new_password: '',
      confirm_password: '',
    },
    passwordErrors: {},
    passwordSaving: false,

    notifications: [],
    notificationsLoading: false,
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

    get profileSectionTitle(): string {
      if (this.isSupplierAccount) {
        return 'Business & Contact Details';
      }
      if (this.isCompanyAccount) {
        return 'Company & Delivery Details';
      }
      return 'Contact & Delivery Details';
    },

    get profileSectionSubtitle(): string {
      if (this.isSupplierAccount) {
        return 'Keep your supplier business name, contact person, and dispatch details up to date.';
      }
      return 'Update your contact person, phone number, and default delivery address.';
    },

    get companyFieldLabel(): string {
      if (this.isSupplierAccount) {
        return 'Business / Supplier Name';
      }
      return this.isCompanyAccount ? 'Company Name' : 'Company Name (Optional)';
    },

    get locationFieldLabel(): string {
      return this.isSupplierAccount
        ? 'Business / Dispatch Location'
        : 'Delivery Address / Location';
    },

    get locationFieldPlaceholder(): string {
      return this.isSupplierAccount
        ? 'e.g. Johannesburg Fresh Produce Market, Hall 4'
        : 'e.g. 42 Main Road, Sandton, Johannesburg';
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
        this.syncFormFromUser(authUser);
      }

      window.addEventListener('profile-tab-activated', () => {
        if (!this.loaded && !this.loading) {
          void this.loadProfile(1, true);
        }
      });
    },

    syncFormFromUser(user: User): void {
      this.profileForm = {
        company_name: user.company_name ?? '',
        contact_name: user.contact_name ?? '',
        phone: user.phone ?? '',
        location: user.location ?? '',
      };
    },

    async loadProfile(page?: number, showFullLoader = false): Promise<void> {
      const targetPage = page ?? this.pagination.page;
      if (showFullLoader) {
        this.loading = true;
      } else {
        this.notificationsLoading = true;
      }
      this.loadError = '';

      try {
        const params = new URLSearchParams();
        params.set('page', String(Math.max(1, targetPage)));
        params.set('per_page', String(this.pagination.per_page));

        const res = await apiRequest<AccountProfilePayload>(`/profile?${params.toString()}`);
        if (!res.success || !res.data) {
          this.loadError = res.message ?? 'Could not load profile settings.';
          return;
        }

        this.profileUser = res.data.user;
        this.syncFormFromUser(res.data.user);
        this.notifications = res.data.notifications ?? [];
        this.pagination = res.data.pagination ?? { ...EMPTY_PAGINATION };
        this.timezoneLabel = res.data.timezone_label || 'SAST';
        this.loaded = true;

        const authStore = window.Alpine?.store('auth');
        if (authStore) {
          authStore.user = res.data.user;
        }
      } catch {
        this.loadError = 'Network error while loading your profile settings.';
      } finally {
        this.loading = false;
        this.notificationsLoading = false;
      }
    },

    async saveProfile(): Promise<void> {
      this.profileErrors = {};
      this.profileSaving = true;

      try {
        const res = await apiRequest<{ message: string; user: User }>('/profile', {
          method: 'PATCH',
          body: JSON.stringify({
            company_name: this.profileForm.company_name,
            contact_name: this.profileForm.contact_name,
            phone: this.profileForm.phone,
            location: this.profileForm.location,
          }),
        });

        if (!res.success || !res.data) {
          this.profileErrors = res.errors ?? {};
          window.Alpine?.store('toast').push(
            res.message ?? 'Could not update profile details.',
            'error'
          );
          return;
        }

        this.profileUser = res.data.user;
        this.syncFormFromUser(res.data.user);

        const authStore = window.Alpine?.store('auth');
        if (authStore) {
          authStore.user = res.data.user;
        }

        window.Alpine?.store('toast').push(
          res.data.message || 'Profile details updated successfully.',
          'success'
        );
      } catch {
        window.Alpine?.store('toast').push('Network error while saving profile details.', 'error');
      } finally {
        this.profileSaving = false;
      }
    },

    async changePassword(): Promise<void> {
      this.passwordErrors = {};
      this.passwordSaving = true;

      try {
        const res = await apiRequest<{ message: string; email_sent: boolean }>(
          '/profile/change-password',
          {
            method: 'POST',
            body: JSON.stringify({
              current_password: this.passwordForm.current_password,
              new_password: this.passwordForm.new_password,
              confirm_password: this.passwordForm.confirm_password,
            }),
          }
        );

        if (!res.success || !res.data) {
          this.passwordErrors = res.errors ?? {};
          window.Alpine?.store('toast').push(res.message ?? 'Could not update password.', 'error');
          return;
        }

        this.passwordForm = {
          current_password: '',
          new_password: '',
          confirm_password: '',
        };

        window.Alpine?.store('toast').push(
          res.data.message || 'Password updated successfully.',
          'success'
        );

        // Refresh notification history page 1 & Email Reports tab so the new password_changed email appears immediately
        await this.loadProfile(1, false);
        window.dispatchEvent(new CustomEvent('email-reports:refresh'));
      } catch {
        window.Alpine?.store('toast').push('Network error while changing password.', 'error');
      } finally {
        this.passwordSaving = false;
      }
    },

    async goToPage(page: number): Promise<void> {
      if (page < 1 || page > this.pagination.total_pages || page === this.pagination.page) {
        return;
      }
      await this.loadProfile(page, false);
    },

    async changePerPage(perPage: number): Promise<void> {
      this.pagination.per_page = perPage;
      await this.loadProfile(1, false);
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

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  accountProfilePanel,
  formatEmailTypeLabel,
  getEmailTypeBadgeClass,
} from '../../resources/ts/shared/accountProfile.js';

describe('accountProfile helpers', () => {
  it('formats known and custom email types cleanly', () => {
    expect(formatEmailTypeLabel('order_confirmation')).toBe('Order Confirmation');
    expect(formatEmailTypeLabel('password_changed')).toBe('Password Changed');
    expect(formatEmailTypeLabel('supplier_order_alert')).toBe('New Order Alert');
    expect(formatEmailTypeLabel('custom_alert_type')).toBe('Custom Alert Type');
  });

  it('assigns semantic badge classes by email type', () => {
    expect(getEmailTypeBadgeClass('password_changed')).toContain('amber');
    expect(getEmailTypeBadgeClass('order_cancelled_customer')).toContain('red');
    expect(getEmailTypeBadgeClass('order_confirmation')).toContain('emerald');
    expect(getEmailTypeBadgeClass('order_status_update')).toContain('sky');
    expect(getEmailTypeBadgeClass('other_type')).toContain('stone');
  });
});

describe('accountProfilePanel component', () => {
  const pushToast = vi.fn();
  const authStore = {
    user: {
      id: 10,
      role: 'company' as const,
      company_name: 'Valley Kitchen',
      contact_name: 'Thabo',
      email: 'thabo@valley.co.za',
      phone: '+27 11 555 0100',
      location: 'Sandton',
      email_verified_at: '2026-11-01 08:00:00',
      is_active: true,
    },
  };

  beforeEach(() => {
    pushToast.mockReset();
    document.head.innerHTML = '<meta name="base-path" content="">';
    (window as unknown as { Alpine: unknown }).Alpine = {
      store(name: string) {
        if (name === 'auth') return authStore;
        if (name === 'toast') return { push: pushToast };
        return undefined;
      },
    };
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('adapts labels per role (customer, company, supplier)', () => {
    const panel = accountProfilePanel();
    panel.profileUser = { ...authStore.user, role: 'company' };
    expect(panel.isCompanyAccount).toBe(true);
    expect(panel.roleBadgeLabel).toBe('Company Buyer');
    expect(panel.companyFieldLabel).toBe('Company Name');

    panel.profileUser = { ...authStore.user, role: 'customer' };
    expect(panel.isCompanyAccount).toBe(false);
    expect(panel.roleBadgeLabel).toBe('Individual Customer');
    expect(panel.companyFieldLabel).toBe('Company Name (Optional)');

    panel.profileUser = { ...authStore.user, role: 'supplier' };
    expect(panel.isSupplierAccount).toBe(true);
    expect(panel.roleBadgeLabel).toBe('Supplier Account');
    expect(panel.profileSectionTitle).toBe('Business & Contact Details');
  });

  it('computes pagination start and end indices accurately', () => {
    const panel = accountProfilePanel();
    panel.pagination = { page: 2, per_page: 10, total: 25, total_pages: 3 };
    expect(panel.pageStartIndex).toBe(11);
    expect(panel.pageEndIndex).toBe(20);

    panel.pagination = { page: 3, per_page: 10, total: 25, total_pages: 3 };
    expect(panel.pageStartIndex).toBe(21);
    expect(panel.pageEndIndex).toBe(25);
  });

  it('loads profile + notifications and updates auth store on save', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            success: true,
            data: {
              user: authStore.user,
              notifications: [
                {
                  id: 1,
                  order_id: null,
                  order_number: null,
                  recipient_email: 'thabo@valley.co.za',
                  email_type: 'password_changed',
                  subject: 'Security Alert: Your password was changed',
                  status: 'sent',
                  sent_at: '2026-11-30 19:00:00',
                },
              ],
              pagination: { page: 1, per_page: 10, total: 1, total_pages: 1 },
              timezone_label: 'SAST',
            },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } }
        )
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            success: true,
            data: {
              message: 'Profile details updated successfully.',
              user: { ...authStore.user, contact_name: 'Thabo Mokoena' },
            },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } }
        )
      );

    const panel = accountProfilePanel();
    await panel.loadProfile(1, true);
    expect(panel.loaded).toBe(true);
    expect(panel.notifications).toHaveLength(1);
    expect(panel.formatSentAt(panel.notifications[0]?.sent_at ?? '')).toBe(
      '2026-11-30 19:00:00 SAST'
    );

    panel.profileForm.contact_name = 'Thabo Mokoena';
    await panel.saveProfile();
    expect(authStore.user.contact_name).toBe('Thabo Mokoena');
    expect(pushToast).toHaveBeenCalledWith('Profile details updated successfully.', 'success');
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });
});

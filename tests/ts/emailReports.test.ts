import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { emailReportsPanel } from '../../resources/ts/shared/emailReports.js';

describe('emailReportsPanel component', () => {
  const authStore = {
    user: {
      id: 1,
      role: 'supplier' as const,
      company_name: 'Fresh Produce Market',
      contact_name: 'Supplier Admin',
      email: 'supplier@freshproduce.co.za',
      phone: '+27 11 555 0100',
      location: 'Johannesburg',
      email_verified_at: '2026-11-01 08:00:00',
      is_active: true,
    },
  };

  beforeEach(() => {
    document.head.innerHTML = '<meta name="app-base-path" content="">';
    (window as unknown as { Alpine: unknown }).Alpine = {
      store(name: string) {
        if (name === 'auth') return authStore;
        return undefined;
      },
    };
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('loads filtered email reports and exposes status counts and pagination', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: () =>
        Promise.resolve({
          success: true,
          data: {
            user: authStore.user,
            notifications: [
              {
                id: 50,
                order_id: 12,
                order_number: 'ORD-20261202-0012',
                recipient_email: 'supplier@freshproduce.co.za',
                email_type: 'supplier_order_alert',
                subject: 'New Order ORD-20261202-0012',
                status: 'sent',
                sent_at: '2026-12-02 10:00:00',
              },
            ],
            status_counts: { all: 4, sent: 3, failed: 1 },
            pagination: { page: 1, per_page: 10, total: 3, total_pages: 1 },
            timezone_label: 'SAST',
          },
        }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const panel = emailReportsPanel('sent', false, false);
    await panel.loadReports(1, true);

    expect(panel.loaded).toBe(true);
    expect(panel.isSupplierAccount).toBe(true);
    expect(panel.roleBadgeLabel).toBe('Supplier Account');
    expect(panel.statusCount('all')).toBe(4);
    expect(panel.statusCount('sent')).toBe(3);
    expect(panel.statusCount('failed')).toBe(1);
    expect(panel.notifications).toHaveLength(1);
    expect(panel.pageStartIndex).toBe(1);
    expect(panel.pageEndIndex).toBe(3);
    expect(panel.formatSentAt('2026-12-02 10:00:00')).toBe('2026-12-02 10:00:00 SAST');

    const [calledUrl] = fetchMock.mock.calls[0] as [string];
    expect(calledUrl).toContain('/api/v1/profile/email-reports');
    expect(calledUrl).toContain('status=sent');
  });

  it('updates status filter and search query when switching tabs', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: () =>
        Promise.resolve({
          success: true,
          data: {
            user: authStore.user,
            notifications: [],
            status_counts: { all: 2, sent: 1, failed: 1 },
            pagination: { page: 1, per_page: 10, total: 1, total_pages: 1 },
            timezone_label: 'SAST',
          },
        }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const panel = emailReportsPanel('all', false, false);
    panel.searchQuery = 'ORD-99';
    await panel.selectStatus('failed');

    expect(panel.statusFilter).toBe('failed');
    expect(panel.activeStatusLabel()).toBe('Failed');
    const [calledUrl] = fetchMock.mock.calls[0] as [string];
    expect(calledUrl).toContain('status=failed');
    expect(calledUrl).toContain('search=ORD-99');

    await panel.clearSearch();
    expect(panel.searchQuery).toBe('');
  });

  it('supports supplier audience filtering and builds deep-link URLs for orders and invoices', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: () =>
        Promise.resolve({
          success: true,
          data: {
            user: authStore.user,
            notifications: [],
            status_counts: { all: 5, sent: 4, failed: 1 },
            audience: 'customer',
            audience_counts: { all: 5, supplier: 2, customer: 3 },
            pagination: { page: 1, per_page: 10, total: 3, total_pages: 1 },
            timezone_label: 'SAST',
          },
        }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const panel = emailReportsPanel('all', false, false, 'all');
    await panel.selectAudience('customer');

    expect(panel.audienceFilter).toBe('customer');
    expect(panel.audienceCount('supplier')).toBe(2);
    expect(panel.audienceCount('customer')).toBe(3);
    const [calledUrl] = fetchMock.mock.calls[0] as [string];
    expect(calledUrl).toContain('audience=customer');

    const openOrderUrl = panel.getDocumentUrl({
      id: 1,
      order_id: 42,
      order_number: 'ORD-0042',
      order_status: 'pending',
      recipient_email: 'supplier@freshproduce.co.za',
      email_type: 'supplier_order_alert',
      subject: 'New Order ORD-0042',
      status: 'sent',
      sent_at: '2026-12-14 10:00:00',
    });
    expect(openOrderUrl).toBe('/supplier?tab=orders&order=42');

    const closedInvoiceUrl = panel.getDocumentUrl({
      id: 2,
      order_id: 43,
      order_number: 'ORD-0043',
      order_status: 'delivered',
      recipient_email: 'buyer@example.co.za',
      email_type: 'order_status_update',
      subject: 'Order ORD-0043 Update: Delivered',
      status: 'sent',
      sent_at: '2026-12-14 11:00:00',
    });
    expect(closedInvoiceUrl).toBe('/supplier/orders/invoices?tab=delivered&order=43');

    const securityUrl = panel.getDocumentUrl({
      id: 3,
      order_id: null,
      order_number: null,
      order_status: null,
      recipient_email: 'supplier@freshproduce.co.za',
      email_type: 'password_changed',
      subject: 'Password updated',
      status: 'sent',
      sent_at: '2026-12-14 12:00:00',
    });
    expect(securityUrl).toBeNull();
  });
});

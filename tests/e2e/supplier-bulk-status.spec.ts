import { expect, test } from '@playwright/test';

const envVars = (globalThis as { process?: { env?: Record<string, string | undefined> } }).process
  ?.env;
const SUPPLIER_EMAIL = envVars?.SUPPLIER_EMAIL ?? 'supplier@freshproduce.co.za';
const SUPPLIER_PASSWORD = envVars?.SUPPLIER_PASSWORD ?? 'Supplier@2026!';

const MOCK_QUEUE_ORDERS = [
  {
    id: 9001,
    order_number: 'ORD-E2E-PEND-1',
    po_number: 'PO-101',
    user_id: 2,
    buyer_name: 'Cape Bistro',
    buyer_contact: 'Alex Buyer',
    buyer_email: 'buyer@example.co.za',
    buyer_role: 'company',
    status: 'pending',
    total_amount: 450.0,
    item_count: 3,
    notes: null,
    requested_delivery_date: '2026-12-30',
    ordered_at: '2026-12-28 08:00:00',
    delivered_at: null,
    cancelled_at: null,
  },
  {
    id: 9002,
    order_number: 'ORD-E2E-RECV-1',
    po_number: 'PO-102',
    user_id: 2,
    buyer_name: 'Cape Bistro',
    buyer_contact: 'Alex Buyer',
    buyer_email: 'buyer@example.co.za',
    buyer_role: 'company',
    status: 'received',
    total_amount: 320.0,
    item_count: 2,
    notes: null,
    requested_delivery_date: '2026-12-30',
    ordered_at: '2026-12-28 08:05:00',
    delivered_at: null,
    cancelled_at: null,
  },
  {
    id: 9003,
    order_number: 'ORD-E2E-RECV-2',
    po_number: 'PO-103',
    user_id: 3,
    buyer_name: 'Harbour Kitchen',
    buyer_contact: 'Sam Chef',
    buyer_email: 'chef@example.co.za',
    buyer_role: 'company',
    status: 'received',
    total_amount: 280.0,
    item_count: 4,
    notes: null,
    requested_delivery_date: '2026-12-30',
    ordered_at: '2026-12-28 08:10:00',
    delivered_at: null,
    cancelled_at: null,
  },
  {
    id: 9004,
    order_number: 'ORD-E2E-PROG-1',
    po_number: 'PO-104',
    user_id: 3,
    buyer_name: 'Harbour Kitchen',
    buyer_contact: 'Sam Chef',
    buyer_email: 'chef@example.co.za',
    buyer_role: 'company',
    status: 'in_progress',
    total_amount: 610.0,
    item_count: 5,
    notes: null,
    requested_delivery_date: '2026-12-30',
    ordered_at: '2026-12-28 08:15:00',
    delivered_at: null,
    cancelled_at: null,
  },
];

test.describe('Supplier Portal Smart Context-Aware Bulk Status Controls', () => {
  test('dynamically renders valid next-status buttons, eligible counts, and confirms eligible IDs', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    const consoleErrors: string[] = [];
    const bulkRequests: Array<{ order_ids: number[]; status: string; note: string }> = [];

    page.on('pageerror', (err) => pageErrors.push(err.message));
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        consoleErrors.push(msg.text());
      }
    });

    // Sign in as the supplier first so /supplier loads cleanly
    await page.goto('login');
    await page.locator('#login-email').fill(SUPPLIER_EMAIL);
    await page.locator('#login-password').fill(SUPPLIER_PASSWORD);
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page).toHaveURL(/\/supplier/, { timeout: 15_000 });

    // Intercept queue data and bulk-status POST for deterministic button assertions
    await page.route('**/api/v1/supplier/orders?*', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            orders: MOCK_QUEUE_ORDERS,
            summary: {
              count: 4,
              active_revenue: 1660.0,
              delivered_revenue: 0,
              pending_count: 1,
              received_count: 2,
              in_progress_count: 1,
              delivered_count: 0,
              declined_count: 0,
              cancelled_count: 0,
              overdue_count: 0,
              due_today_count: 0,
              due_tomorrow_count: 0,
              upcoming_7d_count: 4,
            },
            status_counts: {
              all: 4,
              pending: 1,
              received: 2,
              in_progress: 1,
              delivered: 0,
              declined: 0,
              cancelled: 0,
            },
            pagination: {
              page: 1,
              per_page: 15,
              total: 4,
              total_pages: 1,
              paginated: true,
            },
          },
        }),
      });
    });

    await page.route('**/api/v1/supplier/orders/bulk-status', async (route) => {
      const payload = route.request().postDataJSON() as {
        order_ids: number[];
        status: string;
        note: string;
      };
      bulkRequests.push(payload);
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            message: `Updated ${payload.order_ids.length} orders to ${payload.status}.`,
            summary: {
              requested_count: payload.order_ids.length,
              updated_count: payload.order_ids.length,
              skipped_count: 0,
            },
            updated_ids: payload.order_ids,
            skipped: [],
          },
        }),
      });
    });

    await page.reload({ waitUntil: 'networkidle' });

    const pendCheckbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-PEND-1' });
    const recv1Checkbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-RECV-1' });
    const recv2Checkbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-RECV-2' });
    const progCheckbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-PROG-1' });

    await expect(pendCheckbox).toBeVisible({ timeout: 15_000 });

    const bulkBar = page.locator('[data-bulk-action-bar]');
    const receivedBtn = bulkBar.locator('[data-bulk-status="received"]');
    const inProgressBtn = bulkBar.locator('[data-bulk-status="in_progress"]');
    const deliveredBtn = bulkBar.locator('[data-bulk-status="delivered"]');
    const clearBtn = bulkBar.getByRole('button', { name: 'Clear' });

    // 1. All pending -> Received, In Progress, Delivered (no count suffix)
    await pendCheckbox.check();
    await expect(bulkBar).toBeVisible();
    await expect(receivedBtn).toHaveText('Mark Received');
    await expect(inProgressBtn).toHaveText('Mark In Progress');
    await expect(deliveredBtn).toHaveText('Mark Delivered');

    // 2. All received -> only In Progress and Delivered (Received hidden)
    await clearBtn.click();
    await recv1Checkbox.check();
    await recv2Checkbox.check();
    await expect(receivedBtn).toHaveCount(0);
    await expect(inProgressBtn).toHaveText('Mark In Progress');
    await expect(deliveredBtn).toHaveText('Mark Delivered');

    // 3. All in_progress -> only Delivered
    await clearBtn.click();
    await progCheckbox.check();
    await expect(receivedBtn).toHaveCount(0);
    await expect(inProgressBtn).toHaveCount(0);
    await expect(deliveredBtn).toHaveText('Mark Delivered');

    // 4. Mixed all 3 statuses (1 pending, 2 received, 1 in_progress) -> exact eligible counts
    await pendCheckbox.check();
    await recv1Checkbox.check();
    await recv2Checkbox.check();
    await expect(receivedBtn).toHaveText('Mark Received (1)');
    await expect(inProgressBtn).toHaveText('Mark In Progress (3)');
    await expect(deliveredBtn).toHaveText('Mark Delivered (4)');

    // 5. Mixed received + in_progress (no pending) -> omits Received, shows eligible counts
    await pendCheckbox.uncheck();
    await expect(receivedBtn).toHaveCount(0);
    await expect(inProgressBtn).toHaveText('Mark In Progress (2)');
    await expect(deliveredBtn).toHaveText('Mark Delivered (3)');

    // 6. Click Mark In Progress (2) -> verify confirmation modal & eligible-only POST payload
    await inProgressBtn.click();
    await expect(page.getByText('Mark 2 of 3 Selected Orders as In Progress?')).toBeVisible();
    await expect(page.getByText(/1 ineligible order will remain unchanged/)).toBeVisible();

    await page.getByRole('button', { name: 'Mark In Progress', exact: true }).click();
    await expect(bulkBar).toHaveCount(0, { timeout: 10_000 });

    expect(bulkRequests).toHaveLength(1);
    expect(bulkRequests[0]?.status).toBe('in_progress');
    expect(bulkRequests[0]?.order_ids).toEqual([9002, 9003]);

    expect(pageErrors).toEqual([]);
    expect(consoleErrors).toEqual([]);
  });
});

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
    received_at: null,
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
    received_at: '2026-12-28 08:30:00',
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
    received_at: '2026-12-28 08:35:00',
    delivered_at: null,
    cancelled_at: null,
  },
  {
    id: 9004,
    order_number: 'ORD-E2E-PICK-1',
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
    received_at: '2026-12-28 08:40:00',
    delivered_at: null,
    cancelled_at: null,
  },
  {
    id: 9005,
    order_number: 'ORD-E2E-SHIP-1',
    po_number: 'PO-105',
    user_id: 3,
    buyer_name: 'Harbour Kitchen',
    buyer_contact: 'Sam Chef',
    buyer_email: 'chef@example.co.za',
    buyer_role: 'company',
    status: 'shipping',
    total_amount: 540.0,
    item_count: 3,
    notes: null,
    requested_delivery_date: '2026-12-30',
    ordered_at: '2026-12-28 08:20:00',
    received_at: '2026-12-28 08:45:00',
    delivered_at: null,
    cancelled_at: null,
  },
];

test.describe('Supplier Portal Linear Order Status & Bulk Controls', () => {
  test('dynamically renders strict single-step bulk buttons, eligible counts, and confirms eligible IDs', async ({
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
              count: 5,
              active_revenue: 2200.0,
              delivered_revenue: 0,
              pending_count: 1,
              received_count: 2,
              in_progress_count: 1,
              shipping_count: 1,
              delivered_count: 0,
              declined_count: 0,
              cancelled_count: 0,
              overdue_count: 0,
              due_today_count: 0,
              due_tomorrow_count: 0,
              upcoming_7d_count: 5,
            },
            status_counts: {
              all: 5,
              pending: 1,
              received: 2,
              in_progress: 1,
              shipping: 1,
              delivered: 0,
              declined: 0,
              cancelled: 0,
            },
            pagination: {
              page: 1,
              per_page: 15,
              total: 5,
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
              requested: payload.order_ids.length,
              updated_count: payload.order_ids.length,
              skipped_count: 0,
              emails_sent: payload.order_ids.length,
            },
            updated: payload.order_ids.map((id) => ({
              id,
              order_number: `ORD-${id}`,
              status: payload.status,
              email_sent: true,
            })),
            skipped: [],
          },
        }),
      });
    });

    await page.reload({ waitUntil: 'networkidle' });

    const pendCheckbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-PEND-1' });
    const recv1Checkbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-RECV-1' });
    const recv2Checkbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-RECV-2' });
    const pickCheckbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-PICK-1' });
    const shipCheckbox = page.getByRole('checkbox', { name: 'Select order ORD-E2E-SHIP-1' });

    await expect(pendCheckbox).toBeVisible({ timeout: 15_000 });

    const bulkBar = page.locator('[data-bulk-action-bar]');
    const receivedBtn = bulkBar.locator('[data-bulk-status="received"]');
    const pickingBtn = bulkBar.locator('[data-bulk-status="in_progress"]');
    const shippingBtn = bulkBar.locator('[data-bulk-status="shipping"]');
    const deliveredBtn = bulkBar.locator('[data-bulk-status="delivered"]');
    const clearBtn = bulkBar.getByRole('button', { name: 'Clear' });

    // 1. All pending -> only Mark Received
    await pendCheckbox.check();
    await expect(bulkBar).toBeVisible();
    await expect(receivedBtn).toHaveText('Mark Received');
    await expect(pickingBtn).toHaveCount(0);
    await expect(shippingBtn).toHaveCount(0);
    await expect(deliveredBtn).toHaveCount(0);

    // 2. All received -> only Mark Picking
    await clearBtn.click();
    await recv1Checkbox.check();
    await recv2Checkbox.check();
    await expect(receivedBtn).toHaveCount(0);
    await expect(pickingBtn).toHaveText('Mark Picking');
    await expect(shippingBtn).toHaveCount(0);
    await expect(deliveredBtn).toHaveCount(0);

    // 3. All picking (in_progress) -> only Mark Shipping
    await clearBtn.click();
    await pickCheckbox.check();
    await expect(receivedBtn).toHaveCount(0);
    await expect(pickingBtn).toHaveCount(0);
    await expect(shippingBtn).toHaveText('Mark Shipping');
    await expect(deliveredBtn).toHaveCount(0);

    // 4. All shipping -> only Mark Delivered
    await clearBtn.click();
    await shipCheckbox.check();
    await expect(receivedBtn).toHaveCount(0);
    await expect(pickingBtn).toHaveCount(0);
    await expect(shippingBtn).toHaveCount(0);
    await expect(deliveredBtn).toHaveText('Mark Delivered');

    // 5. Mixed all 4 open statuses -> exact single-step eligible counts
    await pendCheckbox.check();
    await recv1Checkbox.check();
    await recv2Checkbox.check();
    await pickCheckbox.check();
    await expect(receivedBtn).toHaveText('Mark Received (1)');
    await expect(pickingBtn).toHaveText('Mark Picking (2)');
    await expect(shippingBtn).toHaveText('Mark Shipping (1)');
    await expect(deliveredBtn).toHaveText('Mark Delivered (1)');

    // 6. Click Mark Picking (2) -> verify confirmation modal & eligible-only POST payload
    await pickingBtn.click();
    await expect(page.getByText('Mark 2 of 5 Selected Orders as Picking?')).toBeVisible();
    await expect(page.getByText(/3 ineligible orders will remain unchanged/)).toBeVisible();

    await page.getByRole('button', { name: 'Mark Picking', exact: true }).click();
    await expect(bulkBar).toHaveCount(0, { timeout: 10_000 });

    expect(bulkRequests).toHaveLength(1);
    expect(bulkRequests[0]?.status).toBe('in_progress');
    expect(bulkRequests[0]?.order_ids).toEqual([9002, 9003]);

    expect(pageErrors).toEqual([]);
    expect(consoleErrors).toEqual([]);
  });

  test('locks non-next status buttons in the order modal while keeping Decline active at every open stage', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    const consoleErrors: string[] = [];

    page.on('pageerror', (err) => pageErrors.push(err.message));
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        consoleErrors.push(msg.text());
      }
    });

    await page.goto('login');
    await page.locator('#login-email').fill(SUPPLIER_EMAIL);
    await page.locator('#login-password').fill(SUPPLIER_PASSWORD);
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page).toHaveURL(/\/supplier/, { timeout: 15_000 });

    let currentStatus: 'pending' | 'received' | 'in_progress' | 'shipping' | 'delivered' =
      'pending';

    const buildOrderDetail = () => ({
      id: 9001,
      order_number: 'ORD-E2E-LINEAR-1',
      po_number: 'PO-555',
      user_id: 2,
      status: currentStatus,
      total_amount: 450.0,
      item_count: 1,
      notes: null,
      requested_delivery_date: '2026-12-30',
      ordered_at: '2026-12-28 08:00:00',
      received_at: currentStatus !== 'pending' ? '2026-12-28 08:30:00' : null,
      delivered_at: currentStatus === 'delivered' ? '2026-12-28 11:00:00' : null,
      cancelled_at: null,
      customer: {
        id: 2,
        company_name: 'Cape Bistro',
        contact_name: 'Alex Buyer',
        email: 'buyer@example.co.za',
        phone: null,
        location: null,
      },
      items: [
        {
          id: 1,
          product_id: 10,
          product_name_snapshot: 'Tomatoes',
          unit_name_snapshot: 'kg',
          unit_price_snapshot: 45.0,
          quantity: 10,
          line_total: 450.0,
        },
      ],
      status_history: [
        {
          id: 1,
          old_status: null,
          new_status: 'pending',
          note: 'Order placed.',
          changed_at: '2026-12-28 08:00:00',
          changed_by_name: 'Alex Buyer',
          changed_by_role: 'company',
        },
      ],
    });

    await page.route('**/api/v1/supplier/orders?*', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            orders: [buildOrderDetail()],
            summary: {
              count: 1,
              active_revenue: 450.0,
              delivered_revenue: 0,
              pending_count: currentStatus === 'pending' ? 1 : 0,
              received_count: currentStatus === 'received' ? 1 : 0,
              in_progress_count: currentStatus === 'in_progress' ? 1 : 0,
              shipping_count: currentStatus === 'shipping' ? 1 : 0,
              delivered_count: currentStatus === 'delivered' ? 1 : 0,
              declined_count: 0,
              cancelled_count: 0,
              overdue_count: 0,
              due_today_count: 0,
              due_tomorrow_count: 0,
              upcoming_7d_count: 1,
            },
            status_counts: {
              all: 1,
              pending: currentStatus === 'pending' ? 1 : 0,
              received: currentStatus === 'received' ? 1 : 0,
              in_progress: currentStatus === 'in_progress' ? 1 : 0,
              shipping: currentStatus === 'shipping' ? 1 : 0,
              delivered: currentStatus === 'delivered' ? 1 : 0,
              declined: 0,
              cancelled: 0,
            },
            pagination: { page: 1, per_page: 15, total: 1, total_pages: 1, paginated: true },
          },
        }),
      });
    });

    await page.route('**/api/v1/supplier/orders/9001', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { order: buildOrderDetail() } }),
      });
    });

    await page.route('**/api/v1/supplier/orders/9001/status', async (route) => {
      const payload = route.request().postDataJSON() as { status: typeof currentStatus };
      currentStatus = payload.status;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            message: `Order ORD-E2E-LINEAR-1 updated to ${currentStatus}.`,
            order: buildOrderDetail(),
            email_sent: true,
          },
        }),
      });
    });

    await page.reload({ waitUntil: 'networkidle' });
    await page.getByRole('button', { name: 'Manage', exact: true }).first().click();

    const controls = page.locator('[data-order-status-controls="true"]');
    await expect(controls).toBeVisible({ timeout: 10_000 });

    const btnReceived = controls.locator('[data-status-action="received"]');
    const btnPicking = controls.locator('[data-status-action="in_progress"]');
    const btnShipping = controls.locator('[data-status-action="shipping"]');
    const btnDelivered = controls.locator('[data-status-action="delivered"]');
    const btnDecline = controls.locator('[data-status-action="declined"]');

    // Stage 1: Pending -> only Received & Decline enabled
    await expect(btnReceived).toBeEnabled();
    await expect(btnPicking).toBeDisabled();
    await expect(btnShipping).toBeDisabled();
    await expect(btnDelivered).toBeDisabled();
    await expect(btnDecline).toBeEnabled();

    // Advance Pending -> Received: only Picking & Decline enabled
    await btnReceived.click();
    await expect(btnReceived).toBeDisabled();
    await expect(btnPicking).toBeEnabled();
    await expect(btnShipping).toBeDisabled();
    await expect(btnDelivered).toBeDisabled();
    await expect(btnDecline).toBeEnabled();

    // Advance Received -> Picking: only Shipping & Decline enabled
    await btnPicking.click();
    await expect(btnReceived).toBeDisabled();
    await expect(btnPicking).toBeDisabled();
    await expect(btnShipping).toBeEnabled();
    await expect(btnDelivered).toBeDisabled();
    await expect(btnDecline).toBeEnabled();

    // Advance Picking -> Shipping: only Delivered & Decline enabled
    await btnShipping.click();
    await expect(btnReceived).toBeDisabled();
    await expect(btnPicking).toBeDisabled();
    await expect(btnShipping).toBeDisabled();
    await expect(btnDelivered).toBeEnabled();
    await expect(btnDecline).toBeEnabled();

    // Advance Shipping -> Delivered: controls hide (terminal state)
    await btnDelivered.click();
    await expect(controls).toHaveCount(0);

    expect(pageErrors).toEqual([]);
    expect(consoleErrors).toEqual([]);
  });
});

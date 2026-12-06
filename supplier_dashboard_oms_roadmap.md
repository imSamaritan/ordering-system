# Supplier Portal — Ordering Management System (OMS) Roadmap (Phases 26–30)

**Status:** Approved Roadmap  
**Target Area:** Supplier Operations Portal (`/supplier` & `/supplier/inventory`) + Supporting Reporting, Analytics & Inventory APIs

> **Core Stack:** PHP 8.4 (Slim 4, `slim/php-view`, PHP-DI, `dibi`, `firebase/php-jwt` via `HttpOnly` cookies, Phinx migrations, PHPMailer, Dompdf, PHPUnit, PHPStan Level 6, Laravel Pint) • MySQL 8.4 • Tailwind CSS • Strict TypeScript + Modular Alpine.js + Native Fetch API (ESLint, Prettier, Vitest).

---

## Goal Description

Phases 13–20 evolved the **Customer & Company Dashboard** (`/dashboard`) into a complete buyer OMS (one-click reorder with live stock/price validation, self-service cancellation & pending detail edits, saved order templates, visual 4-step fulfillment tracking, PO # & requested delivery scheduling, spend analytics, RFC 4180 CSV & Dompdf PDF statements, and profile/notification history).

To mirror and respond to every buyer-side capability on the **Supplier Operations Portal** (`/supplier`), this roadmap defines **five incremental, independently shippable phases (Phases 26–30)** ordered by daily fulfillment utility and architectural dependency.

```mermaid
flowchart LR
    P26["Phase 26\nUnified Orders Queue\n& Bulk Fulfillment"] --> P27["Phase 27\nVisual Stepper, Urgency\n& Packing Slip PDF"]
    P27 --> P28["Phase 28\nSupplier Statements,\nPick Lists & CSV/PDF"]
    P28 --> P29["Phase 29\nRevenue, Fulfillment\n& Demand Insights"]
    P29 --> P30["Phase 30\nSmart Inventory &\nBuyer Controls"]
```

---

## Confirmed Design Decisions

1. **Default Landing Tab on `/supplier`:** Opens on **Orders Queue** by default so incoming pending orders and today's scheduled deliveries are immediately visible on sign-in.
2. **Execution Pace:** Executed **one phase at a time** (Phase 26 → `composer preflight` → commit & merge → Phase 27 → … → Phase 30) following the Mandatory Release Gate after each phase.
3. **Bulk Status Transition Safety:** Bulk actions support **Received**, **In Progress**, and **Delivered** only. **Declined** stays single-order only so every decline receives individual review and an optional reason before stock is restored.

---

## Customer-to-Supplier Feature Mirror Matrix

| Customer Dashboard Capability | Supplier Portal Mirror / Counterpart | Phase |
| :--- | :--- | :---: |
| Orders table with status/date/PO #/product search, quick date presets, sorting & pagination (Phases 5, 16, 17) | **Unified Incoming Orders Queue** across all buyers with Status Queue pills, Delivery Schedule presets (`Overdue`, `Due Today`, `Due Tomorrow`, `Next 7 Days`), Quick Date Presets, Buyer/Order #/PO #/Product search, sorting & pagination | **26** |
| Multi-select invoices & Active Total Spend excluding `declined`/`cancelled` (Phases 5, 19) | **Multi-Select Queue & Bulk Status Transitions** (`Received`, `In Progress`, `Delivered`) with Selected Active Revenue KPI | **26** |
| 4-step Visual Order Progress Stepper & Requested Delivery Date / PO # editing (Phase 16) | **Shared 4-Step Visual Progress Stepper** in Supplier Order Modal, **Delivery Urgency Badges** (`Overdue`, `Due Today`, `Due Tomorrow`), and **Printable Packing Slip / Delivery Note PDF** | **27** |
| Customer PDF Statements & RFC 4180 CSV Exports — Summary & Line-Item Detail (Phases 5, 17) | **Supplier CSV & PDF Exports**: Order Ledger CSV, Line-Item CSV, **Aggregated Warehouse Picking List CSV/PDF**, and **Per-Buyer Account PDF Statements** | **28** |
| Spend Analytics "Insights" Tab (`6m`/`12m`/`all` trend, categories, Top 5 items with `+ Add to Cart`) (Phase 17) | **Supplier "Insights" Tab** (`6m`/`12m`/`all` Revenue trend, Category revenue breakdown, Top 5 Best-Sellers with one-click **Edit / Restock**, Top 5 Buyers, Fulfillment & Cancellation rates, Low-Stock Demand Alerts) | **29** |
| Live stock/price validation on Reorder & Saved Lists (Phases 13, 15) + Account Profile (Phase 18) | **Smart Inventory Operations** (Low/Out-of-Stock filters, clickable Low-Stock KPI, quick inline stock & ZAR price restock, Inventory CSV export) + **Buyer Account Controls** (role/activity filters, sorting, active/suspended toggle) | **30** |

---

## Schema Changes Overview

- **Zero Breaking Migrations:** All core tables and columns (`orders.po_number`, `orders.requested_delivery_date`, `orders.cancelled_at`, `order_status_history`, `order_items`, `products`, `users.is_active`, `email_logs`) already exist.
- **Phase 26:** Adds one non-breaking, reversible composite index `idx_orders_delivery_status` on `orders (requested_delivery_date, status)` via Phinx migration, mirrored in `database/production_install.sql`.

---

## Phased Specification

### Phase 26 — Unified Incoming Orders Queue, Delivery Schedule Filters & Bulk Fulfillment Actions

**Why it matters:** Suppliers currently have to open each buyer card individually to find pending orders or check what is due for delivery today. A unified Orders Queue makes `/supplier` a true daily fulfillment command center.

- **[NEW] `database/migrations/<timestamp>_add_supplier_delivery_schedule_index.php`:**
  - Reversible Phinx migration adding `idx_orders_delivery_status (requested_delivery_date, status)` on `orders`, mirrored in `database/production_install.sql`.
- **[MODIFY] [`src/Repositories/OrderRepository.php`](src/Repositories/OrderRepository.php):**
  - Enhance `findOrdersForSupplier(?int $userId = null, array $filters = [], bool $includeItems = false): array` with `buyer_search`, `product_search`, `delivery_date_from`, `delivery_date_to`, `delivery_schedule` (`due_today` | `due_tomorrow` | `overdue` | `upcoming_7d`), `order_ids`, `sort_by` (`ordered_at` | `requested_delivery_date` | `total_amount` | `status`), `sort_dir` (`asc` | `desc`), and optional `$includeItems` batch hydration.
- **[MODIFY] [`src/Services/OrderService.php`](src/Services/OrderService.php):**
  - Add `bulkTransitionOrderStatus(array $orderIds, string $newStatus, int $supplierUserId, ?string $note = null): array` restricted to `['received', 'in_progress', 'delivered']` (max 50 orders per request), delegating to `transitionOrderStatus()` for transactional locking, audit logging, and buyer email notifications.
- **[MODIFY] [`config/routes.php`](config/routes.php) & [`src/Controllers/SupplierDashboardController.php`](src/Controllers/SupplierDashboardController.php):**
  - Register `GET /api/v1/supplier/orders` (with full-match summary KPIs excluding `declined`/`cancelled` unless explicitly filtered, plus pagination metadata) and `POST /api/v1/supplier/orders/bulk-status`.
  - Default `/supplier` `initialTab` to `'orders'`.
- **[MODIFY] [`templates/supplier/dashboard.php`](templates/supplier/dashboard.php), [`resources/ts/pages/supplierDashboard.ts`](resources/ts/pages/supplierDashboard.ts) & [`resources/ts/types/index.ts`](resources/ts/types/index.ts):**
  - Add **Orders Queue** as the default first tab with KPI cards, clickable Status Queue pills with counts, Delivery Schedule presets, Order Date Quick Presets (reusing `datePresets.ts`), Buyer/Order #/PO #/Product filters, sortable desktop table + mobile cards, pagination (15/page), multi-select checkboxes, Selected Active Revenue KPI, and Bulk Action Bar (`Mark Received`, `Mark In Progress`, `Mark Delivered` + optional shared note).

---

### Phase 27 — Visual Fulfillment Progress Stepper, Delivery Urgency Badges & Blind Packing Slips (PDF) *(Completed)*

**Why it matters:** Warehouse staff and delivery drivers need clear visual fulfillment progress, immediate visibility into overdue/same-day deliveries, and a blind printable Packing Slip (no prices) for active orders.

- **[MODIFY] [`resources/ts/shared/orderProgress.ts`](resources/ts/shared/orderProgress.ts):**
  - Added `getDeliveryUrgency(order, todayYmd?)` returning `'overdue'`, `'today'`, `'tomorrow'`, or `null` for open orders (`pending`, `received`, `in_progress`) with `requested_delivery_date`, plus `canDownloadPackingSlip(order)`.
- **[MODIFY] [`src/Services/PdfReportService.php`](src/Services/PdfReportService.php), [`src/Controllers/ReportController.php`](src/Controllers/ReportController.php) & [`config/routes.php`](config/routes.php):**
  - Registered `GET /api/v1/supplier/orders/{id:[0-9]+}/packing-slip` (supplier-only, allowed strictly for `pending`, `received`, and `in_progress`; returns `422` for `delivered`, `declined`, and `cancelled`).
  - Added `PdfReportService::generatePackingSlipPdf(array $order, array $meta = []): string` rendering a blind A4 Dompdf Packing Slip with Company/Customer name, Order Invoice #, PO # (if applied), Requested Delivery Date (if applied), Customer Notes, line items with pick/pack checkboxes and quantities/units (no prices), and warehouse sign-off lines.
- **[MODIFY] [`templates/supplier/dashboard.php`](templates/supplier/dashboard.php), [`resources/ts/pages/supplierDashboard.ts`](resources/ts/pages/supplierDashboard.ts), [`templates/supplier/invoices.php`](templates/supplier/invoices.php) & [`resources/ts/pages/supplierInvoices.ts`](resources/ts/pages/supplierInvoices.ts):**
  - Embedded the shared 4-step **Visual Fulfillment Progress Stepper** (`buildOrderProgress(activeOrder)`) in both the `/supplier` Order Detail modal and the `/supplier/orders/invoices` Invoice Detail modal.
  - Rendered **Delivery Urgency Badges** on Orders Queue rows, Company Orders rows, mobile cards, and the modal header.
  - Added **"Download Packing Slip (PDF)"** in the Order Detail modal footer and as a quick-download shortcut icon on open order rows/cards.

---

### Phase 28 — Supplier Statements, Consolidated Picking Lists & Accounting Exports (CSV & PDF) *(Completed)*

**Why it matters:** Mirrors the Customer Dashboard's PDF statements and CSV exports on the supplier side while adding warehouse **Picking Lists** that aggregate total quantities to pick across multiple open orders.

- **[MODIFY] [`src/Repositories/OrderRepository.php`](src/Repositories/OrderRepository.php):**
  - Added `aggregatePickListForOrders(array $orderIds): array` aggregating quantities, distinct order counts, and order references grouped by Category, product, and unit.
- **[MODIFY] [`src/Services/PdfReportService.php`](src/Services/PdfReportService.php):**
  - Added `generateSupplierStatementPdf(array $orders, array $meta = []): string` (multi-buyer sales ledger or single-buyer account statement).
  - Added `generatePickingListPdf(array $pickItems, array $meta = []): string` (blind warehouse picking sheet grouped by Category with total quantities, order counts, order references, and pick checkboxes).
- **[MODIFY] [`src/Controllers/ReportController.php`](src/Controllers/ReportController.php), [`config/container.php`](config/container.php) & [`config/routes.php`](config/routes.php):**
  - Registered `GET /api/v1/supplier/reports/csv` supporting `detail=summary|items|picklist`, RFC 4180 formatting, UTF-8 BOM, and formula-injection sanitization.
  - Registered `GET /api/v1/supplier/reports/pdf` supporting `mode=statement|picklist` across active queue/archive filters, selected `order_ids`, or a specific `buyer_id`.
- **[MODIFY] [`templates/supplier/dashboard.php`](templates/supplier/dashboard.php), [`resources/ts/pages/supplierDashboard.ts`](resources/ts/pages/supplierDashboard.ts), [`templates/supplier/invoices.php`](templates/supplier/invoices.php) & [`resources/ts/pages/supplierInvoices.ts`](resources/ts/pages/supplierInvoices.ts):**
  - Added Export controls (`CSV Summary`, `CSV Line Items`, `Picking List CSV`, `Picking Sheet PDF`, `Statement PDF`) to the Orders Queue toolbar.
  - Added **Buyer Statement (PDF)**, **Export CSV**, and **Line Items CSV** actions to the Companies → Selected Buyer panel.
  - Added **CSV Summary**, **CSV Line Items**, and **Statement PDF** accounting export controls to the Orders Invoices Archive (`/supplier/orders/invoices`).

---

### Phase 29 — Supplier Revenue, Fulfillment & Demand Analytics ("Insights" Tab) *(Completed)*

**Why it matters:** Mirrors the Customer Dashboard's Spend Analytics tab from the supplier perspective, giving clear visibility into revenue trends, top-performing produce, top buyers, fulfillment rates, and urgent low-stock demand.

- **[MODIFY] [`src/Repositories/OrderRepository.php`](src/Repositories/OrderRepository.php):**
  - Added `getSupplierAnalytics(string $timeframe = '6m'): array` returning `totals` (Active Revenue, Delivered Revenue, Open Pipeline Revenue, AOV, Fulfillment Rate %, Cancellation/Decline Rate %), `monthly_trend`, `category_breakdown`, `top_products` (with live stock), `top_buyers`, and `low_stock_demand` (popular active items with stock `<= 10`).
- **[MODIFY] [`config/routes.php`](config/routes.php) & [`src/Controllers/SupplierDashboardController.php`](src/Controllers/SupplierDashboardController.php):**
  - Registered `GET /api/v1/supplier/analytics` (`6m` | `12m` | `all`) and enabled `?tab=insights` on `/supplier`.
- **[MODIFY] [`templates/supplier/dashboard.php`](templates/supplier/dashboard.php), [`templates/supplier/partials/nav.php`](templates/supplier/partials/nav.php), [`resources/ts/pages/supplierDashboard.ts`](resources/ts/pages/supplierDashboard.ts) & [`resources/ts/types/index.ts`](resources/ts/types/index.ts):**
  - Added **"Insights"** tab with `6m` / `12m` / `all` selector, pure-CSS/Tailwind revenue bar charts (reusing `computeBarWidthPercent()`), Category Revenue breakdown, Top 5 Best-Selling Products (with one-click **Edit / Restock**), Top 5 Buyers (with one-click **View Orders**), and **Low-Stock Demand Alerts**.

---

### Phase 30 — Smart Inventory Operations & Buyer Account Controls *(Completed)*

**Why it matters:** Responds directly to customer reorder and standing-list stock validation by letting suppliers filter/restock low-stock items rapidly, export catalog sheets, and filter/manage buyer accounts cleanly.

- **[MODIFY] [`src/Repositories/ProductRepository.php`](src/Repositories/ProductRepository.php) & [`src/Services/InventoryService.php`](src/Services/InventoryService.php):**
  - Added `stock_filter` (`all` | `low_stock` | `out_of_stock`), `sort_by` (`description` | `unit_price` | `stock_quantity` | `category`), `sort_dir`, and `out_of_stock` KPI count.
- **[MODIFY] [`src/Repositories/UserRepository.php`](src/Repositories/UserRepository.php):**
  - Added buyer `role` filter, `activity` filter (`pending` | `active` | `inactive`), `sort_by`, and `setUserActiveStatus(int $userId, bool $isActive): bool` (scoped strictly to `customer`/`company` roles).
- **[MODIFY] [`config/routes.php`](config/routes.php), [`config/container.php`](config/container.php), [`src/Controllers/SupplierDashboardController.php`](src/Controllers/SupplierDashboardController.php) & [`src/Controllers/ReportController.php`](src/Controllers/ReportController.php):**
  - Registered `GET /api/v1/supplier/products/csv` and `PATCH /api/v1/supplier/companies/{id:[0-9]+}/status`.
- **[MODIFY] [`templates/supplier/dashboard.php`](templates/supplier/dashboard.php), [`resources/ts/pages/supplierDashboard.ts`](resources/ts/pages/supplierDashboard.ts) & [`resources/ts/types/index.ts`](resources/ts/types/index.ts):**
  - **Inventory Tab:** Clickable Low-Stock & Out-of-Stock KPI cards, Stock Level filter, Sort & direction selector, **Quick Inline Stock & Price Edit**, and **Export Inventory CSV**.
  - **Companies Tab:** Role & Activity filters, Sort dropdown, and **Active / Suspended** account toggle with confirmation prompt.

---

## Verification Plan & Mandatory Release Gate

Every phase follows the project's **Mandatory Release Gate**:

1. **PHPUnit Integration & Unit Suites:**
   - Phase 26: `tests/Integration/SupplierOrdersQueueAndBulkStatusTest.php`
   - Phase 27: `tests/Integration/SupplierPackingSlipTest.php` + `tests/ts/orderProgress.test.ts`
   - Phase 28: `tests/Integration/SupplierReportsExportTest.php`
   - Phase 29: `tests/Integration/SupplierAnalyticsTest.php`
   - Phase 30: `tests/Integration/SupplierInventoryAndBuyerControlsTest.php`
2. **Unified Preflight Guardrail:** `composer preflight` (Laravel Pint, PHPStan Level 6, PHPUnit, ESLint, Prettier, `tsc --noEmit`, `npm run check:alpine`, Vitest, `npm run build:prod`, and security audits) until 100% green.
3. **UI & Security Verification:** Desktop & mobile viewports in Light & Dark Mode; strict supplier role isolation (`403` for non-suppliers).
4. **Git Workflow:** Commit on phase branch (`phase-26-...`), push to `origin`, merge into `main`, and push `main`.

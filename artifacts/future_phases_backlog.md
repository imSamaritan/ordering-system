# Future Phases Backlog (Deferred — Do Not Implement Until Requested)

**Status:** Logged for Future Planning  
**Rule:** None of the items below should be implemented until explicitly requested by the project owner.

---

## 1. Customer Dashboard — Add Products Directly in Saved List Edit Mode *(Completed in Phase 21)*
- **Area:** Customer & Company Dashboard (`/dashboard` → Saved Lists)
- **Goal:** Allow customers to search and add new catalog products directly while editing an existing Saved Order Template (standing list), without leaving the edit modal or rebuilding the list via the storefront/cart.
- **Design Notes:**
  - Include a lightweight debounced catalog search dropdown inside the edit modal.
  - Filter out products already in the template (or increment their quantity if re-selected) and reuse the existing `0.1 kg` / whole-unit step validation.

---

## 2. Supplier Portal — Smart Context-Aware Bulk Status Controls *(Completed in Phase 40; Updated for Linear Progression in Phase 41)*
- **Area:** Supplier Operations Portal (`/supplier` → Orders Queue bulk action bar)
- **Goal:** Dynamically render only the valid next-status bulk buttons based on the statuses of the currently checked/selected orders (updated in Phase 41 to enforce strict single-step linear progression):
  - If all selected orders are **`pending`**, render only **`Mark Received`**.
  - If all selected orders are **`received`**, render only **`Mark Picking`** (`in_progress`).
  - If all selected orders are **`in_progress`** (Picking), render only **`Mark Shipping`** (`shipping`).
  - If all selected orders are **`shipping`**, render only **`Mark Delivered`**.
  - If all selected orders are in terminal states (`delivered`, `declined`, `cancelled`), hide forward status-transition buttons with a clear hint.
  - Render multiple buttons only when a **mixed set of statuses** is selected, displaying exact single-step eligible counts (e.g., `Mark Received (1)` · `Mark Picking (2)` · `Mark Shipping (1)` · `Mark Delivered (1)`).

---

## 2b. Supplier Portal — Strict Linear Order Status Progression & Shipping Stage *(Completed in Phase 41)*
- **Area:** Database (`orders.status` ENUM), Backend (`OrderService`, Controllers, Repositories, PDF/CSV Reports), Supplier Portal (`/supplier`), Customer Portal (`/dashboard`), and Invoices Archive (`/supplier/orders/invoices`)
- **Goal:** Prevent supplier queue users from accidentally skipping fulfillment stages while introducing a dedicated **`Shipping`** stage before final delivery:
  - **Linear Progression:** `pending` → `received` → `in_progress` (**Picking**) → `shipping` (**Shipping**) → `delivered` (**Delivered**).
  - **Schema & API Compatibility (Option A):** Kept the underlying DB/API enum value `in_progress` (labelled **Picking** across UI, emails, CSVs, and PDFs) to preserve existing rows, audit logs, and filter URLs, and added `'shipping'` via reversible Phinx migration `20261228001000_add_shipping_order_status.php` (plus `database/production_install.sql` and `database/production_upgrade_phase41_shipping.sql`).
  - **Locked Modal Status Buttons:** In the Supplier Order Detail modal, all 4 forward status buttons (`Mark Received`, `Mark Picking`, `Mark Shipping`, `Mark Delivered`) render in fixed linear order with only the immediate next stage enabled and all other forward stages disabled (`disabled` + tooltip). **`Decline`** remains active on every open stage with its confirmation dialog and automatic stock restoration.
  - **Bulk Status Controls (Option B):** Kept Phase 40's hide-ineligible bulk action bar behavior while tightening `BULK_ALLOWED_TRANSITIONS` and `OrderService::ALLOWED_TRANSITIONS` to strict single-step linear progression.
  - **5-Step Visual Progress Tracker:** Expanded `orderProgress.ts` and all 3 order detail modals (Supplier Queue, Supplier Invoices, Customer Dashboard) to a 5-step horizontal stepper (`Pending` → `Received` → `Picking` → `Shipping` → `Delivered`).

---

## 3. Shared UI — Custom Confirmation / Decision Utility Modal *(Completed in Phase 37)*
- **Area:** Global Frontend Shared Utility (`resources/ts/shared/` + `templates/layouts/base.php`)
- **Goal:** Replace native browser `window.confirm(...)` popups with a dedicated, reusable in-app confirmation modal utility for grant / accept / yes-no / destructive actions (e.g., changing single or bulk order status, declining an order, deleting/deactivating products, cancelling orders).
- **Design Notes:**
  - Implement as a lightweight global Alpine store (`await $store.confirm.ask({ title, message, confirmLabel, cancelLabel, variant })`) returning `Promise<boolean>` so every existing `window.confirm(...)` call can be swapped cleanly with one `await`.
  - Full Light & Dark mode support, accessible focus/keyboard handling (`Esc` to cancel), and visual variants (`primary`, `warning`, `danger`).

---

## 4. Concurrency, Email Reliability & Scalability Hardening (60 → 200 Clients)
- **Area:** Backend Core (`src/Repositories/`, `src/Services/`, `src/Controllers/`), Storefront Assets (`public/assets/images/products/`), & Live Sync (`resources/ts/shared/liveSync.ts`)
- **Target Baseline:** Launch-ready for **60 registered clients (15–20 concurrent users)** on cPanel shared hosting, with a clean growth path to **100–200+ clients**.
- **Tier A — Pre-Launch Quick Wins *(Completed in Phase 35)*:**
  - Deadlock-safe sorted row locking + 3-attempt deadlock retry (`ProductRepository::findByIdsForUpdate()`, `OrderService::placeOrder()`), bulk order cap lowered from `50` to `15`, and 98 catalog PNGs optimized (`37.24 MB` → `6.36 MB` PNG fallback + `1.87 MB` WebP siblings served transparently via `public/.htaccess`).
- **Tier B — Growth Scale-Up (100–200+ Clients / 5,000+ Orders — Deferred):**
  1. **Async Email Outbox Queue + Cron Worker:** Move order confirmation, supplier alert, and status-update emails from synchronous SMTP calls into an `email_outbox` table processed every minute via cPanel cron, paired with a dedicated transactional SMTP provider (Postmark, Resend, Brevo, or Amazon SES) to avoid cPanel hourly SMTP caps.
  2. **True SQL Pagination & Aggregate Counts:** Replace in-memory `array_slice` pagination in `SupplierDashboardController::orders()` and `CustomerDashboardController::orders()` with SQL `LIMIT/OFFSET` + `COUNT(*)`/`SUM()` queries in `OrderRepository`, and eliminate the duplicate full-table query in `CustomerDashboardController::orders()`.
  3. **Live-Sync Query & Polling Optimization:** Replace the full-table `CHAR_LENGTH(...)` checksum scan in `OrderRepository::getSupplierSyncState()` with lightweight indexed `MAX(updated_at)` / `MAX(id)` checks, and add jitter or a 20–30s customer poll interval when scaling past 50+ concurrent tabs.
  4. **PDF Statement Guardrails:** Enforce a safe maximum order/row cap (or date-range requirement) on `ReportController::customerStatementPdf()` to prevent Dompdf CPU/memory spikes on large exports.

---

## Suggested Implementation Order (When Approved)
1. **#3 — Custom Confirmation Utility Modal** (small foundation that immediately upgrades #2)
2. **#2 — Smart Context-Aware Bulk Status Controls**
3. **#1 — Add Products Directly in Saved List Edit Mode**
4. **#4 (Tier B) — Async Email Queue, SQL Pagination & Polling Scale-Up** (as order volume passes ~5,000 rows or client count grows toward 100–200+)

---

## Review Reminder
- **Scheduled:** Thursday, `2026-12-03` at `19:00` (SAST) — review and prioritize these three future phases.

# Produce & Inventory Ordering System

**Verified Architecture, Database Schema & Phased Implementation Plan**  
**Status:** Verified & Finalized Blueprint

> **Core Stack:** PHP 8.4 (Slim 4, `slim/php-view`, PHP-DI, `dibi`, `firebase/php-jwt` via `HttpOnly` cookies, Phinx migrations, PHPMailer, Dompdf, PHPUnit, PHPStan Level 6, Laravel Pint) • MySQL 8.4 (WAMP64) • Tailwind CSS • Strict TypeScript + Modular Alpine.js + Native Fetch API (ESLint, Prettier, Vitest) • Apache `.htaccess` • GitHub Actions CI Guardrails.

---

## 1. Filtered Inventory Catalog Analysis (Option A — 98 Active Items)

Derived from the 4-page *Produce & Inventory Catalog* (105 original rows). Non-matching `Other` items, `Package` items, and the duplicate `Radish` entry under `Vegetable` are removed (7 rows removed), while **Mushrooms** and **Eggs** are included in the active inventory under their own dedicated categories.

| Category | Item Count | Units Used | Notes |
| :--- | :---: | :--- | :--- |
| **Fruit** | 31 | `kg`, `Punnet`, `Unit` | All 31 Fruit items from PDF (Pages 1–2) |
| **Vegetable** | 42 | `kg`, `Punnet`, `Unit` | All Vegetable items minus duplicate `Radish` (`Mushroom` moved to the dedicated **Mushrooms** category) |
| **Herb** | 22 | `kg`, `Punnet` | All 22 Herb items from PDF (Page 2), including `Radish` (`kg`) |
| **Mushrooms** | 1 | `kg` | `Mushroom` in `kg` (`0.1 kg` steps, Page 3) — extendable for more mushroom varieties in `kg` |
| **Eggs** | 2 | `Unit` | `Eggs Large (30) - Free Range`, `Eggs Large (30) - Plain` |
| **Total Active Seed** | **98** | **3 units** | `kg`, `Unit`, `Punnet` |
| **Removed from PDF** | 7 | — | `Check Out Bag`, `Brown Bread`, `White Bread`, `Hamburger Buns (6's)`, `Feta Cheese`, `Stirfry Processed`, duplicate `Radish` |

- **Currency & Timezone:** ZAR (`R`), configured in `.env` (`APP_CURRENCY=ZAR`, `APP_CURRENCY_SYMBOL=R`, `APP_TIMEZONE=Africa/Johannesburg` — SAST / `UTC+02:00`, synced across PHP and MySQL sessions).
- **Product Images:** Generated images matching each product description stored in `public/assets/images/products/<slug>` and referenced via `products.image_path`.
- **Cart Increments:** `kg` uses `0.1` decimal steps (`0`, `0.1`, `0.2`, `0.3`, ... using integer-tenth math to avoid float drift); `Unit` and `Punnet` use integer steps of `1`.

---

## 2. MySQL Database Schema Design (Managed via Phinx + `dibi`)

Target engine: **MySQL 8.4** (`InnoDB`, `utf8mb4_unicode_ci`). All migrations and seeders live under `database/migrations/` and `database/seeds/` and read WAMP64 credentials strictly from `.env` via `phinx.php`.

| Table | Key Columns & Types | Purpose & Constraints |
| :--- | :--- | :--- |
| `users` | `id` (PK), `role` (`customer\|company\|supplier`), `company_name`, `contact_name`, `email` (UK), `phone`, `location`, `password_hash`, `email_verified_at`, `is_active`, timestamps | Unified auth & profile table; powers Supplier company cards; login requires verified email. |
| `email_verifications` | `id` (PK), `user_id` (FK), `token_hash` (`CHAR 64` UK), `expires_at`, `used_at`, `created_at` | SHA-256 hashed 24-hour verification tokens sent on registration. |
| `password_resets` | `id` (PK), `user_id` (FK), `hashed_token` (`VARCHAR 100` UK), `expiry_date`, `created_at` | SHA-256 hashed password reset tokens (minimum 7-minute MySQL `NOW()` / `INTERVAL` TTL); self-cleaning on reset, replacement, or expiry. |
| `categories` | `id` (PK), `name` (UK), `slug` (UK), `sort_order` | Seeded with Fruit, Vegetable, Herb, Mushrooms, Eggs. |
| `units` | `id` (PK), `name` (UK), `allow_decimal`, `step_size` (`DECIMAL 4,2`) | `kg` (`allow_decimal=1`, `step_size=0.10`); `Unit` & `Punnet` (`0`, `1.00`). |
| `products` | `id` (PK), `category_id` (FK), `unit_id` (FK), `sku` (UK), `slug` (UK), `description`, `image_path`, `unit_price` (`DECIMAL 10,2`), `stock_quantity`, `is_active` | 98 seeded items with ZAR pricing, active stock flag, and generated image paths. |
| `orders` | `id` (PK), `order_number` (UK), `user_id` (FK), `status` (`pending\|received\|in_progress\|delivered\|declined\|cancelled`), `total_amount`, `notes`, `po_number` (`VARCHAR 64 NULL`), `requested_delivery_date` (`DATE NULL`), `ordered_at`, `received_at`, `delivered_at`, `cancelled_at` | Order lifecycle tracking; indexed on `(user_id, ordered_at)`, `(status, ordered_at)`, `(user_id, requested_delivery_date)`, and `(user_id, po_number)`. |
| `order_items` | `id` (PK), `order_id` (FK), `product_id` (FK), `product_name_snapshot`, `unit_name_snapshot`, `unit_price_snapshot`, `quantity` (`DECIMAL 10,2`), `line_total` | Immutable price/name snapshots preserving historical invoices and PDF statements. |
| `order_status_history` | `id` (PK), `order_id` (FK), `old_status`, `new_status`, `changed_by_user_id` (FK), `note`, `changed_at` | Full audit trail of supplier status updates. |
| `email_logs` | `id` (PK), `order_id` (FK nullable), `user_id` (FK), `recipient_email`, `email_type`, `subject`, `status` (`sent\|failed`), `error_message`, `sent_at` | Tracks verification emails, order confirmations, supplier alerts, and status updates. |
| `order_templates` | `id` (PK), `user_id` (FK CASCADE), `name` (`VARCHAR 120`), `default_notes` (`TEXT NULL`), timestamps | Reusable standing lists per customer/company; enforces `UNIQUE (user_id, name)`. |
| `order_template_items` | `id` (PK), `template_id` (FK CASCADE), `product_id` (FK CASCADE), `quantity` (`DECIMAL 10,2`) | Template line items joined dynamically to live `products` pricing & stock; `UNIQUE (template_id, product_id)`. |

---

## 3. Backend Architecture & Project Structure

```text
ordering-system/
├── public/
│   ├── .htaccess                  # Apache rewrite rules routing requests to index.php
│   ├── index.php                  # Slim 4 front controller
│   └── assets/
│       ├── css/                   # Compiled Tailwind CSS
│       ├── js/                    # Compiled TypeScript -> JS bundles (shared/ + pages/)
│       └── images/products/       # Generated product images (<slug>.png/.webp)
├── resources/
│   ├── css/                       # Tailwind CSS source (app.css)
│   └── ts/                        # Strict TypeScript for modular Alpine.js
│       ├── types/                 # Shared TS interfaces (Product, CartItem, Order, User, ApiResponse)
│       ├── shared/                # Global layout modules (api.ts, cartStore.ts, authStore.ts, toast.ts, themeStore.ts)
│       └── pages/                 # Page modules (storefront.ts, customerDashboard.ts, supplierDashboard.ts)
├── config/                        # settings.php, container.php (PHP-DI), middleware.php, routes.php
├── src/
│   ├── Controllers/               # Auth, Catalog, Order, CustomerDashboard, SupplierDashboard, Report
│   ├── Services/                  # Auth, Verification, Order, Email, PdfReport, Inventory
│   ├── Repositories/              # dibi SQL repositories (User, EmailVerification, Product, Order, EmailLog)
│   ├── Middleware/                # JwtCookieAuthMiddleware, RoleMiddleware
│   └── Support/                   # OrderNumberGenerator, ResponseHelper, Validator
├── templates/                     # Official slim/php-view templates + layouts/base.php
├── tests/                         # PHPUnit unit/integration suites & Vitest frontend unit tests (tests/ts/)
├── scripts/                       # preflight.php (production/CI runner) & check-alpine.mjs (Alpine/XSS guard)
├── database/                      # Phinx migrations/ and seeds/
├── .github/workflows/ci.yml       # GitHub Actions CI Guardrails (Frontend & Backend + MySQL 8.0)
├── .htaccess                      # Root Apache rewrite to public/ (WAMP64 compatibility)
├── phinx.php                      # Phinx config loading DB credentials from .env
├── phpunit.xml                    # PHPUnit configuration
├── phpstan.neon & pint.json       # PHPStan Level 6 & Laravel Pint (PSR-12 + strict_types) configs
├── eslint.config.mjs & .prettierrc.json # Type-checked ESLint v9 flat config & Prettier formatting
├── tsconfig.json & vitest.config.ts     # Strict TypeScript & Vitest (jsdom) configurations
├── .editorconfig                  # Cross-editor UTF-8 / LF / indentation defaults
├── package.json & composer.json   # Frontend & PHP dependencies and quality/preflight scripts
└── .env / .env.example            # Local secrets (gitignored) & template
```

### Planned API Endpoints (`/api/v1`)

| Area | Method & Route | Role | Purpose |
| :--- | :--- | :--- | :--- |
| **Auth** | `POST /auth/register` | Public | Register customer/company & send verification email |
| | `GET /auth/verify-email` | Public | Verify email token & activate account |
| | `POST /auth/resend-verification` | Public | Resend verification link |
| | `POST /auth/login` | Public | Authenticate verified account & set JWT `HttpOnly` cookie |
| | `POST /auth/forgot-password` | Public | Issue 7-minute hashed reset token & email (fakes success on invalid/unknown/inactive input) |
| | `POST /auth/reset-password` | Public | Validate MySQL-checked token, update password, and clean up `password_resets` |
| | `POST /auth/logout` / `GET /auth/me` | Auth | Clear JWT cookie / return active user profile |
| **Storefront** | `GET /products` & `GET /categories` | Public | Active stock with category, unit step size, ZAR price & image |
| **Orders** | `POST /orders` | Cust/Comp | Create order, issue order number, email customer & supplier |
| **Customer** | `GET /customer/orders` & `/{id}` | Cust/Comp | Filter by date range/order number/status; compute total spend |
| | `GET /customer/orders/{id}/reorder` | Cust/Comp | Live stock & price validation preview for one-click reorder into cart |
| | `POST /customer/orders/{id}/cancel` | Cust/Comp | Cancel a `pending` order, atomically restore reserved stock, log history & email supplier/customer |
| | `PATCH /customer/orders/{id}/notes` & `PATCH /customer/orders/{id}/details` | Cust/Comp | Edit delivery notes, PO / Reference #, and requested delivery date strictly while an order is `pending` |
| | `GET / POST / PATCH / DELETE /customer/templates` & `POST /{id}/load` | Cust/Comp | Saved order templates (standing lists) CRUD with unique names and live stock/price cart loading |
| | `GET /customer/analytics` | Cust/Comp | Monthly Delivered vs Open spend trend, category breakdown & Top 5 products (`6m` / `12m` / `all`) |
| | `GET /customer/reports/pdf` & `/reports/csv` | Cust/Comp | Download Dompdf statement or RFC 4180 CSV (Summary or `detail=items`) |
| **Supplier** | `GET /supplier/companies` & `/{id}/orders` | Supplier | Company cards & status-filtered order history |
| | `PATCH /supplier/orders/{id}/status` | Supplier | Transition status (`received`, `in_progress`, `delivered`, `declined`) & email |
| | `GET / POST / PATCH / DELETE /supplier/products` | Supplier | Full product CRUD: add, edit & update products, ZAR pricing, stock, images & active status |

---

## 4. Frontend Architecture (`slim/php-view` + Tailwind + TypeScript/Alpine.js)

- **Templating & Routing:** Official `slim/php-view` with a shared `templates/layouts/base.php` layout and Apache `.htaccess` rewrite rules.
- **Modular TypeScript + Alpine.js:** Shared modules (`api.ts` using native Fetch API only with `credentials: 'same-origin'`, `authStore.ts`, `cartStore.ts`, `toast.ts`, `themeStore.ts`) compiled and linked globally in `layouts/base.php`; page modules linked in individual templates.
- **Welcome Storefront (`/`):** Category tabs, live search, product cards with generated photos, ZAR pricing, `0.1 kg` / `1 Unit` controls, and reactive cart drawer.
- **Customer Dashboard (`/dashboard`):** Date-range & order-number filters, Total Spend across selected order invoices, order status tracking, and PDF statement export (*Complete / Delivered & Declined*).
- **Supplier Dashboard (`/supplier` & `/supplier/inventory`):** Company cards (total orders, email, phone, location, View More Details), order status transitions, and full admin product CRUD (add, edit & update products, ZAR pricing, stock & active visibility).

---

## 5. Phased Execution Roadmap & Release Gate

1. **Phase 1 — Git Setup, Project Foundation, Phinx Migrations & Catalog Seed *(Completed)*:** Init Git repo on `main`, add `git@github.com:imSamaritan/ordering-system.git` as `origin`, configure `.gitignore`, Composer, npm/TypeScript/Tailwind, `.htaccess`, `.env`, Phinx migrations, and 98-item seed + default supplier.
2. **Phase 2 — Product Image Generation *(Completed)*:** Generate matching product images for all 98 items and wire `products.image_path`.
3. **Phase 3 — Auth, Email Verification & JWT Cookies *(Completed)*:** Registration, email verification flow, login/logout with `HttpOnly` JWT cookies, and role middleware.
4. **Phase 4 — Storefront & Decimal Cart Checkout *(Completed)*:** Active stock UI, `0.1 kg` / `1 Unit` TypeScript/Alpine.js cart, order placement & order numbering.
5. **Phase 5 — Customer Dashboard & PDF Statements *(Completed)*:** Date-range/order-number filtering, total spend across selected invoices, and Dompdf statement generation.
6. **Phase 6 — Supplier Dashboard, Product Management, Order Lifecycle & Emails *(Completed)*:** Company cards, status transitions, full supplier product CRUD (add, edit, update products & ZAR pricing), SMTP alerts/updates, and end-to-end verification.
7. **Phase 7 — Mobile-First Responsive UI Across All Devices *(Completed)*:** Full mobile & tablet responsiveness across every template and interactive flow — collapsible sticky mobile navigation drawer with always-accessible cart trigger, mobile-safe toast positioning, horizontally scrollable category filter pills, dynamic-viewport (`100dvh`) slide-over cart drawer with safe-area padding, mobile card views alongside desktop tables for Customer Invoices, Supplier Company Orders, and Supplier Inventory, touch-friendly controls, responsive filter grids, and overflow-safe modals across Storefront, Auth, Customer Dashboard, and Supplier Portal.
8. **Phase 8 — Extensible Dark Mode & Safe Light Mode *(Completed)*:** Implement full dark mode support across every template, modal, drawer, table, badge, form control, and toast while preserving light mode as a safe, regression-free default. Built on an extensible theme registry (`themeStore.ts`), `data-theme` / `.dark` attribute switching with Tailwind v4 `@custom-variant dark` and semantic CSS tokens, zero-FOUC inline initialization, `localStorage` persistence with cross-tab sync, live `prefers-color-scheme` (`system`) tracking, and accessible desktop & mobile theme switchers designed so additional color modes can be registered cleanly without refactoring UI plumbing.
9. **Phase 9 — Password Reset Flow (MySQL Expiry, Self-Cleaning Tokens & Anti-Enumeration) *(Completed)*:** Implement end-to-end forgot-password and reset-password flows backed by the `password_resets` Phinx migration (`user_id`, `hashed_token` unique, `expiry_date`, `created_at`). All token lifespans (`DATE_ADD(NOW(), INTERVAL 7 MINUTE)`, minimum 7 minutes) and validity checks (`expiry_date > NOW()` returning strict `bool`) run directly in MySQL; expired, superseded, and redeemed rows are automatically cleaned up from `password_resets`; misleading/invalid/unknown/inactive email requests fake sending with an identical `200 OK` response to prevent user enumeration; includes `/forgot-password` and `/reset-password` views, Alpine.js/TypeScript forms, `email_logs` integration, and full PHPUnit coverage. See [`password_reset_plan.md`](password_reset_plan.md) for the complete specification.
10. **Phase 10 — Role-Aware Navigation & Global Cart Drawer Overlay *(Completed)*:** Refine top navigation visibility by user role and make the cart overlay accessible outside the storefront for buying accounts: (1) remove/hide the "Cart" and "Storefront" links in the navigation when the logged-in account's role is `supplier`; (2) enable both `customer` and `company` accounts to click "Cart" in the top navigation while on their dashboard and render the cart drawer as a screen overlay identically to the storefront experience.
11. **Phase 11 — Cart Item Product Thumbnails (Left-Aligned Inventory Parity) *(Completed)*:** Mirror the supplier inventory list's left-aligned product thumbnail layout inside the global slide-over cart drawer (`templates/layouts/base.php`, `resources/ts/shared/cartDrawer.ts`, and `resources/ts/shared/cartStore.ts`) so `customer` and `company` buyers can visually identify items at a glance while building and reviewing their cart: render each cart line item with its product image (`CartItem.imagePath`, resolved via `getBasePath()` with external URL support) neatly aligned on the left of the item description and unit price using a fixed-size rounded square thumbnail (`object-cover`, `shrink-0`) with a graceful `IMG` placeholder fallback when missing or broken, refresh `imagePath` on repeated `cartStore.increment()` calls for existing items, and preserve responsive alignment and light/dark theme styling across both Storefront and Customer/Company Dashboard views.
12. **Phase 12 — Compact Welcome/Home Banner Card *(Completed)*:** Streamline the storefront hero banner card in `templates/home.php` by removing the `<h1>` heading (`Fresh Produce Storefront`) and `<p>` description paragraph, leaving only the badge tag (`Fresh Wholesale & Retail Produce`) and the catalog search box cleanly aligned, followed by rebuilding production assets and updating the production bundle.
13. **Phase 13 — One-Click Reorder ("Order Again") with Live Stock & Price Validation *(Completed)*:** Add repeat ordering across the Customer Dashboard (`/dashboard`) desktop table, mobile order cards, and Order Detail modal backed by `GET /api/v1/customer/orders/{id}/reorder` and read-only `ProductRepository::findByIds()`. Live-validates each historical line item into `available`, `adjusted` (stock-capped in valid `0.1 kg` / `1 Unit` increments), and `unavailable` with `price_changed` delta reporting; adds atomic `cartStore.addBulkItems(items, 'merge' | 'replace')`; prompts `Merge with cart` vs `Replace cart` when the cart is non-empty; displays a toast summarizing adjustments, unavailable items, or price changes; opens `$store.cart.open()`; and ships with full PHPUnit coverage (`tests/Integration/CustomerReorderTest.php`). See [`customer_dashboard_oms_roadmap.md`](customer_dashboard_oms_roadmap.md) for the full OMS roadmap (Phases 13–18).
14. **Phase 14 — Customer Self-Service: Cancel Pending Orders & Edit Pending Notes *(Completed)*:** Extend `orders.status` ENUM with `cancelled` (distinct from supplier-initiated `declined`) and add `cancelled_at` (`DATETIME NULL`) via reversible Phinx migration (`database/migrations/20261128000300_add_cancelled_order_status.php`) mirrored in `database/production_install.sql`. Add `OrderService::cancelOrderByCustomer()` (locks order `FOR UPDATE`, verifies ownership & `status === 'pending'`, transitions to `cancelled` with `cancelled_at`, logs `order_status_history`, atomically restores reserved stock for all `order_items`, and emails both supplier and customer via `EmailService`) and `OrderService::updatePendingOrderNotes()` (edits delivery notes only while `pending`). Expose `POST /api/v1/customer/orders/{id}/cancel` and `PATCH /api/v1/customer/orders/{id}/notes` under `RoleMiddleware('customer', 'company')` + `JwtCookieAuthMiddleware`; add `cancelled` filter, summary counts, and badge styling across Customer Dashboard, Supplier Dashboard, and Dompdf statements; add inline Edit Delivery Notes and Cancel Order confirmation modal (with optional reason) in the Customer Order Detail modal; and verify with `tests/Integration/CustomerOrderCancelAndNotesTest.php`. See [`customer_dashboard_oms_roadmap.md`](customer_dashboard_oms_roadmap.md) for the complete specification.
15. **Phase 15 — Saved Order Templates / Standing Lists *(Completed)*:** Add `order_templates` (with per-user unique name constraint `UNIQUE (user_id, name)`) and `order_template_items` tables via reversible Phinx migration (`database/migrations/20261128000400_create_order_templates_tables.php`) mirrored in `database/production_install.sql`. Add `OrderTemplateRepository` and `OrderTemplateController` exposing `GET/POST /api/v1/customer/templates`, `PATCH/DELETE /api/v1/customer/templates/{id}`, and `POST /api/v1/customer/templates/{id}/load` with live catalog pricing and stock validation plus Phase 20 category metadata parity. Add **"Save Cart as Template"** in the global Cart Drawer, **"Save as Template"** in the Order Detail modal, and a **"Saved Lists"** tab on `/dashboard` with live ZAR estimates, edit/delete modals, and one-click **Load into Cart** (merging items into existing cart category sections and populating/overriding delivery notes). Verified with `tests/Integration/OrderTemplatesTest.php`.
16. **Phase 16 — Visual Order Progress Tracker, PO Reference & Delivery Scheduling *(Completed)*:** Add optional `po_number` (`VARCHAR(64) NULL`) and `requested_delivery_date` (`DATE NULL`) columns to `orders` via reversible Phinx migration (`database/migrations/20261129000500_add_po_and_delivery_date_to_orders.php`) mirrored in `database/production_install.sql` with `(user_id, requested_delivery_date)` and `(user_id, po_number)` indexes. Validate and capture both at checkout (allowing today or future dates, max 64-char PO #), allow buyers to edit PO #, requested delivery date, and delivery notes strictly while `pending` (`PATCH /api/v1/customer/orders/{id}/details`), expose dedicated PO # filters on Customer & Supplier dashboards and PDF statements, print PO # and Requested Delivery Date on confirmation/supplier emails and Dompdf statements, and render a 4-step Visual Fulfillment Progress Stepper (`Pending` → `Received` → `In Progress` → `Delivered`, clean filled bar with no skipped state, plus `Declined`/`Cancelled` terminal callouts) in the Customer Order Detail modal. Verified with `tests/Integration/DeliveryDateAndPoNumberTest.php` and `tests/ts/orderProgress.test.ts`.
17. **Phase 17 — Spend Analytics, Quick Date Presets, Search/Pagination & CSV Export *(Completed)*:** Add `GET /api/v1/customer/analytics` (excluding `declined`/`cancelled`, with `6m` / `12m` / `all` timeframe toggle, monthly Delivered vs Open spend trend, category spend breakdown, and Top 5 most-ordered items ranked by ZAR spend with quick `+ Add to Cart` and Phase 20 category metadata); enhance `GET /api/v1/customer/orders` with `product_search` (`EXISTS` on `order_items`), `sort_by` (`ordered_at` | `total_amount` | `status`), `sort_dir` (`asc` | `desc`), and backwards-compatible `page` / `per_page` pagination (15/page in UI, full-match summary KPIs, current-page checkbox selection); add RFC 4180 CSV export (`GET /api/v1/customer/reports/csv`) with UTF-8 Excel BOM, formula-injection sanitization, active-filter / selected-order support, and Summary vs Line-Item Detail (`detail=items`) modes; add **Quick Date Preset pills** (`This Week`, `This Month`, `Last 30 Days`, `This Quarter`, `All Time`), clickable table sorting, **Export CSV** controls, and an **Insights** tab with pure-CSS/Tailwind charts on `/dashboard`. Verified with `tests/Integration/CustomerAnalyticsAndCsvTest.php` and `tests/ts/datePresets.test.ts`.
18. **Phase 18 — Account & Delivery Profile Self-Service + Notification History:** Add a **Profile & Settings** tab on `/dashboard` allowing buyers to update contact/company/delivery details (`PATCH /api/v1/customer/profile`), change their password (`POST /api/v1/customer/change-password`), and inspect recent order email logs (`email_logs`).
19. **Phase 19 — Shared Currency Formatting Utility & Active Total Spend Exclusion (`declined` / `cancelled`) *(Completed)*:**
    - **Shared Currency Formatter (`resources/ts/shared/format.ts` & `resources/ts/shared/api.ts`):** Added `formatCurrencyAmount(amount, symbol = 'R')` and wired `formatCurrency()` to delegate to it across both the Customer Dashboard and Supplier Dashboard (cards, tables, modals, cart, and storefront). Formats all amounts to 2 decimal places with comma + non-breaking space (`,\u00A0`) thousands grouping so narrow KPI cards never wrap mid-number (e.g., `50` → `R50.00`, `100` → `R100.00`, `1000` → `R1, 000.00`, `10000` → `R10, 000.00`, `120000` → `R120, 000.00`, `135599.99` → `R135, 599.99`).
    - **Excluded Orders Total Spend Rule (`resources/ts/pages/customerDashboard.ts` & `src/Controllers/CustomerDashboardController.php`):** Preserved historical `orders.total_amount` on `declined` and `cancelled` orders while excluding both statuses from default auto-selection (`selectedOrderIds`) and default `summary.total_spend` on **All Statuses** views. When a buyer explicitly filters by `declined`, `cancelled`, or `Delivered & Declined`, or manually checks those invoices, their totals are included in **Total Spend (Selected)**. Verified by PHPUnit (`CustomerDashboardAndPdfTest`, `CustomerOrderCancelAndNotesTest`), TypeScript strict check, and production bundle rebuild.
20. **Phase 20 — Collapsible Category-Grouped Cart Sections ("Smart Sections") *(Completed)*:**
    - **Category Metadata Persistence & Backfill (`resources/ts/types/index.ts`, `resources/ts/shared/cartStore.ts`, `resources/ts/pages/storefront.ts`):** Extend `CartItem` with optional `categoryId`, `categorySlug`, and `categoryName` fields populated on `cartStore.increment()` and `cartStore.addBulkItems()`. Add `cartStore.syncProductMetadata(products)` called after storefront catalog load so legacy `localStorage` cart entries seamlessly inherit category metadata, with a safe `'uncategorized'` / `'Other Items'` fallback when unavailable.
    - **Reorder Parity (`src/Controllers/CustomerDashboardController.php`, `resources/ts/pages/customerDashboard.ts`):** Include `category_id`, `category_slug`, and `category_name` in `GET /api/v1/customer/orders/{id}/reorder` preview items and map them in `applyReorder()` so reordered baskets group cleanly by category.
    - **Smart Collapsible Sections & Controls (`resources/ts/shared/cartDrawer.ts`, `templates/layouts/base.php`):** Dynamically group `$store.cart.items` into deterministic category sections (sorted by `categoryId` ascending, then name) that auto-create as items are added and auto-disappear when emptied, including single-category carts for consistent visual structure. Render each section with a distinct, full-width clickable `<button>` header (`aria-expanded`, `aria-controls`) displaying a rotating collapse/expand chevron icon, category name, item count badge, and per-category subtotal in monospace. Keep all sections expanded by default; provide **Collapse All** and **Expand All** buttons in the cart drawer header bar when items are present; reset collapse state when the cart is cleared or an order is submitted; and verify with PHPUnit (`tests/Unit/CartCategorySectionsTest.php`, `tests/Integration/CustomerReorderTest.php`), TypeScript strict check, and production asset build.
21. **Phase 21 — Inline Product Picker for Saved Order Templates *(Future Phase)*:** Enhance the **Edit Saved List** modal on `/dashboard` with a live searchable catalog product picker (backed by `GET /api/v1/products`) so buyers can search, filter by category, and add new produce items directly into an existing saved order template without returning to the storefront.
22. **Phase 22 — Automated Code Quality, Static Analysis, Frontend Unit Testing, Production Preflight & CI Guardrails *(Completed)*:**
    - **PHP Code Style & Static Analysis (`pint.json`, `phpstan.neon`, `composer.json`, `config/routes.php`):** Added `laravel/pint` (`^1.32`, PSR-12 preset with `declare_strict_types`, alphabetical `ordered_imports`, `no_unused_imports`, and `single_quote`) and `phpstan/phpstan` (`^2.3`, Level 6 across `src/` and `config/`). Added Composer scripts `cs:check`, `cs:fix`, `analyse`, `check`, `preflight`, and `preflight:prod`. Refactored `config/routes.php` to capture the Slim DI container explicitly (`$container = $app->getContainer()`) instead of closure-bound `$this->get(...)` for strict PHPStan Level 6 compliance, and normalized PHP formatting across `src/`, `config/`, and `tests/`.
    - **Frontend Linting, Formatting, Typed Alpine Stores & Contract Guard (`eslint.config.mjs`, `.prettierrc.json`, `.prettierignore`, `.editorconfig`, `scripts/check-alpine.mjs`, `resources/ts/types/alpinejs.d.ts`, `package.json`):** Added type-checked ESLint v9 flat config (`@eslint/js`, `typescript-eslint` `recommendedTypeChecked`, `eslint-config-prettier`, enforcing `consistent-type-imports`, `no-unused-vars`, and `no-console` warnings), Prettier (`format` / `format:check`), and `.editorconfig`. Added strongly typed `AlpineStoreMap` (`theme`, `auth`, `cart`, `toast`) in `resources/ts/types/alpinejs.d.ts` eliminating unsafe `as` casts across `resources/ts/`. Added `scripts/check-alpine.mjs` (`npm run check:alpine`) enforcing a single `Alpine.start()` in `resources/ts/shared/index.ts`, unique `Alpine.data()` / `Alpine.store()` registrations, 100% template binding integrity for `x-data` and `$store.*`, `[x-cloak]` CSS rule presence, and an `x-html` XSS guard.
    - **Frontend Unit Testing (`vitest.config.ts`, `tsconfig.json`, `tests/ts/`):** Added Vitest (`vitest` + `jsdom`) with `npm run test:js` / `test:js:watch`, included `tests/ts/**/*.ts` in `tsconfig.json`, and implemented unit test suites covering currency formatting (`tests/ts/format.test.ts`), decimal/integer cart store & persistence (`tests/ts/cartStore.test.ts`), and native Fetch API helpers (`tests/ts/api.test.ts`). Added composite `npm run check` (`lint:js`, `format:check`, `typecheck`, `check:alpine`, `test:js`, `build:prod`) and rebuilt minified production assets (`public/assets/`).
    - **Unified Production Preflight Runner & GitHub Actions CI (`scripts/preflight.php`, `.github/workflows/ci.yml`, `.gitignore`):** Added `scripts/preflight.php` (supporting `--production`, `--env-file=`, `--unit-only`, `--backend-only`, `--frontend-only`, and `--skip-audit`) validating PHP `>= 8.4` & 8 required extensions, `.htaccess` security directives (`Options -Indexes`, dotfile denial), tracked-file secret/env leak scanning, PHP syntax linting across templates/migrations/seeds/scripts, `composer validate --strict`, Composer & npm security audits, Pint, PHPStan Level 6, PHPUnit, ESLint, Prettier, `tsc --noEmit`, Alpine guardrail, Vitest, `build:prod` + bundle presence, and production `.env` invariants. Added `.github/workflows/ci.yml` (`CI Guardrails`) running parallel `frontend` (Node 22) and `backend` (PHP 8.4 + MySQL 8.0 + Phinx migrations) jobs on pushes and pull requests to `main`, and added `.phpstan.cache/`, `.pint.cache`, and `/coverage/` to `.gitignore`.
23. **Phase 23 — Application Timezone Configuration & PHP/MySQL Timezone Synchronization (`Africa/Johannesburg`) *(Completed)*:**
    - **Centralized Timezone Helper & Config (`src/Support/Timezone.php`, `config/settings.php`, `.env.example`, `.env`, `DEPLOY_CPANEL.md`):** Added `App\Support\Timezone` with `DEFAULT_TIMEZONE = 'Africa/Johannesburg'` (`SAST`, `+02:00`), safe IANA validation with automatic fallback (`Timezone::resolve()`), PHP default timezone application (`Timezone::apply()`), numeric MySQL offset computation (`Timezone::mysqlOffset()` — resilient even when MySQL named timezone tables are unloaded), and invoice display label formatting (`Timezone::label()`). Configured `APP_TIMEZONE=Africa/Johannesburg` in `.env.example`, `.env`, and `config/settings.php`.
    - **PHP Bootstrap & MySQL Session Sync (`public/index.php`, `config/container.php`, `config/routes.php`):** Applied `Timezone::apply()` on HTTP bootstrap (`public/index.php`) and DI settings load (`config/container.php`) so every web request, CLI invocation, and integration test runs in `Africa/Johannesburg` instead of defaulting to `php.ini` `UTC`. Passed `'timezone' => Timezone::mysqlOffset($timezone)` into `Dibi\Connection` so MySQL automatically executes `SET time_zone = '+02:00'` on connect, keeping `orders.ordered_at`, order status timestamps, `OrderNumberGenerator`, delivery date validation, `email_logs.sent_at`, and MySQL `NOW()` / `CURRENT_TIMESTAMP` columns 100% synchronized. Exposed active `timezone` on `GET /api/v1/health`.
    - **Invoice PDF Timezone Clarity & Verification (`src/Services/PdfReportService.php`, `src/Controllers/ReportController.php`, `tests/Unit/TimezoneTest.php`, `tests/Integration/TimezoneSyncTest.php`):** Wired configured timezone into `PdfReportService` and `ReportController` so downloaded/printed PDF statements display the `SAST` timezone label next to `Generated:` alongside accurate `Africa/Johannesburg` order timestamps. Locked in with unit tests (`TimezoneTest`) and database/API integration tests (`TimezoneSyncTest`) plus full `composer preflight` verification.

### Bug Fixes

24. **Phase 24 (Bug Fix) — Deduplicate Duplicate `/api/v1/auth/me` & Store `init()` Calls on Initial Page Load *(Completed)*:**
    - **Root Cause (`resources/ts/shared/index.ts`):** Alpine.js v3 automatically invokes `store.init()` synchronously inside `Alpine.store(name, storeObj)` upon registration. Manually calling `theme.init()`, `cart.init()`, and `void auth.init()` a second time inside `DOMContentLoaded` caused redundant store initialization and fired duplicate `GET /api/v1/auth/me` requests on every initial page load (observed on both localhost and production).
    - **Fix (`resources/ts/shared/index.ts`, `resources/ts/shared/authStore.ts`):** Removed the redundant manual `.init()` calls from `DOMContentLoaded`, registered `cart` before `auth` so `$store.cart` is ready when `auth.init()` runs, and added an idempotent + in-flight `initPromise` deduplication guard in `createAuthStore()` (reset on `logout()`) so concurrent or repeated `init()` calls never trigger duplicate `/api/v1/auth/me` requests.
    - **Verification (`tests/ts/authStore.test.ts`, `tests/e2e/smoke.spec.ts`):** Added Vitest unit tests covering concurrent/repeated `init()` deduplication, `401` handling, and post-logout re-initialization; added a Playwright smoke assertion verifying `/api/v1/auth/me` is requested exactly once on initial storefront load; rebuilt production assets (`public/assets/js/shared/index.js`); and verified live on localhost.

### Mandatory Release Gate After Every Phase

1. Run the unified preflight guardrail (`composer preflight` / `php scripts/preflight.php` — covering Laravel Pint, PHPStan Level 6, PHPUnit, ESLint, Prettier, `tsc --noEmit`, Alpine.js contract/XSS check, Vitest, production asset build, and security audits) until 100% green.
2. Create a new phase branch (e.g., `phase-1-setup`) and commit all verified changes.
3. Push the phase branch to GitHub `origin`, checkout `main`, merge the phase branch into `main`, and push `main` to `origin`.

# Architecture & Database Guide

This document explains the internal architecture, security design, domain rules, frontend state management, and database schema of the **Fresh Produce Ordering System**.

---

## 1. High-Level Architecture

The application follows a **server-rendered shell + JSON API** architecture powered by Slim 4 on the backend and TypeScript + Alpine.js on the frontend.

```mermaid
flowchart LR
    Browser["Browser (Tailwind CSS + Alpine.js + TS Bundles)"]
    Index["public/index.php (Slim 4 + PHP-DI)"]
    MW["Middleware (BodyParsing, Routing, Error, RateLimit, JWT Cookie, Role)"]
    Ctrl["Controllers (Web Views & /api/v1 JSON)"]
    Svc["Services (Auth, Order, Inventory, Email, PDF, Uploads)"]
    Repo["Repositories (dibi SQL)"]
    DB[("MySQL / MariaDB")]
    SMTP["SMTP Server (PHPMailer)"]
    FS["Local Storage (Logs, Rate-Limit Cache, Product Images)"]

    Browser <-->|HTML Views & JSON /api/v1| Index
    Index --> MW --> Ctrl --> Svc --> Repo --> DB
    Svc --> SMTP
    Svc --> FS
    MW --> FS
```

### Request Lifecycle (`public/index.php`)
1. Loads `.env` via `vlucas/phpdotenv` (`safeLoad()`).
2. Builds the PHP-DI container from `config/container.php` using `config/settings.php`.
3. Synchronizes PHP's default timezone (`App\Support\Timezone`) and MySQL session timezone offset (`Timezone::mysqlOffset()`).
4. Configures Slim's `basePath` when `APP_BASE_PATH` matches `$_SERVER['REQUEST_URI']`.
5. Registers global middleware (`config/middleware.php`: Body Parsing, Routing, Error Middleware with Monolog `RotatingFileHandler`).
6. Registers web and `/api/v1` routes (`config/routes.php`) and runs the application.

---

## 2. Backend Layers (`src/`)

| Directory | Responsibility |
| --- | --- |
| `src/Controllers/` | Thin HTTP adapters: parse request inputs, invoke services/repositories, render PHP templates (`ViewRenderer`) or return standardized JSON via `ResponseHelper`. |
| `src/Middleware/` | Cross-cutting guards: `JwtCookieAuthMiddleware`, `RoleMiddleware`, and `RateLimitMiddleware`. |
| `src/Services/` | Business logic, database transactions, validation orchestration, email notifications, PDF generation (`Dompdf`), and image upload verification. |
| `src/Repositories/` | Data access using `dibi/dibi` parameterized queries; encapsulates SQL for `users`, `products`, `orders`, `order_templates`, `email_logs`, and auth tokens. |
| `src/Support/` | Shared utilities: `ResponseHelper`, `Validator`, `Timezone`, `ViewRenderer`, `OrderNumberGenerator`. |

---

## 3. Authentication, Roles & Security Model

### Roles
- **`customer`**: Individual retail buyer — access to storefront, cart, and `/dashboard`.
- **`company`**: Business/wholesale buyer (with `company_name`) — access to storefront, cart, and `/dashboard`.
- **`supplier`**: Single store/inventory administrator — access to `/supplier`, `/supplier/orders/invoices`, `/supplier/email-reports`, and `/supplier/inventory`.

### JWT HttpOnly Cookie Auth
- `AuthService` signs HS256 JWT tokens (`firebase/php-jwt`) and sets them in an `HttpOnly` cookie (`ordering_auth_token` by default).
- `JwtCookieAuthMiddleware` decodes the cookie, verifies the user still exists in `users`, is active (`is_active = 1`), and has a verified email (`email_verified_at IS NOT NULL`), then attaches the sanitized user array to the request as `auth_user`.
- Unauthenticated API requests receive `401 JSON`; unauthenticated web requests redirect `302` to `/login`.
- `RoleMiddleware` enforces allowed roles per route, returning `403` on mismatch.

### Single-Supplier Onboarding & Permanent Lockout
To prevent unauthorized supplier creation while keeping cPanel deployments browser-only:
1. A deployer visits `/setup/supplier` and submits the application's `JWT_SECRET` (validated via `hash_equals()`).
2. `AuthService::issueSupplierInviteToken()` generates a 1-hour one-time invite token and stores only its SHA-256 hash in `supplier_setup_tokens`.
3. Registering as a supplier requires this valid invite token. Once the supplier verifies their email, the token row is marked `used_at` (never deleted).
4. **Defense in depth:**
   - Application check: `isSupplierSetupAvailable()` returns `false` if a verified supplier exists OR any row in `supplier_setup_tokens` has `used_at IS NOT NULL`.
   - Database constraint: `users.supplier_singleton` is a `STORED` generated column (`IF(role = 'supplier', 1, NULL)`) with a `UNIQUE` index (`uq_users_single_supplier`), making a second supplier row impossible at the MySQL level.

### Rate Limiting
Configured in `config/container.php` via `symfony/rate-limiter` (`fixed_window` policy, backed by `FilesystemAdapter` in production and `ArrayAdapter` in tests):
- `rate_limit.login`: 10 requests / 1 minute
- `rate_limit.register`: 5 requests / 15 minutes (also protects `/auth/supplier-setup-token`)
- `rate_limit.password_reset`: 5 requests / 15 minutes
- `rate_limit.resend_verification`: 5 requests / 15 minutes

---

## 4. Order Lifecycle & Domain Rules

### Order State Machine (`OrderService::ALLOWED_TRANSITIONS`)
```mermaid
stateDiagram-v2
    [*] --> pending : Customer places order
    pending --> received : Supplier accepts
    pending --> declined : Supplier declines (stock restored)
    pending --> cancelled : Customer cancels (stock restored)
    received --> in_progress : Picking
    received --> declined : Stock restored
    in_progress --> shipping : Shipping
    in_progress --> declined : Stock restored
    shipping --> delivered : Delivered
    shipping --> declined : Stock restored
    delivered --> [*]
    declined --> [*]
    cancelled --> [*]
```

- **Strict linear fulfillment progression (Phase 41):** Both backend (`OrderService::ALLOWED_TRANSITIONS`) and frontend enforce single-step progression (`pending` → `received` → `in_progress` [labelled **Picking**] → `shipping` → `delivered`). In the Supplier Order Detail modal, all 4 forward buttons render in linear order with non-next buttons disabled, while **`Decline`** remains active at every open stage.
- **Active queue vs. invoices separation:** The Orders Queue (`/supplier`, `scope=queue`) displays only open orders (`pending`, `received`, `in_progress`, `shipping`). Once an order is marked `delivered`, `declined`, or `cancelled`, it automatically leaves the active queue and moves to the Orders Invoices Archive (`/supplier/orders/invoices`).
- **Smart context-aware bulk status updates** (`POST /api/v1/supplier/orders/bulk-status` + `resources/ts/shared/bulkStatusControls.ts`): Allow transitioning up to **15 eligible open orders** at a time to their next linear stage (`received`, `in_progress`, `shipping`, or `delivered`). The bulk action bar dynamically renders only valid single-step forward buttons for the checked orders, displays exact eligible counts on mixed-status selections, confirms eligible vs. unchanged counts in the global confirmation modal, and submits only eligible `order_ids`.
- **Audit trail:** Every status transition is recorded in `order_status_history` with `old_status`, `new_status`, `changed_by_user_id`, optional `note`, and `changed_at`.
- **Deadlock resilience:** Order placement and stock mutations run inside database transactions with up to `MAX_DEADLOCK_RETRIES = 3` retries.
- **Price & name snapshots:** `order_items` stores `product_name_snapshot`, `unit_name_snapshot`, and `unit_price_snapshot` at purchase time so historical invoices remain immutable when catalog prices change.

### Integer-Tenth Quantity Math
To avoid floating-point drift on decimal weights (`kg` in `0.1` steps):
- Both backend (`OrderService::parseQuantityTenths()`) and frontend (`cartStore.ts` `quantityTenths`) represent quantities in **tenths** (`0.3 kg` = `3`, `2 Unit` = `20`).
- Products whose unit has `allow_decimal = 0` (`Unit`, `Punnet`) must be exact multiples of `10` tenths (whole integers).

### Supplier Notification Routing
`OrderService::resolveSupplierRecipient()` sends order alert emails to the active primary supplier row in `users`. If the primary supplier exists in the database and is deactivated, it deliberately does **not** fall back to `SUPPLIER_EMAIL` in `.env`.

### Product Image Uploads (`ProductImageUploadService`)
- Validates file size (max **5 MB**), image binary integrity (`getimagesizefromstring`), dimensions (max **6000×6000 px**), and MIME type (`image/jpeg`, `image/png`, `image/webp`, `image/gif`).
- Stores images under `public/assets/images/products/`.

---

## 5. Frontend Architecture (`resources/ts/` & `templates/`)

### Rendering & Asset Pipeline
- PHP templates (`templates/`) render initial page markup inside `templates/layouts/base.php`, injecting meta tags (`app-base-path`, `app-currency`, `app-currency-symbol`), optional `#app-initial-auth` JSON, and cache-busted asset URLs (`?v=<filemtime>`).
- **Tailwind CSS 4** compiles `resources/css/app.css` → `public/assets/css/app.css`.
- **esbuild** bundles TypeScript entry points into ESM modules under `public/assets/js/`:
  - `shared/index.js` — Initializes Alpine.js and registers global stores (`theme`, `cart`, `auth`, `toast`, `confirm`) and shared components (`cartDrawer`, `accountProfilePanel`, `emailReportsPanel`).
  - `pages/storefront.js` — Catalog browsing, filtering, and add-to-cart controls.
  - `pages/auth.js` — Login, registration, supplier setup, email verification, and password reset forms.
  - `pages/customerDashboard.js` — Customer orders, analytics, templates (with inline `templateProductPicker.ts` catalog picker), profile, mobile modal back-button guard (`modalHistory.ts`), and live sync.
  - `pages/supplierDashboard.js` — Supplier active orders queue, smart context-aware bulk status controls (`bulkStatusControls.ts`), buyers, analytics, inventory CRUD, mobile modal back-button guard (`modalHistory.ts`), and live sync.
  - `pages/supplierInvoices.js` — Supplier invoice archive and PDF/CSV exports.
  - `pages/supplierEmailReports.js` — Supplier email delivery log viewer.

### Live Sync (`resources/ts/shared/liveSync.ts`)
- Polls lightweight version endpoints (`/api/v1/customer/orders/sync` and `/api/v1/supplier/sync`) every `8000ms` with exponential backoff up to `60000ms` on transient errors.
- Uses the browser `BroadcastChannel` API (`fresh_produce_live_sync`) so actions taken in one tab immediately trigger a refresh in other open tabs.
- Backed by dedicated `updated_at` database indexes (`20261130000700_add_live_sync_indexes.php`).

---

## 6. Database Schema

The database uses InnoDB with `utf8mb4_unicode_ci` across 12 application tables (plus `phinxlog`):

| Table | Purpose & Key Constraints |
| --- | --- |
| `users` | Accounts (`customer`, `company`, `supplier`). Unique `email`; generated column `supplier_singleton` with unique index `uq_users_single_supplier`. |
| `supplier_setup_tokens` | SHA-256 hashes of one-time supplier invite tokens (`expires_at`, `used_at`, `used_by_user_id`, `revoked_at`). Retained permanently for lockout audit. |
| `email_verifications` | SHA-256 email verification tokens (`expires_at`, `used_at`), FK → `users(id)` `ON DELETE CASCADE`. |
| `password_resets` | Hashed password reset tokens (`expiry_date`), FK → `users(id)` `ON DELETE CASCADE`. |
| `categories` | Product categories (`Fruit`, `Vegetable`, `Herb`, `Mushrooms`, `Eggs`), unique `name` and `slug`, ordered by `sort_order`. |
| `units` | Measurement units (`kg` decimal step `0.10`, `Unit` integer `1.00`, `Punnet` integer `1.00`). |
| `products` | Catalog items with `sku` (unique), `slug` (unique), `description`, `image_path`, `unit_price`, `stock_quantity`, `is_active`, FKs → `categories` & `units` (`RESTRICT`). |
| `orders` | Order headers with unique `order_number`, `status` enum, `total_amount`, `notes`, `po_number`, `requested_delivery_date`, lifecycle timestamps (`ordered_at`, `received_at`, `delivered_at`, `cancelled_at`), FK → `users` (`RESTRICT`). |
| `order_items` | Immutable line-item snapshots (`product_name_snapshot`, `unit_name_snapshot`, `unit_price_snapshot`, `quantity`, `line_total`), FK → `orders` (`CASCADE`), FK → `products` (`RESTRICT`). |
| `order_status_history` | Append-only audit log of every order status change (`old_status`, `new_status`, `changed_by_user_id`, `note`, `changed_at`). |
| `email_logs` | Transactional email audit log (`order_id`, `user_id`, `recipient_email`, `email_type`, `subject`, `status` `sent`/`failed`, `error_message`, `sent_at`). |
| `order_templates` | Customer/company standing order lists (`user_id`, `name` unique per user, `default_notes`). |
| `order_template_items` | Line items for saved templates (`template_id`, `product_id` unique pair, `quantity`). |

### Phinx Migrations (`database/migrations/`)
1. `20261126000100_create_initial_schema.php` — Core tables (`users`, `email_verifications`, `categories`, `units`, `products`, `orders`, `order_items`, `order_status_history`, `email_logs`)
2. `20261126000200_create_password_resets_table.php` — `password_resets` table
3. `20261128000300_add_cancelled_order_status.php` — Adds `cancelled` status & `cancelled_at` to `orders`
4. `20261128000400_create_order_templates_tables.php` — `order_templates` & `order_template_items`
5. `20261129000500_add_po_and_delivery_date_to_orders.php` — Adds `po_number` & `requested_delivery_date` to `orders`
6. `20261130000600_add_supplier_delivery_schedule_index.php` — Composite index `(requested_delivery_date, status)`
7. `20261130000700_add_live_sync_indexes.php` — `updated_at` indexes on `orders` and `products` for fast live-sync polling
8. `20261210000800_enforce_single_supplier_constraint.php` — `supplier_setup_tokens` table & `users.supplier_singleton` unique constraint
9. `20261215000900_fix_supplier_email_log_ownership.php` — Aligns supplier `email_logs` ownership for dual-stream delivery reporting
10. `20261228001000_add_shipping_order_status.php` — Adds `shipping` fulfillment stage to `orders.status` ENUM (Phase 41 linear status progression)

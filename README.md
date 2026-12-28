# Fresh Produce — Produce & Inventory Ordering System

A full-stack B2B/B2C wholesale and retail produce ordering and inventory management platform built with **PHP 8.4 (Slim 4)**, **MySQL / MariaDB (dibi + Phinx)**, **Tailwind CSS 4**, **TypeScript**, and **Alpine.js**.

---

## Documentation Index

- **[Architecture & Database Guide](docs/ARCHITECTURE.md)** — Layered backend architecture, security & single-supplier model, order lifecycle, integer-tenth quantity math, live sync, frontend stores, and full database schema.
- **[REST API Reference](docs/API.md)** — Complete `/api/v1` endpoint reference with authentication, role requirements, and rate limits.
- **[cPanel Deployment Guide](DEPLOY_CPANEL.md)** — Shared hosting deployment steps, database import, HTTPS setup, and post-deployment verification.

---

## Core Features

### Public Storefront (`/`)
- Browse 98 seeded fresh produce items across 5 categories (**Fruit**, **Vegetable**, **Herb**, **Mushrooms**, **Eggs**) with WebP/PNG product imagery.
- Real-time category filtering, search, and stock visibility.
- Unit-aware quantity controls supporting decimal weights (`kg` in `0.1` increments) and whole units (`Unit`, `Punnet` in `1` increments).
- Global slide-over cart drawer persisted in `localStorage`, grouped by collapsible category sections, with optional **PO / Reference #**, **Requested Delivery Date**, and **Order Notes**.
- Light, Dark, and System theme switcher persisted in `localStorage`.

### Customer & Company Portal (`/dashboard`)
- **Order Management:** View order history, track status progress, inspect line items, update notes/PO/delivery date on open orders, cancel eligible orders, and one-click **Reorder** into the cart.
- **Saved Order Templates (Standing Lists):** Save recurring produce lists, add/increment products directly via the inline catalog picker (with search and category filters), edit default notes and quantities, and load them into the cart in merge or replace mode.
- **Analytics & Statements:** Spend analytics and downloadable **PDF** (Dompdf) and **CSV** statements.
- **Account & Email Logs:** Update profile details, change password, and review sent email delivery logs.
- **Live Sync:** Automatic polling + cross-tab `BroadcastChannel` synchronization for order status updates.

### Supplier Portal (`/supplier`)
- **Single-Supplier Architecture:** Enforced at both the application and database levels (`users.supplier_singleton` unique generated column + one-time `supplier_setup_tokens` lockout via `/setup/supplier`).
- **Orders Queue & Strict Linear Bulk Actions (`/supplier`):** View active incoming orders (`pending`, `received`, `in_progress` [Picking], `shipping`), progress single orders strictly in linear order (`pending` → `received` → `Picking` → `Shipping` → `delivered`, with non-next buttons disabled and `Decline` always active on open orders), and use **context-aware bulk status controls** that dynamically show only valid single-step next-status buttons and exact eligible counts for mixed selections (up to 15 orders at once). Completed, declined, and cancelled orders automatically move to `/supplier/orders/invoices`.
- **Invoices Archive & Packing Slips (`/supplier/orders/invoices`):** Filter historical orders, download per-order **PDF Packing Slips**, and export **PDF/CSV** reports.
- **Inventory & Pricing CRUD (`/supplier/inventory`):** Create, edit, activate/deactivate, and delete products; adjust stock and pricing; upload validated product images (JPEG, PNG, WebP, GIF up to 5 MB); export catalog CSV.
- **Buyer Management:** View registered customers/companies, inspect per-company order history, and activate/deactivate buyer accounts.
- **Email Delivery Reports (`/supplier/email-reports`):** Audit dual-stream outgoing transactional email logs (personal account vs. store operations).
- **Live Sync:** Real-time polling for new orders and inventory changes across tabs.

---

## Tech Stack

| Layer | Technologies |
| --- | --- |
| **Backend** | PHP 8.4, Slim 4 (`slim/slim`, `slim/php-view`, `slim/psr7`), PHP-DI 7 |
| **Database** | MySQL 8.0+ / MariaDB 10.4+, `dibi/dibi` 5, `robmorgan/phinx` 0.16 |
| **Auth & Security** | `firebase/php-jwt` 7 (HS256 HttpOnly cookie), `symfony/rate-limiter` 8, `symfony/cache` 8 |
| **Email & PDF** | `phpmailer/phpmailer` 7 (SMTP + dry-run mode), `dompdf/dompdf` 3, `monolog/monolog` 3 |
| **Frontend** | TypeScript 5.8, Alpine.js 3.14, Tailwind CSS 4 (`@tailwindcss/cli`), esbuild 0.25 |
| **Quality & Testing** | PHPUnit 11, PHPStan (Level 6), Laravel Pint, Vitest, Playwright, ESLint, Prettier |

---

## Project Structure

```text
ordering-system/
├── config/                  # Slim bootstrap: settings, DI container, middleware, routes
├── database/
│   ├── migrations/          # Phinx schema migrations (10 migrations)
│   ├── seeds/               # InitialCatalogSeeder (categories, units, 98 products)
│   └── production_*.sql     # Pre-built SQL install & upgrade scripts for cPanel
├── docs/                    # Architecture, database, and API documentation
├── public/                  # Web document root (index.php, .htaccess, compiled assets)
│   └── assets/              # Compiled CSS, JS bundles, and product images
├── resources/
│   ├── css/                 # Tailwind CSS 4 entrypoint (app.css)
│   └── ts/                  # TypeScript source (shared/ stores, pages/, types/)
├── scripts/                 # Preflight checks, Alpine/HTML guards, image optimizer
├── src/
│   ├── Controllers/         # HTTP request handlers (web views & JSON API)
│   ├── Middleware/          # JwtCookieAuthMiddleware, RoleMiddleware, RateLimitMiddleware
│   ├── Repositories/        # dibi database access layer
│   ├── Services/            # Business logic (Auth, Order, Inventory, Email, PDF, Uploads)
│   └── Support/             # ResponseHelper, Validator, Timezone, ViewRenderer, OrderNumberGenerator
├── storage/                 # Rotating Monolog logs & filesystem rate-limit cache
├── templates/               # PHP server-rendered views (layouts, auth, customer, supplier)
└── tests/
    ├── Unit/                # PHPUnit unit tests
    ├── Integration/         # PHPUnit integration tests against MySQL
    ├── ts/                  # Vitest frontend unit tests
    └── e2e/                 # Playwright end-to-end smoke, audit & bulk-status suites
```

---

## Local Development Setup

### Prerequisites
- **PHP 8.4+** with extensions: `mysqli`, `mbstring`, `gd`, `dom`, `xml`, `openssl`, `fileinfo`, `json`
- **Composer 2+**
- **Node.js 22+** and **npm**
- **MySQL 8.0+** or **MariaDB 10.4+**

### 1. Install Dependencies
```bash
composer install
npm ci
```

### 2. Configure Environment
Copy `.env.example` to `.env` and update your database credentials, `APP_URL`, `APP_BASE_PATH`, and a 64-character `JWT_SECRET`:
```bash
cp .env.example .env
```

> **Note:** Set `APP_BASE_PATH=` (empty) when serving directly from `public/` (e.g., `php -S 127.0.0.1:8080 -t public`), or set `APP_BASE_PATH=/projects/ordering-system` when serving from a subdirectory under Apache/WAMP.

### 3. Run Migrations & Seed Catalog
```bash
composer migrate
composer seed
```

### 4. Build Frontend Assets
```bash
npm run build
# Or watch CSS during development:
npm run watch:css
```

### 5. Run Locally
Using PHP's built-in server:
```bash
php -S 127.0.0.1:8080 -t public
```
Verify the application is healthy at `http://127.0.0.1:8080/api/v1/health`.

### 6. Onboard the Primary Supplier
1. Visit `/setup/supplier` in your browser and enter the `JWT_SECRET` from `.env`.
2. Complete the supplier registration form at `/register?supplier_invite=<token>`.
3. Verify the supplier's email address (in local `APP_DEBUG=true` / `MAIL_DRY_RUN=true` mode, the verification URL is returned in the API response or captured by your local SMTP catcher such as Mailpit on port `1025`).
4. Once verified, `/setup/supplier` is permanently locked.

---

## Environment Variables

| Variable | Default | Description |
| --- | --- | --- |
| `APP_NAME` | `Fresh Produce` | Display name used in UI, emails, and PDFs |
| `APP_ENV` | `local` | Environment (`local`, `development`, `testing`, `production`) |
| `APP_DEBUG` | `false` | Enables detailed Slim errors, debug log level, and debug auth links |
| `APP_URL` | `http://localhost/projects/ordering-system` | Canonical base URL for email links |
| `APP_BASE_PATH` | *(empty)* | URL prefix when hosted in a subdirectory |
| `APP_CURRENCY` / `APP_CURRENCY_SYMBOL` | `ZAR` / `R` | Currency code and display symbol |
| `APP_TIMEZONE` | `Africa/Johannesburg` | Synced across PHP, Monolog, PDFs, and MySQL connection offset |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_CHARSET` | `127.0.0.1`, `3306`, `ordering_system`, `root`, `""`, `utf8mb4` | MySQL/MariaDB connection settings |
| `JWT_SECRET` | *(required)* | Signing key (minimum 32 chars; 64 chars recommended) |
| `JWT_TTL_SECONDS` | `86400` | Auth cookie & JWT lifetime in seconds |
| `JWT_COOKIE_NAME` | `ordering_auth_token` | Name of the HttpOnly JWT cookie |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_ENCRYPTION` | `127.0.0.1`, `1025`, `""`, `""`, `""` | PHPMailer SMTP settings (`ssl` or `tls`) |
| `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME`, `SMTP_REPLY_TO` | `no-reply@ordering-system.local` | Sender identity headers |
| `MAIL_DRY_RUN` | `false` | Skips live SMTP delivery while still logging emails (used in CI/tests) |
| `SUPPLIER_EMAIL` | *(empty)* | Fallback supplier alert email only when no supplier exists in `users` |
| `LOG_PATH`, `LOG_LEVEL`, `LOG_MAX_FILES` | `storage/logs/app.log`, auto, `14` | Rotating Monolog log file settings |
| `RATE_LIMIT_ENABLED` | `false` in local/test, `true` in prod | Toggles Symfony rate limiting on auth endpoints |
| `RATE_LIMIT_TRUST_PROXY` | `false` | Trust `X-Forwarded-For` headers behind a reverse proxy |

---

## Testing & Quality Guardrails

The repository enforces strict backend, frontend, and E2E quality checks (automated in [`.github/workflows/ci.yml`](.github/workflows/ci.yml)).

### Backend Commands (Composer)
```bash
composer cs:check        # Laravel Pint code style check
composer cs:fix          # Auto-fix PHP code style
composer analyse         # PHPStan static analysis (Level 6)
composer test            # PHPUnit unit & integration test suite
composer check           # Runs cs:check, analyse, and test
composer preflight       # Full local preflight check (scripts/preflight.php)
composer preflight:prod  # Production readiness preflight
```

### Frontend Commands (npm)
```bash
npm run lint:js          # Type-checked ESLint
npm run format:check     # Prettier formatting check
npm run typecheck        # TypeScript compiler check (tsc --noEmit)
npm run check:alpine     # Alpine.js template contract & XSS guard
npm run check:html       # HTML link integrity check
npm run test:js          # Vitest frontend unit tests
npm run build:prod       # Minified Tailwind CSS + esbuild ESM bundles
npm run check            # Runs all frontend checks + production build
npm run test:e2e         # Playwright E2E suite (smoke, audit & supplier bulk status; requires running app)
```

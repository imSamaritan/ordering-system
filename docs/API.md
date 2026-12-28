# REST API Reference (`/api/v1`)

All JSON API endpoints are mounted under `/api/v1` (prefixed by `APP_BASE_PATH` when deployed in a subdirectory) and defined in [`config/routes.php`](../config/routes.php).

Authentication uses an `HttpOnly` JWT cookie (`JWT_COOKIE_NAME`, default `ordering_auth_token`) verified by `JwtCookieAuthMiddleware` and authorized by `RoleMiddleware`.

---

## Web Routes (Server-Rendered HTML)

| Method | Path | Access | Controller Action |
| --- | --- | --- | --- |
| `GET` | `/` | Public | Storefront (`templates/home.php`) |
| `GET` | `/login` | Public | `AuthController::showLogin` |
| `GET` | `/register` | Public | `AuthController::showRegister` |
| `GET` | `/setup/supplier` | Public (locks after setup) | `AuthController::showSupplierSetup` |
| `GET` | `/verify-email` | Public | `AuthController::showVerifyEmail` |
| `GET` | `/forgot-password` | Public | `AuthController::showForgotPassword` |
| `GET` | `/reset-password` | Public | `AuthController::showResetPassword` |
| `GET` | `/dashboard` | `customer`, `company` | `CustomerDashboardController::showDashboard` |
| `GET` | `/supplier` | `supplier` | `SupplierDashboardController::showDashboard` |
| `GET` | `/supplier/orders/invoices` | `supplier` | `SupplierDashboardController::showInvoices` |
| `GET` | `/supplier/email-reports` | `supplier` | `SupplierDashboardController::showEmailReports` |
| `GET` | `/supplier/inventory` | `supplier` | `SupplierDashboardController::showInventory` |

---

## 1. Health & Public Catalog

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/health` | Public | Returns app status, DB connectivity (`SELECT 1`), currency, and timezone. |
| `GET` | `/api/v1/categories` | Public | Lists product categories ordered by `sort_order`. |
| `GET` | `/api/v1/products` | Public | Lists active storefront products (supports filtering/search). |

---

## 2. Authentication

| Method | Endpoint | Auth / Rate Limit | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/auth/session` | Public | Returns current authenticated user session or `null` (never 401). |
| `POST` | `/api/v1/auth/supplier-setup-token` | Public (`rate_limit.register`) | Validates `JWT_SECRET` and issues a 1-hour one-time supplier invite token. |
| `POST` | `/api/v1/auth/register` | Public (`rate_limit.register`) | Registers a `customer`, `company`, or (with invite token) the sole `supplier`. |
| `GET` | `/api/v1/auth/verify-email` | Public | Verifies an account's email address using the token query parameter. |
| `POST` | `/api/v1/auth/resend-verification` | Public (`rate_limit.resend_verification`) | Resends the email verification link. |
| `POST` | `/api/v1/auth/login` | Public (`rate_limit.login`) | Authenticates credentials and sets the `HttpOnly` JWT cookie. |
| `POST` | `/api/v1/auth/logout` | Public | Clears the authentication cookie. |
| `POST` | `/api/v1/auth/forgot-password` | Public (`rate_limit.password_reset`) | Sends a password reset email if the account exists. |
| `POST` | `/api/v1/auth/reset-password` | Public | Resets password using a valid reset token. |
| `GET` | `/api/v1/auth/me` | Authenticated (any role) | Returns the authenticated user's public profile. |

---

## 3. Account Profile & Email Logs (All Authenticated Roles)

| Method | Endpoint | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/profile` | Any authenticated role | Fetches the current user's profile details. |
| `PATCH` | `/api/v1/profile` | Any authenticated role | Updates contact name, company name, phone, or location. |
| `POST` | `/api/v1/profile/change-password` | Any authenticated role | Changes the user's password after verifying the current password. |
| `GET` | `/api/v1/profile/email-reports` | Any authenticated role | Lists transactional email delivery logs for the account (supports dual-stream filtering for suppliers). |

> **Compatibility aliases** for `customer` / `company`: `GET /api/v1/customer/profile`, `PATCH /api/v1/customer/profile`, and `POST /api/v1/customer/change-password`.

---

## 4. Customer & Company Endpoints (`customer`, `company`)

### Orders & Live Sync
| Method | Endpoint | Description |
| --- | --- | --- |
| `POST` | `/api/v1/orders` | Places a new order (validates stock & unit quantities, deducts stock, emails buyer & supplier). |
| `GET` | `/api/v1/customer/orders/sync` | Lightweight live-sync fingerprint (`version`, `orders_version`, counts, latest event). |
| `GET` | `/api/v1/customer/orders` | Lists the buyer's orders with filters and pagination. |
| `GET` | `/api/v1/customer/orders/{id}` | Returns full order details, line items, and status history. |
| `GET` | `/api/v1/customer/orders/{id}/reorder` | Previews line items against current catalog stock/prices for one-click reorder. |
| `POST` | `/api/v1/customer/orders/{id}/cancel` | Cancels an eligible pending order and restores product stock. |
| `PATCH` | `/api/v1/customer/orders/{id}/notes` | Updates notes on an open order. |
| `PATCH` | `/api/v1/customer/orders/{id}/details` | Updates PO number, requested delivery date, and notes on an open order. |

### Analytics & Statements
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/customer/analytics` | Returns spend metrics, order counts, and trend summaries. |
| `GET` | `/api/v1/customer/reports/pdf` | Streams a formatted PDF order statement (Dompdf). |
| `GET` | `/api/v1/customer/reports/csv` | Downloads a CSV order statement. |

### Saved Order Templates (Standing Lists)
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/customer/templates` | Lists the buyer's saved order templates and items. |
| `POST` | `/api/v1/customer/templates` | Creates a new named template with product quantities and default notes. |
| `PATCH` | `/api/v1/customer/templates/{id}` | Updates a template's name, default notes, or items. |
| `DELETE` | `/api/v1/customer/templates/{id}` | Deletes a saved template. |
| `POST` | `/api/v1/customer/templates/{id}/load` | Resolves template items against live catalog stock/prices for loading into the cart. |

---

## 5. Supplier Portal Endpoints (`supplier`)

### Orders, Sync & Analytics
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/supplier/sync` | Lightweight live-sync fingerprint (`version`, `orders_version`, `inventory_version`, counts, latest event). |
| `GET` | `/api/v1/supplier/analytics` | Returns supplier revenue, order pipeline, and top-product analytics. |
| `GET` | `/api/v1/supplier/orders` | Lists orders with `scope` (`queue` for open orders / `invoices` for terminal archive), search, status, date range, and pagination filters. |
| `GET` | `/api/v1/supplier/orders/{id}` | Returns full order detail, buyer info, line items, and status history. |
| `PATCH` | `/api/v1/supplier/orders/{id}/status` | Transitions an order strictly to its next linear stage (`pending` → `received` → `in_progress` [Picking] → `shipping` → `delivered`) or `declined` (restores stock if declined; logs history; notifies buyer). |
| `POST` | `/api/v1/supplier/orders/bulk-status` | Bulk-updates up to 15 eligible open orders to their next linear stage (`received`, `in_progress`, `shipping`, or `delivered`). |

### Buyers / Companies
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/supplier/companies` | Lists registered customer and company buyer accounts. |
| `PATCH` | `/api/v1/supplier/companies/{id}/status` | Activates or deactivates a buyer account. |
| `GET` | `/api/v1/supplier/companies/{id}/orders` | Lists orders placed by a specific buyer account. |

### Inventory CRUD & Image Uploads
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/supplier/products` | Lists all products (including inactive) for inventory management. |
| `POST` | `/api/v1/supplier/products` | Creates a new catalog product. |
| `POST` | `/api/v1/supplier/products/image` | Uploads a product image (PNG/JPG/WebP/GIF, max 5 MB, max 6000×6000 px). |
| `PATCH` | `/api/v1/supplier/products/{id}` | Updates product details, price, stock quantity, category, unit, or active status. |
| `DELETE` | `/api/v1/supplier/products/{id}` | Deletes a product (or prevents deletion if referenced by existing order items). |

### Reports & Exports
| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/api/v1/supplier/orders/{id}/packing-slip` | Streams a printable PDF packing slip for an order. |
| `GET` | `/api/v1/supplier/reports/pdf` | Streams a filtered PDF sales/orders report. |
| `GET` | `/api/v1/supplier/reports/csv` | Downloads a filtered CSV sales/orders report. |
| `GET` | `/api/v1/supplier/products/csv` | Downloads the full product inventory catalog as CSV. |

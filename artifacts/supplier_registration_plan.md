# Safe Single-Supplier Registration Plan

## Goal Description

Allow the application to safely register its **first and only** `supplier` account via a browser-based onboarding flow tailored for **cPanel shared hosting** (no CLI required and no `.env` edits before or after setup), automatically route order notification emails to that registered supplier, recover safely from a mistyped email before verification, and permanently block any further `supplier` registrations once a verified supplier account exists.

To prevent **first-come hijacking**, **typo lock-outs**, **concurrent race conditions (TOCTOU)**, and **silent email black-holing**, the design uses four layers of defense-in-depth:

1. **Browser-Only One-Time Setup Page (`/setup/supplier`) + Database Invite Token (`supplier_setup_tokens`)**:
   - No new `.env` variables and no CLI commands are needed.
   - While no verified supplier exists **and** no setup token has ever been marked as used, `/setup/supplier` lets the deployer prove ownership using the existing `JWT_SECRET` already configured in `.env` (verified with timing-safe `hash_equals()`, rate-limited, minimum 32 chars).
   - Submitting `/setup/supplier` generates a high-entropy 48-char random invite token (`bin2hex(random_bytes(24))`), stores **only its SHA-256 hash** in `supplier_setup_tokens` with a 1-hour expiry (marking any prior unused tokens as `revoked_at = NOW()`), and redirects to `/register?supplier_invite=<raw_token>`.
   - **Permanent Audit Retention (Never Deleted)**: Token rows are **kept in the database even after use**. When the supplier verifies their email, the active token is marked `used_at = NOW()` (with `used_by_user_id` recorded). Any future incoming token or supplier registration attempt is permanently blocked as soon as a used token or verified supplier exists.
2. **Application-Level Enforcement + Safe Unverified Recovery (`AuthService`, `VerificationService` & `UserRepository`)**:
   - Once a supplier has verified their email (`email_verified_at IS NOT NULL`) **or** a `supplier_setup_tokens` row has `used_at IS NOT NULL`, both `/setup/supplier` and `AuthService::register()` permanently reject `role = 'supplier'` with `403 Forbidden`.
   - If a supplier row exists but is still **unverified** (`email_verified_at IS NULL`, e.g., due to a mistyped email address during initial setup) and the caller presents a valid, unexpired, unused invite token, `AuthService::register()` atomically deletes the unverified pending supplier row and inserts the corrected one inside a database transaction (impossible to have FK order references because unverified users cannot log in).
3. **Database-Level Atomic Constraint (`uq_users_single_supplier`)**: A MySQL/MariaDB `STORED` generated column + `UNIQUE` index guarantees at the database engine level that **at most one row** in `users` can ever have `role = 'supplier'`, eliminating race conditions even under concurrent requests or direct SQL inserts.
4. **Invite-Gated UI (`/register`)**: Normal visitors on `/register` never see the `"Supplier"` role option. The `"Supplier"` option and **Confirm Email** input are rendered **only** when `/register?supplier_invite=<token>` carries a valid, unexpired, unused DB invite token and supplier setup is still open.

```mermaid
flowchart TD
    S0["GET /setup/supplier"] --> S1{"No verified supplier AND no used token?"}
    S1 -- No --> S2["403 Forbidden: Supplier setup permanently locked"]
    S1 -- Yes --> S3["POST /api/v1/auth/supplier-setup-token (existing JWT_SECRET)"]
    S3 --> S4{"hash_equals(JWT_SECRET, input)?"}
    S4 -- No --> S5["403 Forbidden (rate-limited)"]
    S4 -- Yes --> S6["Revoke prior unused tokens & INSERT hashed token (1h TTL)"]
    S6 --> S7["Redirect to /register?supplier_invite=TOKEN"]

    A["POST /api/v1/auth/register"] --> B{"role == 'supplier'?"}
    B -- No --> C["Standard customer/company validation & create"]
    B -- Yes --> D{"No verified supplier AND no used token?"}
    D -- No --> E["403 Forbidden: Supplier already registered"]
    D -- Yes --> F{"Valid, unexpired, unused, unrevoked DB token?"}
    F -- No --> G["403 Forbidden: Invalid or expired invite token"]
    F -- Yes --> H["Validate fields (company_name & confirm email)"]
    H --> I["TX: Replace unverified supplier (if any) & INSERT INTO users"]
    I -- "Unique violation (race)" --> E
    I -- Success --> J["Send verification email & return 201"]
    J --> K["Supplier clicks verify link (GET /verify-email)"]
    K --> L["Mark email_verified_at = NOW() & mark token used_at = NOW() (kept in DB)"]
    L --> M["All future supplier registrations permanently blocked"]
```

---

## User Review Required

> [!IMPORTANT]
> **Existing Databases with Multiple Suppliers**:
> `database/production_install.sql` previously seeded **two** supplier rows (`supplier@freshproduce.co.za` and `no-reply@asamaritan-order-management-sys.co.za`). Before applying the new `uq_users_single_supplier` unique constraint to an existing production database, ensure there is **at most one** row with `role = 'supplier'` in `users` (remove or demote any extra supplier rows first), otherwise the `ALTER TABLE` statement will fail with a duplicate key error.

> [!NOTE]
> **No `.env` Edits & No CLI Required**:
> Because `/setup/supplier` authenticates against the existing `JWT_SECRET` already in `.env` and stores the one-time invite token hash in `supplier_setup_tokens`, you do not need to add or remove any `.env` variables or run CLI scripts on cPanel shared hosting. Used tokens remain in `supplier_setup_tokens` with `used_at` set so the application permanently blocks any future supplier registration attempts.

> [!NOTE]
> **Dynamic Supplier Notification Email — No Silent `no-reply@` Fallback**:
> `OrderService` resolves the supplier's notification email directly from `users` (`role = 'supplier'`). We remove the hardcoded `no-reply@asamaritan-order-management-sys.co.za` default from `config/settings.php`. If the supplier account in the DB is deactivated (`is_active = 0`) — or if no supplier exists and no explicit `SUPPLIER_EMAIL` fallback is configured — `OrderService` **fails loudly** (logs an error, records a `failed` entry in `email_logs` with a clear reason, and returns `supplier_sent: false`) instead of silently dropping order alerts into a `no-reply@` black hole.

---

## Proposed Changes

### 1. Database Schema & Migrations

#### [NEW] `database/migrations/20261210000800_enforce_single_supplier_constraint.php`
Add a Phinx migration that:
1. Creates a `STORED` generated column `supplier_singleton` and a `UNIQUE` index on `users`:
```php
public function up(): void
{
    $users = $this->table('users');

    if (!$users->hasColumn('supplier_singleton')) {
        $this->execute(
            "ALTER TABLE users
             ADD COLUMN supplier_singleton TINYINT(1)
             GENERATED ALWAYS AS (IF(role = 'supplier', 1, NULL)) STORED"
        );
    }

    if (!$users->hasIndexByName('uq_users_single_supplier')) {
        $this->execute(
            'ALTER TABLE users ADD UNIQUE KEY uq_users_single_supplier (supplier_singleton)'
        );
    }

    if (!$this->hasTable('supplier_setup_tokens')) {
        $this->table('supplier_setup_tokens', [
            'signed' => false,
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('token_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('used_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('used_by_user_id', 'integer', ['signed' => false, 'null' => true, 'default' => null])
            ->addColumn('revoked_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uq_supplier_setup_token_hash'])
            ->addIndex(['used_at'], ['name' => 'idx_supplier_setup_tokens_used_at'])
            ->addIndex(['expires_at'], ['name' => 'idx_supplier_setup_tokens_expires_at'])
            ->addForeignKey('used_by_user_id', 'users', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_supplier_setup_tokens_user',
            ])
            ->create();
    }
}
```
- **Compatibility**: Supported on MySQL 5.7+/8.0+ and MariaDB 10.2+/10.4+ (matching `DEPLOY_CPANEL.md` requirements).
- **Behavior**: Multiple `NULL` values are permitted in a MySQL/MariaDB `UNIQUE` index, so `customer` and `company` accounts remain unlimited while `role = 'supplier'` (which evaluates to `1`) is strictly limited to a single row.
- **Audit Retention**: `supplier_setup_tokens` rows are never deleted on use; `used_at` (and `used_by_user_id`) permanently records that supplier onboarding has been completed.

#### [MODIFY] `database/seeds/InitialCatalogSeeder.php`
Update `seedDefaultSupplier()` to check for **any** existing supplier (`SELECT id FROM users WHERE role = 'supplier' LIMIT 1`) before inserting, so re-running the seeder never collides with a registered supplier or violates `uq_users_single_supplier`.

#### [MODIFY] `database/production_install.sql`
- Include `supplier_singleton` and `UNIQUE KEY uq_users_single_supplier (supplier_singleton)` in `CREATE TABLE users`.
- Include `CREATE TABLE supplier_setup_tokens (...)`.
- Record migration `20261210000800` (`EnforceSingleSupplierConstraint`) in `phinxlog`.
- Remove the pre-seeded `INSERT IGNORE INTO users` supplier rows so fresh production installs register their own supplier account safely via `/setup/supplier` → `/register?supplier_invite=...`.

#### [NEW] `database/production_upgrade_single_supplier.sql`
Add an idempotent SQL upgrade script for existing cPanel deployments (via **phpMyAdmin → Import**) that adds `supplier_singleton` + `uq_users_single_supplier`, creates `supplier_setup_tokens`, and records the migration in `phinxlog`.

---

### 2. Configuration & Dependency Injection

#### [MODIFY] `config/settings.php`
- Remove the hardcoded `'no-reply@asamaritan-order-management-sys.co.za'` default from `supplier.email` (default to `''` so an unconfigured fallback never silently routes order alerts to a `no-reply@` address):
```php
'supplier' => [
    'email' => trim((string) ($env('SUPPLIER_EMAIL', '') ?? '')),
],
```
- Reuse existing `jwt.secret` (`JWT_SECRET`) to authorize one-time invite token generation on `/setup/supplier` — **no new `.env` keys required**.

#### [MODIFY] `config/container.php`
- Register `SupplierSetupTokenRepository`.
- Pass `SupplierSetupTokenRepository` and `(string) ($settings['jwt']['secret'] ?? '')` into `AuthService::__construct()`.
- Pass `SupplierSetupTokenRepository` into `VerificationService::__construct()` so verifying a supplier's email atomically marks the active setup token as used (`used_at = NOW()`).
- Pass `$container->get(UserRepository::class)` and `$container->get(LoggerInterface::class)` into `OrderService::__construct()`.

#### [MODIFY] `config/routes.php`
- Add `GET /setup/supplier` → `AuthController::showSupplierSetup` (browser setup page).
- Add `POST /api/v1/auth/supplier-setup-token` → `AuthController::createSupplierSetupToken` (rate-limited with `register` or dedicated strict limiter).

---

### 3. Backend Domain & API Layer

#### [NEW] `src/Repositories/SupplierSetupTokenRepository.php`
Manage DB-backed invite tokens without deleting used rows:
- `hasUsedToken(): bool` — returns `true` if any row has `used_at IS NOT NULL`.
- `createToken(string $tokenHash, string $expiresAt): int` — inside a transaction, marks any prior unused, unrevoked tokens as `revoked_at = NOW()` (keeping them for audit) and inserts the new hashed token row.
- `findActiveByHash(string $tokenHash): ?array` — returns a row matching `token_hash` where `used_at IS NULL AND revoked_at IS NULL AND expires_at > NOW()`.
- `markActiveTokensUsed(int $userId): void` — updates active/unrevoked token(s) (`WHERE used_at IS NULL AND revoked_at IS NULL`) to `used_at = NOW(), used_by_user_id = $userId`, **keeping the row permanently in the database**.

#### [MODIFY] `src/Repositories/UserRepository.php`
Add supplier lookup and atomic unverified-replacement helpers:
- `hasSupplier(): bool` — returns true if any row has `role = 'supplier'`.
- `hasVerifiedSupplier(): bool` — returns true if any row has `role = 'supplier' AND email_verified_at IS NOT NULL`.
- `findSupplier(): ?array` — returns the single supplier row (`id, email, company_name, contact_name, email_verified_at, is_active`) or `null`.
- `createOrReplaceUnverifiedSupplier(array $data): int` — executes inside a DB transaction (`$this->db->begin()` ... `commit()`):
  1. Checks `SELECT id, email_verified_at FROM users WHERE role = 'supplier' FOR UPDATE`.
  2. If a verified supplier exists, rolls back and throws/signals already-registered.
  3. If an unverified supplier exists (`email_verified_at IS NULL`), deletes it (`DELETE FROM users WHERE id = %i AND role = 'supplier' AND email_verified_at IS NULL`; verify cascading cleanup of any related `email_verifications` rows).
  4. Inserts the new supplier row and commits.

`toPublicArray()` already whitelists explicit columns, so `supplier_singleton` will never be exposed in API responses.

#### [MODIFY] `src/Services/VerificationService.php`
- In `verifyToken(string $rawToken)`: when the verified user has `role === 'supplier'`, call `$this->supplierSetupTokenRepository->markActiveTokensUsed($userId)` so the setup token is permanently marked as used (`used_at = NOW()`) and kept in the database.

#### [MODIFY] `src/Services/OrderService.php`
- Inject `?UserRepository $userRepository = null` and `?LoggerInterface $logger = null` into `__construct()`.
- Add `resolveSupplierRecipient(): array{ok: bool, email?: string, name?: string, error?: string}`:
  1. Look up `$supplier = $this->userRepository?->findSupplier()`.
  2. If `$supplier !== null`:
     - If `(int) ($supplier['is_active'] ?? 0) !== 1`: **do NOT fall back to `.env`** — return `['ok' => false, 'error' => 'Primary supplier account is deactivated; supplier notification email was not sent.']`.
     - Otherwise return `['ok' => true, 'email' => (string) $supplier['email'], 'name' => $displayName]`.
  3. If `$supplier === null` (no supplier row in DB yet):
     - If `$this->supplierEmail !== ''` and valid email: return `['ok' => true, 'email' => $this->supplierEmail, 'name' => 'Supplier Team']`.
     - Otherwise return `['ok' => false, 'error' => 'No active supplier account or fallback SUPPLIER_EMAIL is configured.']`.
- In both `supplier_order_alert` and `supplier_order_cancelled`:
  - When `resolveSupplierRecipient()['ok'] === false`, log an error via `$this->logger?->error(...)`, record a `failed` entry in `email_logs` via `EmailService` / `EmailLogRepository` with the clear `error_message`, and return `'supplier_sent' => false` (never silently black-holing to `no-reply@`).

#### [MODIFY] `src/Support/Validator.php`
Update `validateRegistration(array $input, bool $allowSupplier = false): array`:
- Keep `$allowSupplier = false` by default so callers must explicitly opt in and existing unit tests continue to verify default rejection.
- When `$allowSupplier === true`, allow `'supplier'` in addition to `'customer'` and `'company'`.
- Require `company_name` for both `'company'` and `'supplier'` roles.

#### [MODIFY] `src/Services/AuthService.php`
- Add `public const MIN_SETUP_SECRET_LENGTH = 32;` and `public const SUPPLIER_INVITE_TTL_MINUTES = 60;`.
- Accept `SupplierSetupTokenRepository $supplierSetupTokenRepository` and `private readonly string $setupSecret = ''` (bound to `jwt.secret`) in `__construct()`.
- Add `public function isSupplierSetupAvailable(): bool`:
  ```php
  public function isSupplierSetupAvailable(): bool
  {
      return strlen($this->setupSecret) >= self::MIN_SETUP_SECRET_LENGTH
          && !$this->userRepository->hasVerifiedSupplier()
          && !$this->supplierSetupTokenRepository->hasUsedToken();
  }
  ```
- Add `public function issueSupplierInviteToken(string $providedSecret): array`:
  1. If `!$this->isSupplierSetupAvailable()`: return `403` (`'Supplier setup is permanently locked.'`).
  2. Verify `$providedSecret` against `$this->setupSecret` using `hash_equals()`. If invalid, return `403` (`'Invalid application secret.'`).
  3. Generate `$rawToken = bin2hex(random_bytes(24))`, hash with `hash('sha256', $rawToken)`, store via `createToken($tokenHash, $expiresAt)` (revoking any prior unused tokens), and return `201` with `redirect_url => '/register?supplier_invite=' . urlencode($rawToken)`.
- Add `public function isValidSupplierInviteToken(string $rawToken): bool`:
  - Returns `false` immediately if `!$this->isSupplierSetupAvailable()` or `trim($rawToken) === ''`.
  - Otherwise checks `$this->supplierSetupTokenRepository->findActiveByHash(hash('sha256', trim($rawToken))) !== null`.
- Add `public function hasPendingUnverifiedSupplier(): bool` (true when a supplier exists with `email_verified_at === null`).
- In `register(array $input)`:
  1. Normalize `$role = strtolower(trim((string) ($input['role'] ?? 'customer')))`.
  2. If `$role === 'supplier'`:
     - If `$this->userRepository->hasVerifiedSupplier() || $this->supplierSetupTokenRepository->hasUsedToken()`: return `403` (`'A supplier account is already registered. Additional supplier registrations are permanently blocked.'`, `errors: ['role' => 'Supplier registration is closed.']`).
     - Extract `$providedToken = trim((string) ($input['supplier_setup_token'] ?? ''))`; if `!$this->isValidSupplierInviteToken($providedToken)`: return `403` (`'Invalid or expired supplier invite token.'`, `errors: ['supplier_setup_token' => 'Your supplier invite link is invalid or has expired.']`).
  3. Call `Validator::validateRegistration($input, $role === 'supplier')`.
  4. Check duplicate email (for `supplier`, ignore an existing unverified supplier row that is about to be replaced so the owner can re-submit even if they only fixed another field).
  5. For `$role === 'supplier'`, call `$this->userRepository->createOrReplaceUnverifiedSupplier(...)`; for `customer`/`company`, call `$this->userRepository->create(...)`.
  6. Catch `UniqueConstraintViolationException`:
     - `uq_users_single_supplier` -> `403 Forbidden`.
     - `uq_users_email` -> `409 Conflict`.

#### [MODIFY] `src/Controllers/AuthController.php`
- Add `showSupplierSetup()`: renders `templates/auth/supplier-setup.php` with `'setupAvailable' => $this->authService->isSupplierSetupAvailable()`.
- Add `createSupplierSetupToken()`: calls `AuthService::issueSupplierInviteToken(...)` and returns JSON response with `redirect_url`.
- In `showRegister()`: read `?supplier_invite=` from query params, validate via `$this->authService->isValidSupplierInviteToken($inviteToken)`, and pass:
  - `'supplierRegistrationOpen' => $validInvite`
  - `'supplierInviteToken' => $validInvite ? $inviteToken : ''`
  - `'hasPendingUnverifiedSupplier' => $validInvite && $this->authService->hasPendingUnverifiedSupplier()`

---

### 4. Frontend Setup & Registration UI

#### [NEW] `templates/auth/supplier-setup.php`
- Simple, clean one-time onboarding page at `/setup/supplier`.
- When `$setupAvailable` is `false`, displays a locked notice stating that supplier onboarding is already complete and permanently disabled.
- When `$setupAvailable` is `true`, prompts for the existing `JWT_SECRET` (password input) and submits to `POST /api/v1/auth/supplier-setup-token`, then redirects the browser to `/register?supplier_invite=<token>`.

#### [MODIFY] `templates/auth/register.php`
- Read `$supplierOpen = (bool) ($supplierRegistrationOpen ?? false);`, `$supplierInviteToken = (string) ($supplierInviteToken ?? '');`, and `$pendingUnverifiedSupplier = (bool) ($hasPendingUnverifiedSupplier ?? false);`.
- Bind Alpine component with `x-data="registerForm(<?= $supplierOpen ? 'true' : 'false' ?>, <?= htmlspecialchars(json_encode($supplierInviteToken), ENT_QUOTES, 'UTF-8') ?>)"`.
- When `$supplierOpen` is `false` (normal public `/register`), render the existing 2-column (`Customer`, `Company / Business`) selector completely unchanged.
- When `$supplierOpen` is `true` (valid `?supplier_invite=` link):
  - Render a 3-column (`Customer`, `Company / Business`, `Supplier`) selector (pre-selecting `supplier`).
  - Show a concise informational callout when `role === 'supplier'` explaining that this creates the single primary supplier account and permanently locks further supplier registrations once verified.
  - If `$pendingUnverifiedSupplier` is `true`, show an amber notice when `role === 'supplier'` explaining that an unverified supplier setup is pending and re-submitting will replace it (helpful if the email was mistyped).
  - Show `Company Name` when `role === 'company' || role === 'supplier'`.
  - Show a **Confirm Email Address** field (`id="reg-confirm-email"`, `x-model="confirm_email"`, `:required="role === 'supplier'"`) when `role === 'supplier'` to prevent email typos before submission.

#### [MODIFY] `resources/ts/pages/auth.ts`
- Add `Alpine.data('supplierSetupForm', ...)` to handle `/setup/supplier` submission and redirect to `/register?supplier_invite=...`.
- Update `Alpine.data('registerForm', (supplierRegistrationOpen: unknown = false, supplierInviteToken = '') => ({ ... }))`:
  - Track `supplierRegistrationOpen`, `supplier_setup_token`, and `confirm_email: ''`; default `role` to `'supplier'` when opened via a valid invite link.
  - When `this.role === 'supplier'`, validate client-side that `this.email.trim().toLowerCase() === this.confirm_email.trim().toLowerCase()` before submitting (`fieldErrors.confirm_email = 'Email addresses do not match.'`).
  - Send `company_name` when `this.role === 'company' || this.role === 'supplier'`, and `supplier_setup_token` when `this.role === 'supplier'`.

---

### 5. Documentation

#### [MODIFY] `DEPLOY_CPANEL.md`
Update deployment steps to:
1. Note that **no CLI** and **no `.env` edits** are required for supplier onboarding.
2. After importing `database/production_install.sql` (or `database/production_upgrade_single_supplier.sql`) in **cPanel → phpMyAdmin**, visit `https://yourdomain.co.za/setup/supplier` and enter the existing `JWT_SECRET` from `.env` to launch the one-time supplier invite link.
3. Register the initial supplier account and click the verification link in the supplier's email.
4. Confirm `/setup/supplier` is now permanently locked and the used token is retained in `supplier_setup_tokens` with `used_at` populated.
5. Explain that order notifications automatically route to the registered supplier's email in the database (and never silently fall back to `no-reply@`).

---

## Verification Plan

### Automated Tests

1. **Unit Tests** — `tests/Unit/ValidatorAndRoleMiddlewareTest.php`:
   - Keep existing test verifying `Validator::validateRegistration()` rejects `role = 'supplier'` by default.
   - Add tests verifying `Validator::validateRegistration(..., allowSupplier: true)` accepts `role = 'supplier'` when `company_name` is provided and rejects it when `company_name` is missing.
2. **Integration Tests** — `tests/Integration/SupplierRegistrationTest.php` [NEW]:
   - Temporarily demote any pre-existing seeded supplier row(s) to `'company'` and isolate `supplier_setup_tokens` in `setUp()` / restore in `tearDown()` so tests run cleanly against the real MySQL schema:
     - **Public `/register` hides Supplier**: Visiting `GET /register` without a valid `?supplier_invite=` hides the Supplier option, and `POST /api/v1/auth/register` with `role: 'supplier'` and missing/invalid token returns `403`.
     - **Setup page authentication (`/setup/supplier`)**: Submitting a wrong secret to `POST /api/v1/auth/supplier-setup-token` returns `403` and inserts no token. Submitting the valid `JWT_SECRET` returns `201` with a redirect URL and stores only the SHA-256 hash in `supplier_setup_tokens`.
     - **Token superseding**: Issuing a second invite token before verification marks the first token `revoked_at IS NOT NULL` (still retained in DB) and rejects registration attempts using the revoked token (`403`).
     - **First supplier + unverified typo recovery**: Registering with a mistyped email + valid invite token returns `201` (unverified). Re-registering with the corrected email + valid invite token replaces the unverified row cleanly (`201`, still only 1 supplier row in `users`).
     - **Permanent lock & DB retention after verification**: After verifying the supplier's email (`GET /verify-email`), the `supplier_setup_tokens` row is **still present** in the database with `used_at IS NOT NULL` and `used_by_user_id` set. Any future request to `/setup/supplier`, `POST /api/v1/auth/supplier-setup-token`, or `POST /api/v1/auth/register` with `role: 'supplier'` (even with any token) returns `403`.
     - **DB-level unique constraint**: Attempting a direct `INSERT INTO users` with `role = 'supplier'` while a supplier already exists throws `Dibi\UniqueConstraintViolationException` (`uq_users_single_supplier`).
     - **Dynamic supplier notification email & deactivated supplier guard**:
       - Placing an order routes `supplier_order_alert` to the active registered supplier's DB email.
       - If the supplier is deactivated (`is_active = 0`), placing an order does **not** fall back to `SUPPLIER_EMAIL` / `no-reply@` — it returns `supplier_sent: false` and logs a `failed` email record.
     - **Buyers unaffected**: Registering `customer` and `company` accounts continues to succeed both before and after a supplier exists.
3. **Full Backend & Frontend Quality Gates**:
   - `composer migrate`
   - `composer check` (`pint --test`, `phpstan analyse`, `phpunit`)
   - `npm run check` (`eslint`, `prettier`, `tsc`, `check-alpine`, `check-html`, `vitest`, `build:prod`)

### Manual Verification

1. With no supplier in `users` and no used rows in `supplier_setup_tokens`, visit `/register`: confirm **Supplier** is hidden from normal visitors.
2. Visit `/setup/supplier`, enter an invalid secret: confirm `403` error. Enter the existing `JWT_SECRET`: confirm redirect to `/register?supplier_invite=<token>` with **Supplier** and **Confirm Email Address** visible.
3. Submit with a mistyped email: confirm `201` created, refresh `/register?supplier_invite=<token>`, verify the pending unverified notice appears, and re-submit with the correct email to confirm typo recovery works.
4. Click the verification link for the corrected email.
5. Check `supplier_setup_tokens` in phpMyAdmin: confirm the token row is **still retained** with `used_at` and `used_by_user_id` populated.
6. Visit `/setup/supplier` and `/register?supplier_invite=<token>`: confirm both are permanently locked and any `POST /api/v1/auth/register` with `role: "supplier"` returns `403 Forbidden`.
7. Place a test order as a buyer and confirm the supplier alert email is delivered to the newly registered supplier's email address.

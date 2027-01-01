# Phase 42 — Flexible KG Step Dropdown & Direct Numeric Quantity Input

**Status:** Completed  
**Scope:** Frontend (`resources/ts/` & `templates/`) + Unit Tests (`tests/ts/`) — No database schema or backend API changes required.  
**Parent Plan:** [`ordering_system_plan.md`](ordering_system_plan.md)

---

## 1. Problem Statement & Goal

Decimal-unit products (items sold in `kg`, such as potatoes, butternut, and apples) currently increment and decrement in fixed `0.1 kg` steps across storefront product cards, the cart drawer, and saved order templates. While `0.1 kg` works for small retail purchases, ordering bulk quantities (e.g., `150 kg` = 15 × 10 kg bags of potatoes, or `6.5 kg` / `7 kg` bags of butternut) requires hundreds or thousands of `+` clicks, creating a frustrating UX.

**Goal:** Combine two complementary controls so customers can order both small precise amounts and large bulk quantities effortlessly:
1. **Curated Step Dropdown (Option 1 — decimal/`kg` items):** A compact per-item `<select>` offering curated steps from `0.1 kg` up to `20 kg` (`0.1, 0.5, 1, 2, 5, 6.5, 7, 10, 20`) that dynamically controls `Add`, `+`, and `−` increments and stays synced between storefront cards and the cart drawer.
2. **Direct Numeric Quantity Input (Option 2 — both `kg` and integer `Unit` items):** Replace the static quantity text inside every `− [ qty ] +` stepper with an editable numeric `<input>` so customers can type any exact quantity (e.g., `150`, `6.5`, or `50` units) directly.

All curated steps are exact multiples of `0.1 kg` and operate on the existing integer-tenths (`quantityTenths`) architecture, avoiding floating-point drift and requiring zero backend/DB migrations.

---

## 2. Confirmed Design Decisions & Rules

- **Curated Decimal Step List:** `[0.1, 0.5, 1, 2, 5, 6.5, 7, 10, 20]` kg (covers small precision increments, real-world produce bag weights like `6.5 kg` / `7 kg` / `10 kg`, and bulk `20 kg` jumps without cluttering mobile dropdowns).
- **Default Step:** `0.1 kg` for decimal items (preserves backwards compatibility with existing behavior and unit tests unless explicitly changed to `1 kg` before implementation), `1` for integer `Unit` items.
- **Direct Input Scope:** Enabled for **both** decimal (`kg`) and integer (`Unit`) items across **Storefront product cards**, **Cart Drawer**, and **Saved Order Templates** (Customer Dashboard).
- **Step Dropdown Scope:** Shown for decimal (`kg`) items on Storefront product cards, Cart Drawer rows, and Saved Order Template items.
- **Stock Clamping Behavior:** If `+` with a large step or a typed quantity exceeds `maxStock`, automatically clamp to the maximum valid available stock and display a clear toast notification instead of silently rejecting the input.
- **Zero & Invalid Input Handling:**
  - Typing `0` (or `0.0`) removes the item cleanly (from cart or template).
  - Blank, negative, or non-numeric input leaves the stored quantity unchanged and snaps the input display back to the previous valid formatted value.
  - Decimal inputs round to the nearest `0.1` (1 tenth); integer inputs round to the nearest whole number (`× 10` tenths).
- **Cross-View Step Sync:** Selecting a step on a storefront card (even before adding the item to cart) persists into `CartItem.stepSize` and stays synchronized with the Cart Drawer.

---

## 3. Proposed Technical Architecture

### 3.1 Shared Quantity & Step Utilities
- **`resources/ts/shared/quantitySteps.ts` *(NEW)*:**
  - `DECIMAL_STEP_OPTIONS = [0.1, 0.5, 1, 2, 5, 6.5, 7, 10, 20] as const`
  - `DEFAULT_DECIMAL_STEP = 0.1`
  - `stepToTenths(step: number, allowDecimal: boolean): number` — converts step size to integer tenths (min `1` for decimal, `10` for integer).
  - `formatStepLabel(step: number, unitName: string): string` — formats labels like `0.1 kg`, `6.5 kg`, `10 kg`.
  - `parseQuantityInputToTenths(raw: string, allowDecimal: boolean): number | null` — parses and normalizes typed input (`0` for explicit zero, `null` for invalid/empty/negative, rounded tenths/whole units otherwise).
  - `clampTenthsToStock(tenths: number, maxStock: number | undefined, allowDecimal: boolean): { tenths: number; clamped: boolean }` — enforces stock caps in valid unit granularity.

### 3.2 Cart Store
- **`resources/ts/shared/cartStore.ts` *(MODIFY)*:**
  - Add `selectedSteps: Record<number, number>` (`productId → stepSize`) to remember pre-add and in-cart step selections.
  - Add `getStep(productId, allowDecimal, fallbackStep?)`, `setStep(productId, step, allowDecimal)`, and `setQuantity(productOrId, rawValue, maxStock?)` returning `{ status: 'updated' | 'clamped' | 'removed' | 'invalid' | 'out_of_stock', quantity, maxStock? }`.
  - Update `increment()`, `incrementById()`, and `decrement()` to use `stepToTenths(activeStep, allowDecimal)` and clamp increments cleanly at `maxStock` when `currentTenths < maxTenths`.

### 3.3 Storefront Product Cards
- **`resources/ts/pages/storefront.ts` & `templates/home.php` *(MODIFY)*:**
  - Expose `decimalStepOptions`, `stepFor(product)`, `setProductStep(product, rawStep)`, `formatStepLabel(step, unitName)`, and `commitQuantityInput(product, event)`.
  - Render a compact `Step` `<select>` (`0.1`–`20 kg`) above the action button/stepper for in-stock decimal products, with dynamic `Add <step> <unit>` button text.
  - Replace the static quantity `<span>` inside `− [ qty ] +` with an editable numeric `<input>` (`inputmode="decimal"` / `"numeric"`, select-on-focus, commit on change/Enter) for both `kg` and `Unit` items.

### 3.4 Global Cart Drawer
- **`resources/ts/shared/cartDrawer.ts` & `templates/layouts/base.php` *(MODIFY)*:**
  - Expose `decimalStepOptions`, `formatStepLabel`, `setCartItemStep`, and `commitCartItemQuantity`; update `incrementCartItem` to surface stock-clamping toasts.
  - Replace static quantity `<span>` with an editable numeric `<input>` (both `kg` and `Unit`) and add a compact step `<select>` synced with `$store.cart` for decimal items.

### 3.5 Saved Order Templates (Customer Dashboard)
- **`resources/ts/shared/templateProductPicker.ts`, `resources/ts/pages/customerDashboard.ts`, & `templates/customer/dashboard.php` *(MODIFY)*:**
  - Add `stepSize: number` to `EditableTemplateItem` and pure helper `setTemplateItemQuantity(items, productId, rawValue)`.
  - Wire step-aware `incrementEditTemplateItem` / `decrementEditTemplateItem`, `setEditTemplateItemStep`, and `commitEditTemplateItemQuantity` in `customerDashboard.ts`.
  - Update both the Template Items list and the inline Catalog Picker ("In List" stepper) in `templates/customer/dashboard.php` to support direct numeric input (both `kg` and `Unit`) and the decimal step `<select>`.

---

## 4. Verification Plan

### Automated Tests
1. **`tests/ts/quantitySteps.test.ts` *(NEW)*:** Step option validation, `stepToTenths`, `formatStepLabel`, `parseQuantityInputToTenths` (integers, decimals, rounding, zero, invalid/negative), and `clampTenthsToStock`.
2. **`tests/ts/cartStore.test.ts` *(MODIFY)*:** Custom step increments/decrements (e.g., `10 kg` → `150 kg`, `6.5 kg` butternut), pre-add step sync into `CartItem`, and `setQuantity` (exact, clamped, `0` removal, invalid revert).
3. **`tests/ts/templateProductPicker.test.ts` *(MODIFY)*:** Step-aware template increments and direct quantity input parsing/updates.
4. **Full Release Gate:** `npm run check` (`lint:js`, `format:check`, `typecheck`, `check:alpine`, `check:html`, `test:js`, `build:prod`) + `composer preflight`.

### Manual Verification
1. **Storefront cards (desktop & mobile):** Select `10 kg` step → verify `Add 10 kg` → add and increment to `30.0 kg` → type `150` directly → verify stock-clamp toast when exceeding stock → type `0` to remove → test invalid input revert → test direct typing on an integer `Unit` item.
2. **Cart Drawer:** Confirm step selected on storefront syncs to cart drawer → switch to `6.5 kg` and increment → type exact quantity and verify line total + subtotal recalculate immediately.
3. **Saved Order Templates:** Select `10 kg` step and type `150` in a saved list → save → reopen and confirm `150.0 kg` persisted accurately.

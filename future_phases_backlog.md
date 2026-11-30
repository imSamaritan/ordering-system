# Future Phases Backlog (Deferred — Do Not Implement Until Requested)

**Status:** Logged for Future Planning  
**Rule:** None of the items below should be implemented until explicitly requested by the project owner.

---

## 1. Customer Dashboard — Add Products Directly in Saved List Edit Mode
- **Area:** Customer & Company Dashboard (`/dashboard` → Saved Lists)
- **Goal:** Allow customers to search and add new catalog products directly while editing an existing Saved Order Template (standing list), without leaving the edit modal or rebuilding the list via the storefront/cart.
- **Design Notes:**
  - Include a lightweight debounced catalog search dropdown inside the edit modal.
  - Filter out products already in the template (or increment their quantity if re-selected) and reuse the existing `0.1 kg` / whole-unit step validation.

---

## 2. Supplier Portal — Smart Context-Aware Bulk Status Controls
- **Area:** Supplier Operations Portal (`/supplier` → Orders Queue bulk action bar)
- **Goal:** Dynamically render only the valid next-status bulk buttons based on the statuses of the currently checked/selected orders:
  - If all selected orders are **`received`** (one or multiple), render only **`In Progress`** and **`Delivered`**.
  - If all selected orders are **`in_progress`**, render only **`Delivered`**.
  - If all selected orders are **`pending`**, render **`Received`**, **`In Progress`**, and **`Delivered`**.
  - If all selected orders are in terminal states (`delivered`, `declined`, `cancelled`), hide or disable forward status-transition buttons with a clear hint.
  - Render all bulk status buttons only when a **mixed set of statuses** is selected (leveraging the existing backend behavior that applies the requested status change only to the selected invoices eligible for that transition).
- **Design Notes:**
  - For mixed-status selections, display the exact eligible count on each button (e.g., `Mark In Progress (3)` · `Mark Delivered (5)`) so the supplier knows how many selected rows will transition before clicking.

---

## 3. Shared UI — Custom Confirmation / Decision Utility Modal
- **Area:** Global Frontend Shared Utility (`resources/ts/shared/` + `templates/layouts/base.php`)
- **Goal:** Replace native browser `window.confirm(...)` popups with a dedicated, reusable in-app confirmation modal utility for grant / accept / yes-no / destructive actions (e.g., changing single or bulk order status, declining an order, deleting/deactivating products, cancelling orders).
- **Design Notes:**
  - Implement as a lightweight global Alpine store (`await $store.confirm.ask({ title, message, confirmLabel, cancelLabel, variant })`) returning `Promise<boolean>` so every existing `window.confirm(...)` call can be swapped cleanly with one `await`.
  - Full Light & Dark mode support, accessible focus/keyboard handling (`Esc` to cancel), and visual variants (`primary`, `warning`, `danger`).

---

## 4. Supplier Portal — Dedicated "Running Queue" vs. "Delivered Invoices" View (Grouped by Buyer)
- **Area:** Supplier Operations Portal (`/supplier`) — *to be discussed & refined before implementation*
- **Goal:** Separate active daily fulfillment from completed deliveries to reduce visual distraction:
  - **Running Queue (Default Landing View):** Show only active fulfillment orders (`pending`, `received`, `in_progress`) so suppliers immediately focus on what needs action.
  - **Dedicated Delivered Invoices View:**
    - Group delivered invoices under the owning **Company / Customer name** as section headers — reusing the same collapsible header/toggle pattern used for product categories in the global Cart Drawer.
    - Add a **text filter input** plus a **Company / Customer dropdown** listing all buyer names for quick filtering.
    - Provide **collapse / expand toggles** per buyer group (and optional Expand All / Collapse All) to conserve vertical space and keep focus on the specific account(s) being reviewed.
- **Design Notes:**
  - **Default date window:** Pair the buyer dropdown + search with a default date range (e.g., *Last 30 Days*, expandable to *All Time*) so grouped buyer views stay fast even as historical invoices grow into the thousands.
  - **`Declined` & `Cancelled` placement:** Keep the Running Queue strictly `pending` / `received` / `in_progress`, and expose `declined` / `cancelled` as secondary filter pills or a toggle in the Completed/Archive view.
  - **Smart collapse defaults:** Show `Buyer Name · X invoices · R Total` in each collapsible header; default to collapsed when viewing many buyers and auto-expand when filtered to a single buyer.

---

## Suggested Implementation Order (When Approved)
1. **#3 — Custom Confirmation Utility Modal** (small foundation that immediately upgrades #2 and #4)
2. **#2 — Smart Context-Aware Bulk Status Controls**
3. **#4 — Running Queue vs. Delivered Invoices View (Grouped by Buyer)**
4. **#1 — Add Products Directly in Saved List Edit Mode**

---

## Review Reminder
- **Scheduled:** Thursday, `2026-12-03` at `19:00` (SAST) — review and prioritize these four future phases.

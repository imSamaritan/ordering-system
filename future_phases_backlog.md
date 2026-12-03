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

## Suggested Implementation Order (When Approved)
1. **#3 — Custom Confirmation Utility Modal** (small foundation that immediately upgrades #2)
2. **#2 — Smart Context-Aware Bulk Status Controls**
3. **#1 — Add Products Directly in Saved List Edit Mode**

---

## Review Reminder
- **Scheduled:** Thursday, `2026-12-03` at `19:00` (SAST) — review and prioritize these three future phases.

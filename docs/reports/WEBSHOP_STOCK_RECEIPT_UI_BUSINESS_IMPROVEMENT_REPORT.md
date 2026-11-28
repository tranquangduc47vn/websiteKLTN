# WEBSHOP — Stock Receipt UI & Business Logic Improvement

**Project:** `D:\webshop` (Laravel admin)  
**Date:** 2026-11-28  
**Verdict:** **PASS WITH WARNINGS**

---

## 1. Audit (Phase 1)

| Area | Finding |
|------|---------|
| **Create flow** | Form `POST admin/stock-receipts/add` → `StockReceiptService::createConfirmed()` — single DB transaction: validate lines → margin checks → insert receipt/items → `InventoryService::receiveStock()` (FIFO layers + movements) → status `confirmed`. |
| **Draft flow** | Draft CRUD + `confirm()` still supported; confirm re-reads variant `cost_price` and rejects stale draft line costs. |
| **Stock on create** | Confirmed path increases stock only after validation; draft rows do not touch inventory (unchanged). |
| **FIFO** | No rewrite; receipts still delegate to existing `InventoryService::receiveStock()`. |
| **Permissions** | `StoreReceiptRequest` + `AdminPermission::can(..., 'stock.receipt')`. |
| **Prior risk** | `validateLines()` previously trusted client `unit_cost`; UI allowed editing cost on the form. |
| **Idempotency** | Re-confirm on non-draft returns failure; duplicate SKU lines merged server-side. |

---

## 2. UI changes (Phase 2)

**Files:** `laravel/resources/views/admin/receipts/form.blade.php`, `assets/admin/js/stock-receipt-form.js` (+ mirrored `laravel/public/assets/admin/js/`), `assets/admin/css/stock-receipt-form.css`.

- Header: receipt code (generated), receipt date, importer name, **single required supplier**, note.
- Product picker: columns SKU, product, color, size, on-hand, **read-only cost (VND)**, import qty, line subtotal.
- Receipt lines: merge duplicate SKU quantities; editable qty only; cost read-only; remove line.
- Totals: line count, total qty, total amount (cost × qty only).
- Actions: close, confirm with disabled state until supplier + valid lines; confirm summary modal; anti double-submit; margin modal preserved.
- Loading / empty / API error states retained; pagination and filters unchanged.

---

## 3. Backend changes (Phases 3–4)

**Files:** `StockReceiptService.php`, `StoreReceiptRequest.php`, `StockReceiptController.php` (form labels).

| Rule | Implementation |
|------|----------------|
| Cost source | `unit_cost` always taken from `ProductVariant.cost_price`; client-sent cost **ignored** (not stored). |
| Stale cost | If `unit_cost_basis` present and ≠ current variant cost → error (Vietnamese), no silent use of old price. |
| Draft confirm | Compares saved item cost vs current variant cost before apply. |
| Supplier | `supplier_id` required; localized validation messages. |
| Missing cost | Receipt rejected if variant has no cost configured. |
| Margin | Existing `StockReceiptMarginValidator` unchanged in scope. |

---

## 4. Business rules vs spec

| # | Rule | Status |
|---|------|--------|
| 1 | One supplier per receipt | OK (form + DB) |
| 2–4 | Cost managed on product/variant; receipt reads current cost | OK |
| 5 | Staff cannot set arbitrary import price | OK (UI read-only + server override) |
| 6–7 | Future receipts use new cost; old FIFO layers untouched | OK (existing FIFO) |
| 8–9 | Draft does not add stock; confirm/add-confirmed adds stock | OK |
| 10 | No freight/extra purchase costs | OK (not added) |

**Note:** The main “add” form still maps to **immediate confirm** (legacy behavior), not a long-lived draft. Separate draft endpoints remain for partial workflows.

---

## 5. FIFO & transactions (Phase 6)

- Receipt apply remains inside `DB::transaction()` with rollback on failure (`test_multi_variant_receipt_rolls_back_on_second_stock_failure`).
- `FifoInventoryTest` (17 cases): **all passed** on 2026-11-28 run.
- No changes to checkout, returns, or order cost allocation logic.

---

## 6. Test results (Phase 8)

| Suite | Result |
|-------|--------|
| `StockReceiptPhase3Test` | **12/12 OK** (includes client fake cost ignored, stale basis, margin, rollback) |
| `FifoInventoryTest` | **17/17 OK** |
| `InventoryTest` (admin) | **4/5 OK** — see warning below |
| Dedicated “Stock Receipt Feature” class | N/A (covered by Phase3 + InventoryTest) |

### Warning — unrelated regression

`InventoryTest::test_checkout_decreases_once_and_cancel_restores_once` expects stock 6→4 after checkout but observes 6. This exercises storefront checkout, **not** stock receipt. Per safety constraints checkout was not modified in this task; treat as **pre-existing / out of scope** until checkout inventory is investigated separately.

---

## 7. Remaining cautions

1. **Live DB:** No migrations run on production `webshop`; behavior assumes `product_variants.cost_price` is maintained via admin product form.
2. **Variants without cost:** Cannot confirm receipt lines until cost is set on the variant.
3. **Asset paths:** Form loads `url('assets/admin/js/stock-receipt-form.js')` — keep `assets/` and `laravel/public/assets/` in sync on deploy.
4. **Immediate confirm:** Users wanting “save draft without stock” must use draft APIs, not the primary add form.
5. **Checkout test:** Failing assertion in full `InventoryTest` suite (see §6).

---

## 8. Conclusion

**PASS WITH WARNINGS**

Stock receipt UI and server validation now enforce contract cost from variants, supplier requirement, stale-cost detection, and preserve existing FIFO/transaction patterns. Automated coverage for receipt cost tampering and margin flows is green. One admin integration test tied to checkout stock deduction failed and is documented as outside this change set.
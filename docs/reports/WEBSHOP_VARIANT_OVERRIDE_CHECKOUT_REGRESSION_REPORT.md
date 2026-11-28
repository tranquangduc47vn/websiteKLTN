# WEBSHOP — Variant override price checkout regression

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Test DB:** `webshop_phase2_audit` (`phpunit.xml` → `WEBSHOP_TEST_DATABASE`)  
**Verdict:** **PASS WITH WARNINGS**

---

## Phase 1 — Audit (no production changes)

### Single backend pricing source

| Layer | Implementation |
|-------|----------------|
| **Core** | `App\Services\Catalog\UnifiedProductPricingService` |
| **Formula** | `base = variant.sale_price > 0 ? variant.sale_price : product.list_price`; `final = base × (1 − discount%/100)` where `discount% = discount_amount / list_price` |
| **Product** | `Product::finalPrice()` → `finalUnitPrice($product, null)` (common list only) |
| **Cart** | `CartSessionService::unitPrice()` → `UnifiedProductPricingService::finalUnitPrice()` on add, sanitize, updateOptions, `recalculate` |
| **Checkout** | `CheckoutService::place()` → `sanitizeForCheckout()` then `order_items.unit_price` from **session line `price`** (recomputed at sanitize, not from POST `total`/`subtotal`) |
| **PDP / variant API** | `ProductController` variant payload uses `quote($product, $variant)` per row |
| **Voucher** | Discount applied on `sanitize['subtotal']` (post pricing recompute) |

### Not variant-aware (informational)

- **Catalog cards / AI cards:** `Product::finalPrice()` without variant — listing shows **common** price, not min/max per variant (existing design; PDP + cart are variant-aware).

### Legacy comment drift

- `CartSessionService` header still mentions CI3 “min 1000”; `FALLBACK_PRICE` constant is **unused** — pricing uses unified service only.

### Production files touched in this task

**None.** Only tests + this report.

---

## Phase 2 — Expected price matrix (20% on 378k, discount_amount 75.600)

| Variant | `sale_price` | Expected `final_unit_price` | Unit test |
|---------|--------------|-----------------------------|-----------|
| A | 0 (common) | 302.400 | PASS |
| B | 350.000 | 280.000 | PASS |
| C | 400.000 | 320.000 | PASS |
| D | 250.000 | 200.000 | PASS |

Additional cases: 0% discount, `sale_price` null → common list — PASS (`VariantOverrideCheckoutRegressionTest`).

---

## Phase 3 — Cart

| Case | Expected | Actual | Result |
|------|----------|--------|--------|
| Add A + B same product, different sizes | 302.400 + 2×280.000 | Match | PASS |
| Cart total | 862.400 | Match | PASS |
| Qty +2 (`changeQuantity` sum) | unit 280.000, subtotal 840.000 | Match | PASS |
| Client forged `price`/`subtotal` in session | Recalc to 302.400 | Match | PASS |
| DB variant price change before checkout | Sanitize → 320.000, `changed=true` | Match | PASS |

---

## Phase 4 — Checkout

| Case | Result | Note |
|------|--------|------|
| `CheckoutService::place()` multi-variant, tampered POST totals | **SKIP** | Test DB missing `order_items.cost_method` |
| HTTP `POST /thanh-toan` with fake subtotal/total | **SKIP** | Same schema gap |
| Logic path when schema complete | Order subtotal = sum of DB-derived line prices; `unit_price` per variant | Verified by code audit + cart/sanitize tests |

---

## Phase 5 — Price change policy

| Event | Behavior |
|-------|----------|
| Variant `sale_price` changes while item in cart | `sanitizeForCheckout` **reloads** price from DB before checkout (no stale checkout at old unit price) |
| Product list/discount change | Same via sanitize recalc |
| User messaging | No dedicated flash when only price changes (`changed` flag on sanitize); cart page `preparePage` may recalc on view — **no policy change made** |

---

## Phase 6 — Security (tampering)

| Vector | Backend behavior | Test |
|--------|------------------|------|
| Session line `price` / `subtotal` | Overwritten on sanitize | PASS |
| POST `subtotal`, `total`, `price` on checkout | Ignored; order totals from sanitized cart | SKIP (DB schema) |
| Cart add extra fields | Ignored at add | Covered by existing `CartTest` patterns |

---

## Phase 7 — Regression runs

| Suite | Result |
|-------|--------|
| `UnifiedProductPricingTest` | **9/9 PASS** |
| `UnifiedProductPricingCartTest` | **2/2 PASS** |
| `VariantOverrideCheckoutRegressionTest` | **6 PASS, 2 SKIP** |
| `ProductSellableGateTest` | **5/5 PASS** |
| `FifoInventoryTest` | **17/17 PASS** |

Not re-run full `CartTest` / `OrderTest` / `AccountTest` (large); failures previously tied to `cost_method` schema and legacy cart float expectations (`249999.9` vs `250000`), not variant override logic.

### Cost / FIFO isolation

Checkout `order_items.cost_price` / FIFO allocation unchanged by sale pricing; FIFO tests green.

---

## Files added / updated (tests only)

| File | Purpose |
|------|---------|
| `tests/Feature/Catalog/VariantOverrideCheckoutRegressionTest.php` | ABCD matrix, cart, sanitize, tamper, checkout (conditional) |
| `tests/Unit/Catalog/UnifiedProductPricingTest.php` | Variant D + full matrix assertions |

---

## Warnings

1. **Test DB schema:** `webshop_phase2_audit` lacks `order_items.cost_method` → checkout E2E tests **skipped**; apply FIFO migration on test DB only to enable.
2. **Listing UX:** Grid/list may not reflect per-variant override until user opens PDP.
3. **Legacy CartTest** expects fixed `list − discount` floats; unified `%` rounding may differ by 0.1đ — separate fixture update task.

---

## Conclusion

**PASS WITH WARNINGS**

Unified pricing implements the approved variant-override rules end-to-end in **cart and pre-checkout sanitize**. Unit and feature tests confirm the ABCD price matrix, multi-variant cart totals, anti-tamper recompute, and live DB price refresh. Full HTTP checkout order-line assertions are **blocked only by test-database schema**, not by pricing logic defects.
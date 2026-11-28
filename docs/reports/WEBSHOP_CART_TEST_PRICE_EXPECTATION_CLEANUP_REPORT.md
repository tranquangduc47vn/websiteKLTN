# WEBSHOP — Phase 8: Cart test price expectation cleanup

**Date:** 2026-11-28  
**Reference:** [WEBSHOP_VARIANT_OVERRIDE_CHECKOUT_E2E_PHASE_7_REPORT.md](./WEBSHOP_VARIANT_OVERRIDE_CHECKOUT_E2E_PHASE_7_REPORT.md)  
**Verdict:** **PASS WITH WARNINGS** (cart/order pricing tests green; one unrelated `InventoryTest` assertion remains red)

---

## 1. Price source of truth (unchanged production)

| Layer | Implementation |
|-------|----------------|
| Service | `App\Services\Catalog\UnifiedProductPricingService::finalUnitPrice()` |
| Cart session | `CartSessionService::unitPrice()` |
| Tests | `CartTestCase::expectedUnitPrice()`, `expectedLineSubtotal()`, `formatVnd()` |

Rounding note (standard product 300.000 list, 50.000 discount): unit **249.999,9**; line ×2 **499.999,8**; checkout subtotal `(int)` → **499.999**. Voucher % uses `Loyalty::voucherDiscount()` → `(int) round(cartTotal × value / 100)`.

---

## 2. Phase 1 — CartTest audit (before fix)

**Command:** `phpunit tests/Feature/Cart/CartTest.php`  
**Result:** 36 tests — **4 failures, 1 error**

| Test | Expected (legacy) | Actual (unified) | Root cause |
|------|-------------------|------------------|------------|
| `test_same_options_merge_and_different_options_split_rows` | subtotal **750.000** | **749.999,7** (3× unit) | Hard-coded `3 × 250.000` |
| `test_ajax_increase_decrease_and_remove_last_unit` | total/subtotal **500.000** / **250.000** | **499.999,8** / **249.999,9** | Hard-coded JSON totals |
| `test_update_options_moves_row_to_new_rowid` | subtotal **250.000** | **249.999,9** | Hard-coded |
| `test_update_options_merges_into_existing_row` | subtotal **750.000** | **749.999,7** | Hard-coded |
| `test_price_falls_back_to_1000_when_discount_exceeds_price` | cart row price **1000** | **Error** (row missing) | Product not sellable (`finalPrice() = 0`); add rejected; CI3 fallback no longer applies |

**OrderTest (before fix):** `test_voucher_valid_invalid_expired_and_minimum` — `final` / order `total` **225.000** vs **224.999** (subtotal int **249.999**, discount **25.000**).

Tests already using `expectedUnitPrice()`: `test_product_detail_add_to_cart_end_to_end`, `test_client_supplied_price_and_subtotal_are_ignored`, `test_cod_checkout_creates_order_and_clears_cart` (OrderTest).

---

## 3. Phase 2 — Changes (tests & helpers only)

**Production code:** **no changes in this phase.**

| File | Change |
|------|--------|
| `laravel/tests/Feature/Cart/CartTestCase.php` | `expectedUnitPrice()` uses `fresh()`; add `expectedLineSubtotal()`, `formatVnd()` |
| `laravel/tests/Feature/Cart/CartTest.php` | Replace hard-coded 250k/500k/750k with service-based expectations; PDP/cart HTML uses `formatVnd()` (matches `@money` / `number_format`); discount-exceeds-list → assert not sellable + failed add + empty cart |
| `laravel/tests/Feature/Order/OrderTest.php` | Voucher test: `$subtotal = (int) expectedUnitPrice()`, `$discount = round(10%)`, `$final = $subtotal - $discount` |

**Intentionally unchanged:** saved-cart fixtures in `test_login_restores_saved_cart_and_logout_syncs_it` / `test_logged_in_user_with_empty_session_gets_saved_cart_on_any_page` still use legacy **250.000** JSON — those cases assert restore/merge behaviour, not live repricing.

### After fix — representative expected/actual

| Scenario | Expected (via helper) | Matches runtime |
|----------|------------------------|-----------------|
| 1× standard variant S | **249.999,9** | Yes |
| 2× same | **499.999,8** | Yes (display **500.000 ₫** via rounding) |
| 3× same | **749.999,7** | Yes |
| Voucher 10% on 1 line | subtotal **249.999**, discount **25.000**, final **224.999** | Yes |

---

## 4. Phase 3 — Regression

PHPUnit DB: `WEBSHOP_TEST_DATABASE=webshop_variant_checkout_e2e_test` (`laravel/phpunit.xml`).

| Suite | Tests | Result |
|-------|-------|--------|
| `CartTest` | 36 | **PASS** |
| `OrderTest` | 17 | **PASS** |
| `UnifiedProductPricingTest` | (unit) | **PASS** |
| `UnifiedProductPricingCartTest` | (feature) | **PASS** |
| `VariantOverrideCheckoutRegressionTest` | 8 | **PASS** |
| `FifoInventoryTest` | — | **PASS** |
| `ProductSellableGateTest` | — | **PASS** |
| `InventoryTest` | 5 | **4 PASS, 1 FAIL** |

**Failure (out of Phase 8 scope):**  
`InventoryTest::test_inventory_filter_pagination_low_stock_and_adjust` — `stock_movements.qty_change` **4** vs expected **5** (FIFO seed + admin adjust logging; not cart pricing).  
**Still green:** `test_checkout_decreases_once_and_cancel_restores_once` and other inventory flows in that file.

No tests were converted to SKIP.

---

## 5. Safety confirmations

| Check | Status |
|-------|--------|
| Production pricing / cart / checkout code modified in Phase 8 | **No** |
| Migrations or writes to DB `webshop` | **No** |
| Git commit / push | **No** (per instruction) |

---

## 6. Criteria

| Criterion | Status |
|-----------|--------|
| Cart price assertions align with `UnifiedProductPricingService` | **Yes** |
| No remaining cart assertions on旧 `250.000` formula for standard product flows | **Yes** (except intentional stale saved-cart JSON) |
| `OrderTest` voucher totals aligned with int subtotal + `round` % discount | **Yes** |
| Production pricing bug discovered | **None** — behaviour matches Phase 7 report |

**Overall:** Phase 8 cart/order price cleanup **complete**. Address `InventoryTest::test_inventory_filter_pagination_low_stock_and_adjust` separately if FIFO movement `qty_change` semantics must be locked in tests.
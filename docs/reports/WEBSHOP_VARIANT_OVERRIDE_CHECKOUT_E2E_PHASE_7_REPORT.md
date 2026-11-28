# WEBSHOP — Variant override checkout E2E (Phase 7)

**Date:** 2026-11-28  
**Verdict:** **PASS WITH WARNINGS**

---

## 1. Test database (verified independent)

| Item | Evidence |
|------|----------|
| **Production** | `.env` → `DB_DATABASE=webshop` — **not used for PHPUnit writes** (LegacyMysqlTestCase guard) |
| **Previous PHPUnit DB** | `webshop_phase2_audit` — missing `order_items.cost_method` (read-only audit) |
| **New E2E DB** | `webshop_variant_checkout_e2e_test` — created empty, migrated only on this DB |
| **phpunit.xml** | `WEBSHOP_TEST_DATABASE` → `webshop_variant_checkout_e2e_test` |

Read-only audit after work:

- `webshop`: `order_items.cost_method` = **no** (unchanged)
- `webshop_variant_checkout_e2e_test`: `cost_method` = **yes**, `fifo_cost_total` = **yes**

Setup scripts (local only, not production):  
`storage/framework/variant_checkout_e2e_db_audit.php`, `variant_checkout_e2e_db_setup.php`, `variant_checkout_e2e_seed_categories.php`

Migrations applied on E2E DB (in order): V2 baseline → sale price approval → FIFO layers → `product_variants.sale_price` → related 2026-11 migrations.

---

## 2. Checkout E2E (previously SKIP)

`VariantOverrideCheckoutRegressionTest` — **8/8 PASS** (0 SKIP):

| Test | Result |
|------|--------|
| Matrix + cart + sanitize + price change | PASS |
| `test_checkout_order_lines_use_db_prices_not_client_totals` | **PASS** — order subtotal 502.400; `unit_price` 200.000 + 302.400 |
| `test_http_checkout_post_ignores_tampered_form_amounts` | **PASS** — order total 280.000 despite POST `total=100` |

**Fixture note:** On FIFO-enabled DB, variants are seeded with `adjustStock()` so cost layers match stock (no production logic change).

**Related integration:** `InventoryTest::test_checkout_decreases_once_and_cancel_restores_once` — **PASS** on E2E DB.

---

## 3. Price matrix (378k, 20% → 75.600 discount)

| Variant | `sale_price` | Expected | Actual (service + cart) |
|---------|--------------|----------|------------------------|
| A | 0 | 302.400 | PASS |
| B | 350.000 | 280.000 | PASS |
| C | 400.000 | 320.000 | PASS |
| D | 250.000 | 200.000 | PASS |

`order_items.unit_price` at checkout matches variant-aware `finalUnitPrice` (verified in E2E tests).

---

## 4. Listing / PDP / cart (audit — no UI policy change)

| Surface | Price shown |
|---------|-------------|
| **PDP** | Per-variant `quote()` → `final_unit_price` / `base_list_price` (JS updates on variant select) |
| **Cart / checkout** | `UnifiedProductPricingService` per line |
| **Catalog list / sort / filter** | Still `list_price - discount_amount` SQL — **product-level**, not min variant override |

**Proposal (not implemented):** Listing could show “từ Xđ” using min `finalUnitPrice` across sellable variants — needs product decision.

---

## 5. Rounding 0,1đ investigation

**Cause:** `productDiscountPercent()` rounds percent to 4 decimals, then `final = base × (1 − pct/100)`. For `list=300.000`, `discount=50.000`: percent 16,6667% → unit **249.999,9** (not 250.000).

**Orders:** `CheckoutService` stores `subtotal`/`total` as **int** (truncate), e.g. 499.999,8 → **499.999**.

**Test approach (approved):** `CartTestCase::expectedUnitPrice()` + align assertions with unified service (not hard-coded 250.000). **No production pricing change.**

---

## 6. Regression summary

| Suite | Result | Notes |
|-------|--------|-------|
| `UnifiedProductPricingTest` | 9/9 PASS | |
| `UnifiedProductPricingCartTest` | 2/2 PASS | |
| `VariantOverrideCheckoutRegressionTest` | 8/8 PASS | E2E checkout enabled |
| `ProductSellableGateTest` | 5/5 PASS | SQLite |
| `FifoInventoryTest` | 17/17 PASS | SQLite bootstrap |
| `InventoryTest` | 5/5 PASS | incl. checkout+cancel |
| `OrderTest::test_cod_checkout_creates_order_and_clears_cart` | PASS | after FIFO fixture + int total |
| Full `CartTest` / full `OrderTest` | Partial | Some legacy float expectations; not all updated in this phase |

---

## 7. Files changed (tests + config + docs only)

- `phpunit.xml` — `WEBSHOP_TEST_DATABASE`
- `tests/Feature/Catalog/VariantOverrideCheckoutRegressionTest.php` — FIFO seed, tearDown fix
- `tests/Feature/Cart/CartTestCase.php` — FIFO fixture seed, `expectedUnitPrice()`
- `tests/Feature/Cart/CartTest.php` — pricing assertions (partial)
- `tests/Feature/Admin/InventoryTest.php` — FIFO fixture on variants
- `tests/Feature/Order/OrderTest.php` — COD total from `expectedUnitPrice`
- `storage/framework/variant_checkout_e2e_*.php` — DB setup/audit helpers

**Production:** `CheckoutService`, `InventoryService`, FIFO, voucher — **unchanged**.

---

## 8. Remaining issues

1. **`webshop` production schema** still lacks `order_items.cost_method` per read-only audit — local app may differ from migrated E2E DB; **no migration run on `webshop`** per safety rules.
2. **Listing price** vs variant override — informational mismatch.
3. **Rounding via % intermediate** — document if business wants `list - discount` for product-level list price instead of percent round-trip.

---

## 9. Conclusion

**PASS WITH WARNINGS**

Checkout E2E for variant override pricing runs on an **isolated migrated test database**; client price tampering and multi-variant orders behave correctly. Production `webshop` was not modified. Full `CartTest` suite still has optional follow-up for remaining hard-coded amounts.
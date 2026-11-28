# WEBSHOP — Phase 9: Admin inventory FIFO adjustment regression

**Date:** 2026-11-28  
**Reference:** [WEBSHOP_CART_TEST_PRICE_EXPECTATION_CLEANUP_REPORT.md](./WEBSHOP_CART_TEST_PRICE_EXPECTATION_CLEANUP_REPORT.md)  
**Verdict:** **PASS** (production unchanged; test assertion scoped to admin kiểm kê movement)

---

## 1. Root cause — why `qty_change` looked like 4

**Not a production bug.** `InventoryService::adjustStock()` behaved correctly:

- `before` = current `product_variants.stock`
- `delta` = `newQty - before`
- `stock_movements.qty_change` = **delta** (not absolute target qty)

On the **FIFO-enabled** PHPUnit database, `InventoryTest::addVariant()` seeds stock like this:

1. Create variant with `stock = 0`.
2. Call `InventoryService::adjustStock($variantId, $targetStock, 'B11 inventory test seed', 0)` → movement **adjust**, `qty_change = +4`, `0 → 4`.

The failing assertion then ran:

```php
DB::table('stock_movements')
    ->where('variant_id', $variantId)
    ->where('movement_type', 'adjust')
    ->first(); // lowest id — the **seed** movement, not admin kiểm kê
```

Admin POST `new_qty = 9` created a **second** adjust movement: `qty_change = +5`, `4 → 9`, note `Kiem ke B11`.

The test expected **5** but read **4** from the **first** row (fixture seed), not from the admin adjustment.

| Stage | `variant.stock` | Movement note | `qty_change` | `before` → `after` |
|-------|-----------------|---------------|--------------|-------------------|
| After FIFO seed | 4 | `B11 inventory test seed` | **4** | 0 → 4 |
| After admin kiểm kê | 9 | `Kiem ke B11` | **5** | 4 → 9 |

Variant stock and product quantity cache assertions in the same test **already passed** — only the movement row selection was wrong.

---

## 2. Test database verification (Phase 2)

| Item | Value |
|------|--------|
| `phpunit.xml` | `WEBSHOP_TEST_DATABASE=webshop_variant_checkout_e2e_test` |
| Connection | `LegacyMysqlTestCase` overrides sqlite → MySQL from `.env` credentials, **not** `DB_DATABASE=webshop` |
| FIFO schema | `inventory_cost_layers` present on test DB |
| Production `webshop` | Not used for writes (guard + protected name list) |

No DB switch, no migration, no `migrate:fresh`.

---

## 3. Production flow (audit — read-only)

| Step | Behaviour |
|------|-----------|
| `AdjustStockRequest` | `variant_id`, `new_qty >= 0`, `note` required; authorize `inventory.adjust` |
| `InventoryController::adjust` | Delegates to `InventoryService::adjustStock` |
| `adjustStock` | Transaction, `lockForUpdate`, reject `delta === 0`, update variant stock |
| Movement | `TYPE_ADJUST`, `qty_change = delta`, `before_qty` / `after_qty`, `reference_type = adjustment` |
| FIFO (if enabled) | Increase: `createAdjustmentIncreaseLayer`; decrease: `consumeLayersForQty`; `assertLayersMatchStock` |

Duplicate POST with same `new_qty`: returns **“Tồn kho không thay đổi.”** — no second movement (covered in same test).

---

## 4. Fix (test only)

**File:** `laravel/tests/Feature/Admin/InventoryTest.php`

- When FIFO layers exist: assert **seed** movement (`B11 inventory test seed`, `+4`, `0→4`).
- Assert **admin** movement by `note = 'Kiem ke B11'` (`+5`, `4→9`).
- **No** production code changes.

---

## 5. Regression (Phase 6)

PHPUnit DB: `webshop_variant_checkout_e2e_test`.

| Suite | Result |
|-------|--------|
| `InventoryTest` (5) | **PASS** |
| `FifoInventoryTest` | **PASS** |
| `StockReceiptPhase3Test` | **PASS** |
| `StockReceiptFifoTest` | **N/A** (no such class in repo) |
| `VariantOverrideCheckoutRegressionTest` | **PASS** |
| `CartTest` (36) | **PASS** |
| `OrderTest` (17) | **PASS** |

**Combined run:** 95 tests, 628 assertions — **OK**.

---

## 6. Remaining risks

| Risk | Level |
|------|--------|
| Other tests querying `.first()` on `movement_type = adjust` without scoping note/id | Low — grep shows only this case; seed pattern is test-local |
| Seed + admin both use `adjust` type (by design) | Documented; tests should target the movement under test |
| FIFO layer vs movement linkage | Unchanged; still validated in `FifoInventoryTest` |

---

## 7. Safety confirmations

| Check | Status |
|-------|--------|
| DB `webshop` written or migrated | **No** |
| Production inventory / FIFO logic modified | **No** |
| Commit / push | **No** |

---

## 8. Success criteria

| Criterion | Met |
|-----------|-----|
| Increase adjust: stock + movement delta correct | Yes (service + test) |
| FIFO layers consistent after adjust | Yes (existing tests) |
| No duplicate movement on repeat same qty | Yes |
| Related regression green | Yes |
# R2B — Gate 6C: Production Catalog Import Approval Audit

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Production:** `webshop` (read-only in this gate)  
**Source:** `webshop_submission_staging`  
**Rehearsal evidence:** `webshop_r2b_gate6_etl_rehearsal`  
**References:** [Gate 6A/6B ETL](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6A_6B_ETL_REHEARSAL_REPORT.md)  
**Artifacts:** `storage/phase_r2b/gate6_import_manifest.json`, `gate6c_approval_audit.json`, `gate6a_validation.json`, `gate6b_rehearsal.json`

---

## Verdict

# **PASS WITH WARNINGS — READY FOR EXPLICIT PRODUCTION IMPORT APPROVAL**

Catalog ETL scope is **technically sound** and **rehearsal-verified**. **No blocking FK to staging admins** (workflow admin columns are NULL). **Named-column copy is mandatory for `products`**. Residual risks: **4 products with no sellable stock**, **6 `pending_approval` sale prices** (copied as-is — not auto-published/changed), **FIFO without receipt/movement history**, **non-idempotent re-run** on populated prod.

**Production import was NOT executed in Gate 6C.**

---

## 1. Production preflight (read-only)

| Item | Value |
|------|--------|
| Catalog rows | **All 0** on import tables |
| `admins` | **1** — id **471**, level **0** |
| `ai_models` | **1** (unchanged by catalog import plan) |
| `orders` / `users` | **0** |
| Maintenance | **ON** |

---

## 2. Named-column mapping (per table)

Audit: `gate6c_import_approval_audit.php` → `gate6c_approval_audit.json`

| Table | Cols (prod/staging) | Ordinal match | ETL rule |
|-------|---------------------|---------------|----------|
| `categories` | 7 / 7 | **Yes** | Named cols (or `SELECT *` safe) |
| `colors` | 7 / 7 | **Yes** | Named cols |
| `sizes` | 6 / 6 | **Yes** | Named cols |
| `stores` | 6 / 6 | **Yes** | Named cols |
| `suppliers` | 11 / 11 | **Yes** | Named cols |
| **`products`** | 27 / 27 | **No** | **Must** use **shared column list in prod ordinal order** — never `SELECT *` |
| `product_variants` | 12 / 12 | **Yes** | Named cols |
| `product_images` | 7 / 7 | **Yes** | Named cols |
| `inventory_cost_layers` | 13 / 13 | **Yes** | Named cols |

**Shared sets:** identical column **names** on prod and staging for all nine tables; only **`products` physical column order** differs between servers.

---

## 3. Foreign keys & import order

### 3.1 Recommended order (matches 6B rehearsal)

| Step | Table | Rows (staging) | Depends on |
|------|--------|----------------|------------|
| 1 | `categories` | 23 | self (`parent_id` → categories) |
| 2 | `colors` | 12 | — |
| 3 | `sizes` | 5 | — |
| 4 | `stores` | 4 | — |
| 5 | `suppliers` | 2 | — |
| 6 | `products` | 13 | `categories`; optional FK cols → `admins` (**all NULL** on staging) |
| 7 | `product_variants` | 86 | `products` |
| 8 | `product_images` | 39 | `products`, `product_variants` (nullable variant) |
| 9 | `inventory_cost_layers` | 51 | `products`, `variants` (logical; **no InnoDB FK** on layers in schema) |

**InnoDB FKs on import set (prod):** `products.category_id` → `categories`; `product_variants.product_id` → `products`; `product_images` → `products` / `product_variants`; `categories.parent_id` → `categories`; `products.*_by` → `admins` (nullable — **safe**).

### 3.2 Admin id 471 — impact

| Check | Result |
|-------|--------|
| Import touches `admins`? | **No** |
| Staging `products.created_by` / `submitted_by` / `reviewed_by` / `sale_price_approved_by` | **All NULL** — no reference to staging admin ids **5** |
| Post-import admin count | Expected **1** (471) |

---

## 4. Inventory, FIFO & pricing

### 4.1 `inventory_cost_layers` vs receipts / movements

| Metric | Staging |
|--------|---------|
| Layers total | **51** |
| `stock_receipt_item_id` **NOT NULL** | **0** |
| `stock_receipt_item_id` NULL | **51** |
| Orphan receipt item refs | **0** |
| `stock_movements` (excluded) | 112 rows |

**Conclusion:** Layers are **independent** of imported `stock_receipts` / `stock_receipt_items` for this dataset (legacy/opening-style rows). Omitting receipts/movements **does not break FK** on layers. New receipt-based layers after go-live use `FifoInventoryService::createLayerFromReceipt()` as normal.

### 4.2 Stock after import

| Source | Quantity |
|--------|----------|
| Sum `product_variants.stock` (active) | **303** |
| Sum `inventory_cost_layers.qty_remaining` | **303** |

**Sellable storefront stock** comes from **`product_variants.stock`** (`Product::scopeInStock`). FIFO checkout consumes **`qty_remaining`** on layers (`FifoInventoryService::allocateForOrderItem`). Rehearsal shows **variant stock and layer totals aligned** on staging.

### 4.3 Cost / sale / snapshots (as copied — no transforms)

| Field | Behavior on import |
|-------|---------------------|
| `products.list_price`, `discount_amount` | Copied as-is |
| `sale_price_status` / `pending_*` | Copied as-is — **no auto-approve, no auto-publish job** |
| `product_variants.cost_price`, `sale_price` | Copied as-is |
| `inventory_cost_layers.unit_cost` | Copied as-is |
| Excluded | `product_sale_price_history`, `product_variant_cost_price_history`, `order_item_cost_allocations` |

### 4.4 `pending_approval` (6 products) — no auto-publish

| Code | `submission_status` | `sale_price_status` | `pending_list_price` |
|------|---------------------|---------------------|----------------------|
| SP00001 | published | pending_approval | null |
| SP00002 | published | pending_approval | null |
| SP00003 | published | pending_approval | null |
| SP00005 | published | pending_approval | null |
| SP00006 | published | pending_approval | null |
| SP00007 | published | pending_approval | null |

ETL is **INSERT copy only** — does **not** run `ProductSubmissionService`, pricing approve, or publish endpoints. **`submission_status` stays `published`** as in source (already public in staging policy); **`sale_price_status` stays `pending_approval`** where applicable. Storefront sellability follows **existing** `scopeSellable` / Policy B rules (effective `list_price` when no pending list override).

`PRODUCT_SUBMISSION_GATE_ENABLED` default **false** — listing gate on `submission_status` not enforced unless env enabled later.

---

## 5. Zero-stock products (4)

| Code | Variants with `stock > 0` |
|------|---------------------------|
| SP00002 | **0** |
| SP00005 | **0** |
| SP00006 | **0** |
| SP00007 | **0** |

Excluded from **`inStock()`** listings after import until restocked. **Import still copies them** (operator may want catalog completeness vs listing-only subset — current plan = full 13 SP copy).

---

## 6. Images (39) — no overwrite

| Check | Result |
|-------|--------|
| Files under `public/upload/product/` | **39/39** present (Gate 6A) |
| ETL | **DB `product_images` rows only** — **no** `copy()`, **no** `Storage::put`, **no** file delete |
| Path style | Filenames; resolved via `Shop::uploadImageUrl` / `upload/product/` |
| Collision risk | Same paths as today on disk — **metadata insert only** |

---

## 7. Idempotency & rollback

### 7.1 Idempotency

| Scenario | Result |
|----------|--------|
| Import on **empty** prod catalog (current) | **Intended** one-shot; preserves staging **IDs** |
| Re-run without clearing catalog | **Fails** on PK/unique (`products.code`, ids) — **not idempotent** |
| Precondition | **`products` count = 0** (and dependent tables empty) immediately before import |

### 7.2 Rollback (operator — separate approval)

| Method | Notes |
|--------|--------|
| **A. Restore mysqldump** | Full DB restore to pre-import snapshot (admin 471 + AI included in backup) |
| **B. Targeted DELETE** | Reverse dependency order: `inventory_cost_layers` → `product_images` → `product_variants` → `products` → master data — **preserves** `admins`, `ai_*`, `migrations` |
| Rehearsal DB | `webshop_r2b_gate6_etl_rehearsal` can be dropped/rebuilt for replay without touching prod |

---

## 8. Rehearsal parity (6B)

Staging vs `webshop_r2b_gate6_etl_rehearsal` row counts **match** on all nine tables (23 / 12 / 5 / 4 / 2 / 13 / 86 / 39 / 51).

---

## 9. Import manifest — operator summary

### 9.1 Tables **proposed** for production import

| Table | Expected rows |
|-------|----------------|
| `categories` | 23 |
| `colors` | 12 |
| `sizes` | 5 |
| `stores` | 4 |
| `suppliers` | 2 |
| `products` | 13 |
| `product_variants` | 86 |
| `product_images` | 39 |
| `inventory_cost_layers` | 51 |
| **Total catalog-related** | **235** rows |

**ID strategy:** preserve staging primary keys (prod catalog empty).

### 9.2 Tables **excluded**

`orders`, `order_items`, `order_item_cost_allocations`, `payments`, `users`, `user_addresses`, `user_phones`, `user_saved_carts`, `admins`, `password_resets`, `vouchers`, `voucher_uses`, `stock_receipts`, `stock_receipt_items`, `stock_movements`, `product_submission_history`, `product_sale_price_history`, `product_variant_cost_price_history`, `product_reviews`, `point_logs`, `ai_conversations`, `ai_messages`, `ai_usage_logs`, `banners`, `sliders`, `content_pages` *(default — optional later)*.

### 9.3 Remaining risks

| # | Risk | Mitigation |
|---|------|------------|
| R1 | `products` column order | Named-column ETL only (6B script pattern) |
| R2 | 4 SP zero stock | Accept or restock post-import |
| R3 | 6 SP `pending_approval` sale price | Business review; no ETL auto-fix |
| R4 | No movement/receipt history | Layers sufficient for FIFO qty=303 today |
| R5 | Empty banners/content on prod | Optional follow-up import |
| R6 | Non-idempotent re-import | Backup + empty-catalog guard |
| R7 | Maintenance still ON until post-import verify | No `artisan up` in import gate |

---

## 10. Production writes requiring **separate operator approval**

The following are **not** executed in Gate 6C; each requires **explicit written approval**:

1. **Pre-import backup** of `webshop` (schema + admin 471 + AI + empty catalog baseline).  
2. **Production import execution** — dedicated script mirroring `gate6b_etl_rehearsal.php` with:
   - `TARGET_DB=webshop` hard-guard + dual unlock env (per `MigrationSafetyGuard` pattern if extended for DML).  
   - `DATABASE()` verification before each phase.  
   - Named-column `INSERT` from `webshop_submission_staging`.  
   - **No** touching `admins`, orders, users, files on disk.  
3. **Post-import read-only verify** (counts, orphans, sellable SKU sample, image URL sample).  
4. **`php artisan up`** (maintenance) — **separate** gate/sign-off, not part of catalog INSERT.  
5. **Optional:** VNPay env, `PRODUCT_SUBMISSION_GATE_ENABLED`, content/banners import — **out of scope** of default catalog manifest.

---

## 11. Execution log (Gate 6C)

| Action | Result |
|--------|--------|
| `gate6c_import_approval_audit.php` | OK |
| `gate6c_admin_fk_check.php` | OK — no admin FK values on products |
| Production DML | **None** |
| Import production | **Not run** |

---

**Gate 6C complete. Awaiting operator approval for §10.2 production import only.**
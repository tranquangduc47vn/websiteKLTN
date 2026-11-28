# R2B — Gate 6A + 6B: Catalog Source Validation & ETL Rehearsal

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Production:** `webshop` — **read-only** (verified post-gate: **0** products, **1** admin, maintenance **ON**)  
**Source:** `webshop_submission_staging`  
**Rehearsal target:** `webshop_r2b_gate6_etl_rehearsal` (isolated; dropped/recreated in 6B)  
**Prior:** [Gate 5 Readiness](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_5_READINESS_AUDIT_REPORT.md)

**Artifacts:**  
`storage/phase_r2b/gate6a_validation.json`, `gate6b_rehearsal.json`, `gate6_import_manifest.json`  
Scripts: `gate6a_staging_source_validation.php`, `gate6b_etl_rehearsal.php`, `gate6_image_path_audit.php`

---

## Verdict

# **PASS WITH WARNINGS — ETL REHEARSAL OK; AWAIT OPERATOR APPROVAL FOR PRODUCTION IMPORT**

Source catalog on staging is **coherent, FK-clean, and lineage-consistent** with pre-disaster prod dump. **Named-column ETL** into rehearsal DB **matched staging row-for-row** on catalog tables. **Do not** use `SELECT *` for `products` (column **ordinal mismatch** vs production). **Production `webshop` was not written.**

---

## Phase A — Source validation (6A)

### A.1 Lineage & classification

| Class | Finding |
|-------|---------|
| **Real catalog (recoverable)** | **13/13** products use codes **`SP00001`–`SP00013`** — same set as `webshop_full_20261128-101000.sql` (pre-disaster prod). Vietnamese product names; business SKUs on variants (`SP00001-…` pattern). |
| **Demo / test (do not import to prod)** | Staging **`orders` 31**, **`users` 3**, **`admins` 5**, **`payments` 29**, **`stock_receipts` 20** — workflow/QA boundary only. |
| **Unknown / synthetic** | **0** products with non-`SP#####` codes. |
| **Brands** | **No `brands` table** in V2 — taxonomy via **`categories`** only. |

### A.2 Master data counts (staging)

| Table | Rows |
|-------|------|
| `categories` | 23 |
| `colors` | 12 |
| `sizes` | 5 |
| `stores` | 4 |
| `suppliers` | 2 |

### A.3 Catalog & inventory

| Table | Rows |
|-------|------|
| `products` | 13 |
| `product_variants` | 86 (all `status=active`) |
| `product_images` | 39 |
| `inventory_cost_layers` | 51 |
| `stock_movements` | 112 *(excluded from import plan — ties to receipts/orders)* |

### A.4 Workflow & pricing states (unchanged from staging — **no auto-publish/price/stock edits**)

| Dimension | Distribution |
|-----------|----------------|
| `products.status` | **active**: 13 |
| `submission_status` | **published**: 13 |
| `sale_price_status` | **approved**: 7, **pending_approval**: 6 |

`product_submission_history`: **0** rows.

### A.5 Sellable / storefront preview (`active` variant + `stock > 0`)

| Product code | Active variants in stock |
|--------------|---------------------------|
| SP00001 | 9 |
| SP00002 | **0** |
| SP00003 | 6 |
| SP00004 | 1 |
| SP00005 | **0** |
| SP00006 | **0** |
| SP00007 | **0** |
| SP00008 | 3 |
| SP00009 | 2 |
| SP00010 | 2 |
| SP00011 | 12 |
| SP00012 | 8 |
| SP00013 | 8 |

**Warning:** **4** products have **no** in-stock variant — they will **not** appear in `Product::inStock()` listings even after import (data-as-is, not “fixed” in Gate 6).

### A.6 FK / orphan checks (staging)

| Check | Count |
|-------|------:|
| Variants without product | 0 |
| Images without product | 0 |
| Products without category | 0 |
| Cost layers without variant | 0 |

### A.7 Schema parity (`products`)

- **27** columns — **same names** on staging and production.
- **Column order differs** between staging and production (`submission_status` vs `sale_price_status` position) → **`INSERT … SELECT *` is unsafe** (rehearsal failure reproduced: `reviewed_at` received `'published'`).

### A.8 Images on disk (read-only)

| Check | Result |
|-------|--------|
| DB `product_images.path` | Often **filename only** (e.g. `Ao-kieu-co-polo-coc-tay.jpg`) |
| Resolution via `public/upload/product/{basename}` | **39/39** files **found** |
| Overwrite policy | **No files deleted or overwritten** in Gate 6 |

Storefront uses `Shop::uploadImageUrl` / `upload/product/` convention (`config/shop.php`) — **compatible** with current paths.

### A.9 Production read-only confirmation

After 6B: `webshop.products` = **0**, `webshop.admins` = **1**, maintenance **ON**.

---

## Phase B — ETL rehearsal (6B)

### B.1 Safety controls

| Control | Implementation |
|---------|----------------|
| Rehearsal DB name | **`webshop_r2b_gate6_etl_rehearsal`** only |
| Forbidden targets | `webshop`, `webshop_submission_staging`, legacy DB names |
| Structure | `CREATE TABLE rehearsal.x LIKE webshop.x` |
| Data copy | **`INSERT (named cols) SELECT (named cols)`** from staging |
| Values | **As-is** — no publish/price/stock mutation |
| 35-table SQL dump | **Not used** |

### B.2 Rehearsal copy result (`ok: true`)

| Table | Staging → Rehearsal | Match |
|-------|---------------------|-------|
| `categories` | 23 → 23 | ✓ |
| `colors` | 12 → 12 | ✓ |
| `sizes` | 5 → 5 | ✓ |
| `stores` | 4 → 4 | ✓ |
| `suppliers` | 2 → 2 | ✓ |
| `products` | 13 → 13 | ✓ |
| `product_variants` | 86 → 86 | ✓ |
| `product_images` | 39 → 39 | ✓ |
| `inventory_cost_layers` | 51 → 51 | ✓ |

**Post-ETL orphans (rehearsal):** variants **0**, images **0**, layers **0**.

### B.3 ID mapping strategy

**`preserve_staging_primary_keys`** — staging `id` = rehearsal `id` = proposed prod `id` **if prod catalog remains empty** (current state). Document maps in `gate6_import_manifest.json` (product codes + variant SKUs).

### B.4 Explicitly excluded from rehearsal & proposed prod import

| Category | Tables / data |
|----------|----------------|
| Transactions | `orders`, `order_items`, `order_item_cost_allocations`, `payments` |
| Customers | `users`, `user_addresses`, `user_phones`, `user_saved_carts` |
| Staff (staging) | `admins`, `password_resets` — **keep prod admin 471 only** |
| Promotions | `vouchers`, `voucher_uses` |
| Inbound docs | `stock_receipts`, `stock_receipt_items` |
| Movements history | `stock_movements` *(optional later; layers copied)* |
| Audit/history | `product_submission_history`, `product_sale_price_history`, `product_variant_cost_price_history`, `product_reviews`, `point_logs` |
| AI chat volume | `ai_conversations`, `ai_messages`, `ai_usage_logs` |
| Merch content *(not in 6B copy)* | `banners`, `sliders`, `content_pages` — **optional Gate 6C** |

### B.5 Old SQL dump (`webshop_full_20261128-101000.sql`)

- **35-table DDL** — **not** restorable directly to 40-table prod.
- **Use** only as **lineage evidence** (same 13 `SP` codes); **prefer staging** as export source with named-column ETL.

---

## Phase C — Import manifest (summary)

Full machine-readable manifest: **`laravel/storage/phase_r2b/gate6_import_manifest.json`**.

### C.1 Proposed production import scope (operator approval required)

**In scope (catalog minimal + FIFO layers):**

1. `categories`, `colors`, `sizes`  
2. `stores`, `suppliers`  
3. `products`, `product_variants`, `product_images`  
4. `inventory_cost_layers`  

**Out of scope (default):** all tables in §B.4 plus `banners` / `sliders` / `content_pages` unless operator extends scope.

**Pre-import prod preconditions:**

- `webshop.products` count = **0** (current).  
- Backup empty prod (schema + admin + AI).  
- Run ETL with **same named-column list** as 6B; **never** `SELECT *` on `products`.  
- **Do not** import staging `admins`; retain **admin 471**.  
- **No** image file overwrites — disk already holds `upload/product/*`.  
- **No** `artisan up` until post-import verify + Gate 6 sign-off.

### C.2 Product SKU list (import set)

| ID | Code | `submission_status` | `sale_price_status` |
|----|------|---------------------|---------------------|
| 1 | SP00001 | published | pending_approval |
| 2 | SP00002 | published | pending_approval |
| 3 | SP00003 | published | pending_approval |
| 4 | SP00004 | published | approved |
| 5 | SP00005 | published | pending_approval |
| 6 | SP00006 | published | approved |
| 7 | SP00007 | published | approved |
| 8 | SP00008 | published | approved |
| 9 | SP00009 | published | approved |
| 10 | SP00010 | published | pending_approval |
| 11 | SP00011 | published | pending_approval |
| 12 | SP00012 | published | approved |
| 13 | SP00013 | published | approved |

**86** variant SKUs — see manifest `id_mapping.variants`.

### C.3 Excluded data & reasons

| Data | Rows (staging) | Reason |
|------|----------------|--------|
| Orders/payments | 31 / 29 | Test transactions; not business recovery |
| Users | 3 | Test accounts |
| Staging admins | 5 | Prod admin bootstrap complete |
| Stock movements | 112 | Linked to excluded receipts/orders; layers retained for FIFO |
| Submission history | 0 | N/A |

---

## Warnings

| # | Warning |
|---|---------|
| W1 | **`products` column order** staging ≠ prod — mandatory **named-column ETL**. |
| W2 | **4 products** with zero in-stock variants — storefront listings skip them until restocked. |
| W3 | **6 products** `pending_approval` sale price — Policy B sellable rules apply; behavior already validated on staging. |
| W4 | **Staging orders/users** must not leak into prod import. |
| W5 | **`stock_movements` not imported** — reconcile FIFO behavior on prod with layers only + post-import smoke. |
| W6 | **`banners` / `sliders` / `content_pages`** empty on prod — home may look sparse until optional content import. |
| W7 | **Maintenance ON** — unchanged. |
| W8 | **PHPUnit** — do not run `dropAllTables` tests against `webshop`. |

---

## Safe workflow testing (post-import planning)

| Flow | Where |
|------|--------|
| ETL rehearsal replay | `webshop_r2b_gate6_etl_rehearsal` |
| Admin submission / pricing | Staging or rehearsal with data |
| Storefront listing | Rehearsal DB clone or prod **after** approved import |
| Write tests | Dedicated `WEBSHOP_TEST_DATABASE` only |

---

## Gate 6 production import — entry checklist (operator)

1. **Written approval** of table list in §C.1.  
2. Fresh backup of `webshop`.  
3. Execute production import script (future gate) mirroring **`gate6b_etl_rehearsal.php`** logic with `TARGET_DB=webshop` + extra safety unlock.  
4. Verify counts match manifest; FK orphans **0**; image HTTP sample; sellable SKU count ≥ 1.  
5. Keep **admin 471**; confirm **no** staging users/orders.  
6. Only then plan **`artisan up`** per runbook (Gate 6 completion / maintenance policy).

---

## Execution log

| Step | Outcome |
|------|---------|
| `gate6a_staging_source_validation.php` | OK |
| `gate6_image_path_audit.php` | 39/39 files under `upload/product/` |
| `gate6b_etl_rehearsal.php` (1st, `SELECT *`) | **Failed** on `products` — documented |
| `gate6b_etl_rehearsal.php` (2nd, named cols) | **OK** |
| Production `webshop` | **Unchanged** |

---

**Gate 6A+6B complete. No production import. Maintenance not disabled.**
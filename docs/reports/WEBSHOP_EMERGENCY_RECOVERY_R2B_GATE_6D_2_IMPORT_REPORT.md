# R2B — Gate 6D.2: Production Catalog Import

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Database:** `webshop` (DucTran:3306)  
**Source:** `webshop_submission_staging`  
**Prior:** [Gate 6C Approval](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6C_IMPORT_APPROVAL_REPORT.md), [Gate 6D.1 Backup](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6D_1_BACKUP_REPORT.md)  
**Artifacts:** `storage/phase_r2b/gate6d2_preflight.json`, `gate6d2_import_result.json`, `gate6d2_post_import.json`

---

## Verdict

# **PASS**

Pre-import guard **passed**. Production catalog import **completed** in a single transaction (235 rows across 9 tables). Post-import verification **passed**. **Admin 471 preserved.** **`artisan up` not run.** Maintenance **unchanged (ON)**.

---

## Row-count reconciliation (Gate 6C vs Gate 6D.2)

Gate 6C manifest lists **9 tables** with per-table counts; the **correct total is 235**, not 225 (225 was an arithmetic typo in an earlier narrative).

| Table | Rows |
|-------|-----:|
| `categories` | 23 |
| `colors` | 12 |
| `sizes` | 5 |
| `stores` | 4 |
| `suppliers` | 2 |
| `products` | 13 |
| `product_variants` | 86 |
| `product_images` | 39 |
| `inventory_cost_layers` | 51 |
| **Total** | **235** |

Staging = rehearsal = expected for each table (pre-flight verified).

---

## Phase 1 — Pre-import guard

| # | Check | Result |
|---|--------|--------|
| 1 | Gate 6C / 6D.1 manifests read | OK |
| 2 | Staging vs rehearsal counts | **All match** |
| 3 | Expected total | **235** |
| 4 | Backup SHA256 | **`d187bb0a91d3a5a5b9cb4cc925dfe32f223de1e57c94a409c0e01895ccd0e635`** ✓ |
| 5 | `DATABASE()` | **`webshop`** |
| 6 | Catalog empty; admin **471** | ✓ |
| 7 | Named columns required (`products` ordinal differs) | ✓ |
| 8 | FIFO layers: **0** with `stock_receipt_item_id` | ✓ (51 layers, no receipt FK required) |
| 9 | Consistency | **PASS** — import allowed |

Script: `gate6d2_preflight.php` → `gate6d2_preflight.json`

---

## Phase 2 — Production import

| Control | Implementation |
|---------|----------------|
| Approval env | `WEBSHOP_GATE6D2_CATALOG_IMPORT=I_APPROVE_CATALOG_IMPORT` (process only, removed after run) |
| Target | **`webshop`** only |
| Method | Named-column `INSERT … SELECT` from staging (no `SELECT *`) |
| Transaction | **Single `BEGIN` / `COMMIT`**; rollback on any error (none occurred) |
| PKs | Preserved staging IDs |
| Excluded | orders, users, payments, admins, vouchers, receipts, movements, etc. |
| Images on disk | **Not modified** (DB rows only) |
| Publish/approve | **No** application jobs — values **copied as-is** |

### Per-table result

| Table | Prod | Source | Match |
|-------|-----:|-------:|:-----:|
| `categories` | 23 | 23 | ✓ |
| `colors` | 12 | 12 | ✓ |
| `sizes` | 5 | 5 | ✓ |
| `stores` | 4 | 4 | ✓ |
| `suppliers` | 2 | 2 | ✓ |
| `products` | 13 | 13 | ✓ |
| `product_variants` | 86 | 86 | ✓ |
| `product_images` | 39 | 39 | ✓ |
| `inventory_cost_layers` | 51 | 51 | ✓ |
| **Total** | **235** | **235** | ✓ |

Script: `gate6d2_production_import.php` → `gate6d2_import_result.json`

---

## Phase 3 — Post-import verification (read-only)

| Check | Result |
|-------|--------|
| Table counts vs expected | **All match** |
| FK orphans (variants / images / layers) | **0** |
| `submission_status` | **published**: 13 *(as imported, not auto-changed)* |
| `sale_price_status` | **approved**: 7, **pending_approval**: 6 *(as imported)* |
| `SUM(variant stock)` | **303** |
| `SUM(layer qty_remaining)` | **303** |
| Images `upload/product/` | **39/39** files found |
| `admins` | **1**; **471** present |
| `orders` / `users` / `payments` | **0** |
| Maintenance | **Still ON** (`storage/framework/down`) |

Script: `gate6d2_post_import.php` → `gate6d2_post_import.json`

---

## Limits observed

| Limit | Status |
|-------|--------|
| No `artisan up` | ✓ |
| No `.env` / APP_KEY change | ✓ |
| No migrate / seed / PHPUnit | ✓ |
| No commit / deploy | ✓ |
| Rollback backup available | `webshop_pre_catalog_import_20261128T154205Z.sql` |

---

## Warnings (unchanged business semantics)

| # | Note |
|---|------|
| W1 | **6** products remain `sale_price_status=pending_approval` (import copy). |
| W2 | **4** products still have zero in-stock variants (SP00002, 05, 06, 07). |
| W3 | **13** products `submission_status=published` — copied from staging, not auto-published by import code. |
| W4 | Storefront still behind **maintenance** until operator runs a separate lift gate. |

---

## Next steps (out of scope for 6D.2)

1. Storefront/admin smoke (maintenance context).  
2. Operator approval for **`php artisan up`** when ready.  
3. Optional VNPay / content (`banners`, etc.) per earlier gates.

---

**Gate 6D.2 complete. Production catalog populated. Maintenance not disabled.**
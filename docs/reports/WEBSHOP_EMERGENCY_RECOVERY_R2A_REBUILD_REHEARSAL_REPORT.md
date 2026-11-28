# Emergency Recovery R2A — Isolated Database Rebuild Rehearsal

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Rehearsal DB:** `webshop_r2_rebuild_rehearsal_20261128`  
**Production `webshop`:** **not modified** (still **8** stub tables).  
**Staging `webshop_submission_staging`:** **not modified** (read-only reference).  
**.env`:** **not modified** (isolation via process `DB_DATABASE=...` only).

---

## Final verdict

# **PASS WITH WARNINGS**

All **11** migrations succeeded on the isolated rehearsal DB. Schema matches staging reference (**40** tables, **11** migrations, `products` **27** columns). Warnings: no live admin bootstrap executed here; `MigrationSafetyTest` failed against current `.env` / damaged `webshop`; checkout/VNPay not E2E-tested.

---

## 1. Database isolation evidence

### Pre-create check

| Check | Result |
|-------|--------|
| `@@hostname` / `@@port` | `DucTran` / **3306** |
| `webshop_r2_rebuild_rehearsal_20261128` existed | **No** (before `CREATE`) |
| Target name | **Not** `webshop`, **not** `webshop_submission_staging` |

### Connection verification script

`storage/phase_r2a/verify_connection.php webshop_r2_rebuild_rehearsal_20261128`

```json
{
  "ok": true,
  "connection": "mysql",
  "configured": "webshop_r2_rebuild_rehearsal_20261128",
  "database": "webshop_r2_rebuild_rehearsal_20261128",
  "hostname": "DucTran",
  "port": 3306
}
```

**Migration command (isolated env only):**

```text
$env:DB_DATABASE='webshop_r2_rebuild_rehearsal_20261128'
php artisan migrate --force
```

No `migrate:fresh` on any other database.

### Production unchanged

| Database | Tables (read-only) |
|----------|-------------------|
| `webshop` | **8** |
| `webshop_submission_staging` | **40** (unchanged) |

---

## 2. Exact 11 migration filenames (repository order)

| # | Migration |
|---|-----------|
| 1 | `2026_10_21_210000_establish_v2_schema_baseline.php` |
| 2 | `2026_11_26_120000_add_vnpay_to_payments_method_enum.php` |
| 3 | `2026_11_26_140000_create_ai_model_manager_tables.php` |
| 4 | `2026_11_26_200000_add_idle_fields_to_ai_conversations.php` |
| 5 | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` |
| 6 | `2026_11_27_200000_add_fifo_inventory_cost_layers.php` |
| 7 | `2026_11_27_210000_fifo_hardening_phase_5_1.php` |
| 8 | `2026_11_28_120000_create_ai_usage_logs_table.php` |
| 9 | `2026_11_28_140000_create_product_variant_cost_price_history.php` |
| 10 | `2026_11_28_160000_add_sale_price_to_product_variants.php` |
| 11 | `2026_11_28_180000_add_product_submission_workflow.php` |

---

## 3. Migration results

| Migration | Status | Wall time (artisan output) |
|-----------|--------|----------------------------|
| Baseline V2 | **DONE** | ~1s |
| VNPay enum | **DONE** | 13ms |
| AI model manager | **DONE** | 102ms |
| AI idle | **DONE** | 214ms |
| Sale price approval | **DONE** | 916ms |
| FIFO | **DONE** | 186ms |
| FIFO 5.1 | **DONE** | 160ms |
| AI usage logs | **DONE** | 74ms |
| Variant cost history | **DONE** | 197ms |
| Variant sale price | **DONE** | 74ms |
| Submission workflow | **DONE** | ~1s |

**Total migrate:** ~9.5s (empty DB, no product rows → backfills **no product updates**).

**`php artisan migrate:status`:** all **11** in batch **[1] Ran**.

**Failures:** none.

---

## 4. Expected vs actual table count

| DB | Tables |
|----|--------|
| Expected (R1 / staging reference) | **40** |
| Rehearsal `webshop_r2_rebuild_rehearsal_20261128` | **40** |
| Diff (table names) | **none** |

Table list matches staging line-for-line (see `storage/phase_r2a/rehearsal_tables.txt` vs `staging_tables.txt`).

---

## 5. Schema comparison (summary)

| Check | Staging | Rehearsal |
|-------|---------|-----------|
| `products` column count | 27 | 27 |
| `submission_status` / `sale_price_status` | present on staging | **present** |
| `product_variants.sale_price` | present | **present** |
| FIFO tables | present | **present** |
| `payments.method` | includes `vnpay` | **`enum('cod','bank_transfer','vnpay')`** |

**FK constraints (rehearsal):** **44** referenced FK rows in `information_schema` (read-only count).

**`schema_compare.php`:** failed on dual Laravel bootstrap (connection cache) — comparison done via **mysql** CLI instead; result: **identical table sets**.

---

## 6. Foreign keys / indexes (audit notes)

- Baseline SQL + migrations add indexed FKs on `products` (submission, sale price), `product_submission_history`, `product_sale_price_history`, FIFO allocations, AI models/bindings, variant cost history.
- VNPay: `ALTER TABLE payments MODIFY method ENUM(...)` — no row changes on empty DB.
- `180000` backfill: **0** products → **0** `submission_status` updates; **0** submission history rows (service does not insert history).
- `100000` backfill: **0** products → no sale-price history rows.
- `200000` backfill: **0** variants with stock → **0** FIFO layers.

---

## 7. Seeder and Admin bootstrap plan (not executed)

**`DatabaseSeeder`:** not run (creates demo `User` — unsuitable).

**First admin (R2B — manual):**

| Field | Requirement |
|-------|-------------|
| Table | `admins` |
| `level` | `0` = Admin (`Admin::ROLE_ADMIN`) — full permissions via `AdminPermission` |
| `level` | `1` = Mod — subset per code |
| Password | `LegacyPassword::hash()` — same as `AdminController::saveNew` |
| Permissions | **No DB table** — `AdminPermission::can($admin, $permission)` uses `level` only |

**Chicken-and-egg:** Admin UI “add staff” needs an existing admin with `staff.grant_admin`. **R2B** must insert **first** admin via controlled one-off (Artisan `tinker` on target DB with operator-chosen credentials **not stored in repo/report**), or approved SQL script.

**Mod:** create second row with `level = 1` after first admin exists.

**No** demo products/orders/customers seeded in rehearsal or planned for R2B.

---

## 8. Business functionality verification matrix

| Area | Code preserved | Rehearsal schema | Runtime verified in R2A |
|------|----------------|------------------|-------------------------|
| Admin/Mod login | Yes | `admins` empty | **Feasible** — table OK; no login without bootstrap |
| Product submission / review | Yes | columns + `product_submission_history` | Schema only |
| Sale price approval | Yes | `sale_price_*`, history table | Schema only |
| Policy B | Yes | `sale_price_status` | Config gate **OFF** |
| Publish / `publishBlockers` | Yes | — | Schema only |
| Variant pricing | Yes | `sale_price` on variants | Schema only |
| Stock receipts / inventory | Yes | full V2 + receipt cols | Schema only |
| FIFO | Yes | layers + allocations | Empty layers OK |
| Cart / checkout | Yes | orders/items/payments | **Not E2E** (no catalog/stock) |
| COD / VNPay enum | Yes | `vnpay` in enum | **Not payment API tested** |
| AI model manager | Yes | `ai_models`, bindings | Empty |
| Gemini / chat | Yes | `ai_*` + idle cols | **Env** keys unchanged |
| AI usage logs | Yes | `ai_usage_logs` | Empty |
| Support chat | Yes | `ai_conversations` | Empty |

**Model smoke** (`storage/phase_r2a/smoke_models.php` on rehearsal): `Product`, `ProductVariant`, `Admin`, `AiSetting`, `InventoryCostLayer` query **OK** (count 0). Orders use model `Transaction` (`orders` table) — not included in script.

**PHPUnit:** `MigrationSafetyTest` **failed** — uses live `.env` DB (`webshop` without valid V2/migrations guard scenario). **Did not** run `ProductSubmissionPolicyBTest` or full suite (MySQL `dropAllTables` risk).

---

## 9. Configuration preservation checklist

| Item | R2A |
|------|-----|
| `.env` / `APP_KEY` | Unmodified; not read into report |
| Gemini (`GEMINI_*`) | Unchanged |
| VNPay (`VNPAY_*`) | Unchanged |
| ServBay MySQL | Used at 127.0.0.1:3306 |
| `public/upload/` | Unchanged on disk |
| Source / routes | Unchanged |
| `PRODUCT_SUBMISSION_GATE_ENABLED` | **false** (default) |

**Re-enter after rebuild (DB-backed):** `ai_settings`, `ai_models` / `ai_feature_bindings`, categories/products/variants/images, `stores`/`suppliers`, banners/sliders, vouchers, optional `ai_faqs`.

---

## 10. Remaining risks

1. **R2B on `webshop`** requires explicit env unlock + operator discipline (`DB_DATABASE` verification).
2. **Never** run MySQL tests that call `Schema::dropAllTables()` while `.env` points at `webshop`.
3. Empty post-migrate DB: import **catalog before** expecting backfill semantics on existing legacy products.
4. Checkout/FIFO need stock + layers after catalog import.
5. First admin bootstrap is manual — lockout if skipped.

---

## 11. Exact R2B production rebuild plan (proposal — **not executed**)

| Step | Action |
|------|--------|
| B1 | Maintenance / stop writes |
| B2 | Confirm `SELECT DATABASE()=webshop` only on approved shell |
| B3 | `DROP DATABASE webshop; CREATE DATABASE webshop ...` (or approved wipe) |
| B4 | `$env:DB_DATABASE='webshop'` + required `WEBSHOP_*` unlock flags per `MigrationSafetyGuard` |
| B5 | `php artisan migrate --force` (same **11** as R2A) |
| B6 | Verify **40** tables + 11 migration rows (same as this rehearsal) |
| B7 | Bootstrap **one** admin (`level=0`) via tinker/SQL — operator password |
| B8 | Import master data + catalog; link `product_images` to files under `upload/` |
| B9 | Configure AI settings/models; VNPay remains env-driven |
| B10 | Smoke storefront/admin; keep gate **OFF** until approved |
| B11 | PHPUnit **SQLite only** (`phpunit.xml` `DB_DATABASE=:memory:`) |

**R2A rehearsal DB** may be kept for diff reference or dropped in a later cleanup phase (not in scope).

---

## 12. Artifacts

| Path |
|------|
| `storage/phase_r2a/verify_connection.php` |
| `storage/phase_r2a/smoke_models.php` |
| `storage/phase_r2a/rehearsal_tables.txt` |
| `storage/phase_r2a/staging_tables.txt` |

---

**R2A complete. R2B not executed. No commit/push.**
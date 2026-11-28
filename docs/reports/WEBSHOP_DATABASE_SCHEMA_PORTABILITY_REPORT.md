# Webshop — Database Schema Portability Report

**Date:** 2026-11-28  
**Conclusion:** **PASS WITH WARNINGS**

Repository: `D:\webshop\laravel`  
Reference database (read-only audit): `webshop`  
Fresh-migrate test database: `webshop_schema_rebuild_test`

---

## Executive summary

A **new empty MySQL database** can be fully provisioned with **`php artisan migrate`** (8 tracked migrations). All migrations complete in one pass; a second `migrate` reports *Nothing to migrate*.

The **live `webshop` database was not modified** (no migrate, no DDL/DML). It is **behind** the portable schema: five migrations are still **Pending** in `migrations` while only **AI Model Manager** (batch 2) and **`ai_usage_logs`** (batch 3) were applied beyond baseline.

No additional migration files were required for fresh-install portability. Local doc update: `laravel/README.md` (not committed in this phase).

---

## Phase 1 — Schema audit (read-only on `webshop`)

### Inventory

| Metric | Value |
|--------|------:|
| Tables (`BASE TABLE`) | **35** |
| Tables in `V2SchemaBaseline::TABLES` | **31** |
| Tables beyond V2 constant | `ai_models`, `ai_feature_bindings`, `ai_usage_logs` |
| Git-tracked migration PHP files | **8** |
| `migrations` rows on `webshop` | 3 applied / **5 pending** |

### Migration vs live schema (`webshop`)

| Migration | `migrations` status | Observed on `webshop` schema |
|-----------|---------------------|------------------------------|
| `2026_10_21_210000_establish_v2_schema_baseline` | Ran [1] | V2 tables present |
| `2026_11_26_120000_add_vnpay_to_payments_method_enum` | **Pending** | `payments.method` still `enum('cod','bank_transfer')` |
| `2026_11_26_140000_create_ai_model_manager_tables` | Ran [2] | `ai_models`, `ai_feature_bindings` present |
| `2026_11_26_200000_add_idle_fields_to_ai_conversations` | **Pending** | Idle columns **absent** on `ai_conversations` |
| `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | **Pending** | `product_sale_price_history` **missing**; product/receipt columns **missing** |
| `2026_11_27_200000_add_fifo_inventory_cost_layers` | **Pending** | FIFO tables/columns **missing** |
| `2026_11_27_210000_fifo_hardening_phase_5_1` | **Pending** | (depends on FIFO migration) |
| `2026_11_28_120000_create_ai_usage_logs_table` | Ran [3] | `ai_usage_logs` present; **matches** migration indexes |

### Classification

| Category | Finding |
|----------|---------|
| Full migration coverage (fresh install) | **31 V2 tables** via `v2-baseline.sql` + **7 incremental migrations** |
| Tables without migration | **None** for target schema (V2 = single baseline migration) |
| Missing columns on `webshop` | Sale price, FIFO, idle chat, VNPay enum (pending migrations never run on live) |
| Duplicate / wrong order | **None** — chronological dependency valid |
| Manual schema drift on `webshop` | **No extra tables** vs V2+AI; drift is **“migration history behind schema features”** only for unapplied migrations (not manual ALTER detected) |

**Artifacts (local, gitignored):** `laravel/storage/framework/schema_audit_webshop.json`

### Baseline file notes

- `database/schema/v2-baseline.sql` is schema-only (no `INSERT`/`DROP`/`USE`); executed only on **empty** DB via `V2SchemaBaseline::install()`.
- Legacy Laravel stubs live in `database/migrations_quarantine/` (not in migrate path).
- `v2-baseline.sql` includes production-style `AUTO_INCREMENT` seeds on some tables — cosmetic on empty installs, not a portability blocker.

---

## Phase 2 — Migration standardization

**Action taken:** Audit confirmed **no new migration files required** — existing chain already builds full Webshop schema on empty DB.

| # | Migration | Purpose |
|---|-----------|---------|
| 1 | `2026_10_21_210000_establish_v2_schema_baseline` | 31 V2 tables from SQL |
| 2 | `2026_11_26_120000_add_vnpay_to_payments_method_enum` | `payments.method` + `vnpay` |
| 3 | `2026_11_26_140000_create_ai_model_manager_tables` | `ai_models`, `ai_feature_bindings` |
| 4 | `2026_11_26_200000_add_idle_fields_to_ai_conversations` | Idle timeout columns + backfill |
| 5 | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | Sale price approval + receipt snapshots + history table |
| 6 | `2026_11_27_200000_add_fifo_inventory_cost_layers` | FIFO layers, allocations, `order_items` cost fields |
| 7 | `2026_11_27_210000_fifo_hardening_phase_5_1` | FIFO reference + partial restore qty |
| 8 | `2026_11_28_120000_create_ai_usage_logs_table` | AI usage logging |

**`ai_usage_logs`:** Column set and four secondary indexes on fresh DB **match** live `webshop` table created in production deploy.

**Not changed:** Existing migration bodies (per constraint: avoid breaking environments that already ran them).

---

## Phase 3 — Fresh database test

| Step | Result |
|------|--------|
| Allocate DB | Created empty **`webshop_schema_rebuild_test`** (name free) |
| `php artisan migrate` | **8/8 DONE** |
| Second `migrate` | *Nothing to migrate* |
| Table count | **38** (37 business + `migrations`) |
| Data import | **None** |

**Schema comparison: `webshop_schema_rebuild_test` vs `webshop`**

| | Test (full migrate) | `webshop` (live) |
|--|---------------------|------------------|
| Tables | 38 | 35 |
| Only on test | `inventory_cost_layers`, `order_item_cost_allocations`, `product_sale_price_history` | — |
| Only on webshop | — | — |
| Column gaps (shared tables) | Superset: VNPay enum, idle chat, sale price, receipt import fields, FIFO on `order_items` | Subset (pending migrations not applied) |

**Artifact:** `laravel/storage/framework/schema_rebuild_compare.json`

### Foreign keys & indexes (test DB)

- **37 foreign keys** across V2 + incremental migrations (e.g. products sale price → admins, history → products).
- `inventory_cost_layers` / `order_item_cost_allocations`: indexes per migration; **no FK** to `product_variants` in migration (by design — matches code).
- **Artifact:** `laravel/storage/framework/schema_audit_testdb.json`

---

## Phase 4 — Migration regression

| Check | Result |
|-------|--------|
| `migrate:status` on test DB | **8 Ran**, none Pending |
| Second `migrate` | Idempotent |
| PHPUnit (migration / schema-related) | **45 tests, 192 assertions — OK** |

Suites run: `MigrationSafetyTest`, `ProductSalePriceApprovalMigrationTest`, `ProductSalePriceApprovalTest`, `FifoInventoryTest`, `AiUsageTrackingTest`, `StockReceiptPhase3Test`.

Tests use **SQLite in-memory** per `phpunit.xml` (no impact on `webshop`).

---

## Warnings & unresolved differences

1. **Live `webshop` ≠ portable head** — Operators must run pending migrations on live during a **separate approved window** (not done here). Until then, code expecting FIFO / sale-price / idle / VNPay columns may fail against live SQL schema.
2. **`MigrationSafetyGuard`** — `php artisan migrate` on database named `webshop` remains blocked without process env unlock; new devs must use a **different database name**.
3. **`v2-baseline.sql` vs mysqldump** — Minor cosmetic differences possible (`AUTO_INCREMENT` counters, index names); structural parity verified via fresh migrate + column diff on core tables.
4. **No Laravel `cache` / `jobs` tables** — App uses file/session drivers; quarantined default Laravel migrations intentionally unused.

---

## Constraints compliance

- No migrate / DDL / DML on **`webshop`**
- No `.env` modification
- No commit / push in this phase
- Test database created only for validation; left on server for inspection (can drop manually if desired)

---

## New developer quick path

1. `composer install`
2. Create empty MySQL DB; set `DB_DATABASE` in `.env` (not `webshop` unless you understand the guard).
3. `php artisan migrate`
4. Seed admin/catalog as per project runbooks (out of scope — migrations contain **no business seed data**).

See updated `laravel/README.md` for summary.
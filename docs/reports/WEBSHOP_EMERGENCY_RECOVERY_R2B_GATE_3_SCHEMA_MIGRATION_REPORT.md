# R2B — Gate 3: Production Schema Rebuild (11 Migrations)

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Database:** `webshop`  
**Scope:** Schema migrate only — no admin, seed, `.env` change, Gate 4+.

---

## Verdict

# **PASS — READY FOR GATE 4**

- **40** tables, **44** FK constraints, **11** migrations (batch 1).  
- Table set matches staging and R2A rehearsal (no diff).  
- **Maintenance mode remains ON** (`storage/framework/down` present).  
- Unlock env vars removed from shell after migrate.

---

## 1. Pre-migration checks

| Check | Result |
|-------|--------|
| `DB_DATABASE` override cleared | Yes |
| Config cache | **No** |
| `gate1_verify_webshop.php` | **`ok: true`**, `webshop`, DucTran:3306 |
| `webshop` tables before migrate | **0** |
| `webshop_submission_staging` | **40** |
| `webshop_r2_rebuild_rehearsal_20261128` | **40** |
| Migration files on disk | **11** (matches R2A list) |

### MigrationSafetyGuard unlock (from source — process env only)

Required for `database === 'webshop'`:

| Variable | Required value |
|----------|----------------|
| `WEBSHOP_ALLOW_LIVE_MIGRATE` | `I_UNDERSTAND_THIS_IS_LIVE` |
| `WEBSHOP_MIGRATIONS_UNLOCK` | `baseline-verified` |

Both must be set together (`liveUnlock()`). **Not** written to `.env`. **Removed** from process after migrate completed.

---

## 2. Maintenance

| Step | Result |
|------|--------|
| `php artisan down --retry=60` | **Executed** before migrate |
| Post-Gate 3 | **Still ON** — `artisan up` **not** run (per spec) |

---

## 3. Migration execution

Command (same shell, unlock in process only):

```text
WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE
WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified
php artisan migrate --force
```

**Log:** `storage/phase_r2b/gate3_migrate.log`

| # | Migration | Result |
|---|-----------|--------|
| 1 | `2026_10_21_210000_establish_v2_schema_baseline` | DONE (~1s) |
| 2 | `2026_11_26_120000_add_vnpay_to_payments_method_enum` | DONE |
| 3 | `2026_11_26_140000_create_ai_model_manager_tables` | DONE |
| 4 | `2026_11_26_200000_add_idle_fields_to_ai_conversations` | DONE |
| 5 | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | DONE |
| 6 | `2026_11_27_200000_add_fifo_inventory_cost_layers` | DONE |
| 7 | `2026_11_27_210000_fifo_hardening_phase_5_1` | DONE |
| 8 | `2026_11_28_120000_create_ai_usage_logs_table` | DONE |
| 9 | `2026_11_28_140000_create_product_variant_cost_price_history` | DONE |
| 10 | `2026_11_28_160000_add_sale_price_to_product_variants` | DONE |
| 11 | `2026_11_28_180000_add_product_submission_workflow` | DONE |

**Failures:** none. **Seed / fresh / rollback:** not used.

---

## 4. Post-migration verification (read-only)

### A. Database identity

| Metric | Expected | Actual |
|--------|----------|--------|
| `DATABASE()` | `webshop` | **`webshop`** |
| Table count | 40 | **40** |
| FK (referenced) count | 44 | **44** |

### B. Migrations table

- **11** rows, all **batch 1**, names match R2A order (`php artisan migrate:status` + `gate3_post_verify.json`).

### C. Critical columns / enums

| Check | Result |
|-------|--------|
| `products.submission_status` | present |
| `products.sale_price_status` | present |
| `product_variants.sale_price` | present |
| `payments.method` | `enum('cod','bank_transfer','vnpay')` |
| `inventory_cost_layers` | present |
| `order_item_cost_allocations` | present |
| `order_items.cost_method` | present |
| `ai_models`, `ai_usage_logs`, `ai_settings` (baseline) | present |
| `product_submission_history`, `product_sale_price_history`, `product_variant_cost_price_history` | present |

`products` column count: **27** on `webshop` and **27** on staging (read-only).

### D. Staging / rehearsal parity

- Table name list: **identical** to `storage/phase_r2a/staging_tables.txt` and rehearsal list (`Compare-Object` → no differences).
- Staging/rehearsal table counts after migrate: still **40** each (unchanged).

### E. Data rows

| Table | Rows (expected empty catalog) |
|-------|-------------------------------|
| `products` | **0** |
| `admins` | **0** |
| `orders` | **0** |

Backfill in migrations ran on **0** products — no spurious business data.

---

## 5. Compliance (Gate 3 limits)

| Forbidden action | Status |
|------------------|--------|
| Admin / Mod create | **Not done** |
| `db:seed` | **Not done** |
| Demo catalog/orders | **Not done** |
| `.env` / APP_KEY | **Unchanged** |
| PHPUnit | **Not run** |
| Staging/rehearsal DDL | **Untouched** |
| Business gate ON | **Not done** |
| `artisan up` | **Not done** (maintenance stays) |

---

## 6. Artifacts

| File |
|------|
| `storage/phase_r2b/gate3_migrate.log` |
| `storage/phase_r2b/gate3_post_verify.php` |
| `storage/phase_r2b/gate3_post_verify.json` |

---

## 7. Warnings

1. **No admin** — application cannot operate normally until Gate 4 bootstrap.  
2. **Maintenance ON** — intentional until operator ends maintenance after Gate 4+.  
3. **Empty `ai_settings` / `ai_models`** — reconfigure in later gate.  
4. **Gate 4+** must re-run `gate1_verify_webshop.php` before any write that targets production.

---

**Gate 3 complete. Do not auto-start Gate 4.**
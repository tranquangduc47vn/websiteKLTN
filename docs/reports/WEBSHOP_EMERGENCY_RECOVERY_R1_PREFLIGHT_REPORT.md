# Emergency Recovery R1 — Full Database Rebuild Preflight

**Project:** `D:\webshop\laravel`  
**Target DB (future R2):** `webshop`  
**Date:** 2026-11-28  
**Mode:** **AUDIT ONLY** — no rebuild, no DDL/DML on production, no tests, no seeders.

**User approval on record:** Discard old business data; rebuild schema from scratch. **Do not** lose implemented application functionality (code, rules, assets, integrations).

---

## Final verdict

# **READY FOR R2 REVIEW**

Rebuild is **feasible** from repo migrations + manual bootstrap data. **Warnings:** no production-grade admin/catalog seeder; files on disk outlive DB rows; current `webshop` is corrupted; R2 must use isolated rehearsal before touching `webshop`.

---

## 1. Current production damage assessment

### Pre-incident baseline (frozen)

Artifact: `laravel/storage/phase13a/production_baseline.json` (captured before Phase 13A test incident):

| Item | Value |
|------|--------|
| Tables | **35** |
| Migrations recorded | **3** (baseline + AI manager + AI usage logs) |
| Products / orders / payments | 13 / 29 / 29 |
| Submission / sale-price columns | **absent** |
| FIFO tables | **absent** |
| Gate | **OFF** |

### Current `webshop` (read-only 2026-11-28)

| Item | Value |
|------|--------|
| Tables remaining | **8** (`admins`, `categories`, `order_items`, `product_images`, `product_sale_price_history`, `product_submission_history`, `product_variants`, `products`) |
| `migrations` table | **missing** |
| Core commerce (`orders`, `payments`, `stock_movements`, …) | **missing** |
| Workflow columns | **present** (partial test schema from accidental `ProductSubmissionPolicyBTest`) |
| `products` rows | **1** (test residue) |

**Cause:** `ProductSubmissionPolicyBTest::bootstrapWorkflowSchema()` executed against live `.env` connection and called `Schema::dropAllTables()`.

**Reference full schema (untouched):** `webshop_submission_staging` — **40** base tables, all **11** migrations applied (read-only inventory below).

---

## 2. Complete migration inventory (all 11 files)

Execution order is **Laravel timestamp order** (not “Bundle A/B” alone). Full rebuild should run **all 11**.

| Order | Migration file | Module | Depends on | Creates / alters | Backfill / data mutation in `up()` |
|-------|----------------|--------|------------|------------------|-------------------------------------|
| 1 | `2026_10_21_210000_establish_v2_schema_baseline` | V2 core | Empty DB | **31 tables** via `database/schema/v2-baseline.sql` | None if empty; verify-only if `orders` exists |
| 2 | `2026_11_26_120000_add_vnpay_to_payments_method_enum` | VNPay | `payments` | `method` ENUM + `vnpay` | `ALTER` only |
| 3 | `2026_11_26_140000_create_ai_model_manager_tables` | AI manager | — | `ai_models`, `ai_feature_bindings` | None |
| 4 | `2026_11_26_200000_add_idle_fields_to_ai_conversations` | AI chat idle | `ai_conversations` | 4 datetime/string columns | `UPDATE` `last_activity_at` from existing rows |
| 5 | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | Sale price approval | `products`, `stock_receipt_items` | Sale-price columns; `product_sale_price_history`; receipt snapshot cols | **Backfill** `sale_price_status` + history rows for products with orders/sold; pending for others |
| 6 | `2026_11_27_200000_add_fifo_inventory_cost_layers` | FIFO | `product_variants`, `order_items` | `inventory_cost_layers`, `order_item_cost_allocations`; `fifo_cost_total`, `cost_method` on `order_items` | **Backfill** legacy opening layers from variant `stock > 0` |
| 7 | `2026_11_27_210000_fifo_hardening_phase_5_1` | FIFO 5.1 | FIFO tables | Reference cols; `qty_restored` | None |
| 8 | `2026_11_28_120000_create_ai_usage_logs_table` | AI usage | — | `ai_usage_logs` | None |
| 9 | `2026_11_28_140000_create_product_variant_cost_price_history` | Cost history | `product_variants`, `admins` | `product_variant_cost_price_history` | None |
| 10 | `2026_11_28_160000_add_sale_price_to_product_variants` | Variant sale price | `product_variants` | `sale_price` if missing | None (baseline SQL may lack column; on empty install **adds** column) |
| 11 | `2026_11_28_180000_add_product_submission_workflow` | Submission | `products`, `admins` | Submission columns; `product_submission_history` | **`ProductSubmissionBackfillService::run()`** — sets `submission_status` only; **no** submission history |

**Notes**

- `MigrationSafetyGuard` blocks `migrate` on `webshop` without env unlock ritual (`WEBSHOP_MIGRATIONS_UNLOCK`, live migrate flag) — R2 must follow `README.md` / `webshop:migration-status`.
- Baseline `down()` **throws** — rollback = restore backup or drop DB, not `migrate:rollback` on baseline.
- Empty catalog at step 5: backfill still runs but affects **0 rows** until products exist (or run migrate before product import — order matters for **legacy** backfill if products added later via CLI).

**V2 baseline tables (31)** — `V2SchemaBaseline::TABLES`:

`admins`, `ai_conversations`, `ai_faqs`, `ai_messages`, `ai_settings`, `banners`, `categories`, `colors`, `content_pages`, `order_items`, `orders`, `password_resets`, `payments`, `point_logs`, `product_images`, `product_reviews`, `product_variants`, `products`, `sizes`, `sliders`, `stock_movements`, `stock_receipt_items`, `stock_receipts`, `stores`, `suppliers`, `user_addresses`, `user_phones`, `user_saved_carts`, `users`, `voucher_uses`, `vouchers`.

**Added by migrations (8 new tables + `migrations`)**

`ai_models`, `ai_feature_bindings`, `product_sale_price_history`, `inventory_cost_layers`, `order_item_cost_allocations`, `ai_usage_logs`, `product_variant_cost_price_history`, `product_submission_history`, plus Laravel **`migrations`**.

---

## 3. Expected final table count

| Source | Count |
|--------|-------|
| Reference `webshop_submission_staging` (read-only) | **40** base tables (includes `migrations`) |
| Current broken `webshop` | **8** |
| `webshop_schema_rebuild_test` (partial migrate) | **38** — only **8** migrations recorded (missing submission + cost + variant sale price migrations) |

**Target after full R2 migrate on empty `webshop`:** **40** tables, **11** migration rows (same set as staging).

Column-level additions (not extra tables): sale price / submission on `products`, idle on `ai_conversations`, FIFO cols on `order_items`, receipt snapshots on `stock_receipt_items`, `sale_price` on `product_variants` (if not in raw SQL).

---

## 4. Table classification & startup requirements

| Table | Category | Recreated by migrate? | Seed / manual? | Can start empty? |
|-------|----------|----------------------|----------------|------------------|
| `admins` | **A System-critical** | Yes (baseline) | **Manual** — create Admin/Mod via admin UI (needs bootstrap) or controlled SQL/Artisan one-off in R2 | **No** — need ≥1 admin |
| `users` | A | Yes | Optional customers | Yes |
| `ai_settings` | **B Config** | Yes (empty) | **Manual** — admin AI panel / `AiSetting::setValue`; Gemini import via `GeminiOnlyConfigurator` | Yes but features disabled until configured |
| `ai_models`, `ai_feature_bindings` | B | Yes | **Manual** — AI Model Manager + optional legacy import flag | Yes |
| `stores`, `suppliers` | B | Yes | Manual for stock receipt realism | Yes |
| `vouchers` | B | Yes | Manual | Yes |
| `banners`, `sliders`, `content_pages` | B | Yes | Manual / CMS admin | Yes |
| `categories`, `colors`, `sizes` | **C Master** | Yes | Manual catalog setup | Yes (storefront empty) |
| `products`, `product_variants`, `product_images` | C | Yes | **Manual import**; **files** in `public/upload/` preserved on disk | Yes |
| `orders`, `order_items`, `payments` | **D Transactional** | Yes | None | Yes |
| `stock_movements`, `stock_receipts`, `stock_receipt_items` | D | Yes | None | Yes |
| `inventory_cost_layers`, `order_item_cost_allocations` | D | Yes | FIFO backfill when variants have stock | Yes |
| `product_sale_price_history`, `product_submission_history`, `product_variant_cost_price_history` | D | Yes | Filled by workflow over time; migrate backfill only if rows exist at migrate time | Yes |
| `ai_conversations`, `ai_messages`, `ai_faqs` | D | Yes | None | Yes |
| `ai_usage_logs` | D | Yes | None | Yes |
| `product_reviews`, `point_logs`, `voucher_uses`, `user_*` | D | Yes | None | Yes |
| `password_resets` | D | Yes | None | Yes |

**Permissions / roles:** No `roles` table — **RBAC is code** (`App\Support\Admin\AdminPermission` + `admins.level`: Admin=0, Mod=1, User=2). Recreating admins with correct `level` restores permissions.

**Cannot safely “empty everything” without follow-up:** at minimum **one admin account**, **category tree**, and **AI/payment config** (env + optional DB) for full feature parity.

---

## 5. Business functionality preservation matrix

| Capability | Preserved in | Rebuild impact |
|------------|--------------|----------------|
| Storefront, cart (`custom_cart` session), checkout | Source + session | Works with empty catalog; no orders until data |
| COD / bank transfer | `payments`, code | Empty OK |
| VNPay | `.env` + migration enum + `config/vnpay.php` | Enum via migrate; credentials **env** |
| Product submission + Policy B | Code + migrations | Schema OK; gate stays **OFF** until env |
| Sale price approval | Code + migration `100000` | OK |
| FIFO checkout | Code + migrations `200000`/`210000` | Auto-enabled when tables exist |
| Stock receipts | Tables + admin | Need suppliers/stores master data |
| Vouchers, points, reviews | Tables | Empty OK |
| AI chat + staff support | `ai_*` tables, `AiSetting`, Gemini | **Reconfigure** models + settings |
| AI Model Manager | `ai_models` / bindings | Empty until admin configures |
| AI usage logging | `ai_usage_logs` | Empty OK |
| Uploads / branding | `public/upload/`, `upload/logo.png`, `assets/` | **Files kept**; DB image paths must be re-linked to products |
| APP_KEY, sessions | `.env` (not read in audit) | **Must not rotate** if decrypting existing secrets |
| PHPUnit | `phpunit.xml` → SQLite `:memory:` | **Never** point tests at `webshop` |

**Not in Laravel migrations:** Laravel default `users`/`cache`/`jobs` tables — shop uses custom `users`; cache/session typically **file/array** per config.

---

## 6. Configuration preservation plan (no secrets)

Verified **without reading secret values**:

| Asset | Location | R2 action |
|-------|----------|-----------|
| Environment | `laravel/.env` (present on machine; not copied to report) | **Do not modify in R1**; R2 keep `APP_KEY`, `DB_DATABASE=webshop`, Gemini/VNPay keys |
| Templates | `laravel/.env.example` | Reference only — keys: `APP_KEY`, `GEMINI_*`, `VNPAY_*`, `DB_*` |
| Gemini | `config/ai.php` | Env-driven |
| VNPay | `config/vnpay.php` | Env-driven |
| Submission gate | `config/product_submission.php` | Default **false**; `PRODUCT_SUBMISSION_GATE_ENABLED` |
| ServBay / MySQL | Host `127.0.0.1:3306` (from prior audits) | R2 uses same; mysqldump binaries under `C:\ServBay\packages\mysql\` |
| Uploads | `laravel/public/upload/` (~127+ files), `D:\webshop\upload\` | **Preserve on disk** |
| Static assets | `laravel/public/assets/`, `logo.png` | Preserve |
| Source / routes | `laravel/app`, `routes/web.php` | Unchanged in R1 |

---

## 7. Seeder audit

| Seeder | Purpose | Production safe? |
|--------|---------|------------------|
| `Database\Seeders\DatabaseSeeder` | Calls `User::factory()` → **demo user** `test@example.com` | **No** — not minimal admin; overwrites nothing but adds fake user |
| Other seeders | **None** in `database/seeders/` | — |

**Factories/tests** create admins/products in **SQLite** or dedicated test DBs — not for production.

**Minimal safe startup (R2 — proposed, not executed):**

1. **Do not** run `db:seed` on `webshop`.
2. After migrate: create **one** `admins` row (level `0`) via documented admin bootstrap (R2 runbook).
3. Configure `ai_settings` / `ai_models` via admin UI or approved import.
4. Import categories → products → variants → images (manual or approved import tool).
5. Keep `PRODUCT_SUBMISSION_GATE_ENABLED=0` until smoke complete.

---

## 8. Empty database rebuild sequence (R2 proposal — **not executed**)

**Phase R2a — Rehearse (isolated DB only)**

1. Choose empty or disposable DB (see §9) — **not** `webshop` / **not** `webshop_submission_staging`.
2. `CREATE DATABASE` + grant (R2).
3. Point **temporary** `.env` or CLI `DB_DATABASE=` to rehearsal DB only.
4. `php artisan migrate` (all 11) with safety unlock as required.
5. Verify: **40** tables, **11** migrations, `SHOW COLUMNS` for submission/FIFO/sale price.
6. Optional: insert **one** admin; smoke login, AI settings page, stock receipt form load.

**Phase R2b — Rebuild `webshop` (destructive — user-approved data discard)**

1. Maintenance mode / stop storefront writes (operational).
2. Optional: logical backup of **current** broken state for forensics only.
3. `DROP DATABASE webshop` + `CREATE DATABASE webshop` **or** `db:wipe` with explicit approval (R2 only).
4. Set `DB_DATABASE=webshop`; run full `migrate` with MigrationSafetyGuard unlock.
5. **No** `db:seed`.
6. Bootstrap admin + master data + re-link product images.
7. Run submission backfill implications: **empty DB → no products → backfills no-op** until catalog imported — plan **import order**: categories → products/variants → stock → optional `php artisan` backfill if products loaded without migrate-time backfill (review `ProductSubmissionBackfillService` CLI guard).

**Post-R2 config**

- `php artisan config:clear` (no `.env` edit unless approved).
- Gate OFF; Policy B code already deployed in tree.
- Regression: PHPUnit **only** with `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:`.

---

## 9. Isolated rehearsal plan

**Do not create or modify databases in R1.** Existing candidates (read-only identity):

| Database | Tables | Migrations (sample) | Suitable for R2 rehearsal? |
|----------|--------|---------------------|----------------------------|
| `webshop_submission_staging` | 40 | Full | **No** — user excluded; keep as reference |
| `webshop` | 8 (broken) | — | **Target** for final rebuild only |
| `webshop_schema_rebuild_test` | 38 | 8 of 11 | **Yes** — partial; R2 should drop/recreate or new name |
| `webshop_variant_checkout_e2e_test` | 39 | (not enumerated) | **Yes** — if empty or disposable |
| `webshop_11d_restore_*` | 38 | restore copies | Reference only |
| Others `webshop_*` | various | test harness | Case-by-case |

**Recommended R2 rehearsal name:** `webshop_r2_rebuild_rehearsal_YYYYMMDD` (new empty DB).

---

## 10. Risks and unresolved questions

| Risk | Severity |
|------|----------|
| Accidental tests against `webshop` | **Critical** — already caused outage |
| No admin seeder — lockout if bootstrap skipped | High |
| Product images on disk without DB rows | Medium — re-entry work |
| Migrate `100000`/`180000` backfill timing vs catalog import | Medium — define import-before vs after migrate |
| FIFO enabled with zero layers until stock imported | Medium — checkout after stock receipt |
| `DatabaseSeeder` unsuitable | Low if not run |
| AI encrypted keys in `ai_models` — must re-enter | Medium |
| Customer accounts / order history **gone** (accepted) | Business |
| V2 baseline `payments.method` without vnpay until migration 2 | Low — migration 2 required |

**Unresolved for user before R2**

1. Catalog re-import source (manual, spreadsheet, copy from staging **data** export — not schema)?
2. Keep `webshop_submission_staging` as living reference or refresh after prod rebuild?
3. Production `APP_ENV` / `APP_DEBUG` when going live post-rebuild?

---

## 11. Exact proposed R2 operations (checklist for review)

| Step | Operation | DB |
|------|-----------|-----|
| R2-1 | Document & approve R2 runbook sign-off | — |
| R2-2 | Create empty `webshop_r2_rebuild_rehearsal_*` | new |
| R2-3 | `migrate` all **11** migrations on rehearsal | rehearsal |
| R2-4 | Verify 40 tables + smoke (admin create, migrate status) | rehearsal |
| R2-5 | `DROP`/`CREATE` or wipe **`webshop`** | **webshop** |
| R2-6 | `migrate` all **11** on `webshop` with safety unlock | **webshop** |
| R2-7 | Bootstrap **admin** (manual) | **webshop** |
| R2-8 | Import master + catalog + stock; link `product_images.path` to files under `upload/` | **webshop** |
| R2-9 | Configure AI + vouchers + banners as needed | **webshop** |
| R2-10 | Storefront smoke; gate **OFF**; Policy B spot-check | **webshop** |
| R2-11 | PHPUnit on **SQLite only** | — |

**Explicitly forbidden in R1 (already complied):** any step touching live data.

---

## 12. Artifacts (R1)

| Path | Purpose |
|------|---------|
| `storage/phase13a/production_baseline.json` | Pre-damage prod counts |
| `docs/reports/WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_13A_CUTOVER_DRY_RUN_REPORT.md` | Incident narrative |

---

**Stop — R1 complete. No R2 execution. No commit/push.**
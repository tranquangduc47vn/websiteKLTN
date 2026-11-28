# Emergency Recovery R2B-Preflight — Production Rebuild Final Review

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**References:** [R1](WEBSHOP_EMERGENCY_RECOVERY_R1_PREFLIGHT_REPORT.md), [R2A](WEBSHOP_EMERGENCY_RECOVERY_R2A_REBUILD_REHEARSAL_REPORT.md)  
**Mode:** **PREFLIGHT ONLY** — no R2B execution, no DDL/DML on `webshop`, no `.env` change, no tests on MySQL `webshop`.

**User approval on record:** Discard historical business data; preserve all implemented Laravel functionality, code, config, and on-disk assets.

---

## Final verdict

# **READY FOR EXPLICIT R2B EXECUTION APPROVAL**

Subject to **written go** from operator, with **WARNINGS** below (PHPUnit hazard, empty post-rebuild config, no prod backup in prior phases).

---

## 1. R2A evidence verification

### Database identity (read-only re-check 2026-11-28)

| Database | Tables | `migrations` rows | FK rows (referenced) |
|----------|--------|-------------------|------------------------|
| `webshop_r2_rebuild_rehearsal_20261128` | **40** | **11** | **44** |
| `webshop` (production target) | **8** (stub) | **none** (no table) |
| `webshop_submission_staging` | **40** (unchanged) | not re-counted | reference only |

### R2A artifacts cross-check

| Artifact | Confirms |
|----------|----------|
| `storage/phase_r2a/verify_connection.php` output | `DATABASE()` = rehearsal name, DucTran:3306 |
| `storage/phase_r2a/rehearsal_tables.txt` | **40** names — identical set to staging list |
| R2A report §2 | **11** migration filenames (see §2 below) |
| R2A report §3 | All migrations **DONE**, batch **[1]** |
| `.env` | **Unchanged** in R2A (process-level `DB_DATABASE` only) |

### Eleven migrations (repository order — verified)

1. `2026_10_21_210000_establish_v2_schema_baseline.php`  
2. `2026_11_26_120000_add_vnpay_to_payments_method_enum.php`  
3. `2026_11_26_140000_create_ai_model_manager_tables.php`  
4. `2026_11_26_200000_add_idle_fields_to_ai_conversations.php`  
5. `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php`  
6. `2026_11_27_200000_add_fifo_inventory_cost_layers.php`  
7. `2026_11_27_210000_fifo_hardening_phase_5_1.php`  
8. `2026_11_28_120000_create_ai_usage_logs_table.php`  
9. `2026_11_28_140000_create_product_variant_cost_price_history.php`  
10. `2026_11_28_160000_add_sale_price_to_product_variants.php`  
11. `2026_11_28_180000_add_product_submission_workflow.php`  

### Forty tables (rehearsal ≡ staging reference)

`admins`, `ai_conversations`, `ai_faqs`, `ai_feature_bindings`, `ai_messages`, `ai_models`, `ai_settings`, `ai_usage_logs`, `banners`, `categories`, `colors`, `content_pages`, `inventory_cost_layers`, `migrations`, `order_item_cost_allocations`, `order_items`, `orders`, `password_resets`, `payments`, `point_logs`, `product_images`, `product_reviews`, `product_sale_price_history`, `product_submission_history`, `product_variant_cost_price_history`, `product_variants`, `products`, `sizes`, `sliders`, `stock_movements`, `stock_receipt_items`, `stock_receipts`, `stores`, `suppliers`, `user_addresses`, `user_phones`, `user_saved_carts`, `users`, `voucher_uses`, `vouchers`.

**Indexes/FK:** R2A measured **44** FK constraints on rehearsal; column parity `products` **27** vs staging.

**Production/staging:** No changes during this preflight (read-only SQL only).

---

## 2. Admin bootstrap (code-derived, not executed)

### Authentication

| Component | Behavior |
|-----------|----------|
| Guard | `auth:admin` → provider `admins`, model `App\Models\Admin` |
| Password column | `password_hash` (`getAuthPasswordName()`) |
| Hashing | `App\Support\LegacyPassword::hash()` → **Laravel `Hash::make()` (bcrypt)** for new passwords |
| Login verify | `LegacyPasswordUserProvider` — supports legacy MD5 rehash on login |
| Strength | `StrongPassword` / `LegacyPassword::strengthMessage` — min 8 chars, letter + digit |

### Roles (DB column — not a separate permissions table)

| `admins.level` | Constant | Meaning |
|----------------|----------|---------|
| **0** | `Admin::ROLE_ADMIN` | Full admin |
| **1** | `Admin::ROLE_MOD` | Moderator |
| **2** | `Admin::ROLE_USER` | Staff user panel |

**Permissions:** `App\Support\Admin\AdminPermission::can($admin, $permission)` — derived from `level` only. Middleware: `admin.permission:{name}` on routes (`routes/web.php`). Submission: Mod may `product.submit`; Admin only for `product.review`, `product.price`, `product.publish`, etc.

### First-user chicken-and-egg

`AdminController::saveNew` requires existing admin with `staff.grant_admin` to create another **Admin (level 0)**. **First account** cannot be created via UI alone.

### Safe bootstrap procedure (R2B — operator runs with explicit `DB_DATABASE=webshop`)

**Do not run in R2B-Preflight.**

1. After migrate, verify: `php storage/phase_r2a/verify_connection.php webshop` (adapt name check to `webshop`).
2. Generate hash in isolated shell (**password never in repo/report**):

```text
$env:DB_DATABASE='webshop'
php artisan tinker --execute="echo App\Support\LegacyPassword::hash('OPERATOR_CHOSEN_PASSWORD');"
```

3. Insert one row (email/name chosen by operator):

```sql
-- Run only when DATABASE() = 'webshop'
INSERT INTO admins (name, email, password_hash, level, created_at, updated_at)
VALUES ('OPERATOR_NAME', 'OPERATOR_EMAIL', 'PASTE_BCRYPT_FROM_TINKER', 0, NOW(), NOW());
```

4. Log in at `/admin/login`. Create Mod later via **Staff** UI (`level = 1`) if needed — **not required for initial rebuild**.

**Alternative:** One-off `storage/phase_r2b/` script that reads `FIRST_ADMIN_*` from **process env only**, asserts `DATABASE()='webshop'`, calls `LegacyPassword::hash` — add in R2B if approved (not created in this preflight).

**No** `DatabaseSeeder`. **No** credentials in documentation.

---

## 3. AI and payment configuration restore checklist

### Environment (preserve — do not rotate for rebuild unless secrets lost)

| Area | Keys (names only) | Role |
|------|-------------------|------|
| App | `APP_KEY`, `APP_URL`, `DB_*` | Sessions, `Crypt` for AI keys |
| Gemini | `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_*` | Fallback when model manager empty |
| VNPay | `VNPAY_ENV`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, URLs, etc. | `config/vnpay.php` |

**R2B:** Keep existing `.env`; only confirm `DB_DATABASE=webshop` after rebuild (file edit only if operator approves separate step).

### Database (re-enter after empty rebuild)

| Store | Table / mechanism | Restore action |
|-------|-------------------|----------------|
| AI toggles / copy | `ai_settings` key/value | Admin → AI Assistant; keys e.g. `ai_enabled`, `staff_support_enabled`, `welcome_message`, `working_hours_text` |
| AI models | `ai_models.api_key_encrypted` | **Laravel `Crypt::encryptString`** via `AiModel::encryptApiKey()` — requires **same `APP_KEY`** |
| Feature routing | `ai_feature_bindings` | Admin → AI Model Manager |
| Legacy Gemini import | `GeminiOnlyConfigurator` / `AIModelManager` | Optional admin action; flag `ai_gemini_only_v1`, `ai_models_legacy_imported` in `ai_settings` |
| VNPay | **No secrets in DB** | Enum `payments.method` includes `vnpay` after migration 2 — env drives gateway |
| Submission gate | `PRODUCT_SUBMISSION_GATE_ENABLED` | Keep **off** until post-catalog smoke |

**Encryption compatibility:** If `APP_KEY` unchanged, newly encrypted model keys use same cipher. If `APP_KEY` rotated, re-enter all `ai_models` keys.

---

## 4. Assets and catalog recovery plan

### On-disk assets (unchanged by R2B-Preflight)

| Location | Notes |
|----------|--------|
| `laravel/public/upload/` | Product images, sliders, branding (127+ files observed earlier) |
| `D:\webshop\upload/` | Legacy/product paths referenced in `PRODUCTION_READINESS.md` |
| `laravel/public/assets/` | Admin/storefront static |
| `laravel/public/upload/logo.png`, `branding/` | Branding |

**DB loss:** `product_images.path` rows gone — files remain. Paths must be **re-linked** when recreating products.

### Suggested catalog sequence (no fake orders)

1. **Master data:** `categories`, `sizes`, `colors` (admin catalog tools).
2. **Stores / suppliers:** required for stock receipts.
3. **Products:** admin legacy catalog **or** submission workflow (Mod submit → Admin review).
4. **Variants:** SKUs, `cost_price` > 0 where publish rules apply, `stock` via receipt not manual fudge.
5. **Images:** upload or attach rows pointing to existing files under `upload/product/...`.
6. **Sale price:** new products → `pending_setup` / approval flow; use admin pricing after migrate columns exist.
7. **Publishing:** submission workflow — `published` when blockers clear (`publishBlockers`: image, variants, cost, approved sale price).
8. **Stock / FIFO:** confirm stock receipt → stock movements → FIFO layers (`FifoInventoryService` active when tables exist). **Do not** insert fake orders.
9. **Policy B:** active in code; gate off until catalog smoke.

**Backfill note:** On **empty** DB, migrate-time backfills (`100000`, `180000`, FIFO) affect **0 rows**. After manual product import, statuses follow admin workflow unless operator runs approved backfill CLI ( `ProductSubmissionBackfillService` blocks protected DB names — use only with explicit R2B procedure).

---

## 5. Production rebuild runbook (R2B execution — **not run now**)

### Pre-flight gates (stop if any fail)

| # | Check | Stop condition |
|---|--------|----------------|
| G1 | `SELECT DATABASE()` before every write | ≠ `webshop` when intending prod |
| G2 | Operator written approval | Missing |
| G3 | Optional forensic dump of broken `webshop` | If skipped — document only |
| G4 | `.env` `DB_DATABASE` | Must be `webshop` for app runtime after rebuild |
| G5 | PHPUnit | **No** `php artisan test` with `.env` pointing `webshop` until guarded |

### Ordered steps

| Step | Action |
|------|--------|
| **1** | Announce maintenance; pause storefront writes (operational). |
| **2** | **Backup decision:** User waived business data; optional mysqldump of **current 8-table stub** for forensics only (not business recovery). |
| **3** | `php artisan down` (maintenance) — optional. |
| **4** | Verify connection script: expect `webshop`. |
| **5** | `DROP DATABASE webshop; CREATE DATABASE webshop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` — **destructive; R2B only**. |
| **6** | Migrate with env (shell only, do not commit secrets to file):  
  `DB_DATABASE=webshop`  
  `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE`  
  `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`  
  `php artisan migrate --force` |
| **7** | Verify: **40** tables, **11** migrations, `payments.method` includes `vnpay`, workflow columns on `products`. |
| **8** | Bootstrap **one** admin (`level=0`) — §2. |
| **9** | Reconfigure `ai_settings` / `ai_models` / bindings; confirm Gemini env; VNPay env unchanged. |
| **10** | Master data + catalog + images + stock receipts (§4). |
| **11** | Smoke: admin login, product list, one stock receipt, add-to-cart on test product with stock, **COD** checkout test only if operator approves; VNPay sandbox optional. |
| **12** | Keep `PRODUCT_SUBMISSION_GATE_ENABLED=0` until submission smoke passes. |
| **13** | `php artisan up`; monitor `storage/logs/laravel.log`. |

### Stop conditions mid-R2B

| Symptom | Containment |
|---------|-------------|
| `DATABASE()` wrong | **Abort** all writes |
| Migrate error | **Stop**; do not partial-fix schema by hand; assess drop+retry vs restore |
| < 40 tables | **Stop** — compare to R2A rehearsal |
| Cannot admin login | **Stop** before catalog import |
| Checkout fails with stock | Fix catalog/FIFO before traffic |

### Recovery options

| Situation | Action |
|-----------|--------|
| Migrate failed on empty `webshop` | Drop DB, recreate, retry migrate (no orders to lose) |
| App broken post-migrate | Code rollback; DB may stay at new schema |
| Need prior stub forensic | Restore optional stub dump only |

**Avoid** `migrate:fresh` unless connection verified identical to step G1 and operator explicitly approves destructive fresh.

**Do not** use `webshop_r2_rebuild_rehearsal_*` or staging as migrate target.

---

## 6. Test safety classification

### High risk — `Schema::dropAllTables()` + `extends TestCase` (uses default DB from `.env`)

These **destroyed production** when `DB_DATABASE=webshop` (phpunit.xml SQLite **not** applied to connection used):

- `ProductSubmissionPolicyBTest`
- `ProductSubmissionPhase2Test`, `Phase3Test`, `Phase4Test`, `Phase5Test`
- `ProductSubmissionGateHttpTest`
- `ProductSellableGateTest`
- `ProductSalePriceApprovalTest`, `ProductSalePriceApprovalMigrationTest`
- `ProductSalePriceStatusTest`
- `StockReceiptPhase3Test`
- `FifoInventoryTest`

**R2B rule:** Do **not** run these without confirming SQLite `:memory:` is active **and** `createApplication` does not reload `.env` mysql.

### Medium risk — `LegacyMysqlTestCase` (real MySQL, dedicated test DB)

Uses `WEBSHOP_TEST_DATABASE` (e.g. `webshop_variant_checkout_e2e_test`) — blocks protected names including `webshop`. **Safer** but still MySQL mutations (transactions).

Examples: `MigrationSafetyTest` (expects `webshop_phase2_audit`), `CartTestCase`, `AiChatTest`, `LegacyPagesTest`, etc.

**R2B rule:** Run only with correct `WEBSHOP_TEST_DATABASE` in **process env**, never `webshop`.

### Lower risk — Unit / `TestCase` without schema drops

Examples: `UnifiedProductPricingTest`, `VNPaySignatureTest`, `V2BaselineSqlTest`, `ExampleTest` — typically SQLite from `phpunit.xml`.

**Safe practice after R2B:**

```text
# Confirm phpunit forces sqlite before any test run:
# phpunit.xml: DB_CONNECTION=sqlite, DB_DATABASE=:memory:
# Never run full suite while .env DB_DATABASE=webshop until Policy B tests fixed/isolated.
```

---

## 7. Configuration preservation checklist

| Item | R2B-Preflight status |
|------|----------------------|
| `.env` / `APP_KEY` | Not modified |
| Gemini env | Present in `.env.example` pattern |
| VNPay env | Present in `config/vnpay.php` |
| ServBay MySQL | 127.0.0.1:3306 |
| Uploads / assets | On disk |
| Source code | Unchanged |
| `product_submission.gate_enabled` | Default false |

---

## 8. Remaining risks and open questions

| Risk | Mitigation in R2B |
|------|-------------------|
| PHPUnit + `dropAllTables` | Test policy in §6 |
| Empty AI DB | Admin reconfig §3 |
| Catalog re-entry effort | Phased import §4 |
| FIFO checkout without layers | Stock receipt before sell |
| `MigrationSafetyGuard` | Required unlock env vars §5 step 6 |
| No historical orders | Accepted by user |

**Operator decisions before go:**

1. Forensic backup of stub `webshop` yes/no?  
2. Re-import catalog from staging export vs manual?  
3. When to enable submission gate?

---

## 9. Explicit R2B scope boundary

**This document completes R2B-Preflight.**

**Not executed:** drop/create `webshop`, migrate on `webshop`, seeders, deploy, commit, PHPUnit on mysql `webshop`, changes to staging or rehearsal DB.

**Next step after explicit approval:** Execute §5 runbook once, with a second person verifying `DATABASE()` at steps 5–8.

---

**End of R2B-Preflight.**
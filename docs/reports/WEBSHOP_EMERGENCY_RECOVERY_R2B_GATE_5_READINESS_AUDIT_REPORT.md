# R2B — Gate 5: Business Data & Core Workflow Readiness Audit

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Database (production):** `webshop` (DucTran:3306) — **read-only** in this gate  
**Prior:** [Gate 4 Admin & Config](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_4_ADMIN_CONFIG_REPORT.md) — **PASS WITH WARNINGS**  
**Artifacts:** `storage/phase_r2b/gate5_webshop_audit.json`, `gate5_staging_audit.json`, `gate5_staging_workflow_sample.php` output (inline below)

---

## Verdict

# **PASS WITH WARNINGS — READY FOR GATE 6 PLANNING (NOT CATALOG-LIVE)**

**Schema, admin, AI, and route/workflow code are ready** for catalog recovery and controlled testing. **Production `webshop` has zero business rows** — storefront cannot serve a real catalog until a **planned import or re-entry** (Gate 6 scope). **VNPay sandbox secrets remain missing.** **Maintenance stays ON.**

---

## Phase A — Read-only audit (production `webshop`)

### A.1 Infrastructure

| Item | Value |
|------|--------|
| Tables | **40** |
| FK constraints | **44** |
| Migrations | **11** |
| Admins | **1** (id **471**, level **0**) |
| Maintenance | **ON** |

### A.2 Master catalog dimensions

No separate **brand** table in V2 schema — merchandising hierarchy is **`categories`** (+ product name/code). Physical retail uses **`stores`**.

| Table | Rows | Notes |
|-------|------|--------|
| `categories` | **0** | Required FK for `products.category_id` |
| `stores` | **0** | Store locator (`HethongcuahangController`) |
| `colors` | **0** | Variant attribute |
| `sizes` | **0** | Variant attribute |
| `suppliers` | **0** | Stock receipt / inbound |

### A.3 Products & media

| Table | Rows |
|-------|------|
| `products` | **0** |
| `product_variants` | **0** |
| `product_images` | **0** |
| `product_reviews` | **0** |
| `products` with `status` sellable / published listing | **0** |

**Schema (workflow columns present on `products`):** `submission_status`, `sale_price_status`, `sale_price_approved_at`, `sale_price_approved_by` (+ **27** columns total). Code paths for Policy B and submission gate are **deployed**; data to exercise them is **absent**.

**Storefront listing logic (source):** `ProductSubmissionGate::listingQuery()` → `Product::active()->inStock()->sellable()` (+ optional `submission_status = published` when `PRODUCT_SUBMISSION_GATE_ENABLED=true`). Default config: **`product_submission.gate_enabled` = false** (env not set in `.env` audit).

### A.4 Stock & FIFO

| Table | Rows |
|-------|------|
| `stock_receipts` / `stock_receipt_items` | **0** / **0** |
| `stock_movements` | **0** |
| `inventory_cost_layers` | **0** |
| `order_item_cost_allocations` | **0** |

FIFO tables exist; **no layers or movements** → checkout FIFO paths cannot be validated on prod without future data or staging.

### A.5 Sale-price & product submission workflow

| Table / check | Rows / state |
|---------------|----------------|
| `product_sale_price_history` | **0** |
| `product_submission_history` | **0** |
| `product_variant_cost_price_history` | **0** |

Admin routes registered under `admin.auth` + `admin.permission:*` (e.g. `product.submit`, `product.review`, `product.price`, `product.publish`, `product.manage`). **Permissions verified for admin 471 in Gate 4** — routes are **reachable once maintenance allows admin HTTP**.

### A.6 AI (readiness, not volume)

| Item | State |
|------|--------|
| `ai_models` | **1** (Gemini `gemini-3.1-flash-lite`) |
| `ai_feature_bindings` | **3** — `chat`, `product_description`, `content_writer` → model **1** |
| `ai_conversations` / `ai_messages` | **0** |

Bindings **ready**; chat/description features need runtime + (for description) catalog rows to be meaningful.

### A.7 Orders / customers / payments

| Table | Rows |
|-------|------|
| `users`, `user_addresses` | **0** |
| `orders`, `order_items`, `payments` | **0** |
| `vouchers` | **0** |

`payments.method` enum: **`cod`, `bank_transfer`, `vnpay`** — VNPay **env credentials missing** (Gate 4).

### A.8 Content & merchandising (optional but typical)

| Table | Rows |
|-------|------|
| `banners`, `sliders`, `content_pages` | **0** |

### A.9 On-disk assets (not DB)

| Location | Approx. files |
|----------|----------------|
| `public/upload/` | **227** |
| `public/assets/` | **335** |

Images may exist **on disk** while DB image rows are **empty** — recovery must **re-link** or re-import metadata, not assume DB-only restore.

### A.10 Minimum data for a functioning storefront (code-derived)

| Priority | Requirement |
|----------|-------------|
| P0 | ≥1 **category**; ≥1 **product** (`status=active`); ≥1 **variant** (`status=active`, `stock>0`, color/size FKs) |
| P0 | **Sellable** price path: `sale_price_status` approved or pending with effective `list_price` per `Product::scopeSellable` |
| P0 if gate on | `submission_status=published` for listed products (`PRODUCT_SUBMISSION_GATE_ENABLED=true`) |
| P1 | **product_images** (paths under `public/upload` or equivalent) |
| P1 | **inventory_cost_layers** (and stock) if testing FIFO checkout |
| P2 | `banners` / `sliders` / `content_pages`, `stores` for full UX |
| P3 | `users` only for account/checkout E2E — not required to **view** catalog |

**Current production:** **P0 not met** — home/product listings return **empty** even if maintenance were lifted.

---

## Phase B — Recovery planning (no import executed)

### B.1 Sources surveyed (read-only)

| Source | Type | Catalog signal | Fit for V2 prod `webshop` |
|--------|------|----------------|----------------------------|
| **`webshop_submission_staging`** | Live MySQL (40 tables) | **13** products, **86** variants, **23** categories, **12** colors, **5** sizes, **39** images, **51** FIFO layers, **112** stock movements | **Best reference** — same schema family as prod; includes workflow column values |
| **`webshop_r2_rebuild_rehearsal_20261128`** | Live MySQL | **Empty** (schema-only rehearsal) | **Not** a data source |
| **`storage/backup_verification/webshop_full_20261128-101000.sql`** | SQL dump (~0.14 MB) | **13** products (INSERT), **35-table-era** `products` DDL (**no** submission/sale_price/FIFO workflow columns) | **Historical prod snapshot** — requires **ETL/migration mapping**, not `mysql < dump` |
| **`webshop_full_20261128-100722.sql`** | File | **Invalid** (`mysqldump: unknown variable 'set-gtid-purged=OFF'`) | **Unusable** |
| **`webshop_submission_staging_*.sql`** | SQL dumps | Staging backups (0–0.17 MB) | **Disaster recovery of staging**, not prod; useful secondary |
| **`storage/phase13a/production_baseline.json`** | JSON metadata | Pre-incident: **13** products, **29** orders — **old** schema flags | **Planning reference only** |
| **`public/upload/`** | Files | Image binaries likely present | **Real assets**; must pair with DB import |

### B.2 Data classification

| Class | Examples | Notes |
|-------|----------|--------|
| **Real business (recoverable)** | Product names/codes/prices in staging + full SQL dump; upload images | Staging aligned with V2+workflow |
| **Test / rehearsal** | Staging **31** orders, **3** users, **5** staging admins | **Do not** copy blindly to prod |
| **Sample / synthetic** | PHPUnit fixtures, R2A empty rehearsal | Ignore for prod |
| **Unrecoverable on prod** | Pre-disaster **orders/payments** on wiped `webshop` | Only if restored from **old** SQL + manual ETL (orders schema also evolved) |

### B.3 Staging workflow snapshot (reference for import mapping)

| Field | Distribution (13 products) |
|-------|------------------------------|
| `status` | **active**: 13 |
| `submission_status` | **published**: 13 |
| `sale_price_status` | **approved**: 7, **pending_approval**: 6 |
| `product_submission_history` | **0** rows |

Suitable for Policy B / sellable tests after selective copy; **pending_approval** rows exercise pricing gate.

### B.4 Proposed import order (Gate 6 — plan only)

1. **Freeze** — backup empty prod `webshop` (schema + admin + AI only).  
2. **Master data** — `categories` → `colors`, `sizes` → `stores` (optional) → `suppliers` (if stock).  
3. **Catalog core** — `products` (map `submission_status`, `sale_price_status`) → `product_variants` → `product_images` (verify paths vs `public/upload`).  
4. **Inventory** — `inventory_cost_layers`, `stock_movements` and/or receipt tables **if** FIFO/checkout validation required.  
5. **Content** — `banners`, `sliders`, `content_pages`.  
6. **Explicit exclude (prod)** — staging `orders`, `users`, `payments`, extra `admins`.  
7. **Verify read-only** — counts, FK integrity, one published sellable SKU, `ProductSubmissionGate` / sellable scopes, image HTTP 200.  
8. **Still no `artisan up`** until Gate 6 sign-off.

**Do not** auto-import in Gate 5 (per spec).

### B.5 Old dump vs current schema

`webshop_full_20261128-101000.sql` `products` table = **14** business columns (no workflow). Production today = **27** columns + FIFO/submission tables. Recovery from full dump alone needs a **documented transform** (or use **staging** as the export source).

---

## Phase C — Workflow readiness (safe testing)

### C.1 Production `webshop`

| Activity | Allowed in Gate 5? |
|----------|----------------------|
| SELECT / HTTP GET (503 expected) | **Yes** |
| INSERT/UPDATE/DELETE, seed, migrate | **No** |
| Manual admin catalog entry | **Deferred to Gate 6** (writes) |

### C.2 Staging `webshop_submission_staging`

| Use | Recommendation |
|-----|----------------|
| Full submission / pricing / FIFO **write** E2E | **Primary** safe playground |
| Copy to prod | **Gate 6** with operator approval + checklist |

### C.3 PHPUnit / MySQL isolation

| Mechanism | Assessment |
|-----------|------------|
| Default `phpunit.xml` | `DB_DATABASE=:memory:` (sqlite) |
| `LegacyMysqlTestCase` | Requires **`WEBSHOP_TEST_DATABASE`** ≠ protected list (`webshop`, …); uses **transactions** |
| `ProductSubmissionPolicyBTest` | Extends plain `TestCase`, runs **`Schema::dropAllTables()`** in `setUp` — **uses `.env` MySQL** if sqlite overridden | **BLOCKED on `webshop`** — incident root cause |

**Rule:** Never run `ProductSubmissionPolicyBTest` or any test calling `dropAllTables()` unless `DATABASE()` is a **dedicated throwaway DB** and `WEBSHOP_TEST_DATABASE` / config is verified.

### C.4 Suggested test matrix (no prod writes)

| Flow | Where | Method |
|------|--------|--------|
| Admin login + permissions | Prod (maintenance) | Browser to `/admin/login` (maintenance may limit storefront only) |
| Product submission create → review → price → publish | **Staging** | Manual admin E2E |
| Storefront listing / PDP | **Staging** (data) or prod after Gate 6 import | HTTP read-only |
| Cart / checkout COD | **Staging** | End-to-end with test user |
| VNPay | N/A until TMN+secret | Config only |
| AI chat send | **Staging** or prod post-catalog | Throttle routes exist; optional API smoke with approval |
| FIFO checkout | **Staging** (has layers) | Requires variants + layers |

---

## Warnings

| # | Warning |
|---|---------|
| W1 | **Empty catalog** — storefront lists and checkout have nothing to sell on `webshop`. |
| W2 | **Staging contains mixed data** — real-like catalog **plus** test orders/users/admins; filter on import. |
| W3 | **Old SQL dump schema mismatch** — `webshop_full_*.sql` not direct restore to 40-table prod. |
| W4 | **PHPUnit hazard** — `ProductSubmissionPolicyBTest` + `dropAllTables()` on MySQL. |
| W5 | **VNPay** — missing TMN/hash; only COD/bank_transfer config-level ready. |
| W6 | **Maintenance ON** until Gate 6 — public **503** regardless of catalog. |
| W7 | **Disk vs DB** — 227 upload files without `product_images` rows need reconciliation on import. |

---

## Gate 6 entry conditions (recommended)

| # | Condition |
|---|-----------|
| 1 | Written approval for **catalog recovery strategy** (staging export vs manual re-entry vs ETL from full SQL). |
| 2 | **Import/entry executed** on `webshop` with verification checklist (P0 rows met, FKs, sellable/published rules). |
| 3 | **Admin 471** retained; no duplicate admin seed. |
| 4 | **AI / APP_KEY** unchanged; bindings still valid. |
| 5 | Optional: VNPay sandbox vars for payment smoke. |
| 6 | Storefront + admin smoke on **real URLs** with maintenance policy decided. |
| 7 | Explicit operator approval before **`php artisan up`** (typically end of Gate 6 or per runbook). |

---

## Execution log (read-only)

| Script / action | Result |
|-----------------|--------|
| `gate5_readiness_audit.php` | OK → `gate5_webshop_audit.json` |
| `gate5_staging_source_audit.php` | OK → `gate5_staging_audit.json` |
| `gate5_staging_workflow_sample.php` | OK (staging workflow dist.) |
| Production DML | **None** |

---

**Gate 5 complete. No import, no maintenance change, no Gate 6 execution.auto-started.**
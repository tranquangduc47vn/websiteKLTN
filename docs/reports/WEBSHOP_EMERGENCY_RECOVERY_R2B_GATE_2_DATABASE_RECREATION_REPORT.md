# R2B — Gate 2: Recreate Production Database

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Scope:** **DROP + CREATE `webshop` only** — no migrate, seed, admin, `.env` change, unlock env.

**References:** [R2B Preflight](WEBSHOP_EMERGENCY_RECOVERY_R2B_FINAL_PREFLIGHT_REPORT.md), [Gate 1](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_1_CONNECTION_VERIFICATION_REPORT.md)

---

## Verdict

# **PASS — READY FOR GATE 3**

Database `webshop` was dropped and recreated empty. Staging and rehearsal unchanged. **Migrations not run** (Gate 3 scope).

---

## Step A — Environment and connection

| Check | Result |
|-------|--------|
| Process `DB_DATABASE` | Cleared before verify |
| Laravel config cache | **Absent** (`bootstrap/cache/config.php` not present) |
| `gate1_verify_webshop.php` | **`ok: true`** |
| Configured / `DATABASE()` | **`webshop`** |
| `@@hostname` / `@@port` | **DucTran** / **3306** |
| Staging / rehearsal mis-route | **No** |

### SHOW GRANTS (session user)

Privileges include **`CREATE`**, **`DROP`**, **`SHOW DATABASES`** on `*.*` for `root@localhost` — sufficient for `DROP DATABASE` / `CREATE DATABASE`. No secrets logged.

---

## Step B — Preparation

### Charset / collation reference (read-only before DROP)

| Database | Charset | Collation |
|----------|---------|-----------|
| `webshop` (before DROP) | utf8mb4 | **utf8mb4_0900_ai_ci** |
| `webshop_r2_rebuild_rehearsal_20261128` | utf8mb4 | **utf8mb4_unicode_ci** |
| `webshop_submission_staging` | utf8mb4 | **utf8mb4_unicode_ci** |

**Gate 2 CREATE** uses **`utf8mb4` / `utf8mb4_unicode_ci`** — aligned with R2A rehearsal CREATE, not the old `_0900_ai_ci` default.

### Pre-DROP `webshop` stub state

| Metric | Value |
|--------|--------|
| Table count | **8** |
| Tables | `admins`, `categories`, `order_items`, `product_images`, `product_sale_price_history`, `product_submission_history`, `product_variants`, `products` |
| `migrations` | absent |
| `orders` / `payments` | absent |

### Maintenance mode

| Item | State |
|------|--------|
| `storage/framework/down` | **Not present** (maintenance **not** auto-enabled) |
| Write freeze | **Operational** — storefront/admin will fail DB access until Gate 3 migrate; operator should avoid traffic during rebuild window |

### Backup / artifacts

No new backup of stub data (per user). Existing `storage/backup_verification/` and R2A artifacts **not deleted**.

---

## Step C — DROP / CREATE

**Executed (literal name only):**

```sql
DROP DATABASE `webshop`;
CREATE DATABASE `webshop` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

| Outcome | Result |
|---------|--------|
| DROP | **Success** |
| CREATE | **Success** |
| Wrong DB touched | **None** (`webshop_submission_staging`, `webshop_r2_rebuild_rehearsal_20261128` not in statements) |

### Post-CREATE verification

| Check | Result |
|-------|--------|
| `information_schema.SCHEMATA` | `webshop` → utf8mb4 / utf8mb4_unicode_ci |
| Tables in `webshop` | **0** |
| `gate1_verify_webshop.php` | **`ok: true`**, `DATABASE()=webshop` |

### Staging / rehearsal integrity

| Database | Tables (before → after) |
|----------|-------------------------|
| `webshop_submission_staging` | **40** → **40** |
| `webshop_r2_rebuild_rehearsal_20261128` | **40** → **40** |

---

## Absolute limits — compliance

| Action | Gate 2 |
|--------|--------|
| `php artisan migrate` | **NOT RUN** |
| `db:seed` / DatabaseSeeder | **NOT RUN** |
| Admin bootstrap | **NOT RUN** |
| PHPUnit | **NOT RUN** |
| `.env` / APP_KEY / source | **UNCHANGED** |
| Migration unlock env | **NOT SET** |
| `PRODUCT_SUBMISSION_GATE_ENABLED` | unchanged |
| commit / push / deploy | **NOT DONE** |

---

## Warnings

1. **Collation change:** New `webshop` uses **`utf8mb4_unicode_ci`** (was `_0900_ai_ci` on destroyed stub). Matches R2A; unlikely to affect greenfield schema from migrations.
2. **Maintenance mode:** Not turned on via `artisan down` — rely on empty DB + operator discipline until Gate 3 completes.
3. **Shell env:** Gate 3 must again clear `DB_DATABASE` before migrate and re-run `gate1_verify_webshop.php`.

---

## Not performed (Gate 3+)

- All **11** migrations  
- Admin / AI / VNPay DB config  
- Catalog import  
- Smoke / gate activation  

---

**Gate 2 complete. Do not proceed to Gate 3 without explicit operator instruction.**
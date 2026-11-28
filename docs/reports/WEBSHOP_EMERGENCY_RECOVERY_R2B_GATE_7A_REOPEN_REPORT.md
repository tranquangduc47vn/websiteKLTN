# R2B — Gate 7A: Controlled Website Reopening

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Database:** `webshop`  
**Prior:** [Gate 6E](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6E_POST_IMPORT_VERIFICATION_REPORT.md), [Gate 6D.2](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6D_2_IMPORT_REPORT.md)  
**Artifacts:** `storage/phase_r2b/gate7a_preopen_guard.json`

---

## Verdict

# **PASS WITH WARNINGS**

All pre-open guards **passed**. **`php artisan up` executed** with operator approval. Maintenance **OFF**. HTTP smoke **all 200**. No rollback (`artisan down`) required. Residual catalog warnings from Gate 6E (4 zero-stock SKUs, 6 pending sale prices, VNPay) **unchanged**.

---

## Phase 1 — Pre-open guard

Script: `gate7a_preopen_guard.php`

| # | Check | Result |
|---|--------|--------|
| 1 | `DATABASE()` = `webshop` | **PASS** |
| 2 | Admin **471**, level **0** | **PASS** |
| 3 | **13** products, **86** variants | **PASS** |
| 4 | Backup SHA256 (Gate 6D.1) | **PASS** |
| 5 | Migrations **11** files / **11** ran | **PASS** — no pending |
| 6 | Maintenance before open | **ON** (`down` + `maintenance.php` present) |

**Gate result:** `ok: true`, no failures → proceed to open.

---

## Phase 2 — Open

| Step | Result |
|------|--------|
| Command | `php artisan up` |
| Output | `Application is now live.` |
| `php artisan about` | Maintenance Mode **OFF** |
| `storage/framework/down` | **Absent** |
| `.env` / source | **Unchanged** |

---

## Phase 3 — HTTP smoke (`https://webshop.comm`)

| URL | HTTP | Time (approx.) | Redirect |
|-----|------|----------------|----------|
| `/` | **200** | ~386 ms | none observed |
| `/moi` | **200** | ~397 ms | none observed |
| PDP SP00001 — `/o-ki-u-c-p-polo-c-c-tay-p1` | **200** | ~454 ms | none observed |
| `/upload/product/Ao-kieu-co-polo-coc-tay.jpg` | **200** | ~94 ms | static |
| `/admin/login` | **200** | ~343 ms | none observed |

*(Slug derived from product name via `Urls::product(1)`; response OK.)*

All responses **200** — distinguishes from prior **503** maintenance (Gate 6E).

**No POST** requests; no orders/payments created.

---

## Phase 4 — Health / logs

| Source | Finding |
|--------|---------|
| `storage/logs/laravel.log` | **No** entries dated **2026-11-28** at smoke time |
| Tail grep | Only historical errors (e.g. dev script typos); **none** tied to reopen smoke |
| PHP-FPM / webserver logs | **Not collected** (environment-specific); HTTP status sufficient for this gate |

No application exception surfaced during smoke (all routes returned **200**).

---

## Rollback

| Item | Status |
|------|--------|
| `php artisan down` | **Not run** — no critical failure |
| Catalog backup | Still available: `storage/phase_r2b/recovery/webshop_pre_catalog_import_20261128T154205Z.sql` |

---

## Warnings (carry-forward)

| # | Warning |
|---|---------|
| W1 | **9/13** products in listing query (4 zero-stock). |
| W2 | **6** products `pending_approval` sale price. |
| W3 | VNPay sandbox secrets still optional. |
| W4 | Full checkout/payment smoke **not** run (by design). |

---

## Post–Gate 7A state

| Item | Value |
|------|--------|
| Maintenance | **OFF** (site live) |
| Catalog on prod | **13** / **86** / **39** images |
| Admin | **471** |
| Stock / FIFO | **303** / **303** |

---

## Operator follow-up (optional)

1. Manual admin login smoke (credentials not in report).  
2. Approve pending sale prices if desired.  
3. Restock SP00002, SP00005–SP00007 if they should appear on listings.  
4. Configure VNPay for payment smoke when ready.  
5. Re-enable maintenance with `php artisan down` if incident occurs — use same backup path for restore.

---

**Gate 7A complete. Website reopened for smoke. No DML in this gate.**
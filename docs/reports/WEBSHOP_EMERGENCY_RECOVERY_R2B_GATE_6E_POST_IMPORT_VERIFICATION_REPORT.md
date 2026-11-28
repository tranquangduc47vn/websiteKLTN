# R2B — Gate 6E: Post-import Application & Catalog Verification

**Project:** `D:\webshop\laravel`  
**Date:** 2026-11-28  
**Database:** `webshop`  
**Prior:** [Gate 6D.2 Import](WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6D_2_IMPORT_REPORT.md)  
**Artifact:** `storage/phase_r2b/gate6e_verify.json`

---

## Verdict

# **PASS WITH WARNINGS**

Application-layer catalog logic **matches imported data** on production DB. **No FK orphans.** **Admin 471** and **AI** unchanged. **HTTP Laravel routes return 503 maintenance** (expected, not application crash). **Static product images return 200.** Storefront **HTML cannot be fully exercised** until maintenance is lifted in a **separate operator-approved step**.

---

## 1. Read-only application audit

Script: `gate6e_application_verify.php` (no DML).

| Area | Result |
|------|--------|
| `DATABASE()` | `webshop` |
| Product relationships | `SP00001`: **9** variants, **3** images — load OK |
| `ProductSubmissionGate::listingQuery()` | **9** products (active + inStock + sellable [+ gate off]) |
| Submission gate config | **`gate_enabled` = false** — `submission_status` not filtered on listings |
| `UnifiedProductPricingService` (pending SP) | SP00001/03: `final_unit_price` = **`list_price`** (Policy B — no forged pending override when `pending_list_price` null) |
| FK orphans (variants / images / layers) | **0** |
| Variant stock sum | **303** |
| FIFO `qty_remaining` sum | **303** |
| `submission_status=published` | **13** (unchanged from import) |
| Admin **471** | level **0**; `product.review`, `product.publish`, `staff.manage` = **true** |
| AI | **1** model, **3** bindings |
| Maintenance file | **present** |

---

## 2. Business rules vs imported data

### 2.1 Seven `sale_price_status = approved`

| Code | In `listingQuery` |
|------|-------------------|
| SP00004, SP00008–SP00013 | **All 7 — yes** |

All approved products with **in-stock variants** appear in listing query.

### 2.2 Six `pending_approval`

| Code | In listing | Notes |
|------|------------|--------|
| SP00001 | **Yes** | stock > 0; sells at **355 000** (`list_price`) |
| SP00002 | **No** | **zero stock** (not pricing gate) |
| SP00003 | **Yes** | stock > 0 |
| SP00005–SP00007 | **No** | **zero stock** |

**No rule violation detected:** pending products with stock use effective list price; pending with **no stock** excluded by `inStock()`.

### 2.3 Four zero-stock products

| Code | In `listingQuery` |
|------|-------------------|
| SP00002, SP00005, SP00006, SP00007 | **All false** |

### 2.4 Listing math

| Metric | Value |
|--------|------:|
| Total products | 13 |
| In `listingQuery` | **9** |
| Excluded (zero stock) | **4** |
| IDs in listing | 1, 3, 4, 8–13 |

---

## 3. Images & URLs

| Check | Result |
|-------|--------|
| DB rows | **39** |
| `StorefrontProduct::imageUrl()` built | **39/39** |
| File `public/upload/product/{basename}` | **39/39** |
| Sample URL | `https://webshop.comm/upload/product/Ao-kieu-co-polo-coc-tay.jpg` |
| HTTP GET static image | **200** |
| Files on disk modified | **No** (read-only check) |

---

## 4. HTTP verification (maintenance ON)

| URL | HTTP | Interpretation |
|-----|------|----------------|
| `https://webshop.comm/` | **503** | Laravel maintenance (`storage/framework/down`, `status: 503`) |
| `https://webshop.comm/moi` | **503** | Same — **not** treated as PHP fatal |
| `https://webshop.comm/admin/login` | **503** | Maintenance blocks panel until lift (except `/up` bypass in down file) |
| `https://webshop.comm/upload/product/...jpg` | **200** | Static asset — **not** maintenance |

Response body starts with normal Laravel maintenance HTML (`<!DOCTYPE html>`), not an unhandled exception page.

**`php artisan about`:** Maintenance Mode **ENABLED**.

---

## 5. Out of scope / not performed

| Item | Status |
|------|--------|
| Real orders / payments | **Not created** |
| PHPUnit on `webshop` | **Not run** |
| `php artisan up` | **Not run** |
| E2E writes | **Staging only** if needed later |

---

## 6. Warnings

| # | Warning |
|---|---------|
| W1 | **9/13** products visible to listing query — **4** need restock for storefront appearance. |
| W2 | **6** products still `pending_approval` — operational pricing review may continue in admin after maintenance lift. |
| W3 | **503** on all app routes — catalog **not** user-visible until maintenance disabled. |
| W4 | VNPay sandbox credentials still optional (prior gates). |

---

## 7. Conditions to open the website (final operator checklist)

1. **Written approval** to lift maintenance (`php artisan up` or remove `storage/framework/down` per runbook).  
2. **Post-lift smoke (read-only or manual):** home, `/moi`, product detail for SP00001, image URLs, admin login as **471**.  
3. **Optional:** restock SP00002/05/06/07 if those SKUs should appear.  
4. **Optional:** approve pending sale prices in admin.  
5. **Optional:** VNPay TMN/hash for online payment smoke.  
6. **Rollback path:** restore `webshop_pre_catalog_import_20261128T154205Z.sql` if critical defect found after lift.

---

## 8. Execution log

| Step | Outcome |
|------|---------|
| `gate6e_application_verify.php` | OK |
| HTTP probes | 503 app / 200 static |
| Production DML | **None** |

---

**Gate 6E complete. Catalog logic verified. Maintenance remains ON.**
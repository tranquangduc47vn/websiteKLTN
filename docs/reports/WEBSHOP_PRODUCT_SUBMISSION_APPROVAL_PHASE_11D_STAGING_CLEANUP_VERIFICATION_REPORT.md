# Phase 11D — Staging Backup Restore & Data Integrity Verification

**Dự án:** `D:\webshop\laravel`  
**Sau:** [Phase 11C](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_11C_STAGING_E2E_REPORT.md)  
**Ngày:** 2026-11-28  
**Staging:** `webshop_submission_staging` (read-only audit)  
**Production:** `webshop` (read-only)  
**Không** migrate / commit / deploy / sửa `.env`.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Restore pre + post backup vào **2 DB kiểm chứng riêng** thành công | 2 order rehearsal **thiếu `order_items`** nhưng còn `stock_movements` (orphan headers) |
| Pre-restore khớp manifest 11C (`orders` **29**, `cost_method` **không**) | File dump dòng 1 chứa cảnh báo `mysqldump:` (đã strip khi restore; `backup_staging.php` đã tách stderr) |
| FIFO audit: **0** mismatch tồn kho vs lớp mở, **0** orphan layer | `payments` **29** vs `orders` **31** (2 đơn rehearsal không có payment) |
| Regression **147 tests PASS** trên SQLite (`:memory:`) | DB verify `webshop_11d_*` **để lại** trên server (không đụng staging/production) |

---

## 1. Backup audit (Phase 1)

**Script:** `storage/phase11d/backup_file_audit.php`

| Label | Path | Bytes | SHA-256 (đầy đủ) |
|-------|------|-------|------------------|
| Pre-migrate | `storage/backup_verification/webshop_submission_staging_pre_phase11c_20261128_143334.sql` | 172.579 | `012c3ff3ebddfdf080d6287e4504dba87962741773984ccc8853ce0a4e07f4e3` |
| Post-E2E | `storage/backup_verification/webshop_submission_staging_pre_phase11c_20261128_143803.sql` | 180.398 | `ca1ad5a4b153f73dc197d1a1d702328b78f1d7b3ff805707d50c63585bf4699d` |

| Kiểm tra | Pre | Post |
|----------|-----|------|
| Header MySQL dump | Có | Có |
| `CREATE DATABASE` trong file | **Không** | **Không** |
| `USE …` | **Không** | **Không** |
| `DROP TABLE` | Có (chuẩn mysqldump) | Có |
| Dòng 1 ngoài SQL | `mysqldump: [Warning]…` | Giống |
| `CREATE TABLE` count | **38** | **40** |
| Header ghi DB nguồn | `webshop_submission_staging` | Giống |

**Không** sửa file backup gốc. Restore script **bỏ** dòng `mysqldump:` trước khi import.

---

## 2. Restore verification (Phase 2)

**Script:** `storage/phase11d/restore_to_verify_db.php`  
**Đích:** tên mới, không trùng production/staging.

| DB | Backup | `mysql_exit` | Bảng | Ghi chú |
|----|--------|--------------|------|---------|
| `webshop_11d_restore_verify` | Pre-migrate | **0** | **38** | `cost_method` = **false**; FIFO tables **không** |
| `webshop_11d_restore_post_e2e` | Post-E2E | **0** | **40** | `cost_method` = **true**; layers **51** |

### Row counts (so sánh)

| Bảng | Pre restore | Post restore | Staging live |
|------|-------------|--------------|--------------|
| products | 18 | 13 | 13 |
| product_variants | 91 | 86 | 86 |
| orders | **29** | **31** | **31** |
| order_items | 36 | 36 | 36 |
| payments | 29 | 29 | 29 |
| stock_movements | 110 | 112 | 112 |
| migrations | 7 | 11 | 11 |
| inventory_cost_layers | — | 51 | 51 |

**FK:** mẫu 44 constraint trên cả hai DB restore (information_schema).

**Schema pre-migration đúng kỳ vọng:** không có `order_items.cost_method`, không có `inventory_cost_layers`.

**Ứng dụng:** không trỏ sang DB kiểm chứng.

---

## 3. Hai order rehearsal (Phase 3) — read-only staging

**Script:** `storage/phase11d/trace_rehearsal_orders.php`  
**Chênh lệch 29 → 31:** order id **`1309`**, **`1315`** (sau id legacy rehearsal `1300`).

| Order | created_at | User / tên | total | payments | order_items |
|-------|------------|------------|-------|----------|-------------|
| **1309** | 2026-11-28 14:35:10 | `ph10b-staging@test.local`, **PH11C PolicyB** | 450.000 | **0** | **0** |
| **1315** | 2026-11-28 14:35:55 | **PH11C HTTP** | 450.000 | **0** | **0** |

**Stock movements:** mỗi order có 1 movement `out` (-1), `variant_id` = **null** trong export (rehearsal).

**Nguồn gốc (Phase 11B/11C):**

| ID | Phân loại | Test case |
|----|-----------|-----------|
| 1309 | **Test fixture — rehearsal hợp lệ (header)** | `policy_b_e2e_staging.php` lần chạy khi checkout/cleanup lỗi (`cost_method` / FK) |
| 1315 | **Test fixture — rehearsal hợp lệ (header)** | `http_authenticated_flow.php` (checkout 450k); cleanup script lỗi bảng `transactions` |

Các order 1318–1326 (E2E/concurrency) **đã cleanup** trong 11C; không còn trên staging.

**Đánh giá:** Nguồn gốc **xác định được**. Trạng thái **orphan** (header + movement, không items/payment) → **NEEDS INVESTIGATION** cho quy trình cleanup rehearsal; **không** xóa theo chỉ thị Phase 11D.

**Không** sửa staging data.

---

## 4. FIFO integrity (Phase 4) — read-only staging

**Script:** `storage/phase11d/fifo_integrity_audit.php`

| Chỉ số | Giá trị |
|--------|---------|
| `inventory_cost_layers` count | **51** |
| Σ `qty_remaining` | **303** |
| Layers `qty_remaining < 0` | **0** |
| Duplicate `legacy_opening` mở / variant | **0** |
| Variant stock vs open layers mismatch | **0** (top 30 = rỗng) |
| Orphan layers (mất variant) | **0** |
| `PH10B PriceRace` layers hiện tại | **0** (fixture đã xóa) |
| Allocation qty > order_item qty | **0** |

**Kết luận FIFO:** không phát hiện sai lệch **nghiêm trọng** chưa giải thích trên staging sau 11C. Backfill migrate tạo lớp cho tồn cũ; fixture race tạo lớp tạm rồi cleanup.

**Không** điều chỉnh dữ liệu.

---

## 5. Regression (Phase 5)

| | |
|--|--|
| Shell `DB_DATABASE` | **unset** (xác minh) |
| `phpunit.xml` | `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` |
| Kết quả | **147 tests, 806 assertions — PASS** |

Suites: ProductSubmission Phase 2–5, PolicyB, SalePriceApproval, ProductSalePriceStatus, UnifiedProductPricingCart, VariantOverrideCheckout, Cart, Order, Inventory, Fifo, StockReceiptPhase3.

**Không** ghi staging/production.

---

## 6. Production safety

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` = `webshop` | **orders = 29** (read-only) |
| DDL/DML production | **Không** |
| Staging ghi | **Không** (chỉ tạo DB `webshop_11d_*` mới) |

---

## 7. Scripts / evidence (không commit)

| Path | Mục đích |
|------|----------|
| `storage/phase11d/backup_file_audit.php` | Hash & dump analysis |
| `storage/phase11d/restore_to_verify_db.php` | Restore vào DB mới |
| `storage/phase11d/compare_restore_dbs.php` | Pre/post/live counts |
| `storage/phase11d/trace_rehearsal_orders.php` | Order 1309/1315 |
| `storage/phase11d/fifo_integrity_audit.php` | FIFO audit |
| `storage/phase11d/trace_orders.json`, `fifo_audit.json` | Output |

**Sửa nhỏ (rehearsal tooling):** `storage/phase11c/backup_staging.php` — stderr không trộn vào `.sql`.

---

## 8. Cảnh báo còn tởi & cutover readiness

| Mục | Mức |
|-----|-----|
| Orphan orders 1309/1315 trên staging | Operational — review cleanup runbook trước cutover |
| `payments` < `orders` trên staging | Cùng nguồn 2 header rehearsal |
| Dump line-1 warning | Đã xử lý restore; backup mới nên không có warning trong file |
| Policy B + FIFO E2E | Đã chứng minh 11C; restore 11D xác nhận **có thể rollback snapshot** pre-FIFO |

**Production cutover:** vẫn cần approval riêng (11A): backup prod + migrate plan + Policy B code deploy; **staging integrity đủ** để tiếp tục **lập kế hoạch** Phase 12, **không** tự động migrate production.

---

## 9. BLOCKED / NOT RUN

| Mục | Lý do |
|-----|--------|
| Xóa/hoàn tác order 1309/1315 | Cấm Phase 11D |
| Tự sửa FIFO/orders để khớp số | Cấm Phase 11D |

---

**Kết thúc Phase 11D — chờ review.** Không chuyển Phase 12. Không commit/push.
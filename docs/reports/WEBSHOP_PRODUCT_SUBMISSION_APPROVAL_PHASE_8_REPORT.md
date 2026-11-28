# Phase 8 — Staging Migration & Backfill Rehearsal

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_7_STAGING_CLONE_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_7_STAGING_CLONE_REPORT.md)  
**Ngày:** 2026-11-28  
**Database:** `webshop_submission_staging` (ghi); `webshop` (chỉ đọc xác minh)  
**Không** commit / deploy / đổi `.env` production.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Backup pre-migration; 2 migration chạy OK; backfill dry-run + thật idempotent; `webshop` không đổi schema; restore từ backup thành công | Staging **hỏng tạm thời** (11 bảng) khi `php artisan test` chạy với shell còn `DB_CONNECTION=mysql` — đã **restore**; migration `180000` **tự backfill trong `up()`**; chưa migrate `sale_price_*`; toàn bộ 13 SP → `published` trên clone |
| Regression **141 PASS** sau khi xóa biến DB shell | Gate/Admin smoke trên staging **NOT RUN** (chưa đổi APP DB); concurrency Phase 8 **NOT RUN** (Phase 9) |

---

## 1. Connection & bằng chứng

| Kiểm tra | Kết quả |
|----------|---------|
| Artisan với `$env:DB_DATABASE='webshop_submission_staging'` | `configured` + `select database()` = **`webshop_submission_staging`** |
| `webshop.products.submission_status` (read-only) | **0** cột — production không đổi |
| `webshop` orders / tables | **29** orders, **35** bảng (không đổi sau Phase 8) |

---

## 2. Phase 8A — Pre-migration audit (staging)

| Chỉ số | Giá trị (trước migrate) |
|--------|-------------------------|
| Bảng | **35** |
| products | **13** |
| product_variants | **86** |
| orders / order_items | **29** / **36** |
| stock_movements | **110** |
| `submission_status` | **Chưa có** |
| `migrations` đã ghi | `establish_v2_schema_baseline`, `create_ai_model_manager_tables`, `create_ai_usage_logs_table` |

**Migration đọc trước khi chạy:**

1. `2026_11_28_140000_create_product_variant_cost_price_history.php` — bảng append-only.
2. `2026_11_28_180000_add_product_submission_workflow.php` — cột submission + `product_submission_history`; **`up()` gọi `ProductSubmissionBackfillService::run(dryRun: false, enforceProtectedDatabase: false)`** (backfill nhúng, không tạo history).

**Chưa chạy trên staging (có trong repo, dependency pricing Phase 4):**

- `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php`
- `2026_11_28_160000_add_sale_price_to_product_variants.php`

---

## 3. Phase 8B — Backup staging

| Mục | Giá trị |
|-----|---------|
| File | `laravel/storage/backup_verification/webshop_submission_staging_pre_phase8.sql` |
| Kích thước | **158,281** bytes |
| SHA-256 | `4f07d8a307c7f8cf3d419451dfd124394a5452c2892f3a4821c9b74855b21df6` |
| list_price tổng (trước) | **10,619,000** |

---

## 4. Phase 8C — Migration (staging only)

**Lệnh (mỗi lần):** `DB_DATABASE=webshop_submission_staging`, `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`, `--path` từng file, `--force`.

| Migration | Exit | Ghi chú |
|-----------|------|---------|
| `2026_11_28_140000_create_product_variant_cost_price_history` | **0** | Bảng `product_variant_cost_price_history` |
| `2026_11_28_180000_add_product_submission_workflow` | **0** | Cột submission + history table + **backfill nhúng** |

**Schema sau (ổn định sau restore + migrate lại):**

| Chỉ số | Sau |
|--------|-----|
| Bảng | **37** (+2) |
| `products.submission_status` | **Có** |
| orders | **29** (giữ) |
| stock_movements | **110** (khớp `webshop`) |
| Σ list_price | **10,619,000** (không đổi) |
| `product_submission_history` rows | **0** (đúng — backfill không ghi history) |
| Phân bố submission | **published: 13**, draft/pending/rejected: **0** |

**Lý do toàn bộ `published`:** Clone 13 SP đều active có giá bán hoặc có đơn/`sold_count` theo `resolveLegacyStatus()`.

---

## 5. Phase 8D — Backfill dry-run

```
database: webshop_submission_staging
total=13, published=13, draft=0, skipped=13, updated=0
```

Không có `pending`. Không đổi giá/tồn kho.

---

## 6. Phase 8E — Backfill thật

Command có `DB_DATABASE=webshop_submission_staging` → **skipped=13, updated=0** (đã backfill trong migration).

Đối chiếu: orders, order_items, payments, variants, stock_movements **không đổi** so với pre-migration snapshot.

---

## 7. Sự cố & Phase 8H — Restore rehearsal

**Sự cố:** Sau lần migrate đầu, chạy `php artisan test` khi shell vẫn có `DB_CONNECTION=mysql` (sau artisan staging) khiến PHPUnit dùng MySQL thay vì SQLite → staging chỉ còn **11 bảng** (dữ liệu catalog tối thiểu).

**Xử lý:**

1. `DROP DATABASE` / `CREATE DATABASE` **`webshop_submission_staging`**.
2. Import `webshop_submission_staging_pre_phase8.sql` → **35 bảng**, **29 orders**.
3. Chạy lại 2 migration → trạng thái ổn định như mục 4.

**Restore rehearsal:** **PASS** — backup pre-Phase8 khôi phục được staging; **không** đụng `webshop`.

**Quy trình bắt buộc sau này:** Xóa `DB_DATABASE` / `DB_CONNECTION` khỏi shell trước `php artisan test`; hoặc chạy test trong process sạch.

---

## 8. Phase 8F — Gate smoke

| Hạng mục | Kết quả |
|----------|---------|
| HTTP storefront trỏ staging | **NOT RUN** (`.env` vẫn `webshop`) |
| `ProductSubmissionGateHttpTest` (SQLite) | **PASS** (7) — Phase 6B |
| Dữ liệu staging: 13× `published` | Gate ON sẽ cho phép listing **nếu** `isSellable()`; chưa có `sale_price_status` trên staging |

---

## 9. Phase 8G — Regression

Sau `Remove-Item Env:DB_*` (PHPUnit → SQLite `:memory:`):

| Suite | Kết quả |
|-------|---------|
| ProductSubmissionPhase2–5 | **PASS** |
| ProductSubmissionGateHttpTest | **PASS** |
| CartTest, OrderTest, FifoInventoryTest, StockReceiptPhase3Test | **PASS** |
| UnifiedProductPricingCartTest, VariantOverrideCheckoutRegressionTest | **PASS** |
| InventoryTest | **PASS** (5) |
| **Tổng** | **141 PASS** (794 assertions) |

Regression chạy **khi shell lẫn `DB_CONNECTION=mysql`:** **FAIL** — ghi nhận, không dùng làm verdict.

---

## 10. Cảnh báo & Phase 9

| # | Nội dung |
|---|----------|
| 1 | Chạy thêm migration **sale price** + variant `sale_price` trên staging trước rehearsal pricing Phase 4. |
| 2 | HTTP/Admin + concurrency 2-process trên MySQL staging. |
| 3 | Không chạy test PHPUnit khi shell còn override DB MySQL. |
| 4 | Cân nhắc tách backfill khỏi migration `up()` cho production cutover (hiện backfill chạy ngay khi migrate). |

---

## 11. Điều kiện kết thúc Phase 8

- **Không** migrate/backfill **`webshop`**.
- **Không** bật gate production.
- **Không** commit/push/deploy.
- Staging hiện tại: **đã migrate submission + cost history**, **13 published**, backup pre-Phase8 + restore đã kiểm chứng.

**Chờ review** trước Phase 9 (sale price migrate staging, concurrency, admin E2E).
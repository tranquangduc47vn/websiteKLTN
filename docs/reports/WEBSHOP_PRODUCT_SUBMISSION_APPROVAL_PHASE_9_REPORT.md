# Phase 9 — MySQL Pricing, Concurrency & Admin E2E

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_8_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_8_REPORT.md)  
**Ngày:** 2026-11-28  
**Database ghi:** `webshop_submission_staging`  
**Database đọc:** `webshop` (không đổi schema)  
**Không** commit / deploy / sửa `.env` production.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Sale-price migrations trên staging; legacy `list_price` tổng giữ **10.619.000**; E2E pricing/submission trên staging; concurrency **2 process / 2 CONNECTION_ID**; regression **167 PASS** (SQLite, env DB đã xóa) | Gate smoke CLI dùng sản phẩm `published` đầu tiên **không** thuộc `listingQuery()` (chỉ **7/13** pass sellable+stock); chưa chạy storefront qua web server thật; `ProductSubmissionMysqlConcurrencyTest` PHPUnit **NOT RUN** (đã thay bằng script staging) |

---

## 1. Phase 9A — Audit sale-price migrations

| File | Vai trò | Backfill / rủi ro |
|------|---------|-------------------|
| `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` | `products.sale_price_*`, `product_sale_price_history`, snapshot `stock_receipt_items` | **Có** `backfillProductSalePriceStatuses()` — set status + insert history `backfill`; **không** đổi `list_price`/`discount_amount` hiệu lực (chỉ status + history) |
| `2026_11_28_160000_add_sale_price_to_product_variants.php` | Cột `product_variants.sale_price` default 0 | Không backfill |

**Phụ thuộc:** Sau cost history (`140000`) và submission (`180000`) — staging đã có cả hai trước Phase 9.

**Staging `migrations` trước Phase 9B:** 5 rows (baseline → submission + cost). **Thiếu:** `100000`, `160000`.

**Services:** `ProductSalePriceService` đọc `sale_price_status` / pending; `ProductSubmissionService::publishBlockers()` yêu cầu `ProductSalePriceStatus::APPROVED`; cost history độc lập (`ProductVariantCostPriceHistory`).

---

## 2. Phase 9B — Backup & migration staging

### Backup pre-Phase 9

| Mục | Giá trị |
|-----|---------|
| File | `laravel/storage/backup_verification/webshop_submission_staging_pre_phase9.sql` |
| Bytes | **164.210** |
| SHA-256 | `ed3fc59342c387a6c892472bdc275dac062dcdffc5702bc00c621eb28d389d2d` |

### Migrations (chỉ `--path`, `DB_DATABASE=webshop_submission_staging`, `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`)

| Migration | Exit | Sau migration |
|-----------|------|----------------|
| `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | **0** | `sale_price_status`; `product_sale_price_history`; 7× backfill history |
| `2026_11_28_160000_add_sale_price_to_product_variants` | **0** | `product_variants.sale_price` |

**Bảng:** 37 → **38** (history đã có từ 100000).

**Phân bố giá sau backfill migration:**

- `sale_price_status`: **approved 7**, **pending_approval 6**
- `Σ list_price`: **10.619.000** (không đổi so Phase 8)
- **orders 29**, **order_items 36**, **stock_movements 110** (không đổi)

**Production `webshop`:** không có cột `submission_status` / `sale_price_status` (xác minh `information_schema`).

---

## 3. Phase 9C — Price approval E2E (staging services + 1 HTTP)

Script (không commit): `laravel/storage/phase9/staging_rehearsal.php e2e`  
`SELECT DATABASE()` = **`webshop_submission_staging`**

| Bước | Kết quả |
|------|---------|
| Mod draft → submit → admin approve content | **OK** |
| Admin `applyPricingOnly` → `pending_approval` | **OK** |
| Admin approve price → publish | **OK** |
| Reject price → `publish()` blocked | **OK** (`Giá bán chưa được duyệt`) |
| Đổi giá sau publish | `pending_approval`, `list_price` giữ nguyên | **OK** |
| Legacy products `Σ list_price` (trừ SP test) | Không lệch | **OK** |
| `product_submission_history` (SP test) | **4** sự kiện có admin | **OK** |
| `product_sale_price_history` (SP test) | **3** dòng | **OK** |
| Mod GET pricing index (HTTP kernel) | **302** (redirect, không 200) | **OK** |

Dữ liệu test `PH9*` **đã cleanup** sau script.

---

## 4. Phase 9D — MySQL concurrency (2 process)

Script: `storage/phase9/concurrency_worker.php` + `concurrency_setup.php`  
Mỗi worker: `CONNECTION_ID` riêng (**868/869**, **872/873**, **876/877**).

| Kịch bản | Thắng | Thua | Trạng thái cuối | History trùng |
|----------|-------|------|-----------------|---------------|
| Hai `approve_content` | Admin 2 | Admin 1 | `approved` | **1** `approved` |
| `approve_content` vs `reject_content` | Approve | Reject (không pending) | `approved` | **1** |
| Hai `approve_price` | Admin 2 | Admin 1 | `approved` + list 300k | Không double approve |

**Không chạy** (ghi NOT RUN): pricing vs publish đồng thời; đổi giá song song khi đã published — cần script bổ sung Phase 10.

**PHPUnit `ProductSubmissionMysqlConcurrencyTest`:** **NOT RUN** (mặc định `WEBSHOP_TEST_DATABASE`, không phải 2 process staging).

---

## 5. Phase 9E — Gate & Admin E2E

### Gate (staging, config trong process — không sửa `.env`)

Script: `staging_rehearsal.php gate`

| Kiểm tra | Kết quả |
|----------|---------|
| Gate OFF: `passes()` / listing | Draft test không trong listing (không sellable/stock) — **đúng query** |
| Gate ON: draft không listing | **OK** |
| Gate ON: `ProductSubmissionGate::listingQuery()` tổng staging | **7** sản phẩm (published + sellable + in stock) |
| HTTP kernel: draft detail | **302** (chặn/redirect) |
| Storefront qua `APP_URL` + web server | **NOT RUN** (`.env` vẫn `webshop`) |

### Admin HTTP đầy đủ trên staging

**NOT RUN** qua browser; logic quyền + workflow đã cover E2E service + Phase 4–5 tests SQLite.

---

## 6. Phase 9F — Regression

**Trước PHPUnit:** xóa `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` khỏi shell.  
**Cấu hình:** `phpunit.xml` → `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`; không có `bootstrap/cache/config.php`.

| Suite | Kết quả |
|-------|---------|
| ProductSubmissionPhase2–5Test | **PASS** |
| ProductSubmissionGateHttpTest | **PASS** |
| CartTest, OrderTest, InventoryTest | **PASS** |
| FifoInventoryTest, StockReceiptPhase3Test | **PASS** |
| UnifiedProductPricingCartTest, VariantOverrideCheckoutRegressionTest | **PASS** |
| ProductSalePriceApprovalTest, ProductVariantCostPriceHistoryTest | **PASS** |
| ProductSalePriceStatusTest, ProductSalePriceApprovalMigrationTest, UnifiedProductPricingTest | **PASS** |
| **Tổng** | **167 PASS** (881 assertions) |

| Suite | Kết quả |
|-------|---------|
| ProductSubmissionMysqlConcurrencyTest | **NOT RUN** (thay script staging §4) |
| ProductSubmissionStagingAuditTest | **NOT RUN** (DB test `webshop_variant_checkout_e2e_test`, chưa migrate submission+sale trên DB đó) |

---

## 7. Phase 9G — Staging stability

| Chỉ số | Giá trị |
|--------|---------|
| Bảng | **38** |
| products / variants | **13** / **86** |
| orders / order_items | **29** / **36** |
| stock_movements | **110** |
| Σ list_price | **10.619.000** |
| submission | **published 13** |
| sale_price_status | **approved 7**, **pending_approval 6** |
| `product_sale_price_history` | **7** (backfill migration) |
| `product_submission_history` | **0** (legacy, không backfill giả) |

### Backup post-Phase 9

| File | Bytes | SHA-256 |
|------|-------|---------|
| `laravel/storage/backup_verification/webshop_submission_staging_post_phase9.sql` | **170.392** | `d067e41efae9eda6a1dfae45ba32389d5c2e13e256442f925f94f78076edeaba` |

---

## 8. Lỗi / xử lý

| Sự kiện | Xử lý |
|---------|--------|
| Gate script thiếu `sku` trên `product_variants` | Thêm `sku` unique trong script |
| PowerShell `$PID` vs `$pid` | Đổi tên biến `$concProductId` |
| HTTP kernel + `echo` | `ob_start()` trong script rehearsal |

---

## 9. Điều kiện dừng

- **Không** migrate / backfill / bật gate trên **`webshop`**.
- **Không** commit / push / deploy.
- Staging: đủ schema pricing + submission; sẵn sàng lập **production migration plan** (Phase 10).

**Chờ review** trước production cutover.
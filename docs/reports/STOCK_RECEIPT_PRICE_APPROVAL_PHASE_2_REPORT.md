# Phase 2 — Database: Duyệt giá bán & snapshot phiếu nhập

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phase trước:** [STOCK_RECEIPT_PRICE_APPROVAL_PHASE_1_AUDIT.md](./STOCK_RECEIPT_PRICE_APPROVAL_PHASE_1_AUDIT.md)  
**Phạm vi:** Chỉ DB/migration/model hỗ trợ — **không** Phase 3 (UI nhập kho, cảnh báo, snapshot runtime).

---

## 1. Quyết định đã áp dụng

| # | Quyết định |
|---|------------|
| 1 | Quick create: không bắt buộc ảnh (Phase 3) |
| 2 | Mọi đổi giá sau duyệt → duyệt lại; giá cũ hiệu lực tới khi duyệt giá mới (`pending_list_price` / `pending_discount_amount`) |
| 3 | `products.status` tách khỏi điều kiện bán; thêm `sale_price_status` + scope `Product::sellable()` (wire Phase 4) |
| 4 | Phiếu cũ: **không** điền `sale_price_at_import`; FIFO Phase 5 |

---

## 2. Migration

| File | Mô tả |
|------|--------|
| `laravel/database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` | Cột mới, bảng lịch sử, backfill, rollback |

**Lệnh staging (sau backup, DB ≠ `webshop` live hoặc đủ unlock):**

```bash
cd laravel
php artisan webshop:migration-status
# Backup DB staging (mysqldump / quy trình nội bộ)
php artisan migrate --path=database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php
```

**Rollback:**

```bash
php artisan migrate:rollback --path=database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php
```

---

## 3. Bảng / cột mới

### `products`

| Cột | Kiểu | Ghi chú |
|-----|------|---------|
| `sale_price_status` | varchar(32), default `pending_setup` | `pending_setup` \| `pending_approval` \| `approved` |
| `sale_price_approved_at` | datetime NULL | |
| `sale_price_approved_by` | bigint NULL, FK `admins` (MySQL) | |
| `pending_list_price` | decimal(15,2) NULL | Giá đề xuất chờ duyệt |
| `pending_discount_amount` | decimal(15,2) NULL | |

**Không đổi:** `list_price`, `discount_amount`, `status`, tồn, `cost_price`.

### `product_sale_price_history` (mới)

| Cột | Ý nghĩa |
|-----|---------|
| `product_id`, `event_type` | `proposed`, `approved`, `rejected`, `backfill` |
| `list_price`, `discount_amount` | Giá tại sự kiện |
| `previous_*` | Giá trước khi đổi (duyệt lại sau này) |
| `admin_id`, `note`, `created_at` | Audit |

### `stock_receipt_items` (chuẩn bị Phase 3)

| Cột | Backfill Phase 2 |
|-----|------------------|
| `product_id` | Chỉ map từ `variant_id` (không đoán giá bán) |
| `sale_price_at_import` | **NULL** trên mọi dòng cũ |
| `sale_price_status_at_import` | **NULL** |
| `import_margin_warning` | 0 |
| `warning_confirmed_by` / `warning_confirmed_at` | NULL |

---

## 4. Logic backfill (trong `up()`)

1. **`approved`** — `(list_price - discount_amount) > 0` **và** (`sold_count > 0` **hoặc** có `order_items.product_id`).
   - Ghi `sale_price_approved_at` = now; `approved_by` = NULL (lịch sử không biết admin).
   - 1 dòng `product_sale_price_history` event `backfill`.
2. **`pending_approval`** — giá bán hợp lệ (> 0) nhưng không đủ điều kiện `approved`.
3. **`pending_setup`** — giá không hợp lệ (≤ 0), **không** auto-duyệt giá 0đ.

**Không** sửa `list_price` / `discount_amount`. **Không** backfill giá bán trên phiếu nhập cũ.

---

## 5. Môi trường & staging

### Preflight (cục bộ, 2026-11-27)

| Kiểm tra | Kết quả |
|----------|---------|
| `DB_DATABASE` trong `.env` | `webshop` |
| MySQL `127.0.0.1:3306` | **Từ chối kết nối** (service không chạy) |
| `MigrationSafetyGuard` trên `migrate` | Sẽ **chặn** DB `webshop` nếu thiếu `WEBSHOP_ALLOW_LIVE_MIGRATE` + unlock |

**Kết luận:** Migration **chưa chạy** trên staging/production trong phiên này. Chỉ xác minh qua PHPUnit (SQLite in-memory).

Script đọc-only (khi MySQL bật): `laravel/storage/framework/phase2_db_preflight.php`

### Checklist trước khi chạy trên staging

- [ ] `select database()` = DB staging (không phải `webshop` live, hoặc có unlock có chủ đích).
- [ ] Backup logic full + thử restore.
- [ ] Ghi `COUNT(*)` products, variants, receipt_items, order_items **trước**.
- [ ] Chạy migration `--path` một file.
- [ ] Đối chiếu tổng `list_price`, `stock`, `cost_price` trước/sau (query sum).

---

## 6. File code đã thêm / sửa

| File |
|------|
| `database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` |
| `app/Support/Catalog/ProductSalePriceStatus.php` |
| `app/Models/ProductSalePriceHistory.php` |
| `app/Models/Product.php` — cast, `salePriceApproved()`, `scopeSellable()` (chưa dùng storefront) |
| `app/Models/StockReceiptItem.php` — doc/cast cột snapshot |
| `tests/Unit/Catalog/ProductSalePriceApprovalMigrationTest.php` |
| `tests/Unit/Catalog/ProductSalePriceStatusTest.php` |

---

## 7. Backfill counts (staging / production)

| Trạng thái sau migration | Số lượng |
|--------------------------|----------|
| `approved` | *Chưa đo — chờ chạy migration trên staging* |
| `pending_approval` | *Chưa đo* |
| `pending_setup` | *Chưa đo* |
| `product_sale_price_history` (backfill) | = số `approved` |

**Trên fixture PHPUnit (3 SP mẫu):** 1 approved, 1 pending_approval, 1 pending_setup; 1 history backfill; receipt line `product_id` = 1, `sale_price_at_import` = NULL.

---

## 8. Kiểm thử PHPUnit

```bash
cd laravel
php artisan test --filter=ProductSalePrice
```

| Test | Kết quả |
|------|---------|
| `ProductSalePriceApprovalMigrationTest` | ✓ backfill không đổi giá/tồn/cost; ✓ rollback |
| `ProductSalePriceStatusTest` | ✓ `scopeSellable()` |

**Tổng:** 3 passed, 31 assertions (SQLite, 2026-11-27).

### Rollback test

- `down()` xóa bảng `product_sale_price_history`, drop cột products & stock_receipt_items.
- SQLite: drop index trước cột; FK `admins` chỉ tạo trên **MySQL** để rollback sqlite ổn định.

---

## 9. Xác nhận yêu cầu Phase 2

| Yêu cầu | Trạng thái |
|---------|------------|
| Không ghi đè giá bán | ✓ |
| Không đổi tồn / cost | ✓ (test) |
| Không xóa dữ liệu cũ | ✓ |
| Giá 0 không auto-duyệt | ✓ backfill |
| Phiếu cũ không snapshot giá bán | ✓ NULL |
| Migration rollback | ✓ (sqlite test) |
| Không Phase 3 | ✓ |

---

## 10. Vấn đề còn tồn tại

1. **Chưa migrate staging** — MySQL local down; guard chặn `webshop` mặc định.
2. **Storefront chưa chặn** — `scopeSellable()` có nhưng chưa gắn `ProductController` / cart (Phase 4).
3. **Duyệt giá / đề xuất giá** — chưa có UI/API (Phase 4).
4. **`v2-baseline.sql`** — chưa cập nhật file dump; chỉ migration incremental (cập nhật baseline khi cutover staging xong).
5. **Sản phẩm giá hợp lệ, chưa từng bán** → `pending_approval` — sau Phase 4 cần Mod/Admin duyệt hàng loạt hoặc workflow rõ trên staging.

---

## 11. Đề xuất Phase 3

1. Popup «+ Thêm sản phẩm» trên phiếu nhập (placeholder ảnh, không giá bắt buộc, `sale_price_status = pending_setup`, `status` có thể `active`).
2. Khi **xác nhận nhập kho**: ghi `sale_price_at_import`, `sale_price_status_at_import` từ SP tại thời điểm nhập (NULL nếu chưa duyệt).
3. Modal cảnh báo nhập > giá bán (chỉ SP `approved`) + lưu `import_margin_warning`, `warning_confirmed_*`.
4. API validate server-side; không đổi `list_price` khi nhập.

---

*Phase 2 hoàn thành ở mức code + test cục bộ. Bước vận hành: backup staging → migrate → ghi số liệu backfill vào mục 7 của báo cáo này.*
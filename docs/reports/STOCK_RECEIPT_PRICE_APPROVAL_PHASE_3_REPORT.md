# Phase 3 — Tạo SP nhanh, cảnh báo giá nhập & snapshot phiếu nhập

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phase trước:** [STOCK_RECEIPT_PRICE_APPROVAL_PHASE_2_REPORT.md](./STOCK_RECEIPT_PRICE_APPROVAL_PHASE_2_REPORT.md)  
**Phạm vi:** Admin nhập kho — UI + logic runtime. **Không** migrate staging/production, **không** Phase 4/5.

---

## 1. Nghiệp vụ hoàn thành

| # | Yêu cầu | Trạng thái |
|---|---------|------------|
| 1 | Nút «+ Thêm sản phẩm mới» + modal (danh mục, SKU, size/màu, brand tùy chọn) | ✓ |
| 2 | Không bắt buộc ảnh/giá bán; placeholder SVG; `sale_price_status = pending_setup` | ✓ |
| 3 | Sau tạo → JSON biến thể; JS tự thêm dòng phiếu hiện tại | ✓ |
| 4 | Cảnh báo khi giá nhập > giá bán **đã duyệt**; modal + preview API | ✓ |
| 5 | Server `assertConfirmationsOrFail` + `enrichSnapshotMetadata` (không tin chỉ JS) | ✓ |
| 6 | Snapshot `sale_price_at_import` NULL nếu chưa duyệt / không approved | ✓ |
| 7 | Ghi `import_margin_warning`, `warning_confirmed_by/at`; **không** đổi `list_price` | ✓ |
| 8 | Cùng transaction: `StockReceiptService::store` → `insertLines` + `InventoryService::receiveStock` | ✓ |
| 9 | Xác nhận cảnh báo kèm `margin_confirm_basis[variant_id]` — từ chối nếu giá bán đổi sau modal | ✓ |
| 10 | Dòng phiếu cũ (Phase 2): không backfill/sửa snapshot | ✓ (giữ nguyên migration) |

---

## 2. File thay đổi (chính)

### Backend

| File | Mô tả |
|------|--------|
| `app/Services/StockReceipt/StockReceiptQuickProductService.php` | Tạo SP + biến thể tối thiểu, placeholder ảnh |
| `app/Services/StockReceipt/StockReceiptMarginValidator.php` | Cảnh báo, snapshot, kiểm tra xác nhận + basis giá bán |
| `app/Services/StockReceiptService.php` | `previewMarginWarnings`, snapshot trong `store`/`confirm` |
| `app/Http/Controllers/Admin/StockReceiptController.php` | `quick_product`, `preview_margin`, truyền `margin_confirm_basis` |
| `app/Http/Requests/Admin/StoreReceiptRequest.php` | `margin_confirm`, `margin_confirm_basis` |
| `app/Models/Product.php` | `sale_price_status` trong `$fillable` (quick create) |

### UI

| File | Mô tả |
|------|--------|
| `resources/views/admin/receipts/form.blade.php` | Modal quick product + margin warning; URL STOCK_RECEIPT_FORM |
| `assets/admin/js/stock-receipt-form.js` | Preview margin trước submit; quick product fetch; basis hidden fields |
| `assets/admin/css/stock-receipt-form.css` | Style modal / cảnh báo |
| `laravel/public/assets/admin/js/stock-receipt-form.js` | Bản deploy (đồng bộ với `assets/`) |
| `form.blade.php` cache bust `stock-receipt-form.js?v=7` | |

### Kiểm thử

| File | Mô tả |
|------|--------|
| `tests/Feature/Admin/StockReceiptPhase3Test.php` | 9 kịch bản Phase 3 (SQLite + migration Phase 2 in-memory) |

---

## 3. API admin (POST, cần `admin.auth` + quyền `stock.receipt`)

| Endpoint | Mục đích |
|----------|----------|
| `POST /admin/stock-receipts/quick_product` | Tạo SP nhanh → `{ ok, variant }` |
| `POST /admin/stock-receipts/preview_margin` | `{ ok, warnings[] }` trước submit phiếu |
| `POST /admin/stock-receipts/add` | Tạo & xác nhận phiếu (như cũ) + `margin_confirm[]`, `margin_confirm_basis[id]` |

---

## 4. Kiểm thử PHPUnit

```bash
cd laravel
php artisan test --filter=StockReceiptPhase3Test
php artisan test --filter=ProductSalePrice
```

### `StockReceiptPhase3Test` (SQLite)

| # | Test | Ý nghĩa spec |
|---|------|----------------|
| 1 | `quick product without sale price and receipt snapshot` | SP không giá + snapshot NULL |
| 2 | `margin warning requires confirmation` | Nhập > bán; fail / ok khi confirm + basis |
| 3 | `snapshot not updated when sale price changes later` | Lịch sử phiếu không đổi khi sửa giá SP |
| 4 | `stale margin confirmation rejected if price drops` | Giá bán đổi sau modal → fail |
| 5 | `pending approval sale price not used in snapshot` | Không lấy giá chưa duyệt |
| 6 | `import equal to sale no warning` | Giá bằng → không cảnh báo |
| 7 | `import below sale no warning` | Giá thấp hơn |
| 8 | `multiple variants in one receipt` | Nhiều biến thể, cảnh báo từng dòng |
| 9 | `quick product auto select field shape` | Payload JSON cho picker |

**Kết quả (2026-11-27):** 9 passed, Phase 2 tests 3 passed.

### Chưa có test tự động (ghi nhận)

| # | Spec | Lý do |
|---|------|--------|
| 12 | Rollback khi snapshot thất bại | Cần mock/hook `insertLines` hoặc MySQL; chưa làm trên SQLite |
| — | E2E modal / validation giữ form | Chưa browser test |

---

## 5. Giới hạn & xác minh môi trường

| Hạng mục | Ghi chú |
|----------|---------|
| **MySQL / staging** | Migration Phase 2 **chưa** chạy trên staging/production (theo yêu cầu). Snapshot runtime giả định cột đã có sau migrate. |
| **Preflight** | `laravel/storage/framework/phase2_db_preflight.php` (từ Phase 2) vẫn dùng trước migrate thật. |
| **Storefront** | Không đổi; `Product::sellable()` chưa gắn (Phase 4). |
| **FIFO** | Không triển khai (Phase 5). |

---

## 6. Lỗi / rủi ro còn tồn tại

1. **Chưa migrate DB thật** — trên DB chưa có cột snapshot, `insertLines` bỏ qua snapshot (detection `Schema::hasColumn`) nhưng cảnh báo vẫn chặn submit nếu logic margin chạy.
2. **`margin_confirm_basis` tùy chọn** — nếu client cũ không gửi basis, server chỉ so giá tại thời điểm submit (vẫn an toàn, không bypass cảnh báo).
3. **Ảnh placeholder** — ghi file vào thư mục upload sản phẩm; cần quyền ghi `storage`/`upload` trên server.
4. **Rollback snapshot trong test** — chưa có; nên bổ sung test tích hợp MySQL sau migrate staging.

---

## 7. Đề xuất Phase 4

1. **Workflow duyệt giá bán** — UI admin: đề xuất / duyệt / từ chối; ghi `product_sale_price_history`.
2. **Storefront `sellable()`** — chặn thêm giỏ / hiển thị «chờ thiết lập giá» cho `pending_setup` / `pending_approval`.
3. **Migrate staging** — backup → chạy migration Phase 2 → smoke test phiếu nhập Phase 3 trên dữ liệu thật.
4. **Báo cáo lợi nhuận** — dùng `sale_price_at_import` + `unit_cost` trên phiếu mới (không vẽ lại phiếu cũ).

---

*Phase 3 hoàn thành ở mức code + PHPUnit (SQLite). Vận hành tiếp: migrate staging có kiểm soát, QA tay modal nhập kho, rồi Phase 4.*
# Báo cáo — Lịch sử giá vốn biến thể (Product Variant Cost Price History)

**Ngày:** 2026-11-28  
**Phạm vi:** `D:\webshop\laravel` (admin sản phẩm, migration, API JSON, kiểm thử)

## Tóm tắt

Triển khai bảng lịch sử append-only, ghi khi cập nhật `cost_price` biến thể trên form sản phẩm (cùng transaction), icon ⓘ + modal trên bảng biến thể, endpoint `GET admin/products/variant-cost-history/{id}` (quyền `product.manage`).

**Kết luận: PASS WITH WARNINGS**

## Thành phần đã giao

| Hạng mục | Chi tiết |
|----------|----------|
| Migration | `2026_11_28_140000_create_product_variant_cost_price_history.php` — idempotent `hasTable`; FK `product_variants`, `admins` |
| Model | `ProductVariantCostPriceHistory` |
| Service | `VariantCostPriceHistoryService` — append, list, variant IDs có lịch sử, so sánh giá |
| Ghi lịch sử | `ProductAdminService::saveVariantEdits()` — chỉ khi `cost_price` đổi; trong `DB::transaction` của `update()` |
| UI | `form.blade.php` — icon cạnh SKU, tooltip, modal Bootstrap, fetch JSON không điều hướng |
| API | `ProductController::variantCostHistory` — JSON, newest first, highlight giá hiện tại |
| Tests | `tests/Feature/Catalog/ProductVariantCostPriceHistoryTest.php` — 9 kịch bản spec |

## Ma trận kiểm thử (spec §5)

| # | Kịch bản | Kết quả |
|---|----------|---------|
| 1 | Tạo SP mới không lịch sử | Covered — biến thể seed không có bản ghi history |
| 2 | 300k → 320k một bản ghi | `test_cost_change_from_300k_to_320k_creates_one_row` |
| 3 | Lưu không đổi giá | `test_save_without_cost_change_does_not_append_history` |
| 4 | Nhiều lần đổi, thứ tự mới nhất trước | `test_multiple_cost_changes_preserve_newest_first_order` |
| 5 | Không lịch sử → không icon | `test_variant_without_history_not_in_icon_id_list` |
| 6 | Có lịch sử → có icon | `test_edit_form_shows_history_icon_only_for_variants_with_history` |
| 7 | Icon → đúng lịch sử biến thể | `test_variant_cost_history_json_lists_correct_variant` |
| 8 | Trái quyền | `test_role_user_cannot_access_variant_cost_history_endpoint` (middleware) |
| 9 | FIFO lô cũ không đổi | `test_fifo_layer_unit_cost_unchanged_when_variant_default_cost_changes` (skip nếu thiếu bảng) |

**Chạy test:** cần `WEBSHOP_TEST_DATABASE` (không phải `webshop`). Migration history chỉ được áp dụng trong `setUp()` test nếu bảng chưa tồn tại.

## Ràng buộc an toàn (spec §6)

| Ràng buộc | Tuân thủ |
|-----------|----------|
| Không sửa FIFO / checkout / hoàn hàng | Không đụng `FifoInventoryService`, checkout |
| Không đổi giá bán | Chỉ `cost_price` biến thể + history |
| Không xóa dữ liệu | Append-only |
| Không migrate `webshop` prod | **Không chạy** `php artisan migrate` trên DB live trong phiên này |
| Không commit/push/deploy | **Không thực hiện** |

## Cảnh báo (WARNINGS)

1. **Migration chưa trên DB production `webshop`:** Icon và API hoạt động khi `Schema::hasTable('product_variant_cost_price_history')`; trước migrate, không ghi lịch sử và không hiện icon (`tableReady() === false`).
2. **Phiếu nhập kho:** Giá vốn tại receipt không bị thay đổi bởi tính năng này; đảm bảo quy trình vận hành vẫn cấm sửa cost tại phiếu nhập (ngoài phạm vi code diff lần này).
3. **Kiểm thử FIFO (#9):** Phụ thuộc bảng `inventory_cost_layers` trên DB test; nếu thiếu → skipped, cần chạy lại sau khi test DB có schema FIFO.

## Hướng triển khai production (khi được duyệt)

1. Backup DB `webshop`.
2. Chạy migration `2026_11_28_140000_create_product_variant_cost_price_history.php` trên staging → xác nhận → production.
3. Smoke: sửa giá vốn một biến thể, xác nhận icon + modal; xác nhận lô FIFO cũ không đổi `unit_cost`.

## FILES CHÍNH

- `laravel/database/migrations/2026_11_28_140000_create_product_variant_cost_price_history.php`
- `laravel/app/Services/Catalog/VariantCostPriceHistoryService.php`
- `laravel/app/Services/ProductAdminService.php` (saveVariantEdits)
- `laravel/app/Http/Controllers/Admin/ProductController.php`
- `laravel/resources/views/admin/products/form.blade.php`
- `laravel/tests/Feature/Catalog/ProductVariantCostPriceHistoryTest.php`
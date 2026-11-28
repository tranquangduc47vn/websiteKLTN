# Báo cáo — Unified Product & Variant Pricing

**Ngày:** 2026-11-28  
**Project:** `D:\webshop\laravel`  
**Kết luận:** **PASS WITH WARNINGS**  
**PHPUnit (đã chạy):** `UnifiedProductPricingTest` 7/7 OK; `UnifiedProductPricingCartTest` 2/2 OK; `ProductVariantCostPriceHistoryTest` 8 OK + 1 skipped.

---

## Phase 1 — Audit hiện trạng

### Schema

| Thực thể | Trước triển khai | Ghi chú |
|----------|------------------|---------|
| `products` | `list_price`, `discount_amount` | Giảm giá lưu **số tiền**, admin nhập **%** → quy đổi khi lưu |
| `products` | `sale_price_status`, duyệt giá | Gate storefront `isSellable()` |
| `product_variants` | `cost_price`, **không có** cột giá bán | Form cũ hiển thị «Giá» nhưng không lưu được |

### Nơi tính giá (trước khi thống nhất)

| Khu vực | Công thức cũ |
|---------|----------------|
| `Product::finalPrice()` | `list_price - discount_amount` (cấp SP, không biến thể) |
| `CartSessionService::unitPrice()` | Gọi `finalPrice()` — bỏ qua biến thể |
| Storefront listing / card | `price - discount` alias từ `list_price` / `discount_amount` |
| PDP `view.blade.php` | Blade + JS: cùng công thức SP, **không đổi giá khi đổi màu/size** |
| `CheckoutService` | `unit_price` từ giỏ đã sanitize — đúng nếu giỏ đúng |
| Voucher | Trên subtotal giỏ — không đụng trong diff này |
| `order_items.unit_price` | Snapshot lúc đặt — không tính lại |

### Rủi ro đã xác định

- Nhiều công thức trùng ý nhưng không có service chung.
- Thiếu cột `sale_price` biến thể → không thể áp dụng spec giá riêng.
- Danh mục lọc/sắp xếp theo `(list_price - discount_amount)` **không** phản ánh giá riêng biến thể thấp/cao hơn.

---

## Phase 2–3 — Quy tắc & nguồn tính giá

**Service:** `App\Services\Catalog\UnifiedProductPricingService`

```
base_price = variant.sale_price > 0 ? variant.sale_price : product.list_price
discount_% = min(100, discount_amount / list_price × 100)   // list_price > 0
final_price = round(base_price × (1 - discount_% / 100), 2)   // ≥ 0
```

- `Product::finalPrice()` → gọi service (biến thể `null`, tương đương trước đây khi mọi `sale_price = 0`).
- `CartSessionService::unitPrice($product, $variant)` → service theo biến thể đang chọn.
- PDP: `variantStockMap` gắn `base_list_price`, `final_unit_price`, `discount_percent`, `has_discount`; JS chỉ **hiển thị**.

**Migration (chưa chạy trên `webshop`):**  
`2026_11_28_160000_add_sale_price_to_product_variants.php` — cột `sale_price` DEFAULT 0.  
Code dùng `Schema::hasColumn` / `variantSaleColumnReady()`: pre-migrate coi mọi biến thể như giá chung.

---

## Phase 4 — Admin UI

- Nhãn **Giá bán chung** + ghi chú % áp dụng mọi biến thể.
- Bảng biến thể: cột **Giá bán riêng** (`sale_price`, 0 = chung) + **Giá vốn** (không đổi lịch sử giá vốn).
- `ProductAdminService::saveVariantEdits()` lưu `sale_price` khi có cột.

---

## Phase 5–6 — Storefront, giỏ, đơn, voucher

| Luồng | Trạng thái |
|-------|------------|
| PDP chọn biến thể | Cập nhật giá từ map backend |
| Giỏ thêm / sanitize / đổi option | Giá theo biến thể + % SP |
| Checkout | Vẫn lấy giá từ giỏ đã sanitize — không tin client |
| Order item | Snapshot `unit_price` giữ nguyên |
| Voucher | Không đổi logic |
| FIFO / cost / cost history | Không đổi |

---

## File đã chỉnh sửa

- `app/Services/Catalog/UnifiedProductPricingService.php` (mới)
- `database/migrations/2026_11_28_160000_add_sale_price_to_product_variants.php` (mới)
- `app/Models/Product.php`, `ProductVariant.php`
- `app/Services/ProductAdminService.php`, `CartSessionService.php`
- `app/Http/Controllers/Storefront/ProductController.php`
- `resources/views/admin/products/form.blade.php`
- `resources/views/site/product/view.blade.php`
- `tests/Unit/Catalog/UnifiedProductPricingTest.php` (mới)
- `tests/Feature/Catalog/UnifiedProductPricingCartTest.php` (mới)

---

## PHPUnit

| Suite | Mục đích |
|-------|----------|
| `UnifiedProductPricingTest` | Các case 1–6, 7 (công thức thuần) |
| `UnifiedProductPricingCartTest` | Giỏ 280k / sanitize 320k (case 2–3, 9) |
| `ProductVariantCostPriceHistoryTest` | Regression lịch sử giá vốn (không đổi) |

Chạy (cần `WEBSHOP_TEST_DATABASE`, **không** `webshop`):

```bash
cd laravel
php vendor/bin/phpunit tests/Unit/Catalog/UnifiedProductPricingTest.php
php vendor/bin/phpunit tests/Feature/Catalog/UnifiedProductPricingCartTest.php
php vendor/bin/phpunit tests/Feature/Catalog/ProductVariantCostPriceHistoryTest.php
```

---

## Ma trận spec §7 (tóm tắt)

| # | Kịch bản | Covered |
|---|----------|---------|
| 1–4, 6–7 | Công thức cơ sở / % | Unit tests |
| 5 | 100% → 0 | Unit test |
| 8 | Đổi biến thể PDP | Map + JS |
| 9 | Giỏ / checkout | Feature cart tests |
| 10 | Đơn cũ | Không đổi order_items |
| 11–12 | FIFO, cost history | Không đổi code path |
| 13 | Voucher trùng | Không đổi voucher |

---

## WARNINGS

1. **Migration `sale_price` chưa trên DB live** — giá riêng biến thể chỉ hoạt động sau migrate có kế hoạch; hiện hành vi = giá chung + %.
2. **Listing / filter / sort giá** vẫn theo `list_price - discount_amount` cấp sản phẩm, không min/max theo biến thể.
3. **Duyệt giá bán** (`ProductSalePriceService`) vẫn chỉ quản `list_price` SP; giá riêng biến thể chỉnh trực tiếp form SP (ngoài luồng pending — có thể cần policy sau).
4. **Case 7 NULL `sale_price`:** với cột `NOT NULL DEFAULT 0`, NULL coi như 0 / kế thừa chung.

---

## Triển khai DB (khi duyệt)

1. Backup `webshop`.
2. Chạy migration `2026_11_28_160000_add_sale_price_to_product_variants.php` trên staging.
3. Smoke: SP có % giảm, biến thể giá riêng 350k → PDP & giỏ 280k (với % 20%).

**Không** chạy migrate trên `webshop` trong phiên này. **Không** commit/push/deploy.
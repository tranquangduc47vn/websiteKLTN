# Phase 4 — Định giá, duyệt giá, công khai & khóa quyền Mod trên catalog cũ

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** Phase 1–3 reports; migrations `2026_11_28_180000`, `2026_11_27_100000`, `2026_11_28_140000`, `2026_11_28_160000`  
**Ngày:** 2026-11-28  
**Phạm vi:** Code + test SQLite `:memory:`; **không** migrate/backfill/ghi `webshop`, **không** bật `PRODUCT_SUBMISSION_GATE_ENABLED` production, **không** commit.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Luồng `approved` → định giá → duyệt giá (`ProductSalePriceService`) → `publish` → `published`; Mod bị chặn giá/catalog write ở route + FormRequest + controller; UI định giá; lịch sử giá vốn append-only | DB production **chưa** có schema Phase 2 → menu workflow vẫn báo “chưa sẵn sàng”; một số security case (13 concurrent admin, 11 reject-price + publish) chỉ kiểm tra logic, chưa test HTTP riêng; regression FIFO/Order full suite chưa chạy hết trong phiên này |

---

## 1. Permission

| Permission | Ai được | Áp dụng |
|------------|---------|---------|
| `product.submit` | Admin + Mod | Đề xuất SP (Phase 3) |
| `product.review` | Admin | Duyệt nội dung |
| **`product.price`** | **Admin** | Định giá, duyệt/từ chối giá (pricing UI + `approve-price` catalog) |
| **`product.publish`** | **Admin** | POST công khai |
| **`product.catalog_write`** | **Admin** | `/admin/products` create/edit/store/update (form có giá) |
| `product.manage` | Admin + Mod (giữ) | Xem danh sách catalog, tồn kho, v.v. — **không** ghi giá |

Định nghĩa: `App\Support\Admin\AdminPermission`.

---

## 2. Route & controller

**Pricing** (đăng ký **trước** catch-all `{id}` submission):

| Route (`admin.*`) | Middleware | Action |
|-------------------|------------|--------|
| `product-submissions.pricing.index` | `product.price` | Danh sách tab định giá |
| `product-submissions.pricing.show` | `product.price` | Form định giá |
| `product-submissions.pricing.save` | `product.price` | Lưu giá |
| `product-submissions.pricing.approve-price` | `product.price` | Duyệt giá |
| `product-submissions.pricing.reject-price` | `product.price` | Từ chối giá |
| `product-submissions.pricing.publish` | **`product.publish`** | Công khai |

Controller: `ProductSubmissionPricingController`.

**Catalog cũ:** `ProductController` — `create`/`store`/`editFlow` kiểm tra `product.catalog_write`; `approvePrice`/`rejectPrice` dùng `product.price` (thay `isStaff`).

---

## 3. UI định giá

- `resources/views/admin/product-submissions/pricing-index.blade.php` — ảnh, tên, danh mục, người đề xuất, thời gian duyệt nội dung, trạng thái duyệt giá, số biến thể, tab: chờ định giá / chờ duyệt giá / sẵn công khai.
- `pricing-show.blade.php` — giá chung + % giảm; bảng biến thể (SKU, màu, size, giá nhập, giá riêng, giá thực tế + nguồn Chung/Riêng qua `UnifiedProductPricingService::quote`); nút lưu, duyệt/từ chối giá, công khai khi đủ điều kiện.
- Sidebar: **Định giá & công khai** (`product.price`).
- `admin/products/index`: Mod thấy nút **Đề xuất sản phẩm** thay **Thêm sản phẩm**.

---

## 4. Quy tắc giá chung & biến thể

- Không đổi `UnifiedProductPricingService`.
- `ProductAdminService::applyPricingOnly()` — transaction: `saveVariantEdits` (cost + optional `sale_price`) → `ProductSalePriceService::applyAdminPriceInput()`.
- Giá riêng biến thể > 0: dùng riêng; 0/NULL: kế thừa giá chung; giảm giá % sản phẩm áp dụng một lần.

**Validation:** `PricingSubmissionProductRequest` — chỉ Admin; `price_value` min 1; strip `submission_status`, `sale_price_status`, metadata.

---

## 5. Lịch sử giá vốn

- Bảng `product_variant_cost_price_history` (migration `2026_11_28_140000`).
- Ghi khi `cost_price` thật sự đổi (`VariantCostPriceHistoryService::append` trong `saveVariantEdits`); không ghi nếu không đổi; append-only.
- Không sửa FIFO/layers cũ; không backfill giả.

---

## 6. Workflow duyệt giá

- Tái sử dụng `ProductSalePriceService` (đề xuất → `pending_approval` → approve/reject).
- Lưu định giá **không** tự công khai; **không** gộp `submission_status` với `sale_price_status`.

---

## 7. Điều kiện công khai

`ProductSubmissionService::publish()` / `publishBlockers()`:

1. `submission_status === approved`
2. Ảnh đại diện, biến thể active
3. Mỗi biến thể: `cost_price > 0`
4. `sale_price_status === approved` (khi cột tồn tại)
5. `isSellable()` / giá hợp lệ
6. Transaction + optimistic `WHERE submission_status = approved` → `published` + history `EVENT_PUBLISHED`

Mod **không** gọi publish (middleware + controller).

---

## 8. Khóa Mod tại `/admin/products`

| Lớp | Hành vi |
|-----|---------|
| Route | Catalog add/edit vẫn mở Mod list; POST create/update qua `StoreProductRequest`/`UpdateProductRequest` → **403** nếu không `catalog_write` |
| Controller | Redirect Mod khỏi add/edit POST với hướng dẫn dùng đề xuất |
| Request | `authorize()` → `product.catalog_write` |

Mod vẫn dùng các chức năng khác trong phạm vi `product.manage` / `product.submit`.

---

## 9. Security test (yêu cầu 1–15)

| # | Mô tả | Kết quả |
|---|--------|---------|
| 1–2 | Mod POST sale/cost qua catalog | **403** `StoreProductRequest` |
| 3 | Mod duyệt giá catalog | Redirect + fail message |
| 4 | Mod publish | Redirect `admin.home` |
| 5 | Mod sửa SP người khác | Phase 3 |
| 6–8 | Mass assignment status/price fields | Strip ở Submission/Pricing requests |
| 9 | Admin pricing SP chưa duyệt nội dung | Redirect |
| 10 | Publish chưa duyệt giá | `publishBlockers` / fail |
| 11 | Publish khi giá bị từ chối | Chặn qua `sale_price_status` (logic) |
| 12 | Giá không hợp lệ | `applyPricingOnly` từ chối |
| 13 | Hai Admin cùng lúc | **Chưa** test HTTP riêng (publish có lock status) |
| 14 | Lịch sử vốn không trùng | **Pass** Phase 4 test |
| 15 | Rollback định giá | **Pass** (cost không đổi khi price invalid) |

File: `tests/Feature/Catalog/ProductSubmissionPhase4Test.php` (7 tests).

---

## 10. Regression test

Đã chạy trong phiên (SQLite):

| Suite | Kết quả |
|-------|---------|
| `ProductSubmissionPhase2Test` | 10/10 |
| `ProductSubmissionPhase3Test` | 8/8 |
| `ProductSubmissionPhase4Test` | 7/7 |
| `UnifiedProductPricingCartTest` | 2/2 |
| `VariantOverrideCheckoutRegressionTest` | 8/8 |

**Chưa chạy** trong phiên: `CartTest`, `OrderTest`, FIFO/inventory đầy đủ, toàn bộ admin permission tests — khuyến nghị trước staging.

**Database test:** PHPUnit mặc định `:memory:`; **không** ghi `webshop`.

---

## 11. Ảnh hưởng sản phẩm cũ

- Không chạy migration/backfill production.
- `PRODUCT_SUBMISSION_GATE_ENABLED=false` — gate không ẩn legacy.
- Backfill Phase 2 (chỉ khi migrate trên staging) vẫn `published` cho SP đang kinh doanh; Phase 4 không đổi backfill.
- `isSellable()` không đổi khi gate tắt.

---

## 12. File đã sửa / thêm (Phase 4 chính)

**Mới / mở rộng workflow (cả Phase 3–4 nếu chưa commit):**

- `app/Http/Controllers/Admin/ProductSubmissionPricingController.php`
- `app/Http/Requests/Admin/PricingSubmissionProductRequest.php`
- `app/Services/Catalog/ProductSubmissionService.php` — `listForPricing`, `publishBlockers`, `publish`
- `app/Services/ProductAdminService.php` — `applyPricingOnly`
- `app/Support/Admin/AdminPermission.php`
- `resources/views/admin/product-submissions/pricing-*.blade.php`
- `resources/views/admin/products/index.blade.php`
- `resources/views/layouts/admin/sidebar.blade.php`
- `app/Http/Controllers/Admin/ProductController.php`
- `app/Http/Requests/Admin/StoreProductRequest.php`
- `routes/web.php`
- `tests/Feature/Catalog/ProductSubmissionPhase4Test.php`

---

## 13. Chưa hoàn tất / Phase 5+

- Staging: chạy migrations + backfill + QA end-to-end trên MySQL test `webshop_variant_checkout_e2e_test`.
- Bật gate có kiểm soát trên staging (không production).
- Test concurrent admin định giá/publish (HTTP).
- Hoàn thiện copy UX (lý do từ chối giá trên pricing-show).
- Tách hoàn toàn Mod khỏi mọi POST giá lẻ trên catalog nếu còn route legacy ẩn.

---

## 14. Rủi ro & cảnh báo

| Rủi ro | Mức |
|--------|-----|
| Production thiếu cột → workflow UI tắt; catalog cũ vẫn hoạt động | Trung bình (đã có guard `workflowReady`) |
| Mod vẫn thấy catalog — chỉ bị chặn ghi giá | Thấp — đúng yêu cầu giữ `product.manage` |
| Publish yêu cầu `cost_price > 0` — SP mới phải nhập vốn trước khi công khai | Thấp (nghiệp vụ) |
| Thay giá sau `published` vẫn qua `ProductSalePriceService` (chờ duyệt lại) | Thấp — không bypass duyệt giá |

---

**Kết luận:** Phase 4 đáp ứng luồng nội dung đã duyệt → định giá → duyệt giá → công khai, hardening Mod trên catalog, tích hợp lịch sử giá vốn và test cốt lõi. Triển khai production chờ migrate có kế hoạch và QA regression mở rộng.
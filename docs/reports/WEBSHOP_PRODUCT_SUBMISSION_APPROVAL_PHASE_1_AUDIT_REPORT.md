# Phase 1 — Audit: Quy trình tạo sản phẩm, duyệt thông tin & định giá

**Dự án:** `D:\webshop\laravel`  
**Database đã đọc (read-only):** `webshop` (13 sản phẩm, tất cả `status=active`)  
**Ngày báo cáo:** 2026-11-28  
**Phạm vi:** Chỉ đọc mã + schema; **không** migration, **không** INSERT/UPDATE/DELETE, **không** commit.

---

## Verdict

**PASS WITH WARNINGS**

| Mức | Lý do |
|-----|--------|
| Có thể lập kế hoạch Phase 2+ | Kiến trúc sản phẩm/biến thể/giá/tồn đã rõ; một phần workflow **duyệt giá bán** đã có trong mã nguồn. |
| Cảnh báo | **Chưa có** luồng “nhân viên tạo SP → admin duyệt nội dung → admin định giá → công khai” như mô hình mục tiêu; **không có** UI storefront/user tạo sản phẩm; **production DB chưa có** cột `sale_price_status` (mã đã sẵn migration backfill). |
| Rủi ro triển khai | Cần tách rõ **Mod** (có `product.manage`) với **warehouse `ROLE_USER`** và với **khách `users`**; tránh lẫn `products.status` (kinh doanh) với trạng thái duyệt nội dung. |

---

## 1. Tổng quan kiến trúc sản phẩm hiện tại

### 1.1 Luồng dữ liệu chính

```mermaid
flowchart LR
  subgraph admin [Admin panel]
    PC[Admin\ProductController]
    PAS[ProductAdminService]
    PSS[ProductSalePriceService]
    PC --> PAS
    PAS --> PSS
  end
  subgraph db [MySQL webshop]
    P[products]
    PV[product_variants]
    PI[product_images]
    P --> PV
    P --> PI
  end
  subgraph storefront [Storefront]
    SPC[Storefront\ProductController]
    UPS[UnifiedProductPricingService]
    Cart[CartSessionService]
    SPC --> P
    Cart --> UPS --> P
    Cart --> PV
  end
  PAS --> P
  PAS --> PV
  PAS --> PI
```

- **Tạo/sửa sản phẩm:** chỉ qua admin (`routes/web.php` → `admin.permission:product.manage` → `Admin\ProductController`).
- **Giá bán:** `products.list_price`, `products.discount_amount`; biến thể có thể có `product_variants.sale_price` (đã có trên DB production).
- **Giá vốn:** `product_variants.cost_price`; cập nhật qua form admin (`ProductAdminService::saveVariantEdits`) hoặc qua nhập kho/FIFO (không đổi trong Phase 1).
- **Ảnh:** bảng `product_images` (`product_id`, `variant_id` nullable, `is_primary`, `sort_order`); upload qua `ProductImageStore`.
- **Màu/size:** không cột trên `products`; suy ra từ tập `color_name` / `size_name` trên `product_variants` + master `colors` / `sizes` trong admin form.

### 1.2 Trạng thái “được bán” trên web

| Lớp | Cơ chế | File |
|-----|--------|------|
| Danh sách / tìm kiếm / home | `Product::active()->inStock()->sellable()` | `app/Http/Controllers/Storefront/ProductController.php` |
| Chi tiết SP | `find($id)` rồi `isSellable()` + `totalStock() > 0` | `ProductController::view()` |
| Giỏ hàng | `CartSessionService` + `Product::isSellable()` | `tests/Feature/Storefront/ProductSellableGateTest.php` |

`Product::scopeSellable()` / `isSellable()` (`app/Models/Product.php`):

- Nếu **không** có cột `sale_price_status`: bán khi `active` và `(list_price - discount_amount) > 0`.
- Nếu **có** cột: cần `sale_price_status = approved` và giá sau giảm > 0.

**Xác minh production (read-only):** DB `webshop` **chưa có** `sale_price_status`, `pending_*`, `product_sale_price_history`, `product_variant_cost_price_history`. Cổng bán hiện tại trên production đang theo nhánh **legacy** (chỉ giá > 0), không theo workflow duyệt giá trong repo.

---

## 2. Luồng tạo và chỉnh sửa sản phẩm hiện tại

### 2.1 Form admin đầy đủ

| Bước | Hành vi | Tham chiếu |
|------|---------|------------|
| GET add | Form: tên, danh mục, **giá bắt buộc**, ảnh bắt buộc, màu/size, mô tả | `resources/views/admin/products/form.blade.php`, `StoreProductRequest` |
| POST add | `ProductAdminService::create()` → `status=active`, variants `stock=0`, `applyAdminPriceInput()` | `app/Services/ProductAdminService.php` |
| POST edit | Cập nhật metadata + `syncVariants` + `saveVariantEdits` (sale_price, cost_price, status biến thể) + giá | `ProductAdminService::update()` |
| Duyệt giá | POST `admin/products/approve-price/{id}` / `reject-price/{id}` (chỉ khi cột workflow tồn tại) | `Admin\ProductController`, `ProductSalePriceService` |

**Tạo mới:** `StoreProductRequest` yêu cầu `price` + `image` — **không** phù hợp yêu cầu “nhân viên không nhập giá”.

### 2.2 Tạo sản phẩm tối thiểu từ nhập kho

- `StockReceiptQuickProductService`: tạo SP không giá, placeholder ảnh, một biến thể SKU (`PENDING_SETUP` nếu có cột).
- API: `StockReceiptController::quickProduct()` (JSON); UI modal đã ẩn trên form nhập kho nhưng endpoint vẫn tồn tại (`StockReceiptPhase3Test`).
- Quyền: nhân viên kho (`ROLE_USER`) có thể nhập kho, **không** vào menu Sản phẩm (`ProductCatalogTest::test_guest_and_level_user_cannot_open_product_or_catalog`).

### 2.3 Storefront / khách hàng

- Bảng `users`: chỉ khách hàng (`app/Models/User.php`). **Không** có route/controller tạo sản phẩm cho `users`.
- “User/nhân viên” trong brief nghiệp vụ cần map sang **`admins.level`** (Mod hoặc vai trò mới), không phải `users`.

---

## 3. Cơ chế phân quyền hiện tại

| Vai trò | `Admin::level` | Sản phẩm | Ghi chú |
|---------|----------------|----------|---------|
| Admin | 0 | CRUD + xóa + bulk delete + duyệt giá (`isStaff`) | `AdminPermission` |
| Mod | 1 | CRUD (không xóa/bulk), **cùng** `product.manage` | Có thể nhập giá, `cost_price`, gọi approve-price |
| Warehouse User | 2 | **Không** sidebar `products` | Chỉ kho: `inventory.view`, `stock.receipt`, … |

- Middleware: `admin.permission:product.manage` trên nhóm route sản phẩm (`routes/web.php`).
- **Không có** Laravel Policy cho `Product` (kiểm soát tập trung `AdminPermission` + middleware).
- `StoreProductRequest::authorize()` luôn `true` — dựa vào middleware phía trên.
- Duyệt giá: `AdminPermission::isStaff()` (Admin **hoặc** Mod), **không** giới hạn chỉ Admin.

---

## 4. Cấu trúc dữ liệu và quan hệ

### 4.1 Bảng cốt lõi (production `webshop`, đọc 2026-11-28)

**`products`:** `id`, `category_id` → `categories`, `name`, `code` (UNIQUE), `content`, `list_price`, `discount_amount`, `status` enum(`active`,`inactive`), thống kê, timestamps.  
**Không có:** `created_by`, trạng thái duyệt nội dung, lý do từ chối.

**`product_variants`:** `product_id` FK, `sku` UNIQUE, `color_name`, `size_name`, **`sale_price`**, `cost_price`, `stock`, `min_stock`, `status`.

**`product_images`:** FK `product_id`, optional `variant_id`.

**`categories`:** cây danh mục (admin catalog).

**`admins`:** `level` tinyint (0/1/2) — phân quyền panel.

**`users`:** khách mua hàng — không liên kết sở hữu sản phẩm.

**Role/permission:** không bảng RBAC riêng; logic cứng trong `App\Support\Admin\AdminPermission`.

### 4.2 Bảng giá / tồn (trong mã, một phần chưa trên production)

| Bảng / cột | Trạng thái production | Vai trò |
|------------|----------------------|---------|
| `products.sale_price_status`, `pending_list_price`, … | **Chưa migrate** | Workflow duyệt giá (`2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php`) |
| `product_sale_price_history` | **Chưa có** | Audit đề xuất/duyệt/từ chối giá |
| `product_variant_cost_price_history` | **Chưa có** | Lịch sử sửa `cost_price` trên form (`VariantCostPriceHistoryService`) |
| `inventory_cost_layers` + FIFO | **Chưa xác minh** trên production (chỉ thấy trong migration/tests) | Tồn theo lô; không sửa trong phase duyệt SP |
| `stock_receipt_items` snapshot giá | Migration trong repo | `sale_price_at_import`, `product_id`, … |

**Tham chiếu schema tĩnh cũ:** `laravel/storage/framework/schema_audit_webshop.json` (trước các cột `sale_price` / approval) — **không** thay thế snapshot production ở trên.

---

## 5. Cơ chế giá bán và giá nhập

### 5.1 Giá bán (giữ nguyên quy tắc nghiệp vụ)

- **Chung:** `products.list_price` − `products.discount_amount` (giảm theo % trên form).
- **Biến thể:** `variant.sale_price > 0` → dùng làm base; `0`/null → kế thừa giá chung.
- **Tính giá:** `UnifiedProductPricingService` (`app/Services/Catalog/UnifiedProductPricingService.php`); cart/checkout dùng server-side.
- **Workflow giá (khi có cột):** `ProductSalePriceService` — đề xuất vào `pending_*`, chỉ ghi `list_price` khi `approve()`; trạng thái `pending_setup` | `pending_approval` | `approved` (`ProductSalePriceStatus`).

### 5.2 Giá vốn

- **Master trên biến thể:** `product_variants.cost_price`.
- **Form admin:** POST `variant[{id}][cost_price]` → `saveVariantEdits` + optional `VariantCostPriceHistoryService::append`.
- **Nhập kho:** `unit_cost` trên dòng phiếu → `InventoryService` / FIFO layers (nhân viên nhập **đơn giá nhập lô**, không sửa trực tiếp master qua form SP khi policy đúng). Form phiếu: `StoreReceiptRequest` nhận `unit_cost[]`.

### 5.3 Tách với mô hình mục tiêu

Hiện tại **Mod** và **Admin** đều nhập giá bán + giá vốn trên cùng form. Workflow mới cần **tách request validation** theo vai trò và tách **duyệt nội dung** khỏi **duyệt giá** (`sale_price_status` chỉ giải quyết phần giá).

---

## 6. Những điểm cần thay đổi

1. **Vai trò “người tạo sản phẩm”** trong admin: quyền tạo/sửa metadata + biến thể **không** gửi/không ghi giá; route/request riêng hoặc nhánh `ProductAdminService` theo permission.
2. **Trạng thái vòng đời sản phẩm** (draft / pending / rejected / approved / published): **bổ sung** cột hoặc bảng con; **không** thay thế hoàn toàn `sale_price_status`.
3. **“Published” storefront:** giao `active` + `submission_approved` (tên tạm) + `sale_price_status=approved` + `isSellable()`; tách “ngừng kinh doanh” (`inactive`).
4. **UI admin:** hàng đợi “chờ duyệt thông tin”, màn “định giá & duyệt giá”, ẩn trường giá trên form nhân viên.
5. **`StoreProductRequest`:** không bắt buộc `price` với submitter; Admin request giữ quy tắc giá.
6. **Chủ sở hữu bản ghi:** `products.created_by` / `submitted_by` để chặn sửa chéo.
7. **Đồng bộ migration production** trước khi bật cổng `sellable()` theo `sale_price_status` (backfill có sẵn trong migration).
8. **Policy/middleware** cho `approve-price`: có thể hạn chế chỉ `ROLE_ADMIN` nếu nghiệp vụ yêu cầu.
9. **Quick product API:** gắn cùng quy tắc submission hoặc chỉ Admin/Mod.

---

## 7. Những điểm tuyệt đối không được thay đổi

- `UnifiedProductPricingService` và quy tắc: giảm % cấp SP, không double-discount, snapshot `order_items.unit_price`.
- FIFO: không sửa layer/allocation/movement cũ; không đổi logic `StockReceiptService` / `InventoryService` ngoài phạm vi được phê duyệt sau audit.
- `product_variants.cost_price` là nguồn cho nghiệp vụ giá vốn hiện tại; lịch sử `product_variant_cost_price_history` (khi migrate) chỉ append, không rewrite.
- **Không** tự chuyển SP cũ sang `pending` thiếu giá; dùng backfill migration (đơn đã bán → `approved`, giá > 0 chưa bán → `pending_approval`, còn lại → `pending_setup`).
- Storefront qD Design: không đổi layout site; chỉ admin panel + rule hiển thị SP.
- `products.status` active/inactive vẫn là “còn/ngừng kinh doanh”, không ôn lại thành “draft”.

---

## 8. Rủi ro tương thích sản phẩm cũ

| Rủi ro | Mức | Giảm thiểu |
|--------|-----|------------|
| Migrate `sale_price_status` trên 13 SP đang bán | Cao nếu backfill sai | Chạy migration có sẵn; kiểm đếm theo `sold_count` / `order_items`; smoke test storefront sau migrate |
| SP `active` + giá 0 trước đây vẫn hiện nếu không có cột approval | Trung bình trên production hiện tại | Sau migrate: `pending_setup` → không `sellable()` |
| Mod tiếp tục tự duyệt giá sau khi tách vai trò | Trung bình | `isStaff` → chỉ Admin duyệt giá; Mod chỉ propose |
| Quick product + nhập kho tạo SP “active” ngay | Trung bình | Gắn `submission_status=draft` + không list web cho đến publish |
| `inStock()` loại SP hết hàng khỏi listing nhưng URL legacy | Thấp | Đã redirect tại `view()` |

Production: 13/13 `active`, chưa có cột approval — **hành vi web hiện tại** phụ thuộc giá > 0 và tồn, không phụ thuộc workflow trong git.

---

## 9. Đề xuất database design (Phase 2+, không thực hiện Phase 1)

### 9.1 Tái sử dụng

| Trạng thái đề xuất (brief) | Ánh xạ đề xuất |
|---------------------------|----------------|
| `inactive` | `products.status = inactive` |
| Giá đã duyệt | `sale_price_status = approved` (đã có trong migration) |
| `pending` (chờ duyệt giá) | `sale_price_status = pending_approval` |
| Chưa có giá | `pending_setup` |

### 9.2 Bổ sung đề xuất

```text
products.submission_status  VARCHAR(32)  -- draft | pending_review | rejected | approved
products.submitted_at       DATETIME NULL
products.submitted_by       BIGINT UNSIGNED NULL → admins.id
products.reviewed_at        DATETIME NULL
products.reviewed_by        BIGINT UNSIGNED NULL
products.rejection_reason   TEXT NULL
products.published_at       DATETIME NULL   -- optional audit

product_submission_events   -- id, product_id, event_type, admin_id, note, created_at (tùy chọn, song song sale_price_history)
```

**`published` trên storefront:** `status=active` AND `submission_status=approved` AND `sale_price_status=approved` AND `isSellable()` (giữ `scopeSellable`).

**Không** gộp submission vào `sale_price_status` — hai trục độc lập: nội dung vs giá.

---

## 10. Đề xuất backend architecture

| Thành phần | Trách nhiệm |
|------------|------------|
| `ProductSubmissionService` | draft, submit, approve/reject content, publish |
| `ProductAdminService` | tách `createForSubmitter()` vs `createForAdmin()`; strip price keys từ input |
| `ProductSalePriceService` | giữ nguyên; chỉ Admin pricing role gọi `applyAdminPriceInput` / `approve` |
| `ProductSubmissionPolicy` hoặc mở rộng `AdminPermission` | `product.submit`, `product.review`, `product.price`, `product.publish` |
| Form requests | `SubmitProductRequest` (no price), `AdminPriceProductRequest`, `ReviewProductRequest` |
| Storefront | Mở rộng `scopeSellable()` khi có `submission_status`; giữ redirect `view()` |
| Quick product | Delegate vào `ProductSubmissionService` + `PENDING_SETUP` giá |

**Mass assignment:** `Product` có `$fillable` rõ + `$guarded = ['*']` — tiếp tục **không** đưa trường giá/submission vào fillable của nhánh submitter; cập nhật qua service có kiểm tra quyền.

**Optimistic locking (tùy chọn):** `products.updated_at` check khi approve để giảm xung đột hai admin.

---

## 11. Đề xuất UI/UX

### 11.1 Nhân viên (Mod hoặc role `product.submit`)

- Menu: “Sản phẩm của tôi” / “Tạo sản phẩm” — **không** block Giá bán / Giảm giá / Giá vốn / Giá riêng biến thể.
- Nút: **Lưu nháp**, **Gửi duyệt**; badge trạng thái + lý do từ chối (read-only).
- Cùng admin card style (`admin-card`, breadcrumb) như `form.blade.php` hiện tại.

### 11.2 Admin

- Tab/hàng đợi: **Chờ duyệt thông tin** | **Chờ định giá** | **Chờ duyệt giá** | **Sẵn sàng công khai**.
- Form duyệt: nhóm “Thông tin”, “Giá & giảm giá”, “Biến thể”; nút Duyệt / Từ chối / Công khai (publish chỉ khi đủ điều kiện).
- Giữ block duyệt giá hiện có (`approve-price` / `reject-price`) khi `pending_approval`.

### 11.3 Storefront

- Không đổi theme qD; SP không đủ điều kiện không vào listing (đã có pattern `sellable()`).

**Ảnh màn hình user cung cấp:** không có trong repo tại thời điểm audit — UI chi tiết pixel-level **chưa xác minh**.

---

## 12. Danh sách test cần thực hiện (Phase 2+)

Chạy trên DB test đã xác minh (`WEBSHOP_TEST_DATABASE=webshop_variant_checkout_e2e_test`), không ghi `webshop`.

| # | Kịch bản |
|---|----------|
| 1 | Nhân viên tạo SP không gửi `price` / `variant[*][cost_price]` — HTTP 422 hoặc bỏ qua an toàn |
| 2 | Nhân viên lưu nháp (`submission_status=draft`) |
| 3 | Nhân viên gửi duyệt → `pending_review` |
| 4 | POST giả `sale_price_status=approved` bị từ chối |
| 5 | Nhân viên không gọi được `approve-price` (403) |
| 6 | Nhân viên không sửa SP `created_by` người khác |
| 7 | Admin duyệt thông tin → `approved` (nội dung) |
| 8 | Admin từ chối + lý do hiển thị cho submitter |
| 9 | Admin nhập `cost_price` / `sale_price` biến thể |
| 10 | Admin đặt giá chung → `pending_approval` → approve → `approved` |
| 11 | Publish → storefront `sellable()` + cart add OK |
| 12 | SP `pending_review` không trong home/search/category/SEO list |
| 13 | SP cũ sau backfill vẫn listing + checkout giá không đổi (`UnifiedProductPricingCartTest`, `VariantOverrideCheckoutRegressionTest`) |
| 14 | FIFO nhập kho không đổi sau submit workflow (`FifoInventoryTest`, `StockReceiptPhase3Test`) |
| 15 | Hai admin duyệt đồng thời — một thành công, một lỗi trạng thái |

---

## 13. Kế hoạch triển khai các Phase tiếp theo

| Phase | Nội dung | Phụ thuộc |
|-------|----------|-----------|
| **2** | Migrate production an toàn: `sale_price_*`, `product_sale_price_history`, `sale_price` variant (đã có), cost history, FIFO columns nếu thiếu; backfill + báo cáo đếm | Backup, maintenance window |
| **3** | Schema + service `submission_status`, ownership, events | Phase 2 |
| **4** | Permission tách submit / review / price / publish; refactor requests + `ProductAdminService` | Phase 3 |
| **5** | Admin UI queues + form nhân viên; feature flags | Phase 4 |
| **6** | Test matrix §12 + UAT; bật cổng `submission_status` trên `scopeSellable` | Phase 5 |
| **7** | (Tùy chọn) Deprecate quick_product hoặc align với submission | Phase 4 |

---

## 14. Những vấn đề chưa thể xác minh

1. **Ảnh UI** user tham chiếu — không lưu trong workspace.
2. **`inventory_cost_layers` / FIFO** trên production `webshop` — chưa liệt kê cột trong phiên audit (chỉ xác minh `products` / `product_variants`).
3. Phân bố chính xác `list_price` / tồn / đơn hàng từng SP trong 13 bản ghi — chỉ đếm aggregate.
4. Migration `2026_11_27_*` và `2026_11_28_*` **đã commit** nhưng **chưa chạy** trên `webshop` — cần xác nhận với ops trước deploy.
5. **Mod** có được coi là “nhân viên tạo SP” hay chỉ Admin tạo — cần quyết định nghiệp vụ.
6. Có cần portal riêng ngoài admin panel cho “user” hay chỉ mở rộng `admins.level` — chưa có yêu cầu kỹ thuật cố định.

---

## Phụ lục A — Kiểm tra bảo mật (10 case brief)

| # | Case | Hiện trạng | Đề xuất |
|---|------|------------|---------|
| 1 | User gửi `sale_price` | Mod POST `variant[id][sale_price]` được chấp nhận | Chặn ở validation + service cho non-price role |
| 2 | User gửi `cost_price` | Tương tự | Chỉ admin pricing / inventory policy |
| 3 | User gửi `published` | `status` trên form chỉ khi edit; create luôn `active` | `publish` action riêng, không mass-assign |
| 4 | Gọi `approve-price` | Mod được (`isStaff`) | `product.price.approve` chỉ Admin nếu cần |
| 5 | Sửa SP người khác | Không kiểm tra owner | `submitted_by` + policy |
| 6 | Xem SP chưa công khai | Listing đã lọc; URL direct: production không approval column — chỉ check active+price | Sau migrate: `isSellable()`; submission gate |
| 7 | API mass assignment | Product fillable có giá; guarded `*` + fillable whitelist | Service-only updates |
| 8 | Publish chưa đủ giá | Không có publish riêng | `PublishProductAction` validate |
| 9 | Sửa đồng thời khi duyệt | Không lock | `updated_at` compare |
| 10 | Hai admin duyệt | Transaction đơn giản; status check trong `approve()` | Idempotent + message lỗi rõ |

---

## Phụ lục B — File then chốt (audit)

| Chủ đề | Đường dẫn |
|--------|-----------|
| Admin CRUD | `app/Http/Controllers/Admin/ProductController.php` |
| Validation | `app/Http/Requests/Admin/StoreProductRequest.php`, `UpdateProductRequest.php` |
| Nghiệp vụ SP | `app/Services/ProductAdminService.php` |
| Duyệt giá | `app/Services/Catalog/ProductSalePriceService.php`, `app/Support/Catalog/ProductSalePriceStatus.php` |
| Model | `app/Models/Product.php`, `ProductVariant.php` |
| Storefront gate | `app/Http/Controllers/Storefront/ProductController.php` |
| Giá thống nhất | `app/Services/Catalog/UnifiedProductPricingService.php` |
| Quyền | `app/Support/Admin/AdminPermission.php` |
| Form UI | `resources/views/admin/products/form.blade.php`, `index.blade.php` |
| Tạo nhanh kho | `app/Services/StockReceipt/StockReceiptQuickProductService.php` |
| Migration backfill | `database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` |
| Test quyền / sellable | `tests/Feature/Admin/ProductCatalogTest.php`, `tests/Feature/Storefront/ProductSellableGateTest.php` |

---

*Báo cáo Phase 1 — không thay đổi mã production, không thay đổi dữ liệu `webshop`.*
# Phase 1 — Audit: Nhập kho, duyệt giá bán, lịch sử giá & lãi/lỗ

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phạm vi phase:** Chỉ đọc mã + schema; **không** migration, **không** sửa DB production, **không** đổi code nghiệp vụ.

---

## 1. Tóm tắt điều hành

| Hạng mục | Hiện trạng | Khoảng cách so với yêu cầu |
|----------|------------|---------------------------|
| Tạo SP nhanh tại phiếu nhập | Chỉ chọn biến thể có sẵn (picker AJAX) | Thiếu popup + API tạo SP/biến thể inline |
| Nhập kho khi chưa có giá bán | Form product bắt buộc giá; SP `active` + giá 0 vẫn có thể bán nếu có tồn | Cần trạng thái giá + chặn bán; cho phép nhập kho |
| Duyệt giá bán | **Không có** luồng duyệt giá | Cần workflow + chặn storefront/cart/checkout/AI |
| Cảnh báo giá nhập > giá bán | **Không có** | Cần so sánh tại nhập + xác nhận + audit |
| Lịch sử giá nhập / giá bán tại thời điểm nhập | `stock_receipt_items` chỉ lưu `unit_cost`, không snapshot giá bán | Cần bổ sung cột/bảng bất biến |
| Lãi/lỗ chính xác theo lô nhập | `cost_price` trên biến thể = **giá nhập mới nhất**; `order_items.cost_price` snapshot lúc checkout | Cần FIFO hoặc bình quân gia quyền + phân bổ khi bán |

**Khuyến nghị phương pháp giá vốn:** **FIFO theo lớp tồn** (mỗi dòng phiếu nhập / lớp `qty_remaining`), vì đã có `stock_receipt_items` + `stock_movements` và yêu cầu cùng SKU nhiều giá nhập. Bình quân gia quyền có thể thêm sau nhưng không đáp ứng “đúng lượng hàng xuất” khi giá lệch mạnh.

---

## 2. Kiến trúc hiện tại (luồng nhập kho)

```mermaid
sequenceDiagram
    participant UI as admin/receipts/form
    participant SRC as StockReceiptController
    participant SRS as StockReceiptService
    participant INV as InventoryService
    participant DB as MySQL

    UI->>SRC: POST stock-receipts/add
    SRC->>SRS: createConfirmed(supplier, lines, admin)
    SRS->>SRS: validateLines (variant, qty, unit_cost>0)
    SRS->>DB: transaction: stock_receipts + stock_receipt_items
    SRS->>INV: receiveStock (từng dòng)
    INV->>DB: variant.stock += qty
    INV->>DB: variant.cost_price = unit_cost (ghi đè)
    INV->>DB: stock_movements type=in ref=receipt
```

**Điểm giữ nguyên (rủi ro nếu đổi):**

- Một luồng duy nhất: `StockReceiptService` + `InventoryService::receiveStock`.
- Tạo phiếu mới từ admin = **xác nhận ngay** (`createConfirmed`), không qua nháp.
- Transaction bọc tạo phiếu + cộng tồn (đúng hướng yêu cầu an toàn).
- Sửa / hủy chỉ **phiếu nháp**; phiếu đã nhập **không hoàn kho** (đã ghi trong code).

---

## 3. Bảng & model liên quan

### 3.1 Schema V2 (`laravel/database/schema/v2-baseline.sql`)

| Bảng | Vai trò | Cột giá / tồn đáng chú ý |
|------|---------|---------------------------|
| `products` | Giá bán cấp SP | `list_price`, `discount_amount`, `status` active/inactive |
| `product_variants` | SKU, tồn, giá vốn **một giá trị** | `sku` UNIQUE, `cost_price`, `stock`, `color_name`, `size_name`, `status` |
| `stock_receipts` | Phiếu nhập | `receipt_code`, `status` draft/confirmed/cancelled, `total_amount`, `confirmed_at` |
| `stock_receipt_items` | Dòng phiếu | `variant_id`, `sku`, màu/size, `qty`, `unit_cost`, `line_total` — **không** `product_id`, **không** snapshot giá bán |
| `stock_movements` | Nhật ký biến động | `reference_type` receipt/order/adjustment, không lưu giá |
| `order_items` | Dòng đơn | `unit_price`, `cost_price` (snapshot tại checkout) |

**Không có:** bảng thương hiệu SP, trạng thái duyệt giá, lịch sử giá bán, lớp tồn (cost layers).

**Ghi chú:** `StockReceiptItem` model docblock có `product_id` nhưng **schema không có cột** — chỉ suy ra qua `variant_id`.

### 3.2 Giá bán vs giá vốn

- **Giá bán:** `(list_price - discount_amount)` trên `products` — **chung** mọi biến thể.
- **Giá vốn:** `product_variants.cost_price` cập nhật trong `InventoryService::receiveStock` khi `unitCost > 0` → **luôn bằng đơn giá nhập lần cuối**, mất lịch sử theo lô.

### 3.3 Tạo sản phẩm admin

| File | Hành vi |
|------|---------|
| `StoreProductRequest` | `price` **bắt buộc**, `price_value` integer `min:0` (cho phép 0) |
| `ProductAdminService::create` | `status = active` ngay; `syncVariants(..., costPrice: 0)`; ảnh đại diện **bắt buộc** |
| SKU biến thể | `generateSku(productId, color, size)` — UNIQUE toàn hệ thống |

**Thương hiệu:** không có cột/model riêng; có `products.code` (mã SP) và SKU ở biến thể.

---

## 4. Giao diện & API nhập kho

| Thành phần | Đường dẫn / file |
|------------|------------------|
| Form | `resources/views/admin/receipts/form.blade.php` |
| JS | `assets/admin/js/stock-receipt-form.js` |
| CSS | `assets/admin/css/stock-receipt-form.css` |
| Controller | `App\Http\Controllers\Admin\StockReceiptController` |
| Service | `App\Services\StockReceiptService` |
| Request | `StoreReceiptRequest`, `UpdateReceiptRequest` |
| Routes | `laravel/routes/web.php` — `stock-receipts/*`, picker: `search_variants`, `filter_products`, `filter_options`, `recent_variants` |

**Picker:**

- Chỉ `products.status = active` và `product_variants.status = active`.
- `unit_cost` bắt buộc > 0 (JS + `validateLines`).
- Prefill `cost_price` từ biến thể nếu > 0.
- Không có nút «Thêm sản phẩm mới».

---

## 5. Luồng bán hàng (điểm cần chặn khi chưa duyệt giá)

| Lớp | Kiểm tra hiện tại | Thiếu so yêu cầu |
|-----|------------------|------------------|
| Danh sách / SEO / home | `Product::active()->inStock()` | Không lọc duyệt giá; SP active + tồn + giá 0 vẫn lên list |
| Chi tiết SP | `find($id)` + `status active` + `totalStock() > 0` | Không kiểm tra duyệt giá / giá bán hợp lệ |
| Giỏ `CartSessionService::add` | `status active` + tồn biến thể | Không duyệt giá; `finalPrice()` có thể = 0 |
| Checkout `CheckoutService::place` | Tồn biến thể | Không re-check `status`/`price approval` |
| AI | `Product::active()` (một số endpoint) | Cần cùng rule với storefront |
| Admin kho | Phiếu nhập không phụ thuộc giá bán | **Giữ** — chỉ mở rộng picker (inactive/pending có thể cần cho SP mới) |

**Rủi ro hiện tại:** SP `list_price = 0`, `status = active`, sau nhập kho có tồn → **có thể hiển thị và đặt hàng 0đ** nếu không bổ sung gate.

---

## 6. Lãi/lỗ & báo cáo hiện có

| Nguồn | Công thức | Hạn chế |
|-------|----------|---------|
| `CheckoutService` | `order_items.cost_price` = `product_variants.cost_price` tại checkout | Không theo lô nhập |
| `AdminDashboardService::sumCogs` | `SUM(qty * cost_price)` trên đơn `completed` | COGS theo snapshot (thường là cost mới nhất lúc đặt) |
| `AdminDashboardService::inventoryValue` | `SUM(stock * cost_price)` | Một cost / biến thể |
| KPI `gross_profit` | Doanh thu − COGS trên | Không phân tách dự kiến / thực tế theo từng lần nhập |

**Hủy đơn / hoàn kho:** `InventoryService::restoreForOrder` cộng lại tồn, **không** hoàn lớp FIFO — Phase 5 phải thiết kế hoàn lớp hoặc điều chỉnh tách bạch.

**Doanh thu thực tế:** Dashboard doanh thu đã gắn đơn `completed` (cần giữ khi mở rộng lãi/lỗ).

---

## 7. Phân quyền

| Quyền | Admin | Mod | User |
|-------|-------|-----|------|
| `stock.view` / xem phiếu | ✓ | ✓ | ✓ |
| `stock.receipt` — tạo/xác nhận | ✓ | ✓ | ✗ |
| `product.manage` — sửa SP, giá | ✓ | ✓ | ✗ (một số xóa chỉ Admin) |
| `inventory.adjust` | ✓ | ✗ | ✗ |

**Đề xuất Phase 4:** duyệt giá = `product.manage` + chỉ `Admin` / `Mod` (giống sửa giá); nhân viên kho (`ROLE_USER`) vẫn nhập kho, không duyệt giá.

---

## 8. Khoảng cách theo chức năng A–E

### A — Thêm SP nhanh tại nhập kho

- Cần endpoint JSON (ví dụ trong `StockReceiptController` hoặc `ProductController`) gọi service tạo SP **tối thiểu**: tên, danh mục, màu/size/SKU, ảnh placeholder hoặc tùy chọn.
- Tách validation khỏi `StoreProductRequest` (ảnh + giá bắt buộc).
- SP mới: `status` có thể `inactive` hoặc `active` nhưng `price_approval_status = pending_setup`.
- Cho picker nhìn thấy SP/biến thể **chờ giá** (bỏ filter chỉ `products.active` cho picker hoặc flag riêng).

### B — Duyệt giá bán

- Thêm trạng thái **tách** khỏi `products.status` (ẩn SP vs chưa được phép bán).
- Đề xuất enum `sale_price_status`: `pending_setup` | `pending_approval` | `approved` | (optional) `rejected`.
- Cột audit: `sale_price_approved_at`, `sale_price_approved_by`, có thể `proposed_list_price` / `proposed_discount` trước khi duyệt.
- **Backfill migration:** toàn bộ SP đang bán → `approved` + giá hiện tại (không đổi hành vi storefront).
- Gate tập trung: scope `Product::sellable()` = active + approved + `finalPrice() > 0` (hoặc rule rõ trong spec).

### C — Cảnh báo giá nhập > giá bán

- Chỉ khi `sale_price_status = approved` và có giá bán hiện hành.
- Client: modal trên `stock-receipt-form.js`; server: validate lần 2 (không tin client).
- Payload xác nhận: danh sách `line_warnings[]` kèm phiếu POST.
- Lưu trên từng dòng lịch sử / `stock_receipt_items` (xem D).

### D — Lịch sử giá (bất biến)

**Mở rộng `stock_receipt_items`** (ưu tiên, ít trùng lặp):

- `product_id` (denormalize)
- `import_unit_cost` (giữ `unit_cost` hiện tại)
- `sale_price_at_import` (giá bán đã duyệt tại thời điểm nhập)
- `sale_price_status_at_import`
- `imported_at` / dùng `confirmed_at` phiếu
- `imported_by` / `created_by` phiếu
- `margin_warning` tinyint, `warning_confirmed_by`, `warning_confirmed_at`

**Không** cập nhật các cột snapshot khi admin đổi giá sau này.

**Bảng phụ (tuỳ chọn):** `product_sale_price_history` cho mỗi lần đề xuất/duyệt giá (admin UI lịch sử theo SP).

### E — Lãi/lỗ & giá vốn

**Đề xuất Phase 5:**

1. Bảng `inventory_cost_layers` (hoặc tương đương):
   - `variant_id`, `stock_receipt_item_id`, `qty_in`, `qty_remaining`, `unit_cost`, `received_at`
2. Khi `receiveStock`: tạo layer, **không** bắt buộc ghi đè `cost_price` (có thể giữ `cost_price` = FIFO đầu hàng hoặc WAC để tương thích dashboard cũ).
3. Khi `deductForOrder`: allocate FIFO → ghi `order_item_cost_allocations` hoặc cập nhật `order_items.cost_price` = weighted cost thực của dòng.
4. Hoàn kho: trả layer theo quy tắc đã allocate (phức tạp — cần test kỹ).
5. **Lãi dự kiến** (admin): so sánh `finalPrice()` với `unit_cost` dòng nhập / layer mới nhất — chỉ báo cáo, không ghi đơn.

---

## 9. Kế hoạch phase 2–6 (triển khai an toàn)

| Phase | Nội dung | DB | Ghi chú |
|-------|----------|-----|---------|
| **2** | Migration: `sale_price_status` + audit; mở rộng `stock_receipt_items`; (optional) `product_sale_price_history`, `inventory_cost_layers` skeleton | Có | Backfill `approved`; rollback chỉ cột mới, không xóa dữ liệu cũ |
| **3** | Quick create modal + API; cảnh báo giá; ghi snapshot dòng phiếu; cho nhập SP chưa duyệt giá | Không đổi schema thêm | Transaction giữ như hiện tại |
| **4** | UI duyệt giá trong admin product; `Product::sellable()`; chặn cart/checkout/detail/list/AI/SEO | Không | Không đổi storefront CSS |
| **5** | FIFO allocate + COGS thực; dashboard tách dự kiến/thực; hoàn kho | Có thể bổ sung bảng allocate | Feature flag / config `inventory.costing=fifo` |
| **6** | PHPUnit 16 kịch bản spec + QA admin + storefront smoke | — | Dùng DB test, không đụng production |

---

## 10. Rủi ro & điểm phải giữ nguyên

| Rủi ro | Mức | Giảm thiểu |
|--------|-----|------------|
| SP hiện có sau migration bị ẩn | Cao nếu default sai | Backfill `approved` + test count SP sellable |
| Picker không thấy SP mới | Trung bình | Scope picker ≠ scope storefront |
| Sai tồn / sai cost khi FIFO | Cao | Transaction, test hủy đơn, test multi-receipt |
| Phiếu đã nhập không sửa được | Thiết kế cũ | Snapshot chỉ ghi lúc confirm — không sửa lịch sử |
| Trùng SKU quick create | Trung bình | Reuse `generateSku` + UNIQUE DB |
| User đặt hàng qua API bỏ qua UI | Cao | Gate server tại cart + checkout + (optional) middleware |

**Không làm:**

- Luồng nhập kho thứ hai song song `StockReceiptService`.
- Tự động tăng `list_price` khi nhập giá cao.
- Xóa / rewrite `stock_receipt_items` hoặc `order_items` lịch sử.

---

## 11. File tham chiếu (đọc trong audit)

| Nhóm | File |
|------|------|
| Nhập kho | `StockReceiptService.php`, `StockReceiptController.php`, `InventoryService.php`, `stock-receipt-form.js`, `admin/receipts/form.blade.php` |
| Sản phẩm | `Product.php`, `ProductVariant.php`, `ProductAdminService.php`, `ProductController.php`, `StoreProductRequest.php` |
| Bán hàng | `CartSessionService.php`, `CheckoutService.php`, `ProductController.php` (storefront), `VariantStockService.php` |
| Báo cáo | `AdminDashboardService.php` |
| Test mẫu | `tests/Feature/Admin/InventoryTest.php` |
| Schema | `database/schema/v2-baseline.sql` |
| Quyền | `AdminPermission.php` |

---

## 12. Kiểm thử Phase 1

| Hạng mục | Kết quả |
|----------|---------|
| Đọc luồng nhập kho | Hoàn tất |
| Schema products / variants / receipts / order_items | Hoàn tất |
| Storefront / cart / checkout | Hoàn tất |
| Cơ chế cost / profit hiện tại | Hoàn tất — **last cost + snapshot at checkout** |
| Thay đổi code / DB / migration | **Không** (đúng phase) |
| PHPUnit | Không chạy (không có thay đổi code) |

---

## 13. Phase tiếp theo

**Phase 2 — Database & nghiệp vụ:** thiết kế migration chi tiết (DDL + backfill SQL + rollback), review với stakeholder về enum trạng thái giá và FIFO trước khi áp staging.

**Vấn đề mở cần quyết định trước Phase 2:**

1. SP quick create **bắt buộc ảnh** hay ảnh placeholder / tạo ảnh sau?
2. Thay đổi giá sau khi đã duyệt có cần **duyệt lại** mọi lần hay chỉ khi vượt ngưỡng?
3. `products.status inactive` vs `sale_price pending` — SP mới mặc định inactive hay active + không sellable?
4. Có triển khai FIFO đầy đủ ở Phase 5 hay phase COGS đơn giản trước (vẫn snapshot receipt) — khuyến nghị: snapshot ở Phase 3, FIFO Phase 5.

---

*Báo cáo Phase 1 kết thúc. Chờ phê duyệt phương án Phase 2 trước khi migration.*
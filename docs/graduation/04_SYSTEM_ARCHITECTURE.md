# 04 — Kiến trúc hệ thống

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)

## 1. Sơ đồ tổng quan

```mermaid
flowchart TB
  Browser[Browser / Client]
  Laravel[Laravel 12 application]
  Routes[routes/web.php]
  MW[Middleware]
  Ctrl[Controllers]
  Svc[Service layer]
  Models[Eloquent models]
  DB[(MySQL 8)]
  Files[File / image storage]
  AI[Gemini API]
  Report[Report / Export mPDF + PhpSpreadsheet]

  Browser --> Laravel
  Laravel --> Routes
  Routes --> MW
  MW --> Ctrl
  Ctrl --> Svc
  Svc --> Models
  Models --> DB
  Svc --> Files
  Svc --> AI
  Svc --> Report
  Report --> Browser
```

## 2. Thành phần

### 2.1 Browser / client

Storefront Blade + CSS/JS trong `assets/` và `laravel/public/assets/`. Admin Blade riêng. Giỏ nằm session `custom_cart`. README ghi storefront không phụ thuộc bản build Vite; `package.json` vẫn có Vite 7.

### 2.2 Laravel application

Ứng dụng trong `laravel/`. Timezone `UTC`. Health route `/up`.

### 2.3 Routes

`laravel/routes/web.php` giữ URL CI3. Storefront `storefront.*`, admin `admin.*`. Catch-all đặt cuối file. Một số URL còn `match(['get','post'])` và `handlePath`.

### 2.4 Middleware

Đăng ký trong `bootstrap/app.php`:

- `admin.auth` → `AdminAuth`
- `admin.permission` → `AdminPermission`
- `customer.auth` → `CustomerAuth`
- Web append: `SyncCartSession`, `SecurityHeaders`

CSRF thuộc nhóm web của Laravel.

### 2.5 Controller

Controller nhận request, kiểm tra quyền khi cần, gọi service, trả view/JSON/redirect. Không chứa toàn bộ nghiệp vụ kho/đơn/FIFO.

### 2.6 Service layer

Ví dụ đã xác minh:

- `CheckoutService`, `CartSessionService`, `OrderAdminService`, `OrderStatusHistoryService`
- `InventoryService`, `StockReceiptService`, `FifoInventoryService`, `InventoryReconciliationService`
- `ProductSubmissionService`, `ProductSalePriceService`
- `ReportService`, `ReportFileWriter`
- `AuditLogService`
- `ProductDescriptionService`, `AIModelManager`, `AiUsageRecorder`, `ChatService`

### 2.7 Models

Model map bảng V2. `Transaction` dùng bảng `orders`. `Catalog` dùng `categories`.

### 2.8 MySQL

Live `webshop`: 41 bảng. Test `webshop_variant_checkout_e2e_test`: 45 bảng. Chi tiết [05_DATABASE_DESIGN.md](05_DATABASE_DESIGN.md).

### 2.9 AI integration

Provider cấu hình Gemini. Model Manager lưu model và key mã hóa. Chat storefront và mô tả sản phẩm đi qua service. Usage ghi `ai_usage_logs`. Production live mặc định `gemini-3.5-flash`.

### 2.10 File / image

Ảnh sản phẩm: `product_images.path`. Upload nằm dưới đường dẫn public/upload theo cấu hình shop. Không đưa secret vào tài liệu.

### 2.11 Report / export

`/admin/report` dùng `ReportService`. Export Excel/PDF qua `ExportController`, chỉ `ROLE_ADMIN`. Thư viện: PhpSpreadsheet, mPDF.

## 3. Thành phần nghiệp vụ quan trọng

### 3.1 Authentication và RBAC

Khách: `/dang-nhap`, `/dang-ky`. Admin: `/admin/login`. Level lấy từ `admins.level`. Permission mặc định không khớp thì chỉ Admin.

### 3.2 Product management

Admin/Mod vào `product.manage`. Ghi catalog trực tiếp `product.catalog_write` chỉ Admin. Biến thể: `product_variants` unique theo `(product_id, color_name, size_name)` và `sku`.

### 3.3 Product approval

Đề xuất: `product.submit` Admin+Mod. Duyệt nội dung: `product.review` chỉ Admin. Duyệt giá và publish: chỉ Admin. Trạng thái nội dung: `draft`, `pending`, `rejected`, `approved`, `published`. Giá: `pending_setup`, `pending_approval`, `approved`.

### 3.4 Cart và checkout COD

Giỏ `custom_cart`. Checkout yêu cầu đăng nhập. Runtime hiện tại chỉ COD. Commit Phase 5 vẫn còn route chuyển khoản/QR/SePay; working tree đã gỡ các route đó. Tài liệu này không mô tả cổng đó là checkout đang phục vụ đơn mới.

### 3.5 Order management

`OrderAdminService`: accept, ship, complete, cancel. Khách hủy qua `CheckoutService::cancel`. Trạng thái enum trên `orders.status`.

### 3.6 Inventory

Tồn nguồn: `product_variants.stock`. Movement: `stock_movements` type `in`/`out`/`adjust`. Cảnh báo thấp: `stock <= min_stock`.

### 3.7 FIFO

Bật khi có `inventory_cost_layers` và `order_item_cost_allocations`. Nhập kho tạo lớp. Checkout phân bổ lớp cũ trước. Hủy hoàn `qty_remaining` và tăng `qty_restored`.

### 3.8 Audit log

`AuditLogService` ghi sau nghiệp vụ thành công nếu bảng có. Không FK tới `admins`. Live chưa có bảng nên chưa ghi trên live.

### 3.9 Reporting

Doanh thu đơn hoàn thành, trạng thái đơn, sản phẩm, tồn, FIFO COGS, lợi nhuận gộp. Ngày lọc Asia/Saigon. Chi tiết công thức ở [07_FEATURE_DOCUMENTATION.md](07_FEATURE_DOCUMENTATION.md).

### 3.10 AI Model Manager

Admin/Mod `ai.manage`. Binding theo feature. Usage dashboard. `usage_pricing` trống nên chưa hiện chi phí tiền.

## 4. Những gì không còn là runtime checkout hiện tại

Working tree không còn:

- `SepayWebhookController`
- `VNPayService`
- route `thanh-toan/checkout_qr/{id}`, `payment-status`, `payment/webhook/sepay`

Commit Phase 5 vẫn còn các file/route đó. Schema live vẫn giữ enum `vnpay` và dữ liệu lịch sử `bank_transfer`. Không mô tả các cổng này là chức năng đặt hàng mới đang hoạt động.

## 5. Liên kết

- [01_PROJECT_OVERVIEW.md](01_PROJECT_OVERVIEW.md)
- [05_DATABASE_DESIGN.md](05_DATABASE_DESIGN.md)
- [06_BUSINESS_PROCESSES.md](06_BUSINESS_PROCESSES.md)

# 07 — Mô tả chức năng

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
Mỗi mục: mục đích, người dùng, điều kiện, quy trình, dữ liệu, quyền, kết quả. Không mô tả chức năng chưa có như đã hoàn thành trên live.

## 1. Storefront

- **Mục đích:** Cửa hàng công khai qD Design
- **Người dùng:** Guest, Customer
- **Điều kiện:** Ứng dụng Laravel chạy
- **Quy trình:** Route storefront → controller → view Blade
- **Dữ liệu:** catalog, products, banners, sliders, content_pages
- **Quyền:** Xem catalog công khai. Giỏ, checkout, `/user*` và gửi chat AI yêu cầu đăng nhập khách
- **Kết quả:** Trang bán hàng

## 2. Catalog

- **Mục đích:** Duyệt sản phẩm theo danh mục, bán chạy, hàng mới, khuyến mãi
- **Người dùng:** Guest, Customer
- **Điều kiện:** Sản phẩm đủ điều kiện bán theo gate hiện tại
- **Quy trình:** Listing + phân trang + lọc
- **Dữ liệu:** `categories`, `products`, `product_variants`
- **Quyền:** Công khai
- **Kết quả:** Danh sách sản phẩm

## 3. Product detail

- **Mục đích:** Xem một sản phẩm
- **Người dùng:** Guest, Customer
- **Điều kiện:** URL `{slug}-p{id}`
- **Quy trình:** `ProductController::view`
- **Dữ liệu:** product, images, variants, reviews đã duyệt
- **Quyền:** Công khai
- **Kết quả:** Trang chi tiết

## 4. Color / size variants

- **Mục đích:** Bán theo màu và size
- **Người dùng:** Guest/Customer chọn; Admin quản lý
- **Điều kiện:** Biến thể `active`
- **Quy trình:** Chọn màu/size; giá và tồn lấy từ `product_variants`
- **Dữ liệu:** `product_variants.sku`, `color_name`, `size_name`, `sale_price`, `stock`
- **Quyền:** Xem công khai; ghi theo quyền sản phẩm
- **Kết quả:** Đúng biến thể vào giỏ

## 5. Cart

- **Mục đích:** Giữ hàng trước khi đặt
- **Người dùng:** Customer
- **Điều kiện:** Đã đăng nhập; session `custom_cart`
- **Quy trình:** Thêm/sửa/xóa trên `custom_cart`; `SyncCartSession`. Guest bị chuyển đăng nhập
- **Dữ liệu:** session; `user_saved_carts` khi có lưu giỏ khách
- **Quyền:** Customer đăng nhập
- **Kết quả:** Giỏ hiện tại

## 6. Checkout COD

- **Mục đích:** Tạo đơn thanh toán khi nhận hàng
- **Người dùng:** Customer
- **Điều kiện:** Đăng nhập; giỏ hợp lệ; payment COD
- **Quy trình:** `/thanh-toan` → `CheckoutService::place` → trừ tồn, tạo đơn, payment, FIFO
- **Dữ liệu:** `orders`, `order_items`, `payments`, `voucher_uses`
- **Quyền:** Customer đăng nhập
- **Kết quả:** Đơn `pending`, thông báo COD
- **Ghi chú:** Working tree chỉ COD. Commit Phase 5 còn chuyển khoản. Live còn đơn lịch sử `bank_transfer`. Không mô tả cổng online là checkout mới đang chạy.

## 7. Voucher

- **Mục đích:** Giảm giá theo mã
- **Người dùng:** Customer dùng; Admin quản lý
- **Điều kiện:** Đăng nhập; mã hợp lệ
- **Quy trình:** Áp mã, kiểm tra lại lúc đặt hàng
- **Dữ liệu:** `vouchers`, `voucher_uses`
- **Quyền:** Dùng: Customer. Quản lý: `voucher.manage` chỉ Admin
- **Kết quả:** `discount_amount` trên đơn

## 8. Loyalty

- **Mục đích:** Tích điểm và hạng
- **Người dùng:** Customer
- **Điều kiện:** Có tài khoản
- **Quy trình:** Xem `/tich-diem`; điểm cộng khi đơn hoàn thành; đảo khi hủy theo service
- **Dữ liệu:** `users.loyalty_*`, `point_logs`
- **Quyền:** Customer
- **Kết quả:** Điểm/hạng cập nhật

## 9. Customer account

- **Mục đích:** Hồ sơ, địa chỉ, điện thoại, đơn của khách
- **Người dùng:** Customer
- **Điều kiện:** `customer.auth`
- **Quy trình:** `/user*`
- **Dữ liệu:** `users`, `user_addresses`, `user_phones`
- **Quyền:** Chủ tài khoản
- **Kết quả:** Thông tin tài khoản

## 10. Order tracking

- **Mục đích:** Khách xem đơn của mình; staff xử lý đơn
- **Người dùng:** Customer; Admin/Mod
- **Điều kiện:** Đúng chủ đơn hoặc `order.manage`
- **Quy trình:** Khách mở chi tiết đơn; staff đổi trạng thái
- **Dữ liệu:** `orders`, `order_items`, `payments`
- **Quyền:** Customer chủ đơn; User không vào `/admin/orders`
- **Kết quả:** Trạng thái hiện tại

## 11. Order status history

- **Mục đích:** Timeline đổi trạng thái
- **Người dùng:** Customer chủ đơn; Admin/Mod
- **Điều kiện:** Bảng `order_status_histories` tồn tại
- **Quy trình:** Ghi cùng transaction đổi trạng thái
- **Dữ liệu:** `order_status_histories`
- **Quyền:** Như xem đơn
- **Kết quả:** Có lịch sử trên DB đã migrate. **Live chưa có bảng**, không backfill đơn cũ

## 12. Product submission

- **Mục đích:** Đề xuất sản phẩm trước khi bán
- **Người dùng:** Admin, Mod gửi; Admin duyệt
- **Điều kiện:** Workflow cột `submission_status` sẵn sàng
- **Quy trình:** draft → pending → approved/rejected → published
- **Dữ liệu:** `products`, `product_submission_history`
- **Quyền:** `product.submit` Admin+Mod; `product.review` chỉ Admin
- **Kết quả:** Đề xuất được duyệt hoặc trả về

## 13. Price approval

- **Mục đích:** Tách định giá khỏi nội dung
- **Người dùng:** Admin
- **Điều kiện:** `product.price`
- **Quy trình:** pending_setup → pending_approval → approved
- **Dữ liệu:** `products.sale_price_status`, `product_sale_price_history`, `product_variants.sale_price`
- **Quyền:** Chỉ Admin
- **Kết quả:** Giá được duyệt hoặc từ chối

## 14. Inventory

- **Mục đích:** Theo dõi tồn theo biến thể
- **Người dùng:** User, Mod, Admin
- **Điều kiện:** `inventory.view`
- **Quy trình:** Xem tồn, tồn thấp `stock <= min_stock`, biến động
- **Dữ liệu:** `product_variants`, `stock_movements`
- **Quyền:** Xem: cả 3 role. Điều chỉnh trực tiếp: Admin
- **Kết quả:** Số tồn hiện tại

## 15. FIFO

- **Mục đích:** Giá vốn theo lô nhập trước
- **Người dùng:** Hệ thống khi checkout/nhập/hủy; Admin/Mod xem báo cáo
- **Điều kiện:** Có bảng lớp và allocation
- **Quy trình:** Tạo lớp khi nhập; phân bổ khi đặt; hoàn khi hủy
- **Dữ liệu:** `inventory_cost_layers`, `order_item_cost_allocations`
- **Quyền:** Tự động theo nghiệp vụ
- **Kết quả:** COGS theo lớp

## 16. Inventory reconciliation

- **Mục đích:** Kiểm đếm rồi mới điều chỉnh
- **Người dùng:** Admin/Mod đếm; Admin duyệt
- **Điều kiện:** Có bảng đối soát
- **Quy trình:** Ghi phiếu pending → Admin approve → adjust
- **Dữ liệu:** `inventory_reconciliations`, `inventory_reconciliation_lines`
- **Quyền:** count Admin+Mod; adjust Admin
- **Kết quả:** Trên test DB đổi tồn khi duyệt. **Live chưa có bảng**

## 17. RBAC

- **Mục đích:** Chặn đúng role ở backend
- **Người dùng:** Admin, Mod, User
- **Điều kiện:** Đăng nhập guard admin
- **Quy trình:** `admin.permission` + kiểm tra thêm trong controller kho/export
- **Dữ liệu:** `admins.level`
- **Quyền:** Ma trận [02_REQUIREMENT_ANALYSIS.md](02_REQUIREMENT_ANALYSIS.md)
- **Kết quả:** Request thiếu quyền bị chuyển về `/admin`

## 18. Audit log

- **Mục đích:** Nhật ký thao tác quản trị
- **Người dùng:** Admin xem; hệ thống ghi
- **Điều kiện:** Bảng tồn tại
- **Quy trình:** Sau nghiệp vụ thành công, sanitizer, ghi log
- **Dữ liệu:** `admin_audit_logs`
- **Quyền:** `audit.view` chỉ Admin
- **Kết quả:** Có log trên test DB. **Live chưa có bảng**

## 19. Report

- **Mục đích:** Báo cáo quản trị
- **Người dùng:** Admin, Mod xem; Admin export
- **Điều kiện:** `order.manage` để xem `/admin/report`
- **Quy trình:** Lọc kỳ Asia/Saigon → `ReportService`
- **Dữ liệu:** orders, order_items, payments, allocations, layers
- **Quyền:** Xem Admin+Mod; export Admin
- **Kết quả:** Doanh thu completed, trạng thái đơn, sản phẩm, tồn, COGS, lợi nhuận gộp
- **Công thức:** xem mục 19.1

### 19.1 Công thức đã xác minh

| Chỉ số | Công thức |
|--------|-----------|
| Doanh thu đơn hoàn thành | `SUM(orders.total)` với `status = completed` |
| Doanh thu hàng bán | `SUM(order_items.line_subtotal)` đơn completed |
| Tiền đã ghi nhận thu | `SUM(payments.received_amount)` đơn completed và `payments.status = paid` |
| COGS | allocation `line_cost × (qty − qty_restored) / qty` của đơn completed |
| Giá trị tồn FIFO | `SUM(qty_remaining × unit_cost)` lớp còn lại |
| Lợi nhuận gộp | doanh thu hàng bán − COGS |

Lợi nhuận gộp không phải lợi nhuận ròng. COD completed không được suy diễn là đã thu đủ.

## 20. AI Model Manager

- **Mục đích:** Chọn model/provider Gemini cho từng feature
- **Người dùng:** Admin, Mod
- **Điều kiện:** `ai.manage`; bảng AI sẵn sàng
- **Quy trình:** Lưu model, key mã hóa, binding feature
- **Dữ liệu:** `ai_models`, `ai_feature_bindings`, `ai_settings`
- **Quyền:** Admin+Mod
- **Kết quả:** Feature dùng model đã gắn. Live mặc định `gemini-3.5-flash`

## 21. AI product description

- **Mục đích:** Bản nháp mô tả
- **Người dùng:** Admin/Mod có `product.manage`
- **Điều kiện:** Có tên sản phẩm; chưa vượt rate limit
- **Quy trình:** Gọi Gemini → trả HTML nháp → người quản trị sửa → lưu form
- **Dữ liệu:** products, ảnh, `ai_usage_logs`
- **Quyền:** Route trong nhóm `product.manage`
- **Kết quả:** Bản nháp; lỗi AI không ghi đè mô tả cũ

## 22. AI usage dashboard

- **Mục đích:** Theo dõi lượt gọi, token, thành công/lỗi
- **Người dùng:** Admin, Mod
- **Điều kiện:** `ai.manage`
- **Quy trình:** `/admin/ai-usage` đọc `ai_usage_logs`
- **Dữ liệu:** `ai_usage_logs`
- **Quyền:** Admin+Mod
- **Kết quả:** Thống kê usage. Chi phí tiền: **chưa có** vì `usage_pricing` trống

## Liên kết

- [02_REQUIREMENT_ANALYSIS.md](02_REQUIREMENT_ANALYSIS.md)
- [06_BUSINESS_PROCESSES.md](06_BUSINESS_PROCESSES.md)
- [08_TESTING_DOCUMENTATION.md](08_TESTING_DOCUMENTATION.md)

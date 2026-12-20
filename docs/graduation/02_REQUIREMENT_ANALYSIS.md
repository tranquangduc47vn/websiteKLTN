# 02 — Phân tích yêu cầu

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
**Quy ước:** Hoàn thành = có route/service/model và được báo cáo phase hoặc code hiện tại xác nhận. Chưa triển khai / chưa đủ dữ liệu = ghi rõ.

## 1. Functional requirements

### 1.1 Storefront — đã hoàn thành

| Mã | Yêu cầu | Bằng chứng |
|----|---------|------------|
| FR-01 | Guest xem trang chủ, danh mục, sản phẩm bán chạy, hàng mới, khuyến mãi | `routes/web.php`, `ProductController` |
| FR-02 | Tìm kiếm `/tim-kiem` và lọc size/màu/giá trên listing | `ProductController::searchSeo`, query `size`/`color` |
| FR-03 | Xem chi tiết `{slug}-p{id}` và biến thể màu/size | route product detail, `product_variants` |
| FR-04 | Đăng ký `/dang-ky`, đăng nhập `/dang-nhap`, quên/đặt lại mật khẩu | route auth storefront |
| FR-05 | Giỏ hàng session `custom_cart`: thêm, sửa, xóa; mọi action giỏ yêu cầu đăng nhập | `CartController`, `CartSessionService` |
| FR-06 | Đặt hàng khi đã đăng nhập | `CheckoutService::place` từ chối nếu chưa có `User` |
| FR-07 | Runtime hiện tại chỉ nhận thanh toán COD | `CheckoutService::isCodPayment`, view checkout COD |
| FR-08 | Áp voucher khi checkout nếu đã đăng nhập | `CheckoutService::applyVoucher`, `MSG_LOGIN_VOUCHER` |
| FR-09 | Khách xem đơn của mình, hủy khi `pending` hoặc `confirmed` | `CheckoutService::cancel` |
| FR-10 | Tài khoản: middleware `customer.auth` cho `/user*` | `routes/web.php` |
| FR-11 | Tích điểm / hạng loyalty | `users.loyalty_*`, `LoyaltyService`, `/tich-diem` |
| FR-12 | Đánh giá sản phẩm | `product_reviews`, route `product/raty` |
| FR-13 | Chat AI / FAQ / chuyển nhân viên; gửi tin yêu cầu đăng nhập khách | bảng `ai_*`, `AiAssistantController::loginRequired` |

### 1.2 Quản trị — đã hoàn thành trên code

| Mã | Yêu cầu | Quyền |
|----|---------|-------|
| FR-20 | Đăng nhập `/admin/login`, guard `admin` | `admin.auth` |
| FR-21 | User xem tồn kho, phiếu nhập, biến động kho | `inventory.view`, `stock.view` |
| FR-22 | Admin/Mod nhập hàng | `stock.receipt` |
| FR-23 | Admin/Mod lập phiếu kiểm đếm | `inventory.count` |
| FR-24 | Chỉ Admin duyệt điều chỉnh tồn | `inventory.adjust` |
| FR-25 | Admin/Mod đề xuất sản phẩm | `product.submit` |
| FR-26 | Chỉ Admin duyệt nội dung đề xuất | `product.review` |
| FR-27 | Chỉ Admin định giá, duyệt giá, công khai | `product.price`, `product.publish` |
| FR-28 | Admin/Mod quản lý sản phẩm/nội dung theo `product.manage` / `content.manage` | Admin + Mod |
| FR-29 | Admin/Mod xử lý đơn: xác nhận, giao, hoàn thành, hủy theo rule | `order.manage` |
| FR-30 | Admin/Mod xem báo cáo `/admin/report` | `order.manage` |
| FR-31 | Chỉ Admin export Excel/PDF | `ExportController` kiểm `ROLE_ADMIN` |
| FR-32 | Chỉ Admin quản lý voucher | `voucher.manage` |
| FR-33 | Chỉ Admin quản lý nhân viên | `staff.manage` |
| FR-34 | Admin/Mod quản lý AI | `ai.manage` |
| FR-35 | Chỉ Admin xem audit log | `audit.view` |
| FR-36 | Tạo bản nháp mô tả sản phẩm bằng AI | `POST admin/products/ai-description`, `product.manage` |

### 1.3 Chưa hoàn thành hoặc chưa chạy trên live

| Mã | Nội dung | Trạng thái xác minh |
|----|----------|---------------------|
| FR-U1 | Lịch sử trạng thái đơn trên live | Code và test DB có `order_status_histories`; live chưa có bảng |
| FR-U2 | Đối soát tồn trên live | Code và test DB có bảng; live chưa có; controller báo chưa có bảng |
| FR-U3 | Audit log trên live | Code và test DB có `admin_audit_logs`; live chưa có; `AuditLogService` bỏ qua nếu thiếu bảng |
| FR-U4 | Ghi nhận tiền COD đã thu khi hoàn thành | 42 đơn COD completed có `payments.received_amount` NULL |
| FR-U5 | Lợi nhuận ròng | Chưa có bảng/chi phí vận hành, vận chuyển, marketing |
| FR-U6 | Ước tính chi phí AI | `usage_pricing` trống |
| FR-U7 | Cổng thanh toán online đang phục vụ checkout mới | Runtime working tree không còn nhận cổng này. Commit Phase 5 vẫn còn route cũ. Không mô tả là chức năng checkout hiện tại |

## 2. Non-functional requirements

| Mã | Yêu cầu | Hiện trạng xác minh |
|----|---------|---------------------|
| NFR-01 | Mật khẩu lưu dạng hash | `users.password_hash`, `admins.password_hash` |
| NFR-02 | CSRF cho form web Laravel | middleware web mặc định; có test CSRF account/cart/order |
| NFR-03 | Không chạy PHPUnit trên `webshop` | `TestDatabaseGuard` |
| NFR-04 | Không migrate live nếu thiếu cờ hiểu rủi ro | `MigrationSafetyGuard` chặn `webshop` |
| NFR-05 | Header bảo mật cơ bản | `SecurityHeaders`: nosniff, SAMEORIGIN, Referrer-Policy; không đặt CSP/HSTS |
| NFR-06 | Trang admin không cache | `Cache-Control: no-store` cho path `admin` |
| NFR-07 | Giỏ không dùng CI_Cart | session `custom_cart` |
| NFR-08 | Thời gian ứng dụng | `config/app.php` timezone `UTC`; báo cáo đổi ngày Asia/Saigon sang UTC |
| NFR-09 | Kiểm thử tự động | PHPUnit; Phase 5 ghi 512 passed |
| NFR-10 | CI GitHub Actions | Chưa có |

## 3. Business rules

1. Giá, tồn, voucher khi đặt hàng lấy lại từ DB, không tin số trên form.
2. Checkout runtime hiện tại chỉ COD. Form trống hoặc `COD` được chấp nhận; giá trị khác bị từ chối với thông báo chỉ hỗ trợ COD.
3. Đặt hàng yêu cầu đăng nhập khách.
4. Trạng thái đơn: `pending`, `confirmed`, `packed`, `completed`, `cancelled`.
5. Admin/Mod: `pending→confirmed`, `confirmed→packed`, hoàn thành từ `confirmed` hoặc `packed`.
6. Admin/Mod không hủy đơn `packed` hoặc `completed`.
7. Khách chỉ hủy đơn của mình khi `pending` hoặc `confirmed`.
8. Hủy đơn hoàn tồn; nếu dòng dùng FIFO thì `FifoInventoryService::restoreForOrderItem`.
9. FIFO phân bổ lúc tạo dòng đơn trong `CheckoutService`, lấy lớp còn hàng theo `received_at`, rồi `id`.
10. Một dòng đơn đã có allocation thì không phân bổ lại; request lặp bị chặn.
11. COGS báo cáo lấy allocation, có trừ `qty_restored`. Không dùng giá bán làm giá vốn.
12. Doanh thu báo cáo = `SUM(orders.total)` đơn `completed`. Đơn hủy không cộng.
13. Tiền đã ghi nhận thu chỉ gồm `payments.status = paid`.
14. Sản phẩm công khai khi `submission_status = published` và đủ điều kiện bán; publish yêu cầu nội dung `approved`, giá `approved`, ảnh đại diện, biến thể active, giá nhập > 0.
15. Duyệt nội dung và duyệt giá là hai bước khác nhau; `product.review` và `product.price` đều chỉ Admin.
16. Phiếu kiểm đếm không đổi tồn. Chỉ Admin duyệt mới `adjustStock`.
17. Nếu tồn hệ thống đổi sau kiểm đếm, không áp số cũ.
18. Nhập kho xác nhận cộng tồn và tạo lớp FIFO từ phiếu nhập.
19. User không vào `/admin/orders`, `/admin/users`, CMS, report.
20. Quyền không khớp danh sách thì mặc định chỉ Admin.

## 4. Actor và quyền hạn

Nguồn: `laravel/app/Support/Admin/AdminPermission.php`.

| Permission | Admin | Mod | User |
|------------|:-----:|:---:|:----:|
| `panel.home`, `order.chat` | Có | Có | Có |
| `inventory.view`, `stock.view` | Có | Có | Có |
| `inventory.count` | Có | Có | Không |
| `inventory.adjust`, `inventory.manage` | Có | Không | Không |
| `stock.receipt` | Có | Có | Không |
| `product.submit` | Có | Có | Không |
| `product.review` | Có | Không | Không |
| `product.price`, `product.publish`, `product.catalog_write` | Có | Không | Không |
| `product.manage`, `content.manage`, `catalog.manage`, `users.manage` | Có | Có | Không |
| `order.manage` | Có | Có | Không |
| `voucher.manage` | Có | Không | Không |
| `staff.manage` | Có | Không | Không |
| `ai.manage` | Có | Có | Không |
| `audit.view` | Có | Không | Không |

Ghi chú xác minh so với đề bài Phase 6:

- Đề bài viết Mod “duyệt hoặc xử lý đề xuất”. Code hiện tại: Mod gửi đề xuất (`product.submit`); duyệt nội dung (`product.review`) chỉ Admin.
- User xem kho theo `inventory.view` / `stock.view`. Nhập hàng là `stock.receipt` của Admin/Mod. User không lập phiếu kiểm đếm.

Customer không dùng `admins.level`. Guest không có quyền tài khoản `/user*`.

## 5. Giới hạn hệ thống

- Live chưa migrate 4 bảng Phase 2/3/4.
- 51 biến thể live có `SUM(stock_movements.qty_change) <> stock`.
- 42 đơn COD hoàn thành chưa có số tiền thu (`received_amount` NULL).
- Lợi nhuận gộp không phải lợi nhuận ròng.
- AI có thể trả bản nháp; người quản trị phải xem và chỉnh trước khi dùng.
- Một số route còn `handlePath` và GET/POST kép để tương thích CI3.
- `laravel/README.md` mô tả migrate cũ hơn số migration hiện có.
- Working tree local còn thay đổi chưa commit về gỡ thanh toán; tài liệu runtime checkout theo file đang chạy, đồng thời ghi lệch với commit Phase 5.

## 6. Yêu cầu bảo mật

- Tách guard khách và guard admin.
- Level lấy từ model/guard, không lấy từ request.
- Middleware `admin.permission` chặn backend; ẩn nút không đủ.
- CSRF trên form web.
- Không đưa API key ra tài liệu hay view.
- `ai_models.api_key_encrypted` lưu key đã mã hóa.
- Audit sanitizer loại secret; Phase 4 có test.
- Export chỉ Admin.
- Rate limit: đăng ký `auth-public` 5/phút theo IP+email; AI admin `ai-admin` 20/phút; tạo mô tả còn rate nội bộ service.
- Header: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`. CSP/HSTS chưa đặt.

## 7. Hiệu năng và độ tin cậy

Đã có trong code:

- Transaction khi đặt hàng, hủy đơn, nhập kho, đối soát, duyệt sản phẩm.
- `lockForUpdate` khi hủy đơn, phân bổ FIFO, duyệt phiếu đối soát.
- Chặn phân bổ FIFO trùng.
- Báo cáo không join làm đếm trùng doanh thu cấp đơn.
- Index trên `orders.status`, `orders.created_at`, `product_variants.sku`, lớp FIFO `(variant_id, received_at, id)`.

Chưa xác minh:

- Không có số đo tải, thời gian phản hồi production, hay SLA.
- Không có GitHub Actions để chạy lại suite trên mỗi push.
- Phase 6 không đo hiệu năng.

## 8. Liên kết

- [01_PROJECT_OVERVIEW.md](01_PROJECT_OVERVIEW.md)
- [03_USE_CASES.md](03_USE_CASES.md)
- [07_FEATURE_DOCUMENTATION.md](07_FEATURE_DOCUMENTATION.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)

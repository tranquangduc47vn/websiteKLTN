# Phase 7.2B — Return Request & Product Inspection

**Ngày:** 2026-12-20 (Asia/Saigon)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** hoàn thành trong phạm vi 7.2B. Dừng tại đây. Không chuyển Phase 7.2C hoặc 7.2D.

Không commit, không push, không merge, không deploy, không migrate database `webshop`.

Audit trước khi có quyết định nghiệp vụ được giữ ở phần cuối báo cáo này. Phần triển khai bên dưới theo các quyết định đã được chốt.

---

## 1. Quyết định nghiệp vụ đã áp dụng

- Chỉ tạo yêu cầu khi `orders.status = completed`. Không bắt buộc vận chuyển `delivered`. Không đổi trạng thái đơn để phục vụ trả hàng.
- Số lượng đã giữ chỗ gồm: `pending`, `accepted`, `waiting_for_customer`, `received`, `inspecting`, `inspection_passed`.
- Không giữ chỗ: `rejected`, `cancelled`, `inspection_failed`.
- Còn được trả = số lượng đã mua − tổng số lượng đang giữ chỗ.
- Số lượng trả phải lớn hơn 0 và không vượt số còn lại.
- Tạo yêu cầu chạy trong transaction, khóa đơn, dòng đơn, yêu cầu và dòng trả liên quan.
- Khách chỉ hủy khi `pending` hoặc `waiting_for_customer`.
- Khách bổ sung thông tin khi `waiting_for_customer`. Hệ thống lưu nội dung, người gửi, thời gian. Không tự đổi trạng thái. Admin/Mod chuyển `waiting_for_customer` → `accepted`.
- Luồng chính: `pending` → `accepted` → `received` → `inspecting` → `inspection_passed` hoặc `inspection_failed`.
- `inspection_failed` là trạng thái cuối. Không kiểm tra lại trên cùng yêu cầu.

Các cạnh phụ được dùng để các trạng thái phụ có đường vào, không mở thêm bước ngoài phạm vi đã chốt:

- `pending` → `waiting_for_customer` hoặc `rejected`
- `waiting_for_customer` → `rejected`
- `pending` → `cancelled` và `waiting_for_customer` → `cancelled` do khách
- Từ chối bắt buộc có lý do
- Khi nhận hàng, số lượng thực nhận phải từ 1 đến số lượng yêu cầu. Số giữ chỗ vẫn theo số lượng yêu cầu cho đến khi yêu cầu bị giải phóng.

---

## 2. Schema

Migration `2026_12_20_220000_create_order_return_tables.php` chỉ chạy trên `webshop_variant_checkout_e2e_test` sau khi `SELECT DATABASE()` xác nhận đúng database đó.

- `order_return_requests`: đơn, khách, trạng thái, lý do, ghi chú, lý do từ chối
- `order_return_request_items`: dòng đơn, số lượng yêu cầu, số lượng thực nhận, ghi chú kiểm tra
- `order_return_status_histories`: lịch sử chỉ ghi thêm, có người thực hiện và thời gian
- `order_return_supplements`: nội dung bổ sung, người gửi, thời gian
- `order_return_attachments`: tên file minh chứng

Không có bảng hoàn tiền. Không sửa `payments`, tồn kho, `stock_movements`, hay FIFO.

Live `webshop` không có các bảng này.

---

## 3. File thay đổi trong Phase 7.2B

Tạo:

- `laravel/database/migrations/2026_12_20_220000_create_order_return_tables.php`
- `laravel/app/Support/Storefront/ReturnStatus.php`
- `laravel/app/Models/OrderReturnRequest.php`
- `laravel/app/Models/OrderReturnRequestItem.php`
- `laravel/app/Models/OrderReturnStatusHistory.php`
- `laravel/app/Models/OrderReturnSupplement.php`
- `laravel/app/Models/OrderReturnAttachment.php`
- `laravel/app/Services/OrderReturnService.php`
- `laravel/app/Http/Controllers/Storefront/ReturnController.php`
- `laravel/app/Http/Controllers/Admin/ReturnController.php`
- `laravel/resources/views/site/user/returns/index.blade.php`
- `laravel/resources/views/site/user/returns/create.blade.php`
- `laravel/resources/views/site/user/returns/show.blade.php`
- `laravel/resources/views/admin/returns/index.blade.php`
- `laravel/resources/views/admin/returns/detail.blade.php`
- `laravel/tests/Feature/Order/ReturnInspectionPhase72bTest.php`

Sửa:

- `laravel/routes/web.php` — chỉ thêm route trả hàng. Các thay đổi payment có sẵn trong file được giữ nguyên.
- `laravel/app/Support/Admin/AdminPermission.php`
- `laravel/resources/views/layouts/admin/sidebar.blade.php`
- `laravel/resources/views/site/user/index.blade.php`
- `laravel/resources/views/site/user/order_detail.blade.php`
- `laravel/app/Http/Controllers/Storefront/UserController.php`

Không sửa logic shipment Phase 7.2A, không gọi `FifoInventoryService::restorePartialForOrderItem`, không sửa `.env`, không sửa `TestDatabaseGuard`.

---

## 4. RBAC và bảo mật

- Khách phải đăng nhập. Chỉ tạo và xem yêu cầu của đơn có `orders.user_id` trùng tài khoản.
- Khách khác nhận 404 hoặc bị từ chối, không xem được ảnh minh chứng của yêu cầu người khác.
- Khách không có endpoint đổi trạng thái.
- Admin và Mod có `order.manage` được xem và xử lý.
- User kho không có `order.manage`, bị chuyển về trang chủ admin.
- Route khách nằm trong `customer.auth`. Route admin nằm trong `admin.permission:order.manage`.
- Form dùng CSRF.
- Ảnh chỉ nhận JPG, PNG, GIF, WEBP qua `UploadImage`. File không hợp lệ bị bỏ qua. Ảnh được phục vụ qua route có kiểm tra quyền, không đoán tên file của yêu cầu khác.

---

## 5. Kiểm thử

Trước migration và trước PHPUnit:

- Database migration thực tế: `webshop_variant_checkout_e2e_test`
- PHPUnit mặc định: sqlite `:memory:`
- Feature test: `webshop_variant_checkout_e2e_test`
- `.env` vẫn trỏ `webshop`

Kết quả:

- `ReturnInspectionPhase72bTest`: 13 tests, pass
- `ShipmentTrackingPhase72aTest`: 9 tests, 128 assertions, pass
- Full suite: **498 tests, 3627 assertions, 0 failed**

498 = 485 của Phase 7.2A + 13 test mới. Chênh lệch 512 xuống 485 đã giải thích ở lần audit trước: 38 test thanh toán bị xóa trong working tree, cộng 11 test được thêm trước 7.2B. Không khôi phục test thanh toán.

Các test 7.2B bao phủ đơn `completed`, IDOR, giới hạn số lượng, yêu cầu thứ hai không vượt số đã giữ chỗ, giải phóng số lượng khi hủy/từ chối/kiểm tra không đạt, hủy đúng trạng thái, bổ sung không đổi trạng thái, quyền Admin/Mod/User, transition sai, thiếu lý do từ chối, không mở lại `inspection_failed`, không đổi payment/tồn/movement/FIFO, upload ảnh, và vận chuyển 7.2A vẫn chạy.

PHPUnit chạy trong một transaction nên test “yêu cầu thứ hai” là lần gửi sau khi yêu cầu đầu đã giữ chỗ, không phải hai tiến trình song song. Service vẫn khóa bản ghi trong transaction để hai yêu cầu đồng thời phải xếp hàng.

Không có browser automation. Giao diện được kiểm tra bằng HTML của feature test.

---

## 6. Giới hạn

- Live chưa có bảng trả hàng. Màn live sẽ báo chức năng chưa sẵn sàng cho đến khi được duyệt migrate.
- Chưa hoàn tiền.
- Chưa nhập lại kho.
- Kiểm tra đạt không tự hoàn tiền và không cộng tồn.
- Không đổi shipment tracking.
- Ảnh minh chứng tối đa 3 file mỗi lần gửi.
- Test upload để lại file trong `upload/returns` vì rollback database không xóa file. Các file test đã được xóa sau khi chạy.

---

## 7. Xác nhận database

Sau migration test và PHPUnit, live `webshop`:

- 41 bảng
- không có bảng trả hàng
- không có bảng shipment
- orders 102, payments 102
- tồn 332, movements 255, allocations 154, layers 126
- 73 đơn completed, đều có `user_id`

Database test có 52 bảng sau khi thêm 5 bảng trả hàng.

Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`.

---

## 8. Audit trước quyết định

Phần này ghi lại lần dừng trước khi người dùng chốt quy tắc. Khi đó chưa code vì “giao thành công”, điều kiện hủy, bổ sung thông tin, kiểm tra lại và số lượng giữ chỗ chưa rõ. Các điểm đó đã được chốt và triển khai như mục 1.

Phase 7.2B dừng tại đây. Không triển khai hoàn tiền 7.2C hoặc nhập kho 7.2D.

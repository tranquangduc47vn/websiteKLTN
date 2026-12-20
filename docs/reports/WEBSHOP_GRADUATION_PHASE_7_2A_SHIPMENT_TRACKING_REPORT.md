# Phase 7.2A — Internal Shipment Tracking

**Ngày:** 2026-12-20 (Asia/Saigon)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Phạm vi:** chỉ theo dõi vận chuyển nội bộ. Không làm đổi/trả, hoàn tiền, hay nhập lại kho.  
**Kết luận:** hoàn thành trong phạm vi 7.2A. Dừng tại đây, không chuyển Phase 7.2B.

Không commit, không push, không merge, không deploy, không migrate database `webshop`.

---

## 1. Audit trước khi code

- Đơn hàng dùng model `Transaction`, bảng `orders`.
- Trạng thái đơn: `pending`, `confirmed`, `packed`, `completed`, `cancelled`.
- `OrderAdminService::ship()` đổi `confirmed` → `packed`. Đây là trạng thái đơn, không phải bản ghi vận chuyển.
- Hủy đơn bị chặn khi `packed` hoặc `completed`.
- Admin đơn hàng đi qua `TransactionController` và quyền `order.manage` = Admin + Mod. User kho bị chuyển về trang chủ admin.
- Khách xem chi tiết đơn qua `UserController::orderDetail` và `AccountService::ownedTransaction`.
- Checkout runtime hiện tại tạo payment COD, không ghi `received_amount`.
- Live `webshop` trước và sau phase: 41 bảng, không có `order_shipments` hay `order_shipment_histories`.
- Không có cấu trúc vận chuyển sẵn để tái sử dụng. Cần hai bảng mới.

`laravel/routes/web.php` đã có thay đổi payment chưa commit từ trước. Phase này không sửa file đó. Cập nhật vận chuyển đi qua route sẵn có `admin/orders/{path}`.

---

## 2. File đã tạo hoặc sửa

Tạo:

- `laravel/database/migrations/2026_12_20_210000_create_order_shipments_tables.php`
- `laravel/app/Models/OrderShipment.php`
- `laravel/app/Models/OrderShipmentHistory.php`
- `laravel/app/Support/Admin/ShipmentStatus.php`
- `laravel/app/Services/OrderShipmentService.php`
- `laravel/tests/Feature/Order/ShipmentTrackingPhase72aTest.php`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_7_2A_SHIPMENT_TRACKING_REPORT.md`

Sửa:

- `laravel/app/Models/Transaction.php`
- `laravel/app/Services/OrderAdminService.php`
- `laravel/app/Http/Controllers/Admin/TransactionController.php`
- `laravel/app/Http/Controllers/Storefront/UserController.php`
- `laravel/resources/views/admin/orders/detail.blade.php`
- `laravel/resources/views/admin/orders/index.blade.php`
- `laravel/resources/views/site/user/order_detail.blade.php`
- `laravel/resources/views/site/user/index.blade.php` — cache CSS `account-luxury.css?v=13`
- `assets/site/css/account-luxury.css` — `laravel/public/assets/site/css/account-luxury.css` trỏ cùng file này

Không sửa `.env`, `TestDatabaseGuard`, payment routes, hay logic COD.

---

## 3. Schema và migration

Migration chỉ chạy trên database test `webshop_variant_checkout_e2e_test`, sau khi `SELECT DATABASE()` xác nhận đúng tên đó.

### `order_shipments`

Một đơn có tối đa một bản ghi vận chuyển.

- `order_id` unique, FK `orders.id`, cascade delete
- `status`
- `carrier_name`, `tracking_code` nullable — chỉ lưu khi nhân viên nhập, không tự sinh mã
- `shipped_at`, `delivered_at`
- `note`
- `updated_by_admin_id`
- `created_at`, `updated_at`

### `order_shipment_histories`

Chỉ ghi thêm. Model chặn sửa và xóa.

- `order_shipment_id`, `order_id`
- `from_status`, `to_status`
- `carrier_name`, `tracking_code`
- `actor_type`, `actor_id`, `actor_name`
- `note`, `created_at`

Live không có hai bảng này. Khi chưa có bảng, màn hình hiện “Chưa có dữ liệu vận chuyển” và không ghi dữ liệu.

---

## 4. Quy tắc trạng thái vận chuyển

Trạng thái vận chuyển tách khỏi `orders.status`. Cập nhật vận chuyển không đổi trạng thái đơn, không đổi payment, không đổi tổng tiền.

Chỉ đơn `confirmed`, `packed`, hoặc `completed` được mở theo dõi. Đơn `pending` hoặc `cancelled` bị chặn.

Luồng:

- chưa có bản ghi → `awaiting_shipment` (Chờ gửi hàng)
- `awaiting_shipment` → `shipped` (Đã gửi hàng), ghi `shipped_at` nếu chưa có
- `shipped` → `in_transit` (Đang vận chuyển)
- `in_transit` → `delivered` (Giao thành công), ghi `delivered_at`
- `in_transit` → `failed` (Giao không thành công)
- `failed` → `in_transit` (giao lại)
- `delivered` là bước cuối

Nhảy bước, lặp lại cùng trạng thái, hoặc gửi trạng thái lạ đều bị từ chối và không ghi thêm lịch sử.

Mỗi lần chuyển thành công lưu người thực hiện, thời gian, ghi chú, đơn vị vận chuyển và mã vận đơn nếu có. Nếu chưa có mã, giao diện hiện “Chưa có mã vận đơn”.

Luồng đơn hiện tại giữ nguyên: xác nhận, bàn giao shipper (`packed`), hoàn thành. Test xác nhận `packed` và `completed` không bị thay bằng trạng thái vận chuyển.

---

## 5. RBAC

- Khách chỉ xem vận chuyển trên đơn mà `ownedTransaction` chấp nhận: đúng `user_id`, hoặc session access hợp lệ với đơn chưa gắn tài khoản.
- Khách không có form sửa vận chuyển. POST `/admin/orders/shipment/{id}` khi chưa đăng nhập admin bị chuyển về đăng nhập admin.
- Admin và Mod có `order.manage` được xem và cập nhật.
- User kho không có `order.manage`, bị chặn ở middleware và bị service từ chối nếu gọi thẳng.
- Quyền lấy từ guard admin, không lấy từ request.

---

## 6. PHPUnit

Trước khi chạy test:

- `phpunit.xml`: sqlite `:memory:`
- Feature test MySQL: `webshop_variant_checkout_e2e_test`
- `SELECT DATABASE()` trên kết nối feature = `webshop_variant_checkout_e2e_test`
- `.env` `DB_DATABASE` vẫn là `webshop`, khác database test
- Không chạy `migrate:fresh`, `db:wipe`, hay `Schema::dropAllTables()`

Lần chạy full suite đầu có 2 fail do Blade đã compile còn nội dung cũ: trang checkout vẫn hiện VietQR, trang admin chưa có `event.persisted`. Source hiện tại đã đúng. Sau `php artisan view:clear`, hai test đó pass. Không nới assertion.

Kết quả cuối:

- `ShipmentTrackingPhase72aTest`: 9 tests, 128 assertions, pass
- Full suite: **485 tests, 3465 assertions, 0 failed**

Số test thấp hơn mốc 512 của Phase 5 vì working tree đã xóa một phần test thanh toán từ trước Phase 7.2A. Phase này không khôi phục các test đó.

Các test 7.2A bao phủ:

- chuyển trạng thái hợp lệ, lưu lịch sử, actor và thời gian
- chặn chuyển trạng thái không hợp lệ
- đơn `pending` không mở vận chuyển
- khách xem đơn của mình, không xem đơn người khác
- khách thấy “Chưa có dữ liệu vận chuyển” khi chưa có bản ghi
- User kho và khách không cập nhật được
- Admin và Mod cập nhật được
- COD và tổng đơn không đổi
- luồng `accept` / `ship` / `complete` vẫn đổi `orders.status` riêng
- lịch sử vận chuyển không sửa, không xóa được

Không có browser automation trong môi trường này. Giao diện được kiểm tra bằng HTML trả về từ feature test, chưa click trên trình duyệt thật.

---

## 7. Vấn đề còn lại

- Live `webshop` chưa có bảng vận chuyển. Màn live sẽ hiện chưa có dữ liệu cho đến khi được duyệt migrate. Phase này không migrate live.
- Không tích hợp API hãng vận chuyển.
- Không tự tạo mã vận đơn.
- Đổi/trả, hoàn tiền COD, kiểm tra hàng và nhập lại kho vẫn dừng từ Phase 7.2, chưa làm trong 7.2A.
- Đơn `completed` vẫn được cập nhật vận chuyển nếu đã xác nhận trước đó, vì hoàn thành đơn không tự ghi giao hàng thành công.
- Chưa có test riêng cho đơn xem bằng session khi `user_id` trống. Quyền xem vẫn dùng `ownedTransaction` hiện có.

---

## 8. Xác nhận database `webshop`

Đọc lại sau migration test và sau PHPUnit:

- database: `webshop`
- 41 bảng
- không có `order_shipments`
- không có `order_shipment_histories`
- không có `order_status_histories`
- orders 102, payments 102
- tồn 332, allocations 154
- 42 đơn COD completed vẫn `received_amount` NULL

Database test sau migration: 47 bảng, có hai bảng vận chuyển mới. Test dùng transaction và rollback.

Phase 7.2A dừng tại đây. Chờ xem báo cáo. Không chuyển Phase 7.2B.

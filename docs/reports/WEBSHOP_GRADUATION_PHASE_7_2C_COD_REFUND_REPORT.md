# Phase 7.2C — COD Manual Refund

**Ngày:** 2026-12-20 (Asia/Saigon)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** hoàn thành trong phạm vi 7.2C. Dừng tại đây. Không chuyển Phase 7.2D.

Không commit, không push, không merge, không deploy, không migrate database `webshop`.

Phần audit trước khi chốt công thức được giữ ở cuối báo cáo.

---

## 1. Quyết định đã áp dụng

- Giảm giá phân bổ theo tỷ trọng `line_subtotal`.
- Làm tròn bằng largest remainder. Tổng giảm giá phân bổ bằng đúng `orders.discount_amount`.
- Giảm giá không vượt tổng giá trị hàng và không vượt từng dòng.
- Hoàn một phần dựa trên giá thực trả sau phân bổ.
- Admin không nhập số tiền hoàn thay công thức. Số xác nhận phải bằng số công thức.
- Số lượng hoàn không vượt `qty_inspection_passed`.
- Không mặc định số thực nhận đều đạt.
- Không sửa `payments.received_amount`.
- Mỗi đơn COD có một bản xác minh thu tiền.
- 42 đơn COD cũ có `received_amount` NULL phải được Admin xác minh từng đơn.
- Tổng hoàn của một đơn không vượt số COD đã xác minh.
- 31 đơn chuyển khoản lịch sử nằm ngoài phase này.
- Không hoàn phí vận chuyển.

Checkout hiện lưu voucher thành một số nguyên trên `orders.discount_amount`:

- Voucher phần trăm: `round(cartTotal * value / 100)`, rồi cắt theo `max_discount` nếu có
- Voucher cố định: `discount_value`
- Cả hai đều không vượt giá trị giỏ

Công thức hoàn tiền dùng số đã lưu, không tính lại voucher. Không gặp cách tính voucher nào ngoài hai loại này.

---

## 2. Công thức

Đơn vị tính là phần trăm đồng, tức số tiền nhân 100, để cộng trừ không lệch.

1. Cơ sở dòng = `line_subtotal`. Kiểm tra bằng `unit_price * qty`.
2. Tổng cơ sở = tổng `line_subtotal`.
3. Phân bổ `discount_amount` theo tỷ trọng từng dòng bằng largest remainder.
4. Giá thực trả của dòng = cơ sở dòng − giảm giá phân bổ.
5. Chia giá thực trả của dòng cho `qty` mua, cũng bằng largest remainder, thành đơn giá từng chiếc.
6. Tiền hoàn = tổng đơn giá của số chiếc đang hoàn, tính tiếp từ số chiếc đã hoàn trước đó trên cùng dòng.

Ví dụ kiểm thử:

- Ba dòng tỷ trọng 100.00, 200.00, 300.00, giảm 100.00. Phân bổ 16.67, 33.33, 50.00. Tổng đúng 100.00.
- Dòng giá thực trả 100.00, mua 3. Hoàn 1 chiếc được 33.34. Hoàn 2 chiếc còn lại được 66.66. Cộng lại đúng 100.00.
- Voucher phần trăm 10%, voucher cố định 20.000, và voucher phần trăm 50% bị cắt bởi `max_discount` 15.000 đều cho tổng giảm giá phân bổ khớp đơn.

Phí vận chuyển không nằm trong tiền hoàn.

---

## 3. Số lượng kiểm tra

Thêm cột `order_return_request_items.qty_inspection_passed`.

Khi kết thúc kiểm tra, Admin phải nhập số lượng đạt cho từng dòng:

- Không âm
- Không vượt `qty_received`
- `inspection_passed` cần tổng số đạt lớn hơn 0
- `inspection_failed` yêu cầu mọi dòng có số đạt bằng 0

Hồ sơ hoàn tiền lấy `qty_inspection_passed` trừ số lượng đã nằm trong hồ sơ hoàn chưa bị từ chối.

---

## 4. Schema

Migration `2026_12_20_230000_create_cod_refund_tables.php` chỉ chạy trên `webshop_variant_checkout_e2e_test` sau khi xác nhận `SELECT DATABASE()`.

- `order_cod_verifications`: một dòng cho mỗi đơn, số tiền xác minh, Admin, thời điểm, ghi chú, chứng từ
- `order_refunds`: yêu cầu trả, trạng thái, số tiền công thức, snapshot số đã xác minh, số thực hoàn, thời gian, phương thức, mã tham chiếu, chứng từ
- `order_refund_items`: số lượng hoàn, giảm giá phân bổ, giá thực trả dòng, tiền hoàn dòng
- `order_refund_histories`: lịch sử chỉ ghi thêm

Trạng thái: `pending_verification`, `verified`, `refund_pending`, `refunded`, `rejected`.

`refunded` chỉ được ghi sau khi Admin xác nhận đã hoàn ngoài hệ thống.

---

## 5. RBAC

- Admin: xác minh COD, duyệt số tiền, xác nhận hoàn tiền, từ chối hồ sơ
- Mod: xem hồ sơ và lập hồ sơ từ yêu cầu kiểm tra đạt; không xác minh tiền thu, không duyệt, không xác nhận hoàn tiền
- Khách: xem trạng thái hoàn tiền trên yêu cầu trả của mình
- User kho không vào được route `order.manage`

Xác minh và xác nhận dùng quyền `order.refund.verify` và `order.refund.confirm`, chỉ Admin.

---

## 6. File

Tạo:

- `laravel/database/migrations/2026_12_20_230000_create_cod_refund_tables.php`
- `laravel/app/Support/Payment/LargestRemainder.php`
- `laravel/app/Support/Payment/RefundStatus.php`
- `laravel/app/Services/OrderRefundCalculator.php`
- `laravel/app/Services/OrderRefundService.php`
- `laravel/app/Models/OrderCodVerification.php`
- `laravel/app/Models/OrderRefund.php`
- `laravel/app/Models/OrderRefundItem.php`
- `laravel/app/Models/OrderRefundHistory.php`
- `laravel/app/Http/Controllers/Admin/RefundController.php`
- `laravel/resources/views/admin/refunds/index.blade.php`
- `laravel/resources/views/admin/refunds/detail.blade.php`
- `laravel/tests/Unit/Payment/OrderRefundCalculatorTest.php`
- `laravel/tests/Feature/Order/CodRefundPhase72cTest.php`

Sửa để ghi số lượng kiểm tra đạt, mở hồ sơ hoàn tiền, và hiện trạng thái cho khách. Route payment trong working tree được giữ nguyên.

Không gọi FIFO restore. Không đổi shipment tracking. Không đổi trạng thái đơn.

---

## 7. Kiểm thử

Trước migration và PHPUnit, database test thực tế là `webshop_variant_checkout_e2e_test`. PHPUnit mặc định sqlite `:memory:`. `.env` vẫn trỏ `webshop`.

- `OrderRefundCalculatorTest`: 2 tests, pass
- `CodRefundPhase72cTest`: 6 tests, 122 assertions, pass
- `ReturnInspectionPhase72bTest`: 13 tests, pass
- Full suite: **506 tests, 3752 assertions, 0 failed**
- `CodRefundPhase72cTest` sau khi thêm assertion chống xác nhận lần hai: 6 tests, 122 assertions, pass

Test bao phủ voucher phần trăm, voucher cố định, `max_discount`, largest remainder, hoàn một phần nhiều sản phẩm, không hoàn khi chưa ghi số lượng đạt, COD NULL phải xác minh, Mod bị chặn, trần số tiền đã xác minh, không lập hồ sơ trùng, không xác nhận hoàn tiền lần hai, không sửa `received_amount`, không đổi tồn, movement, allocation, trạng thái đơn.

Khóa transaction được dùng khi xác minh, lập hồ sơ và xác nhận. PHPUnit chạy trong một transaction nên test đồng thời là lần gửi thứ hai sau khi lần đầu đã ghi, không phải hai tiến trình song song.

Không có browser automation.

---

## 8. Database safety

Live `webshop` sau triển khai:

- 41 bảng
- không có bảng return hoặc refund
- orders 102, payments 102
- tồn 332, movements 255, allocations 154, layers 126
- 42 đơn COD completed vẫn `received_amount` NULL

Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`.

Live chưa dùng được hoàn tiền cho đến khi được duyệt migrate.

---

## 9. Giới hạn

- Chưa nhập lại kho
- Chưa hoàn phí vận chuyển
- Đơn chuyển khoản lịch sử không hoàn trong phase này
- Xác minh COD không ghi đè `payments.received_amount`
- Mỗi đơn chỉ có một bản xác minh; chưa hỗ trợ sửa số đã xác minh

---

## 10. Audit trước khi chốt

Lần trước dừng vì voucher chỉ lưu ở cấp đơn và `line_subtotal` là giá trước giảm. Người dùng đã chọn phân bổ theo tỷ trọng dòng và largest remainder. Phần đó đã được triển khai như các mục trên.

Phase 7.2C dừng tại đây. Không triển khai Phase 7.2D.

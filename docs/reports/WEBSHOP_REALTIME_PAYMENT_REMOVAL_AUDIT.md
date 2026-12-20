# Webshop — Audit gỡ thanh toán real-time (Phase A)

**Ngày:** 2026-12-20  
**Trạng thái:** Audit xong. **Chưa sửa code, chưa xóa file, chưa backup, chưa đổi database.**  
**Chờ xác nhận** trước Phase B.

---

## 1. Kết luận audit

Tích hợp real-time hiện có hai lớp khác nhau:

| Cổng | Trạng thái trong code | Route đang chạy |
|------|------------------------|-----------------|
| **SePay + VietQR chuyển khoản** | Đã nối vào checkout | Có: QR, poll trạng thái, webhook |
| **VNPay** | Service, chữ ký, config, test, enum đã có | **Không** có route checkout / Return / IPN |

Checkout hiện cho khách chọn **COD** hoặc **Chuyển khoản (VietQR)**. SePay webhook xác nhận `bank_transfer` thành `paid`. VNPay chưa được gắn vào form đặt hàng.

Database live `webshop` (chỉ đọc):

| Hạng mục | Giá trị |
|----------|---------|
| Bảng | 41 |
| Tổng dòng | 1439 |
| Đơn / payment | 102 / 102 |
| `payments.method` | `enum('cod','bank_transfer','vnpay')` |
| COD | 60 |
| `bank_transfer` + `paid` | 36 |
| `bank_transfer` + `pending` | 6 |
| `vnpay` | 0 |

Có **42 payment chuyển khoản cũ**, trong đó **6 đơn đang pending**. Không được xóa các dòng này. Không được thu hẹp enum nếu còn dữ liệu `bank_transfer`.

`laravel/.env` hiện **không chứa** các khóa `SEPAY_*`, `VNPAY_*`, `SHOP_VIETQR_*`. Giá trị secret không được đọc ra báo cáo.

Không có Job, Event, Listener, Command, hay `routes/api.php` phục vụ VNPay/SePay.

PHPUnit feature checkout dùng `LegacyMysqlTestCase` với `WEBSHOP_TEST_DATABASE=webshop_variant_checkout_e2e_test`, có chặn database `webshop`. Unit VNPay dùng SQLite theo `phpunit.xml`.

---

## 2. File đề xuất XÓA

Chỉ xóa khi xác nhận các file này không còn được COD hay tra cứu lịch sử dùng.

### SePay / webhook / QR checkout

| File | Lý do |
|------|--------|
| `laravel/app/Http/Controllers/Payment/SepayWebhookController.php` | Chỉ nhận webhook SePay |
| `laravel/app/Services/Payment/SepayWebhookService.php` | Chỉ xác nhận giao dịch SePay |
| `laravel/config/sepay.php` | Config SePay |
| `laravel/resources/views/site/order/checkout_qr.blade.php` | Trang QR + poll real-time |
| `laravel/tests/Feature/Order/PaymentWebhookTest.php` | Test webhook SePay |
| `docs/PAYMENT-WEBHOOK.md` | Hướng dẫn webhook SePay |

### VNPay

| File | Lý do |
|------|--------|
| `laravel/app/Services/Payment/VNPayService.php` | Tạo URL, verify chữ ký |
| `laravel/app/Support/Payment/VNPay/VNPaySignature.php` | Chữ ký VNPay |
| `laravel/app/Support/Payment/VNPay/VNPayReference.php` | Mã tham chiếu VNPay |
| `laravel/config/vnpay.php` | Config VNPay |
| `laravel/tests/Unit/Payment/VNPayServiceTest.php` | Test VNPay |
| `laravel/tests/Unit/Payment/VNPaySignatureTest.php` | Test chữ ký |
| `laravel/tests/Unit/Payment/VNPayReferenceTest.php` | Test reference |
| `assets/site/img/vnpay-mark.svg` | Logo footer VNPay |
| `laravel/public/assets/site/img/vnpay-mark.svg` | Bản public của logo trên |

### Tài liệu VNPay lịch sử — đề xuất GIỮ

Các file `docs/reports/VNPAY_PHASE_*.md` là báo cáo cũ, không phải code chạy. Đề xuất giữ để không mất lịch sử kỹ thuật.

---

## 3. File đề xuất SỬA

Các file này còn dùng cho COD, đơn hàng, admin, hoặc lịch sử. **Không xóa.**

| File | Việc sẽ làm |
|------|-------------|
| `laravel/routes/web.php` | Gỡ `payment/webhook/sepay`, `checkout_qr`, `payment-status` |
| `laravel/bootstrap/app.php` | Gỡ CSRF exception webhook SePay |
| `laravel/app/Http/Controllers/Storefront/OrderController.php` | Gỡ QR/poll; checkout chỉ COD |
| `laravel/app/Services/CheckoutService.php` | Chỉ tạo payment COD; từ chối chuyển khoản/VNPay; gỡ tạo QR SePay/VietQR |
| `laravel/app/Services/Checkout/CheckoutResult.php` | Gỡ `REDIRECT_QR` nếu không còn dùng |
| `laravel/app/Http/Requests/Storefront/CheckoutRequest.php` | Chỉ chấp nhận COD |
| `laravel/app/Support/Storefront/Urls.php` | Gỡ `checkoutQr()` nếu không còn dùng |
| `laravel/resources/views/site/order/index.blade.php` | Gỡ lựa chọn chuyển khoản |
| `laravel/resources/views/layouts/storefront/footer.blade.php` | Gỡ logo VNPay |
| `laravel/resources/views/layouts/storefront/sub.blade.php` | Gỡ `checkout_qr` khỏi layout ẩn sidebar |
| `laravel/.env.example` | Gỡ `SEPAY_*`, `VNPAY_*`; `SHOP_VIETQR_*` chỉ phục vụ QR |
| `laravel/config/shop.php` | Gỡ block `vietqr` nếu QR checkout bị gỡ |
| `assets/site/css/layout-chrome-2026.css` | Gỡ style `.wf-chrome-footer__vnpay` |
| `laravel/public/assets/site/css/layout-chrome-2026.css` | Cùng file CSS nếu junction/public lệch |
| `laravel/tests/Feature/Order/OrderTest.php` | Đổi test chuyển khoản/QR sang từ chối + COD |
| `laravel/tests/Feature/Account/AccountTest.php` | Gỡ assertion trang QR nếu route bị gỡ |
| `laravel/app/Services/Simulation/HistorySimulationService.php` | Hiện tạo đơn chuyển khoản và gọi webhook SePay; phải chuyển sang COD-only nếu webhook bị xóa |
| `laravel/app/Services/Simulation/HistorySimulationVerifier.php` | Giữ kiểm tra lịch sử `bank_transfer`; bỏ phụ thuộc webhook mới |

### Giữ nguyên để tra cứu lịch sử

| File | Lý do giữ |
|------|-----------|
| `laravel/app/Models/Payment.php` | Còn `METHOD_BANK`, status `pending/paid/review/mismatch` cho đơn cũ |
| `laravel/app/Models/Transaction.php` | `isBankTransfer()`, hằng số form cũ |
| `laravel/app/Support/Payment/BankTransfer.php` | Đọc mã `WEB{id}` trên đơn cũ |
| `laravel/app/Services/OrderAdminService.php` | Admin vẫn lọc/hiển thị Chuyển khoản |
| `laravel/resources/views/admin/orders/detail.blade.php` | Tra cứu payment cũ, gồm nguồn webhook đã lưu |
| `laravel/resources/views/admin/orders/index.blade.php` | Lọc COD / chuyển khoản |
| `laravel/resources/views/admin/users/detail.blade.php` | Hiển thị phương thức đơn cũ |
| `laravel/resources/views/site/user/order_detail.blade.php` | Khách xem lịch sử chuyển khoản |
| `laravel/database/migrations/2026_11_26_120000_add_vnpay_to_payments_method_enum.php` | Migration đã chạy; không xóa lịch sử schema |
| `laravel/database/migrations_quarantine/2026_10_20_120000_add_bank_transfer_payment_columns_to_transaction_table.php` | Cột payment cũ |
| `laravel/app/Database/MigrationSafetyGuard.php` | Guard migration cũ |

Admin order detail đang ghi “Xác nhận bằng webhook” khi đơn cũ đã `paid`. Đây là thông tin lịch sử, đề xuất giữ.

---

## 4. Schema / database

**Đề xuất không tạo migration và không chạy migration.**

Lý do:

- Còn 42 payment `bank_transfer`.
- Enum còn `vnpay` dù chưa có dòng VNPay; thu hẹp enum là thay đổi schema không cần thiết để tắt cổng.
- User yêu cầu không xóa bảng/cột chỉ vì trước đây dùng cho VNPay/SePay.
- User yêu cầu dừng trước khi đổi database production.

Phase B nếu được duyệt:

1. Backup database `webshop` ra file SQL mới, không ghi đè Golden Backup.
2. Không `migrate:fresh`, `db:wipe`, `dropAllTables`.
3. Không sửa/xóa dòng `orders` / `payments`.

6 đơn `bank_transfer` + `pending` sẽ **không còn** được webhook xác nhận tự động. Việc xử lý các đơn này (để pending, hủy, hay admin xử lý tay) cần quyết định riêng. Audit này **không** đề xuất tự đổi trạng thái.

---

## 5. Cấu hình sẽ gỡ khỏi template

Từ `laravel/.env.example`:

- `SEPAY_ENABLED`, `SEPAY_WEBHOOK_SECRET`, `SEPAY_ACCOUNT_NUMBER`, `SEPAY_BANK_CODE`, `SEPAY_ACCOUNT_NAME`
- `VNPAY_ENV`, `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_PAYMENT_URL`, `VNPAY_RETURN_URL`, `VNPAY_IPN_URL`, `VNPAY_VERSION`, `VNPAY_LOCALE`, `VNPAY_ORDER_TYPE`, `VNPAY_PAYMENT_EXPIRE_MINUTES`
- `SHOP_VIETQR_BANK`, `SHOP_VIETQR_ACCOUNT`, `SHOP_VIETQR_NAME` nếu QR checkout bị gỡ

Không sửa `laravel/.env` trong task này trừ khi được yêu cầu. Hiện các khóa trên không có trong `.env`.

---

## 6. Route sẽ gỡ

| Route | Hiện tại |
|-------|----------|
| `POST payment/webhook/sepay` | Webhook SePay, CSRF except |
| `GET/POST thanh-toan/checkout_qr/{id}` | Trang QR |
| `GET thanh-toan/payment-status/{id}` | Poll trạng thái thanh toán |

Không có route VNPay Return/IPN để gỡ.

Route giữ: `thanh-toan`, `apply_voucher`, `cancel`, admin orders/report.

---

## 7. Rủi ro cần xác nhận

1. **File dùng chung:** `CheckoutService`, `OrderController`, `Payment`, `Transaction`, `BankTransfer`, admin/order views. Sẽ sửa, không xóa.
2. **Simulation:** `HistorySimulationService` phụ thuộc `SepayWebhookService`. Xóa webhook mà không sửa simulation sẽ làm lệnh giả lập hỏng.
3. **6 đơn chuyển khoản pending:** gỡ QR/webhook thì khách không còn trang QR/poll.
4. **Tests:** `OrderTest` và `PaymentWebhookTest` đang kỳ vọng chuyển khoản/QR/webhook.
5. **Không đổi tồn kho / FIFO / giá vốn.** Checkout COD vẫn trừ kho như hiện tại.
6. **Không chạy PHPUnit lên database `webshop`.** Test order dùng DB `webshop_variant_checkout_e2e_test`.

---

## 8. Việc chưa làm

- Chưa backup database.
- Chưa xóa hoặc sửa file thanh toán.
- Chưa chạy test.
- Chưa đụng dữ liệu 102 đơn hiện có.

Phase B chỉ bắt đầu sau khi được xác nhận: backup, phạm vi xóa/sửa, giữ schema, và cách giữ 6 đơn chuyển khoản pending.

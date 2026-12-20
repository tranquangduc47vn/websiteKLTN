# Webshop — Báo cáo gỡ thanh toán real-time

**Ngày:** 2026-12-20  
**Kết luận:** **PASS WITH WARNINGS**

Checkout hiện chỉ nhận COD. Webhook SePay, trang QR, poll trạng thái, service VNPay và cấu hình cổng đã được gỡ. Dữ liệu đơn hàng / payment cũ được giữ nguyên. Không chạy migration.

Audit trước khi sửa: `docs/reports/WEBSHOP_REALTIME_PAYMENT_REMOVAL_AUDIT.md`.

---

## 1. Backup

| File | SHA-256 |
|------|---------|
| `laravel/database/backups/webshop_pre_realtime_payment_removal_20261220_072920.sql` | `b85f0fd2d61ac81046cb4c452e19b8b40ee5430927b97a667a783aeeb592f515` |

Golden Backup `webshop_golden_20261220.sql` không bị ghi đè. SHA-256 vẫn `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2`.

Không chạy `migrate`, `migrate:fresh`, `db:wipe`.

---

## 2. File đã xóa

- `laravel/app/Http/Controllers/Payment/SepayWebhookController.php`
- `laravel/app/Services/Payment/SepayWebhookService.php`
- `laravel/app/Services/Payment/VNPayService.php`
- `laravel/app/Support/Payment/VNPay/VNPaySignature.php`
- `laravel/app/Support/Payment/VNPay/VNPayReference.php`
- `laravel/config/sepay.php`
- `laravel/config/vnpay.php`
- `laravel/resources/views/site/order/checkout_qr.blade.php`
- `laravel/tests/Feature/Order/PaymentWebhookTest.php`
- `laravel/tests/Unit/Payment/VNPayServiceTest.php`
- `laravel/tests/Unit/Payment/VNPaySignatureTest.php`
- `laravel/tests/Unit/Payment/VNPayReferenceTest.php`
- `docs/PAYMENT-WEBHOOK.md`
- `assets/site/img/vnpay-mark.svg` (`laravel/public/assets` là junction tới `assets/`)

Báo cáo lịch sử `docs/reports/VNPAY_PHASE_*.md` được giữ.

---

## 3. File đã sửa

- `laravel/routes/web.php` — gỡ webhook SePay, `checkout_qr`, `payment-status`
- `laravel/bootstrap/app.php` — gỡ CSRF exception webhook
- `laravel/app/Http/Controllers/Storefront/OrderController.php` — gỡ QR/poll
- `laravel/app/Services/CheckoutService.php` — chỉ tạo payment COD; từ chối phương thức khác
- `laravel/app/Services/Checkout/CheckoutResult.php` — gỡ `REDIRECT_QR`
- `laravel/app/Http/Requests/Storefront/CheckoutRequest.php` — `payment` chỉ `COD`/`cod`
- `laravel/app/Support/Storefront/Urls.php` — gỡ `checkoutQr()`
- `laravel/resources/views/site/order/index.blade.php` — chỉ còn lựa chọn COD
- `laravel/resources/views/layouts/storefront/footer.blade.php` — footer ghi COD
- `laravel/resources/views/layouts/storefront/sub.blade.php` — gỡ layout QR
- `laravel/config/shop.php` — gỡ `vietqr`
- `laravel/.env.example` — gỡ `SEPAY_*`, `VNPAY_*`, `SHOP_VIETQR_*`
- `assets/site/css/layout-chrome-2026.css` — gỡ style logo VNPay
- `assets/site/css/checkout-luxury.css` — gỡ style trang QR
- `laravel/app/Services/Simulation/HistorySimulationService.php` — giả lập chỉ tạo đơn COD
- `laravel/tests/Feature/Order/OrderTest.php` — COD, từ chối cổng online, route đã gỡ
- `laravel/tests/Feature/Account/AccountTest.php` — bỏ phụ thuộc trang QR

`laravel/.env` không bị sửa. Các khóa SePay/VNPay/VietQR vốn không có trong `.env`.

---

## 4. Migration

Không tạo migration. Enum `payments.method` vẫn là `enum('cod','bank_transfer','vnpay')` để đọc 42 payment chuyển khoản cũ.

---

## 5. Cấu hình đã gỡ

- `config/sepay.php`, `config/vnpay.php`, `shop.vietqr`
- Template `.env.example`: `SEPAY_*`, `VNPAY_*`, `SHOP_VIETQR_*`
- Route `POST /payment/webhook/sepay`
- Route ` /thanh-toan/checkout_qr/{id}`
- Route `/thanh-toan/payment-status/{id}`

Live HTTP sau khi gỡ:

| Request | Status |
|---------|--------|
| `GET /thanh-toan` | 200 |
| `GET /thanh-toan/checkout_qr/1` | 404 |
| `GET /thanh-toan/payment-status/1` | 404 |
| `GET /payment/webhook/sepay` | 404 |
| `POST /payment/webhook/sepay` | 405 |
| `GET /thanh-toan/vnpay/return` | 404 |
| `GET /payment/vnpay/ipn` | 404 |

`POST` webhook trả 405 vì URL không còn handler POST; route webhook không còn đăng ký.

---

## 6. COD

- Form `/thanh-toan` chỉ còn radio COD. Đã kiểm tra trên `https://webshop.comm/thanh-toan`.
- Footer storefront: “Chúng tôi nhận thanh toán khi nhận hàng (COD).”
- Backend từ chối `Chuyển khoản`, `bank_transfer`, `vnpay`, `VNPay`, `paypal`.
- PHPUnit trên DB kiểm thử `webshop_variant_checkout_e2e_test`:
  - COD tạo đơn, ghi payment `cod`/`cod`, trừ kho
  - Hủy đơn hoàn kho
  - Admin xem, lọc, xác nhận, hoàn thành đơn
  - FIFO / checkout giá biến thể vẫn pass

Không đặt đơn COD mới trên database live `webshop`.

---

## 7. Kết quả test

Database test: `webshop_variant_checkout_e2e_test`. Không chạy PHPUnit trên `webshop`.

| Nhóm | Kết quả |
|------|---------|
| `OrderTest`, `OrderRegressionTest`, `OrderCsrfTest` | PASS |
| `AccountTest` | PASS |
| `OrderCustomerTest` | PASS |
| `FifoInventoryTest`, `InventoryTest`, `ReportTest`, `StockReceiptPhase3Test` | PASS |
| `VariantOverrideCheckoutRegressionTest` | PASS |
| `tests/Unit` | PASS |

Cảnh báo không thuộc phạm vi thanh toán:

- `ChatIdleTimeoutTest` fail vì test DB thiếu `admins.id = 1`
- `CatalogTreeUiTest` hết bộ nhớ khi dựng cây catalog
- Một số test storefront/catalog/migration fail sẵn trên fixture test DB (`ProductSubmissionPhase5Test`, `PriorityCleanupTest`, `ReviewTest`, `UrlCompatibilityTest`, `MigrationSafetyTest`)

Các fail này không đụng checkout COD hay route thanh toán.

---

## 8. Tham chiếu còn sót và lý do

| Vị trí | Lý do giữ |
|--------|-----------|
| `payments.method` enum `bank_transfer`, `vnpay` | Còn dữ liệu chuyển khoản cũ; không đổi schema |
| `Payment::METHOD_BANK`, `METHOD_VNPAY`, status `pending/paid/review/mismatch` | Đọc lịch sử payment |
| `Transaction::isBankTransfer()`, `FORM_TRANSFER`, `BankTransfer` | Hiển thị đơn chuyển khoản cũ |
| `OrderAdminService` nhãn “Chuyển khoản” | Admin lọc/tra cứu đơn cũ |
| Admin/account order detail | Lịch sử thanh toán, gồm “Xác nhận bằng webhook” trên đơn đã paid |
| `HistorySimulationVerifier` kiểm tra `bank_transfer` / VNPay giả | Xác minh dữ liệu giả lập đã import trước đó |
| Migration `2026_11_26_120000_add_vnpay_to_payments_method_enum.php` | Lịch sử schema đã chạy |
| `docs/reports/VNPAY_PHASE_*.md` và báo cáo recovery cũ | Tài liệu lịch sử, không phải code chạy |
| `laravel/storage/**` script/audit cũ | Artifact vận hành local |

6 đơn `bank_transfer` + `pending` được giữ nguyên, theo xác nhận trước khi sửa.

---

## 9. Database live sau thay đổi

| Hạng mục | Trước | Sau |
|----------|------:|----:|
| Orders | 102 | 102 |
| Payments | 102 | 102 |
| COD | 60 | 60 |
| `bank_transfer` paid | 36 | 36 |
| `bank_transfer` pending | 6 | 6 |
| VNPay payments | 0 | 0 |
| Stock sum | 331 | 331 |

Tổng dòng tăng 1439 → 1444 vì lần mở storefront đã tạo 5 dòng mặc định trong `ai_settings` (`ai_enabled`, `staff_support_enabled`, `fallback_to_staff`, `welcome_message`, `working_hours_text`) lúc `2026-12-20 07:30:38`. Đây là bootstrap widget AI khi tải trang, không phải thay đổi payment/order.

Không xóa các dòng `ai_settings` mới trong task này.

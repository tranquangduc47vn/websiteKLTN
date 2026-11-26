# VNPay — Phase 2: Foundation (chưa sandbox credentials)

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Tham chiếu kiến trúc:** `VNPAY_PHASE_1_AUDIT.md`, `VNPAY_PHASE_2A_DB_VERIFICATION.md`

**Thuật toán chữ ký (đã đối chiếu tài liệu chính thức, không suy đoán):**

- Phiên bản API **2.1.0**
- **HMAC-SHA512** trên chuỗi tham số `vnp_*` đã `ksort`, nối `urlencode(key)=urlencode(value)` (không gửi `vnp_SecureHashType` ở 2.1.0)
- Nguồn: [Đổi thuật toán / changeTypeHash](https://sandbox.vnpayment.vn/apis/docs/chuyen-doi-thuat-toan/changeTypeHash.html), [Thanh toán pay](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html) — mẫu PHP `hash_hmac('sha512', $hashData, $vnp_HashSecret)`

---

## 1. File đã tạo / sửa

| File | Hành động |
|------|-----------|
| `laravel/database/migrations/2026_11_26_120000_add_vnpay_to_payments_method_enum.php` | **Tạo** — ALTER ENUM `payments.method` + `vnpay` |
| `laravel/config/vnpay.php` | **Tạo** — config sandbox/production, URL, TTL |
| `laravel/app/Support/Payment/VNPay/VNPaySignature.php` | **Tạo** — ký / verify / query ký |
| `laravel/app/Support/Payment/VNPay/VNPayReference.php` | **Tạo** — `VN{id}` cho `vnp_TxnRef` |
| `laravel/app/Services/Payment/VNPayService.php` | **Tạo** — URL thanh toán, verify chữ ký, so tiền |
| `laravel/app/Models/Payment.php` | **Sửa** — `METHOD_VNPAY = 'vnpay'` |
| `laravel/.env.example` | **Sửa** — placeholder `VNPAY_*` (không secret) |
| `laravel/tests/Unit/Payment/VNPaySignatureTest.php` | **Tạo** |
| `laravel/tests/Unit/Payment/VNPayServiceTest.php` | **Tạo** |

**Không sửa:** checkout, routes IPN/Return, SePay, polling, `.env` live, dữ liệu DB live.

---

## 2. Migration và runbook triển khai an toàn

### 2.1 Nội dung migration

```sql
ALTER TABLE `payments`
  MODIFY COLUMN `method`
  ENUM('cod', 'bank_transfer', 'vnpay') NOT NULL;
```

- **Không** UPDATE dữ liệu.
- **Không** đụng `status` NULL legacy.
- `down()` **từ chối** nếu đã có row `method = vnpay`.

### 2.2 Ràng buộc môi trường live (`webshop`)

Theo `MigrationSafetyGuard` và Phase 2A:

1. **Backup** DB (`mysqldump webshop` hoặc snapshot đã kiểm chứng).
2. Kiểm tra: `php artisan webshop:migration-status`.
3. Trên live, **không** chạy `migrate` khi `DB_DATABASE=webshop` trừ khi có biến tạm (không ghi vào `.env` commit):
   - `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE`
   - `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`
4. **Bảng `migrations` rỗng:** trước hoặc sau bước migrate, ghi nhận baseline để Laravel không cố “full migrate”:
   - Ghi **một lần** row `2026_10_21_210000_establish_v2_schema_baseline` (batch 1) nếu chưa có — *theo quy trình ops đã dùng cho V2*, rồi chạy migration VNPay.
5. Chạy **chỉ** file VNPay:
   ```bash
   php artisan migrate --path=database/migrations/2026_11_26_120000_add_vnpay_to_payments_method_enum.php
   ```
6. Xác nhận: `SHOW COLUMNS FROM payments LIKE 'method';` có giá trị `vnpay`.
7. Ghi chú deploy / rollback = không rollback nếu đã có payment `vnpay`.

**Trạng thái phiên Phase 2:** migration **đã viết**, **chưa chạy** trên DB live `webshop`.

### 2.3 DB kiểm thử

Unit test **không** chạy migration. Feature test sau này dùng `webshop_phase2_audit` + unlock tương tự khi cần.

---

## 3. Cấu hình credential (khi được cấp)

Thêm vào `.env` (local/staging), **không** commit:

```env
VNPAY_ENV=sandbox
VNPAY_TMN_CODE=<từ VNPay>
VNPAY_HASH_SECRET=<từ VNPay>
VNPAY_RETURN_URL=https://<host>/thanh-toan/vnpay/return
VNPAY_IPN_URL=https://<host>/payment/vnpay/ipn
```

Tùy chọn: `VNPAY_PAYMENT_URL`, `VNPAY_IPN_URL`, `VNPAY_PAYMENT_EXPIRE_MINUTES`, `VNPAY_ENV=production` (đổi URL mặc định trong `config/vnpay.php`).

`VNPayService::isConfigured()` chỉ true khi **cả** `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET` không rỗng.

---

## 4. VNPayService — phạm vi đã làm

| Khả năng | Trạng thái |
|----------|------------|
| Tạo tham số `pay` 2.1.0 (`vnp_ExpireDate`, amount ×100, GMT+7) | Có |
| `createPaymentUrl()` — redirect GET | Có |
| `verifyResponseSignature()` — IPN/Return | Có (chưa gắn route) |
| `amountMatchesOrderTotal()` | Có |
| Ghi `paid` / cập nhật DB | **Không** |
| Tin Return GET để xác nhận thanh toán | **Không** (chỉ verify chữ ký; IPN phase 4) |

---

## 5. Kết quả unit test

```text
php artisan test tests/Unit/Payment
Tests: 15 passed (25 assertions)
```

Bao gồm: URL với credential test trong `Config::set`, chữ ký hợp lệ / sai, thiếu field, amount ≤ 0, so tiền VND, thứ tự tham số, `urlencode` trong payload, không lộ hash secret trong URL.

---

## 6. Hoàn tất vs chờ credentials

| Hạng mục | Trạng thái |
|----------|------------|
| Migration file + runbook | Hoàn tất (chưa apply live) |
| `config/vnpay.php` + `.env.example` | Hoàn tất |
| `VNPayService` + `VNPaySignature` | Hoàn tất (theo doc 2.1.0) |
| Unit tests | Hoàn tất |
| Sandbox TMN + Hash Secret | **Chờ** |
| E2E redirect / IPN thật | **Chờ** Phase 3–4 |
| Cập nhật `v2-baseline.sql` enum | **Chưa** — làm khi cutover schema doc |

---

## 7. Rủi ro / lưu ý

- **Return URL vs IPN:** production cần HTTPS public; IPN phải reachable từ VNPay.
- **txn_ref:** `VN{id}` — đảm bảo unique trong `payments.reference` (max 32).
- **Polling / checkout:** chưa đổi; VietQR + SePay vẫn nguyên.
- **Verify IPN:** mẫu VNPay gợi ý bỏ `vnp_SecureHashType` nếu có; code đã loại khỏi payload ký.

---

## 8. Kết luận

Nền tảng code Phase 2 **sẵn sàng tích hợp sandbox** ngay khi có credential. Chưa test cổng VNPay thật.

### **READY FOR SANDBOX**

*(Cần `VNPAY_TMN_CODE` + `VNPAY_HASH_SECRET` + URL public cho Return/IPN trước khi Phase 3 checkout / Phase 4 IPN.)*
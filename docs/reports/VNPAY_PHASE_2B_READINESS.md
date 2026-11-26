# VNPay — Phase 2B: Sandbox readiness review

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Rà soát nền tảng Phase 2; sửa lỗ hổng nhỏ trong phạm vi foundation; **không** checkout / IPN / migrate live / Phase 3.

**Tài liệu đã đọc:** `VNPAY_PHASE_1_AUDIT.md`, `VNPAY_PHASE_2A_DB_VERIFICATION.md`, `VNPAY_PHASE_2_IMPLEMENTATION.md`  
**Chuẩn kỹ thuật:** [VNPay API pay 2.1.0](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html), [HMAC-SHA512 / 2.1.0](https://sandbox.vnpayment.vn/apis/docs/chuyen-doi-thuat-toan/changeTypeHash.html)

---

## 1. Đối chiếu `VNPaySignature` / `VNPayService` với API 2.1.0

| Yêu cầu VNPay | Hiện trạng | Đánh giá |
|---------------|------------|----------|
| `vnp_Version` = 2.1.0 | `config('vnpay.version')`, mặc định 2.1.0 | Khớp |
| Không gửi `vnp_SecureHashType` (2.1.0) | Loại khỏi payload ký và query | Khớp |
| `hash_hmac('sha512', $hashData, $secret)` | `VNPaySignature::sign()` | Khớp mẫu PHP VNPay |
| `ksort` trước khi nối chuỗi | `sortedSignPayload()` + `buildSignedQuery()` | Khớp |
| `urlencode(key)=urlencode(value)` trong **hashData** | Có | Khớp |
| Query redirect: `urlencode` từng cặp + `vnp_SecureHash=` (hex, không encode hash) | `buildSignedQuery()` | Khớp ví dụ URL sandbox |
| `vnp_Amount` = VND × 100, không phân tách thập phân | `BankTransfer::amountVnd()` × 100 | Khớp |
| `vnp_CreateDate` / `vnp_ExpireDate` yyyyMMddHHmmss GMT+7 | Carbon `Asia/Ho_Chi_Minh` | Khớp |
| IPN/Return: bỏ `vnp_SecureHash` khi ký lại | `EXCLUDE_FROM_HASH` | Khớp |
| Không ghi `paid` trong service tạo URL | Không DB write | Khớp |

**Chưa xác minh E2E với credential thật:** redirect cổng + IPN thật — chờ sandbox TMN/secret.

---

## 2. HMAC-SHA512 — chi tiết

| Hạng mục | Kết quả |
|----------|---------|
| Thứ tự tham số | `ksort` — ổn định dù input xáo trộn (test) |
| URL encoding | `urlencode` trên key và value trong chuỗi ký; query redirect cùng quy tắc |
| Chuỗi ký | Nối `&` sau phần tử đầu (giống mẫu VNPay) |
| So sánh chữ ký | `hash_equals()` trong `verify()` |
| Tham số rỗng / null | Bỏ qua — không đưa vào hash |
| `vnp_SecureHashType` | Bỏ qua khi ký (2.1.0) |
| Thiếu `vnp_SecureHash` | `verify()` → false |
| Secret sai | `verify()` → false |
| Non-`vnp_` khi verify qua service | `onlyVnpParams()` lọc — IPN phase sau |

**Sửa 2B:** không đổi thuật toán; bổ sung test bao phủ edge cases (xem mục 6).

---

## 3. `amountMatchesOrderTotal()`

| Hạng mục | Trước 2B | Sau 2B |
|----------|----------|--------|
| Đơn vị VNPay | Chia 100 (float) | So sánh **minor units** `vnp_Amount === expectedVnd × 100` (int) |
| Tạo URL | `round((float))` | `BankTransfer::amountVnd()` (cùng helper đơn hàng) |
| Test | 3 case | + decimal total, + 585000 VND |

Tránh sai lệch float khi chia 100; vẫn dùng `round` khi parse `vnp_Amount` từ chuỗi gateway.

---

## 4. `VNPayReference`

| Tiêu chí | Kết quả |
|----------|---------|
| Định dạng | `VN{order_id}` — khác `WEB{id}` (bank transfer) |
| Unique theo đơn | Một payment / order (`payments.order_id` UNIQUE) |
| `payments.reference` varchar(32) | Prefix 2 + tối đa 30 chữ số order id |
| VNPay `vnp_TxnRef` ≤ 100 | Thỏa với `VN` + id thực tế (AUTO_INCREMENT ~1300) |
| Validation | `order_id > 0`; `strlen(ref) > 32` → exception |
| PHP `int` | `PHP_INT_MAX` vẫn < 32 ký tự — guard dự phòng cho id lớn |

**Lưu ý vận hàng:** Không tái dùng cùng `vnp_TxnRef` trong ngày (quy tắc VNPay) — một order một payment row đủ cho MVP.

---

## 5. Config và bảo mật

| Hạng mục | Kết quả |
|----------|---------|
| Sandbox / Production | `VNPAY_ENV` → URL mặc định tách `sandbox.vnpayment.vn` vs `vnpayment.vn` |
| Lệch env vs URL | **2B:** `assertPaymentUrlMatchesEnvironment()` khi tạo URL |
| Thiếu credential | `isConfigured()` false; `createPaymentUrl()` → RuntimeException rõ ràng |
| Secret trong log | Không `Log::` trong layer VNPay; URL không chứa secret (test) |
| Override `VNPAY_PAYMENT_URL` | Vẫn được; **phải** khớp `VNPAY_ENV` hoặc bị chặn |

**Chờ credential:** `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET` — chưa có trên môi trường dev thật.

---

## 6. Unit tests (sau 2B)

```text
php artisan test tests/Unit/Payment
Tests: 29 passed (44 assertions)
```

| File | Số test | Ghi chú |
|------|--------:|---------|
| `VNPaySignatureTest.php` | 10 | + missing hash, empty skip, wrong secret, query/hash đồng nhất |
| `VNPayServiceTest.php` | 15 | + env/URL, integer amount, return URL, non-vnp keys |
| `VNPayReferenceTest.php` | 4 | **Mới** — format, max length budget, id ≤ 0 |

**Không** xóa test để “làm pass”; **không** dùng credential VNPay thật.

**Chưa có:** vector test từ một giao dịch sandbox thật (chờ credential).

---

## 7. Migration & runbook

| Kiểm tra | Kết quả |
|----------|---------|
| Chạy trên live `webshop` trong 2B | **Không** |
| `up()` chỉ ALTER ENUM | Có |
| `down()` nếu có `method=vnpay` | `exists()` → RuntimeException (**2B:** sửa biểu thức `exists()` rõ ràng) |
| `migrations` rỗng trên live | Runbook Phase 2 §2.2 vẫn hợp lệ: backup → unlock flags → ghi baseline nếu cần → `--path` migration VNPay |

---

## 8. Sửa đổi trong Phase 2B (code)

| File | Thay đổi |
|------|----------|
| `VNPayService.php` | So tiền integer minor units; `BankTransfer::amountVnd`; guard URL sandbox/production |
| `VNPayReference.php` | Validate độ dài / `order_id > 0` |
| `2026_11_26_120000_add_vnpay_to_payments_method_enum.php` | `down()` dùng `exists()` |
| `tests/Unit/Payment/*` | +14 assertions / 4 test mới |

**Không sửa:** checkout, IPN, Return, SePay, `.env` live, DB dữ liệu.

---

## 9. Rủi ro còn lại (không BLOCKED)

| Rủi ro | Mức | Ghi chú |
|--------|-----|---------|
| Chưa test redirect sandbox thật | Trung bình | Phase sau khi có TMN |
| `vnp_IpAddr` / IPN URL chưa route | Trung bình | Phase 4 |
| Migration chưa apply live | Thấp | Trước checkout `vnpay` |
| Case sensitivity hash | Thấp | VNPay mẫu hex lowercase; `hash_hmac` PHP lowercase |

---

## 10. Kết luận

Nền tảng ký **2.1.0 / HMAC-SHA512**, config, reference và amount đã được rà soát; lỗ hổng nhỏ (float amount, URL env mismatch) đã xử lý; test mở rộng **29 passed**.

Credential sandbox và migration trên DB live vẫn là bước vận hành **sau** khi được cấp / phê duyệt deploy — **không** chặn việc bắt đầu tích hợp sandbox.

### **READY FOR SANDBOX**
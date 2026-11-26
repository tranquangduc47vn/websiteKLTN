# VNPay — Phase 1: Audit hệ thống thanh toán

**Dự án:** Webshop (Laravel) — `D:\webshop\laravel`  
**Ngày audit:** 2026-03-19  
**Phạm vi:** Chỉ đọc mã nguồn + schema trong repo. **Không** kết nối DB live, **không** sửa code/migration/.env.

**Nguồn schema:** `laravel/database/schema/v2-baseline.sql` (snapshot V2; cần đối chiếu `SHOW CREATE TABLE` trên `webshop` trước Phase 2 nếu có lệch).

**Cập nhật kiến trúc (2026-03-19):** Quyết định chính thức — **ngừng SePay**; **VNPay** là cổng thanh toán online duy nhất; **COD** giữ nguyên. Tài liệu này mô tả **hiện trạng code** và **đích kiến trúc**.

---

## 0. Quyết định kiến trúc (ADR)

| # | Quyết định |
|---|------------|
| 1 | **Không** tiếp tục phát triển / vận hành luồng SePay webhook + VietQR thủ công làm kênh online chính. |
| 2 | **COD** (`payments.method = cod`) — không đổi hành vi checkout. |
| 3 | Thay lựa chọn **「Chuyển khoản / VietQR」** bằng **VNPay** (QR + ATM/Internet Banking trên cổng VNPay). |
| 4 | **VNPay IPN** = nguồn sự thật xác nhận thanh toán (tương đương vai trò SePay webhook hiện tại). |
| 5 | **Return URL** chỉ phục vụ UX; không ghi `paid` từ GET. |
| 6 | **Giữ** `GET /thanh-toan/payment-status/{id}` + polling frontend khi có thể. |
| 7 | **Không xóa** bản ghi `payments` / đơn cũ (`method = bank_transfer`, `gateway_id` SePay) — chỉ ngừng tạo mới theo luồng cũ. |

### Luồng thanh toán mới (đích)

```mermaid
flowchart TD
  A[Khách đặt hàng] --> B{Phương thức}
  B -->|COD| C[Đơn pending + payment cod]
  B -->|VNPay| D[Đơn pending + payment vnpay pending]
  D --> E[Redirect cổng VNPay QR hoặc ATM/IB]
  E --> F[VNPay IPN → Laravel xác thực]
  F --> G[payments.status = paid]
  G --> H[Frontend poll payment-status]
```

---

## 1. Tổng quan hệ thống thanh toán hiện tại

| Khía cạnh | Hiện trạng |
|-----------|------------|
| Đơn hàng | Bảng `orders`, model `App\Models\Transaction` (`$table = 'orders'`). |
| Thanh toán | Bảng `payments` (1–1 với order), model `App\Models\Payment`. |
| Phương thức (hiện tại) | **COD** + **Chuyển khoản VietQR** (`bank_transfer` + trang QR + chờ chuyển khoản). |
| Phương thức (đích) | **COD** + **VNPay** (QR + ATM/IB trên cổng VNPay). |
| Xác nhận online (hiện tại) | Webhook **SePay** `POST /payment/webhook/sepay`. **Sẽ thay bằng VNPay IPN** — route mới. |
| UI realtime | `GET /thanh-toan/payment-status/{id}` + polling — **giữ**, gắn trang chờ sau VNPay thay `checkout_qr`. |
| Tồn kho | Trừ **ngay khi tạo đơn** (`InventoryService::deductForOrder`), kể cả chuyển khoản `pending`. Hoàn kho khi **hủy đơn** (`restoreForOrder`). |
| Voucher | Session `checkout_voucher`, khóa lúc `place()`, ghi `voucher_uses` trong transaction. |
| Giỏ | Session `custom_cart` (`CartSessionService`); đăng nhập đồng bộ `user_saved_carts`. |

**Phân tách quan trọng (đã có trong `docs/PAYMENT-WEBHOOK.md`):** `orders.status` (vận hành) ≠ `payments.status` (thanh toán). Webhook SePay **không** đổi `orders.status`.

---

## 2. Danh sách file liên quan (bằng chứng trong repo)

**Tổng ~56 file** (Laravel + asset storefront + test + tài liệu), nhóm chính:

### Storefront — Checkout / Order

| File | Vai trò |
|------|---------|
| `laravel/routes/web.php` (L116–161) | Cart, `thanh-toan`, QR, payment-status, cancel, webhook |
| `laravel/app/Http/Controllers/Storefront/OrderController.php` | Checkout, voucher AJAX, QR, poll JSON, cancel |
| `laravel/app/Services/CheckoutService.php` | `place()`, voucher, QR URL, cancel, stock release |
| `laravel/app/Services/Checkout/CheckoutResult.php` | Redirect COD / QR / cart / login |
| `laravel/app/Http/Requests/Storefront/CheckoutRequest.php` | Validate form; không nhận giá từ client |
| `laravel/resources/views/site/order/index.blade.php` | Form COD / Chuyển khoản |
| `laravel/resources/views/site/order/checkout_qr.blade.php` | VietQR + polling |
| `assets/site/css/checkout-luxury.css` | UI checkout |
| `assets/site/js/checkout-voucher.js` | AJAX voucher |

### Payment / Webhook

| File | Vai trò |
|------|---------|
| `laravel/app/Http/Controllers/Payment/SepayWebhookController.php` | Entry webhook |
| `laravel/app/Services/Payment/SepayWebhookService.php` | Auth, lock, idempotent, amount match |
| `laravel/app/Support/Payment/BankTransfer.php` | `WEB{id}` reference, amount normalize |
| `laravel/config/sepay.php` | `SEPAY_*` env |
| `laravel/config/shop.php` | `SHOP_VIETQR_*` |
| `docs/PAYMENT-WEBHOOK.md` | Mô tả luồng (một phần tham chiếu migration CI3 cũ — xem mục 9) |

### Models / DB

| File | Vai trò |
|------|---------|
| `laravel/app/Models/Transaction.php` | Order |
| `laravel/app/Models/Payment.php` | Payment row |
| `laravel/app/Models/OrderItem.php` | Dòng đơn |
| `laravel/app/Models/Voucher.php`, `VoucherUse.php` | Voucher |
| `laravel/app/Models/Product.php`, `ProductVariant.php` | SP / tồn |
| `laravel/app/Models/StockMovement.php` | Sổ kho |
| `laravel/app/Models/User.php`, `UserSavedCart.php` | User / giỏ persist |
| `laravel/database/schema/v2-baseline.sql` | DDL V2 |

### Cart / Inventory / Voucher

| File | Vai trò |
|------|---------|
| `laravel/app/Services/CartSessionService.php` | `custom_cart`, sanitize checkout |
| `laravel/app/Services/VariantStockService.php` | Validate qty + variant |
| `laravel/app/Services/InventoryService.php` | deduct / restore + movements |
| `laravel/app/Services/VoucherService.php` | Validate + record use |
| `laravel/app/Http/Middleware/SyncCartSession.php` | Login ↔ saved cart |
| `laravel/app/Http/Controllers/Storefront/CartController.php` | Giỏ hàng |

### Admin / Tests

| File | Vai trò |
|------|---------|
| `laravel/app/Http/Controllers/Admin/TransactionController.php` | Quản lý đơn |
| `laravel/app/Services/OrderAdminService.php` | Admin order logic |
| `laravel/tests/Feature/Order/OrderTest.php` | Checkout E2E |
| `laravel/tests/Feature/Order/PaymentWebhookTest.php` | SePay + payment-status |
| `laravel/tests/Feature/Order/OrderCsrfTest.php`, `OrderRegressionTest.php` | Bảo vệ hồi quy |

---

## 3. Bảng và cấu trúc liên quan

### `orders` (`Transaction`)

```137:158:laravel/database/schema/v2-baseline.sql
CREATE TABLE `orders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  ...
  `subtotal`, `discount_amount`, `shipping_fee`, `total` decimal(15,2),
  `status` enum('pending','confirmed','packed','completed','cancelled'),
  `voucher_code` varchar(40),
  ...
);
```

Constants: `Transaction::STATUS_NEW` = `pending`, … `cancelled`.

### `payments`

```172:187:laravel/database/schema/v2-baseline.sql
CREATE TABLE `payments` (
  ...
  `method` enum('cod','bank_transfer') NOT NULL,
  `status` enum('cod','pending','paid','review','mismatch') DEFAULT NULL,
  `reference` varchar(32) UNIQUE,
  `gateway_id` varchar(64) UNIQUE,
  `received_amount` decimal(15,2),
  `paid_at` datetime,
  ...
  UNIQUE KEY `payments_order_id_unique` (`order_id`),
);
```

Tạo payment trong `CheckoutService::place()`:

```187:193:laravel/app/Services/CheckoutService.php
Payment::query()->create([
    'order_id' => (int) $tx->id,
    'method' => $isTransfer ? Payment::METHOD_BANK : Payment::METHOD_COD,
    'status' => $isTransfer ? Payment::STATUS_PENDING : Payment::STATUS_COD,
    'reference' => $isTransfer ? BankTransfer::referenceFor((int) $tx->id) : null,
]);
```

### `order_items`

Snapshot giá/qty/variant tại thời điểm đặt (`order_items` trong v2-baseline.sql).

### `stock_movements`

`movement_type` in|out|adjust; `reference_type` + `reference_id` (order) — `InventoryService::writeMovement`.

### `vouchers` / `voucher_uses`

Gắn `order_id` khi `recordUse` trong transaction đặt hàng.

### `user_saved_carts`

`cart_json` — không tham gia checkout trực tiếp; sync sau thao tác giỏ.

### `product_variants.stock`

Nguồn tồn duy nhất khi bán (comment trong `InventoryService`).

---

## 4. Sơ đồ checkout hiện tại

```mermaid
flowchart TD
  A[GET /gio-hang] --> B[GET /thanh-toan]
  B --> C{POST đặt hàng?}
  C -->|Chưa login| D[401 / redirect login]
  C -->|Giỏ rỗng| E[redirect giỏ]
  C -->|OK| F[CheckoutService::place]
  F --> G[DB TX: order pending + payment + voucher_uses]
  G --> H[deductForOrder từng variant]
  G --> I[order_items]
  F --> J[Xóa custom_cart]
  F --> K{payment}
  K -->|COD| L[Flash success → giỏ]
  K -->|bank_transfer| M[redirect checkout_qr]
```

**Khách chưa đăng nhập:** Xem form checkout được; POST đặt hàng bị `denyGuestCheckout` (`OrderController` L58–63, L232–246). Voucher AJAX yêu cầu login (`CheckoutService::MSG_LOGIN_VOUCHER`).

**Giá / tồn:** Tính lại từ DB; `CheckoutRequest` không nhận total từ client.

---

## 5. Sơ đồ payment hiện tại

```mermaid
sequenceDiagram
  participant K as Khách
  participant W as Webshop
  participant S as SePay
  K->>W: Chọn Chuyển khoản + place
  W->>W: payment pending, ref WEB{id}
  K->>W: GET checkout_qr/{id}
  loop Poll 4s max 10m
    K->>W: GET payment-status/{id}
    W-->>K: payment_status, order_status
  end
  S->>W: POST webhook/sepay
  W->>W: lock payment, verify amount
  W->>W: status paid | mismatch | review | duplicate
```

**COD:** `payments.status = cod`; không có webhook; đơn vẫn `pending` cho đến admin xử lý.

**Không có** endpoint khách tự đánh dấu đã trả (`docs/PAYMENT-WEBHOOK.md` L20).

---

## 6. Quản lý tồn kho

| Sự kiện | Hành vi | Bằng chứng |
|---------|---------|------------|
| Tạo đơn | Trừ `product_variants.stock`, ghi `stock_movements` type `out` | `CheckoutService::place` L204–221, `InventoryService::deductForOrder` |
| Hủy đơn (pending/confirmed) | Hoàn stock type `in` | `CheckoutService::cancel` → `releaseStock` → `restoreForOrder` |
| Webhook paid | **Không** trừ/hoàn thêm | `SepayWebhookService` docblock L15–16 |
| Admin hoàn thành | Cộng `sold_count` (loyalty riêng) | `LoyaltyService` (qua cancel path `reverseBuyed`) |

**Chính sách hiện tại:** Đơn chuyển khoản `pending` **đã trừ kho**; không có job tự hủy khi hết hạn thanh toán.

**Double deduct:** `place()` gom qty theo `variant_id` rồi deduct một lần trong DB transaction — tránh double trong một request. **Hai đơn song song** cho cùng tồn: row lock trên variant (`lockForUpdate`) — đơn sau có thể fail stock.

---

## 7. Thành phần tái sử dụng cho VNPay

| Thành phần | Ghi chú |
|------------|---------|
| `CheckoutService::place()` | Giữ nguyên tạo order/items/stock/voucher; mở rộng nhánh payment |
| `Payment` + accessors `Transaction::payment_status` | Mẫu tách order vs payment status |
| `SepayWebhookService` | Mẫu IPN: auth, `lockForUpdate`, idempotent `gateway_id`, amount match, duplicate |
| `OrderController::paymentStatus` | Status API cho frontend (auth chủ đơn) |
| Polling trong `checkout_qr.blade.php` | Tái dùng pattern; đổi trang đích sau redirect VNPay |
| `BankTransfer::amountVnd` | Chuẩn hóa số tiền VND integer |
| `CheckoutResult::REDIRECT_QR` | Có thể thêm `REDIRECT_VNPAY` |
| Tests `PaymentWebhookTest` | Mở rộng cho VNPay IPN |

---

## 8. Thành phần cần bổ sung

| Hạng mục | Mô tả |
|----------|--------|
| `VNPayService` (hoặc `Services/Payment/VNPayService.php`) | Ký HMAC, tạo URL thanh toán sandbox, verify IPN |
| `VNPayIpnController` / route POST | Không session, không CSRF (giống SePay) |
| Return URL controller (GET) | Chỉ UX; **không** cập nhật paid từ query string |
| Config `config/vnpay.php` + env | TMN, hash secret, sandbox URL |
| Checkout UI | Radio VNPay (QR + ATM/IB theo qD Design) |
| Trang chờ / redirect sau `vnpay/create` | Poll `payment-status` hoặc trang mới |
| Admin | Hiển thị `gateway_id` VNPay, trạng thái mismatch/review |
| Logging channel | Tách `payment.vnpay` (không log secret) |

---

## 9. Database changes đề xuất (Phase 2+, chưa thực hiện)

| Thay đổi | Lý do | Mức độ |
|----------|--------|--------|
| `payments.method` enum thêm `vnpay` | Phân biệt COD / VietQR manual / VNPay gateway | **Khuyến nghị** |
| Hoặc giữ `bank_transfer` + cột `provider` (`sepay`,`vnpay`) | Tránh enum explosion | Tùy chọn |
| `payments.reference` | `vnp_TxnRef` unique (max 32 hiện tại — đủ nếu dùng `WEB{id}` hoặc `VN{id}{nonce}`) | Kiểm tra độ dài VNPay |
| `gateway_id` | Lưu `vnp_TransactionNo` — UNIQUE đã có | Tái sử dụng |
| Bảng `payment_logs` (optional) | Audit IPN raw payload / retries | Tùy chọn |
| Không đổi `orders` cho VNPay cơ bản | Đã đủ `total`, `status` | — |

**Lưu ý:** `docs/PAYMENT-WEBHOOK.md` (mục Database) mô tả migration cột trên bảng `transaction` CI3 — **code hiện tại dùng bảng `payments` V2**. Tài liệu đó **lệch** so với implementation; audit dựa trên `Payment` model + v2-baseline.

**Không kết nối DB live trong Phase 1:** Cần chạy read-only trên production:

```sql
SHOW CREATE TABLE payments;
SHOW CREATE TABLE orders;
SELECT method, status, COUNT(*) FROM payments GROUP BY method, status;
```

---

## 10. Kiến trúc VNPay đề xuất (điều chỉnh theo repo)

```
laravel/app/
  Services/Payment/
    VNPayService.php          # build payment URL, verify signature, parse IPN
    SepayWebhookService.php   # giữ nguyên
  Http/Controllers/Payment/
    VNPayReturnController.php # GET return — view only + redirect
    VNPayIpnController.php    # POST IPN — nguồn sự thật
  Http/Controllers/Storefront/
    OrderController.php       # mở rộng: redirect sau place()
```

**Luồng đề xuất:**

1. `place()` tạo order như hiện tại; payment `method=vnpay`, `status=pending`, `reference=vnp_TxnRef` (unique).
2. Redirect khách tới VNPay (sandbox).
3. **IPN** xác minh chữ ký + amount + `vnp_TxnRef` → `paid` (idempotent).
4. **Return URL** chỉ hiển thị “đang xác nhận” / redirect trang poll.
5. Frontend poll `payment-status/{orderId}` (đã có).

---

## 11. IPN và Return URL

| | IPN | Return URL |
|---|-----|------------|
| Mục đích | Xác nhận tiền | UX sau thanh toán |
| Auth | HMAC / secure hash VNPay | Session hoặc signed token order id |
| Cập nhật DB | **Có** (trong transaction + lock) | **Không** |
| Retry | Idempotent qua `gateway_id` + trạng thái `paid` | N/A |

**Tham chiếu implementation:** `SepayWebhookService::handle` L89–129 (`lockForUpdate`, duplicate, mismatch, cancelled → review).

**TxnRef:** Có thể tiếp tục prefix `WEB` + order id hoặc `VN` + order id; phải unique trong `payments.reference`.

---

## 12. Realtime polling

**Hiện có:** `checkout_qr.blade.php` L74–123 — `fetch(payment-status)`, 4s, 10 phút, dừng khi `paid` / `cancelled` / `review` / `mismatch`.

**API:** `OrderController::paymentStatus` — 401 guest, 403 non-owner, JSON `{ ok, payment_status, order_status }`.

**Đề xuất VNPay:** Trang “đang xử lý thanh toán” sau Return URL dùng **cùng API**; không tin query `vnp_ResponseCode` trên Return để đổi UI thành “thành công” (chỉ hiển thị khi `payment-status` = paid).

---

## 13. Phân tích rủi ro (14 mục yêu cầu)

| # | Rủi ro | Hiện trạng / giải pháp đề xuất |
|---|--------|--------------------------------|
| 1 | IPN nhiều lần | SePay: `duplicate` nếu `gateway_id` hoặc đã `paid` — **áp dụng tương tự VNPay** |
| 2 | IPN đồng thời | `lockForUpdate` trên payment — **giữ** |
| 3 | Chữ ký sai | SePay: reject 401/422 — VNPay: verify `vnp_SecureHash`, log reject |
| 4 | Sai số tiền | SePay: `mismatch` — so `order.total` (sau voucher) với `vnp_Amount` |
| 5 | Sai mã đơn | Match `vnp_TxnRef` → `payments.reference` |
| 6 | Hết hạn giao dịch | Chưa có job — **đề xuất:** admin/hủy tay hoặc cron hủy `pending` + restore stock |
| 7 | Khách hủy VNPay | Return URL + poll; payment vẫn `pending` |
| 8 | Reload trang | Poll đọc DB — an toàn |
| 9 | Thanh toán lại | Một payment row / order — cần policy: tạo payment URL mới chỉ khi `pending` |
| 10 | Đơn trùng | Double-submit: cart cleared sau place — vẫn có risk double POST; **CSRF** trên form |
| 11 | Trừ kho 2 lần | Một `place()` một transaction deduct — không trừ lại khi IPN |
| 12 | COD | Nhánh tách `method=cod` — VNPay không đụng |
| 13 | Voucher | Lock 2 lần trong place; webhook không đụng voucher — VNPay giữ nguyên |
| 14 | Return URL giả | Không cập nhật paid từ GET; chỉ IPN |

---

## 14. Danh sách test cần xây dựng (Phase 2+)

- Tạo đơn VNPay → payment `pending`, stock giảm.
- IPN success → `paid`, duplicate IPN → no-op.
- IPN wrong amount → `mismatch`.
- IPN khi order `cancelled` → `review`.
- Return URL không đổi paid without IPN (feature test).
- `payment-status` chỉ owner.
- COD regression không đổi.
- Voucher + VNPay amount = `total` sau giảm.
- Concurrent place cùng variant (stock).

Mở rộng từ: `PaymentWebhookTest`, `OrderTest`.

---

## 15. Kế hoạch Phase 2 – 7 (cập nhật sau ADR VNPay)

| Phase | Nội dung |
|-------|----------|
| **2** | Schema read-only live; enum `vnpay` (hoặc map `bank_transfer` + metadata); `config/vnpay.php`; `VNPayService` (ký, URL); **không bật SePay mới** |
| **3** | Checkout: thay radio 「Chuyển khoản」→ VNPay; `place()` redirect payment URL; COD regression |
| **4** | VNPay IPN (`lockForUpdate`, idempotent `gateway_id`, amount, TxnRef); CSRF except; **feature test IPN** |
| **5** | Return URL + trang chờ (qD Design) + **tái dùng polling** `payment-status` |
| **6** | **Deprecate SePay**: gỡ route webhook, config, CSRF except (sau cutover); cập nhật admin label; giữ đọc lịch sử `bank_transfer` |
| **7** | Sandbox E2E, tắt VietQR `img.vietqr.io` trên đơn mới; production checklist; `docs/PAYMENT-WEBHOOK.md` → VNPay |

---

## 16. Kiểm kê SePay và phân loại thành phần

### 16.1 Chỉ phục vụ SePay (loại bỏ sau cutover — không xóa dữ liệu DB)

| Thành phần | Đường dẫn |
|------------|-----------|
| Webhook controller | `laravel/app/Http/Controllers/Payment/SepayWebhookController.php` |
| Webhook service | `laravel/app/Services/Payment/SepayWebhookService.php` |
| Config | `laravel/config/sepay.php` |
| Route | `laravel/routes/web.php` — `POST payment/webhook/sepay` |
| CSRF ngoại lệ | `laravel/bootstrap/app.php` L25–27 (`payment/webhook/sepay`) |
| ENV (example) | `laravel/.env.example` — `SEPAY_*` (5 biến) |
| Tài liệu | `docs/PAYMENT-WEBHOOK.md` (toàn bộ hướng SePay) |
| Test chuyên SePay | `laravel/tests/Feature/Order/PaymentWebhookTest.php` (payload SePay, Apikey header) |

### 16.2 Dùng chung — tái sử dụng cho VNPay

| Thành phần | Cách tái sử dụng |
|------------|------------------|
| `App\Models\Payment` | `status`, `gateway_id`, `reference`, `received_amount`, `paid_at` |
| `CheckoutService::place()` | Transaction tạo order/items/stock/voucher; chỉ đổi nhánh payment + redirect |
| `SepayWebhookService` logic pattern | `lockForUpdate`, duplicate, mismatch, review, cancelled — **trích sang `VNPayIpnService`** |
| `BankTransfer::amountVnd()` | Chuẩn hóa số tiền VND |
| `OrderController::paymentStatus` | Poll API — không đổi contract JSON |
| Polling JS trong `checkout_qr.blade.php` | Copy/adapt sang trang VNPay waiting |
| `Payment::STATUS_*`, `BankTransfer::PAID`/`MISMATCH`/`REVIEW` | Cùng enum `payments.status` |
| `bootstrap/app.php` except CSRF | Thêm path IPN VNPay, sau đó **xóa** except SePay |

### 16.3 Gắn SePay + VietQR — thay thế bằng VNPay

| Thành phần | Thay thế |
|------------|----------|
| `CheckoutService::qrImageUrl()`, `transferInstructions()` | VNPay redirect URL (QR/IB do cổng render) |
| `config/shop.php` `vietqr.*`, `SHOP_VIETQR_*` | Không dùng cho đơn mới (có thể giữ cho hiển thị đơn cũ) |
| `OrderController::checkoutQr` | Return URL / trang chờ + poll (hoặc redirect ngay từ `place`) |
| `resources/views/site/order/checkout_qr.blade.php` | View mới qD Design |
| `resources/views/site/order/index.blade.php` L91–97 | Radio VNPay thay 「Chuyển khoản (VietQR)」 |
| `Transaction::FORM_TRANSFER` / `PAYMENT_TRANSFER` | `FORM_VNPAY` / `METHOD_VNPAY` (hoặc map tạm `bank_transfer` → deprecated) |
| `BankTransfer::referenceFor('WEB{id}')` | `vnp_TxnRef` unique (có thể vẫn prefix `WEB` hoặc `VN` + order id) |
| `PaymentWebhookTest`, `OrderTest` bank transfer | `VNPayIpnTest`, checkout redirect tests |
| Admin `orders/*`, `OrderAdminService` CASE `bank_transfer` | Thêm nhãn **VNPay**; giữ hiển thị **Chuyển khoản** cho bản ghi cũ |
| `site/user/order_detail.blade.php` | Link QR cũ chỉ khi `method=bank_transfer` cũ |
| `PROJECT_CONTEXT.md`, `PRODUCTION_READINESS.md` | Cập nhật tài liệu vận hành |

### 16.4 Không thuộc SePay — không đổi khi loại SePay

| Thành phần |
|------------|
| COD path trong `CheckoutService::place()` |
| `InventoryService` deduct/restore |
| `VoucherService` |
| `CartSessionService` |
| Bảng `payments` / `orders` — **không DROP**, **không TRUNCATE** |
| Bản ghi `payments.method = bank_transfer` + `gateway_id` SePay — lưu tra cứu vĩnh viễn |

---

## 17. Kế hoạch loại bỏ SePay (an toàn dữ liệu)

| Bước | Hành động | Ràng buộc |
|------|-----------|-----------|
| 1 | Triển khai VNPay sandbox song song trên **đơn mới** | Đơn cũ không migrate payment row |
| 2 | Chặn checkout UI chọn VietQR/SePay; chỉ COD + VNPay | COD tests pass |
| 3 | `SEPAY_ENABLED=false` trên production; **không xóa** env khỏi `.env` ngay (document deprecated) | Webhook vô hiệu |
| 4 | Gỡ route + controller + service SePay khỏi codebase | Giữ git history |
| 5 | Cập nhật admin/report label: `bank_transfer` = 「Chuyển khoản (lịch sử)」 | Filter vẫn hoạt động |
| 6 | Không chạy migration xóa enum `bank_transfer` | Tránh break đơn cũ |

**Rủi ro kiểm soát:** Khách có đơn `pending` + VietQR đang chờ — cần **comms** + cho phép admin đối soát tay / hủy + hoàn kho trước cutover.

---

## 18. Chuyển đổi sang VNPay (không trùng đơn / không double paid)

| Cơ chế hiện có | Áp dụng VNPay |
|----------------|---------------|
| Một `payments` row / `order_id` (UNIQUE) | Giữ — không tạo payment thứ hai khi retry IPN |
| `place()` một DB transaction + clear cart | Giữ — chống double submit form |
| `gateway_id` UNIQUE + lock | Lưu `vnp_TransactionNo` |
| `reference` UNIQUE | `vnp_TxnRef` |
| IPN idempotent khi đã `paid` | Port từ `SepayWebhookService` L101–104 |
| So sánh `order.total` với amount IPN | `vnp_Amount` (×100 theo spec VNPay) |
| Webhook **không** đụng voucher/stock lần 2 | Giữ nguyên quy tắc SePay docblock |

---

## 19. Danh sách thay thế theo phase triển khai (checklist dev)

| Phase | Thay thế / thêm |
|-------|------------------|
| **2** | `config/vnpay.php`, `.env.example` `VNPAY_*`, enum/model `METHOD_VNPAY`, unit test chữ ký |
| **3** | `CheckoutRequest` + `order/index.blade.php`; `CheckoutService::place`, `CheckoutResult::REDIRECT_VNPAY`; `Transaction::methodFromForm` |
| **4** | `VNPayService`, `VNPayIpnController`, route `POST payment/vnpay/ipn`, CSRF except; **deprecate** `checkout_qr` cho đơn mới |
| **5** | `VNPayReturnController`, view poll; refactor JS từ `checkout_qr.blade.php` |
| **6** | Xóa `SepayWebhook*`, route sepay, `config/sepay.php`, sửa `bootstrap/app.php`; archive `PAYMENT-WEBHOOK.md` |
| **6** | Admin: `OrderAdminService`, `admin/orders/*`, `ReportService` filter payment |
| **6** | Tests: thay `PaymentWebhookTest` → `VNPayIpnTest`; giữ 1–2 test regression đọc đơn `bank_transfer` cũ |
| **7** | `PROJECT_CONTEXT.md`, `PRODUCTION_READINESS.md`, runbook cutover |

---

## Phụ lục A — Routes thanh toán (trích)

| Method | Path | Handler |
|--------|------|---------|
| GET/POST | `thanh-toan` | `OrderController@index` |
| GET/POST | `thanh-toan/apply_voucher` | `applyVoucher` |
| GET/POST | `thanh-toan/checkout_qr/{id}` | `checkoutQr` |
| GET | `thanh-toan/payment-status/{id}` | `paymentStatus` |
| POST | `thanh-toan/cancel/{id}` | `cancel` |
| POST | `payment/webhook/sepay` | `SepayWebhookController` |

CSRF: Webhook **ngoài** CSRF; checkout form có `@csrf` (`order/index.blade.php` L39).

---

## Phụ lục B — Việc không thực hiện được trong Phase 1

| Hạng mục | Nguyên nhân |
|----------|-------------|
| `DESCRIBE` DB `webshop` live trên https://webshop.comm | Không chạy query ghi/đọc DB live theo yêu cầu bảo vệ; chỉ dùng `v2-baseline.sql` |
| Xác nhận giá trị enum production | Cần DBA read-only Phase 2 |
| qD Design mock chi tiết | Chưa có file design trong repo |

---

---

## Phụ lục C — Tham chiếu SePay trong repo (grep 2026-03-19)

| Loại | File |
|------|------|
| Code runtime | `SepayWebhookController.php`, `SepayWebhookService.php`, `CheckoutService.php` (L468–472), `web.php`, `bootstrap/app.php` |
| Config / env | `config/sepay.php`, `.env.example` |
| Test | `PaymentWebhookTest.php`, `OrderTest.php` (bank transfer), `AccountTest.php` |
| Docs | `docs/PAYMENT-WEBHOOK.md`, `PROJECT_CONTEXT.md`, `laravel/docs/PRODUCTION_READINESS.md` |
| Blade/JS | Không gọi trực tiếp「SePay」trên UI — khách thấy **VietQR** + chờ webhook |

*Tài liệu cập nhật kiến trúc — không thay đổi code/database trong bước này.*
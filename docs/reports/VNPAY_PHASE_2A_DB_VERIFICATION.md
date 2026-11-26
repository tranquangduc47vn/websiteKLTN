# VNPay — Phase 2A: Xác minh database live (read-only)

**Dự án:** Webshop (Laravel) — `D:\webshop\laravel`  
**Ngày kiểm tra:** 2026-11-26  
**Phạm vi:** Chỉ đọc DB qua kết nối Laravel (`config/database.php` + `.env` cục bộ). **Không** INSERT/UPDATE/DELETE/ALTER/migration.

**Tham chiếu:** `docs/reports/VNPAY_PHASE_1_AUDIT.md`, `laravel/database/schema/v2-baseline.sql`, migration `2026_10_21_210000_establish_v2_schema_baseline.php`.

---

## 1. Kết nối database (không lộ secret)

| Thuộc tính | Giá trị |
|------------|---------|
| Driver mặc định | `mysql` (`DB_CONNECTION`) |
| Host | `127.0.0.1` |
| Port | `3306` |
| Database | **`webshop`** |
| Username | `root` |
| Password | *(cấu hình trong `.env` — không ghi trong báo cáo)* |
| MySQL | **8.0.46** (`php artisan db:show`) |

Ứng dụng trỏ đúng schema `webshop` (không phải các DB sandbox `webshop_phase2_audit`, v.v. trên cùng instance).

---

## 2. Schema thực tế (live)

Nguồn: `php artisan db:table <table>` trên DB `webshop` (2026-11-26).

### 2.1 `payments`

| Cột | Kiểu live |
|-----|-----------|
| `id` | `bigint unsigned` AI |
| `order_id` | `bigint unsigned` NOT NULL |
| `method` | `enum('cod','bank_transfer')` |
| `status` | `enum('cod','pending','paid','review','mismatch')` NULL |
| `reference` | `varchar(32)` NULL |
| `gateway_id` | `varchar(64)` NULL |
| `received_amount` | `decimal(15,2)` NULL |
| `paid_at` | `datetime` NULL |
| `created_at`, `updated_at` | `datetime` NULL |

**Index / ràng buộc:**

| Tên | Loại | Cột |
|-----|------|-----|
| `PRIMARY` | PK | `id` |
| `payments_order_id_unique` | **UNIQUE** | `order_id` |
| `payments_reference_unique` | **UNIQUE** | `reference` |
| `payments_gateway_id_unique` | **UNIQUE** | `gateway_id` |
| `fk_payments_order` | FK | `order_id` → `orders.id` **ON DELETE CASCADE** |

→ **Một đơn = một dòng payment.** `reference` và `gateway_id` mỗi giá trị không-null phải unique toàn bảng.

### 2.2 `orders`

- `status`: `enum('pending','confirmed','packed','completed','cancelled')`
- Index: `user_id`, `status`, `created_at`
- FK: `user_id` → `users` (SET NULL on delete)

### 2.3 `order_items`

- FK: `order_id` → `orders` (CASCADE), `product_id` / `variant_id` (RESTRICT)
- Index: `order_id`, `product_id`, `variant_id`

### 2.4 `stock_movements`

- `movement_type`: `enum('in','out','adjust')`
- `reference_type` + `reference_id` (compound index) — đơn hàng dùng `reference_type = 'order'`
- FK: `variant_id`, `created_by` (admin)

### 2.5 AUTO_INCREMENT vs số dòng hiện có

| Bảng | Rows (COUNT) | AUTO_INCREMENT (tiếp) |
|------|--------------|------------------------|
| `payments` | 28 | 191 |
| `orders` | 28 | 1300 |
| `order_items` | 33 | 613 |
| `stock_movements` | 101 | 787 |

Lệch cao là bình thường sau import/migration V2 (nhiều id lịch sử không còn trong bảng hiện tại).

---

## 3. Đối chiếu migration / tài liệu

| Nguồn | Kết quả |
|-------|---------|
| `laravel/database/schema/v2-baseline.sql` | **Khớp** DDL `payments`, `orders`, `order_items`, `stock_movements` với live |
| `App\Models\Payment` | Khớp cột; **chưa** có `METHOD_VNPAY` trong code (Phase 2+) |
| Bảng `migrations` trên live | **0 dòng** — schema được áp dụng qua baseline/SQL, không qua lịch sử `migrate` trên DB này |
| Migration trong repo | Chỉ `2026_10_21_210000_establish_v2_schema_baseline.php` (cài/check V2, không ALTER live đã có dữ liệu) |

**Khuyến nghị quy trình (Phase 2, không làm trong 2A):** Migration `ALTER` enum `vnpay` cần chạy có kiểm soát; sau đó có thể ghi một batch vào `migrations` để đồng bộ với Laravel.

---

## 4. Thống kê dữ liệu

### 4.1 Tổng quan

| Bảng | Số dòng |
|------|---------|
| `payments` | 28 |
| `orders` | 28 |
| `order_items` | 33 |
| `stock_movements` | 101 |

- **Đơn không có payment:** 0  
- **Payment không có đơn:** 0  

### 4.2 `payments` theo `method` × `status`

| method | status | count |
|--------|--------|------:|
| `cod` | `NULL` | 24 |
| `bank_transfer` | `NULL` | 3 |
| `bank_transfer` | `pending` | 1 |

**Ghi chú dữ liệu legacy:** 27/28 payment có `status = NULL` (import V2). Code mới khi đặt COD ghi `status = 'cod'` (`CheckoutService::place`). Polling/API trả `payment_status: null` cho các bản ghi cũ — cần xử lý UX/compat ở phase sau, **không** chặn schema VNPay.

### 4.3 `orders` theo `status`

| status | count |
|--------|------:|
| `pending` | 5 |
| `completed` | 9 |
| `cancelled` | 14 |

### 4.4 SePay / `gateway_id`

| Chỉ số | Giá trị |
|--------|---------|
| Payment có `gateway_id` non-null | **0** |
| `bank_transfer` + `paid` | **0** |
| `mismatch` / `review` | **0** |

Trên DB live **chưa có** giao dịch webhook SePay nào được ghi nhận. Dữ liệu SePay cũ (nếu có trên môi trường khác) **không** nằm trên instance này.

### 4.5 `reference`

- Chỉ các payment chuyển khoản có `reference` (dạng `WEB{id}`, độ dài **6** ký tự).
- UNIQUE `payments_reference_unique` — phù hợp chiến lược `vnp_TxnRef` ≤ 32 ký tự (Phase 1 audit).

---

## 5. Đơn VietQR / `bank_transfer` `pending` (trước cutover)

| payment_id | order_id | reference | order_status | total | gateway_id |
|------------|----------|-----------|--------------|-------|------------|
| 28 | **889** | WEB889 | **cancelled** | 585,000 | NULL |

**Ý nghĩa:**

- Chỉ **1** payment `bank_transfer` + `pending`.
- Đơn **đã hủy** (`orders.status = cancelled`) nhưng `payments.status` vẫn `pending` — **lệch dữ liệu vận hành**, không phải đơn đang chờ khách chuyển khoản.
- `stock_movements` cho order `889`: **1× `out` (-1)** và **1× `in` (+1)** → kho đã hoàn khi hủy; không còn “treo” tồn vì pending thanh toán.

**Việc trước cutover (vận hành, không bắt buộc trong 2A):** Cập nhật thủ công/ghi chú payment #28 (vd. `cancelled` / remark) hoặc chấp nhận legacy; **không** có đơn pending đang chờ VietQR thật.

**Đối chiếu thêm:** `stock_movements` `in` cho đơn `cancelled`: **7** đơn đã từng hoàn kho; **1** đơn pending bank vẫn có lịch sử `out` nhưng đơn đó đã cancel + có `in` (889).

---

## 6. Tồn kho và “hết hạn” thanh toán (đối chiếu code, không đổi DB)

| Hành vi | Hiện trạng |
|---------|------------|
| Trừ kho | **Ngay khi** `CheckoutService::place()` (COD và chuyển khoản/VietQR) |
| Hoàn kho | `CheckoutService::cancel()` / admin hủy → `InventoryService::restoreForOrder()` |
| Job/cron hủy đơn chưa thanh toán | **Không có** (`docs/PRODUCTION_READINESS.md`: không scheduled job) |
| Hết hạn QR VNPay tự hoàn kho | **Không** — cần chính sách sản phẩm Phase 4+ (nhắc hủy, admin, hoặc job tùy chọn) |

VNPay **không** thay đổi thực tế trên: đơn online vẫn giữ kho từ lúc đặt cho đến khi hủy hoặc xử lý thủ công.

---

## 7. Khả năng tương thích VNPay

| Câu hỏi | Đánh giá |
|---------|----------|
| Cần thêm `vnpay` vào ENUM `method`? | **Có** — live chỉ có `cod` \| `bank_transfer` |
| Bảng `payment_attempts`? | **Không bắt buộc** — mô hình 1:1 `orders`↔`payments` + cập nhật cùng row như SePay |
| Nhiều lần thanh toán / retry cổng? | Retry qua **cùng** `reference` (TxnRef) hoặc cập nhật row; **không** tạo payment thứ hai (UNIQUE `order_id`) |
| Nguy cơ ghi nhận trùng (`paid` hai lần)? | **Thấp nếu** tái dùng pattern `SepayWebhookService`: transaction, `lockForUpdate`, short-circuit khi đã `paid` / cùng `gateway_id` |
| `gateway_id` (64) | Đủ cho mã giao dịch VNPay (`vnp_TransactionNo`) |
| `reference` (32) UNIQUE | Đủ cho `vnp_TxnRef` nội bộ (vd. `WEB{id}`, `VN{id}`) |
| IPN amount vs `orders.total` | Giống SePay: so khớp `received_amount` ↔ `orders.total`, trạng thái `mismatch`/`review` đã có trong ENUM |
| Đơn đã `cancelled` nhận IPN | SePay đã map → `review` — nên giữ cho VNPay |

**Double-submit đơn:** UNIQUE `order_id` ngăn hai payment cho một order; nguy cơ còn lại là **hai order** (hai lần place) — xử lý ở application (idempotency key / UX), không ở DDL hiện tại.

---

## 8. Thay đổi schema dự kiến (Phase 2 — chưa thực hiện)

1. **`ALTER TABLE payments`** — mở rộng `method`:

   ```sql
   -- Minh họa; chạy qua migration Laravel khi Phase 2 bắt đầu
   ALTER TABLE payments
     MODIFY method ENUM('cod','bank_transfer','vnpay') NOT NULL;
   ```

2. **Không** DROP/TRUNCATE bảng; **không** xóa `bank_transfer` cũ.

3. **Tùy chọn Phase 2/3:** backfill `payments.status = 'cod'` WHERE `method = 'cod' AND status IS NULL` (chỉ dữ liệu, có backup).

4. **Không** thêm bảng mới trừ khi sau này cần audit IPN chi tiết (không bắt buộc cho MVP).

---

## 9. Rủi ro và đề xuất

| Rủi ro | Mức | Đề xuất |
|--------|-----|---------|
| `migrations` rỗng trên live | Trung bình | Ghi batch migration sau khi ALTER enum; document trong deploy runbook |
| `payments.status` NULL (legacy) | Thấp | Map khi hiển thị admin/poll; backfill tùy chọn |
| Payment `pending` trên đơn `cancelled` (#889) | Thấp | Sửa vận hành trước go-live; IPN nên vẫn vào `review` |
| Không auto-release kho khi hết hạn VNPay | **Cao (nghiệp vụ)** | Định nghĩa SLA + hủy thủ công/admin hoặc job phase sau — **giống VietQR hiện tại** |
| UNIQUE `reference` khi đổi TxnRef giữa các lần redirect | Trung bình | Giữ cố định TxnRef theo `order_id` hoặc UPDATE cùng row, không INSERT row mới |
| FK CASCADE `payments` khi xóa order | Thấp | Không xóa order production; chỉ admin có kiểm soát |

---

## 10. Kết luận

**Schema live khớp baseline V2, quan hệ 1:1 order–payment nguyên vẹn, không có bản ghi SePay trên DB này, không có đơn VietQR pending thực sự đang chờ thanh toán.** Việc bổ sung ENUM `vnpay` là thay đổi schema có kiểm soát duy nhất cần thiết cho Phase 2 implementation.

### **READY FOR PHASE 2**

*(Không triển khai Phase 2 trong phiên 2A. Xử lý vận hành payment #889 và chính sách hoàn kho khi timeout VNPay nên có trong kế hoạch Phase 4–7.)*

---

*Báo cáo tạo bằng truy vấn read-only qua Laravel DB facade / `artisan db:table`; không thay đổi code ứng dụng, `.env`, hoặc dữ liệu.*
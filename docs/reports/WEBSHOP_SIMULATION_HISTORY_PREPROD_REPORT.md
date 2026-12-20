# WEBSHOP — BÁO CÁO TRƯỚC KHI TRIỂN KHAI DỮ LIỆU GIẢ LẬP

Ngày chạy: 2026-12-20  
Timezone giả lập: Asia/Ho_Chi_Minh  
Database đã kiểm thử: `webshop_sim_history_test`  
Database thật: `webshop` — **chưa ghi dữ liệu giả lập**

Golden Backup:

- File: `laravel/database/backups/webshop_golden_20261220.sql`
- SHA-256: `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2`
- Đối chiếu lại sau kiểm thử: khớp

Kết luận: kiểm thử độc lập **PASS**. Dừng tại đây. Chưa được phép ghi vào `webshop`.

---

## 1. Tổng số bản ghi dự kiến tạo

Số liệu dưới đây lấy từ lần chạy thành công trên database độc lập, cùng baseline với Golden Backup / live hiện tại.

| Bảng | Live hiện tại | Sau giả lập trên DB độc lập | Dự kiến thêm |
|---|---:|---:|---:|
| users | 1 | 9 | 8 |
| user_addresses | giữ nguyên khách thật | +8 địa chỉ giả lập | 8 |
| user_phones | giữ nguyên khách thật | +8 SĐT giả lập | 8 |
| orders | 0 | 100 | 100 |
| order_items | 0 | 135 | 135 |
| payments | 0 | 100 | 100 |
| stock_receipts | 0 | 2 | 2 |
| stock_receipt_items | 0 | 67 | 67 |
| stock_movements | 0 | 214 | 214 |
| inventory_cost_layers | 51 | 118 | 67 |
| order_item_cost_allocations | 0 | 123 | 123 |
| point_logs | giữ nguyên | +70 | 70 |

Tồn kho biến thể:

- Live hiện tại: 303
- Sau giả lập độc lập: 671
- Công thức đã kiểm: tồn đầu + tổng `stock_movements.qty_change` = tồn hiện tại

Đơn giả lập:

- pending 2
- confirmed 9
- packed 10
- completed 70
- cancelled 9
- Khoảng thời gian đơn: 2026-06-22 10:05:00 → 2026-12-18 13:53:00
- COD 60 / chuyển khoản đã thanh toán 40

Doanh thu đơn hoàn thành: 49,852,984  
COGS: 35,595,000  
Lợi nhuận gộp: 14,257,984

Mã nhận diện: `[SIMHIST2026]` trên ghi chú đơn/phiếu nhập. Khách giả lập: `sim.hist.*@example.test`.

---

## 2. Danh sách bảng sẽ ghi dữ liệu

Nếu được phê duyệt ghi vào `webshop`, các bảng sau sẽ được ghi thông qua service nghiệp vụ:

- `users`, `user_addresses`, `user_phones` — chỉ tài khoản giả lập mới
- `stock_receipts`, `stock_receipt_items`
- `stock_movements`
- `inventory_cost_layers`
- `product_variants` — cộng/trừ `stock` theo nhập/xuất/hủy
- `orders`, `order_items`, `payments`
- `order_item_cost_allocations`
- `point_logs`
- `products.sold_count` — chỉ tăng khi đơn giả lập chuyển `completed`

Không ghi: catalog giá, khách thật `khachhang1@gmail.com`, admin, nhà cung cấp, voucher, backup.

Lưu ý quan trọng: giả lập là **cộng thêm lịch sử lên tồn hiện tại**. Tồn live 303 sẽ thay đổi. Không dựng lại lịch sử để kết thúc đúng 303, vì việc đó phải sửa tồn/lớp FIFO đang có.

---

## 3. Service nghiệp vụ được sử dụng

- `StockReceiptService::createConfirmed` / `previewMarginWarnings`
- `CartSessionService::add` với session `custom_cart`
- `CheckoutService::place`
- `OrderAdminService::accept` / `ship` / `complete` / `cancel`
- `SepayWebhookService::handle` cho đơn chuyển khoản đã thanh toán
- `InventoryService` và `FifoInventoryService` được gọi bên trong các service trên

Không ghi SQL để né validation, FIFO, hay cổng bán hàng.

Lệnh chạy:

```text
php artisan webshop:simulate-history --database=webshop_sim_history_test
```

Lệnh từ chối `webshop` và `webshop_golden_restore_test`.

---

## 4. Các lỗi đã phát hiện

### P1 — Thiết kế nghiệp vụ, chưa tự sửa

1. Không có module phiếu chi / lịch sử chi phí.  
   Không tạo bảng hay quy trình mới.

2. Không có bảng lịch sử trạng thái đơn.  
   Trạng thái chỉ nằm trên `orders.status` và `updated_at`.

3. Tồn live là số dư đầu kỳ: 303, 51 lớp `legacy_opening`, 0 phiếu nhập, 0 movement, 0 đơn.  
   Muốn lịch sử kết thúc đúng tồn hiện tại thì phải sửa dữ liệu thật.

4. 24 biến thể `cost_price <= 0` và tồn 0. Service nhập kho từ chối giá vốn <= 0. Bỏ qua các biến thể này.

5. SP00011 có giá vốn cao hơn giá bán. Phiếu nhập phải xác nhận cảnh báo margin. Đây là dữ liệu catalog hiện có, không đổi giá.

6. SP00593 `pending_setup`, không bán được. Không đưa vào đơn giả lập.

7. Phiếu nhập đã xác nhận không hoàn kho được. Rollback dữ liệu giả lập trên live không thể làm bằng hủy phiếu.

### P2 — Lỗi kỹ thuật ảnh hưởng tạo dữ liệu lịch sử

1. `StockReceiptService` dùng `date()` / `time()`. `Carbon::setTestNow()` không điều khiển được ngày phiếu và mã `PNymd`.

2. `SepayWebhookService` dùng `time()` / `date()` khi ghi `paid_at`.

### P3 — Chất lượng / tính hợp lý

1. `config/app.php` timezone `UTC`. Yêu cầu giả lập dùng Asia/Ho_Chi_Minh.

2. Báo cáo doanh thu `ReportService` lấy năm hiện tại bằng `date('Y')`.

3. `CheckoutService::rememberAccess()` dùng `time()` nhưng chỉ ghi session, không ghi DB.

4. SePay chưa cấu hình trong `.env`. Webhook thật đang tắt.

---

## 5. Các lỗi đã sửa

Chỉ sửa lỗi kỹ thuật timestamp, không đổi quy tắc nghiệp vụ.

1. `laravel/app/Services/StockReceiptService.php`  
   `date()` / `time()` → `now()`.  
   Ảnh hưởng: ngày phiếu, mã phiếu, `confirmed_at` theo clock ứng dụng.

2. `laravel/app/Services/Payment/SepayWebhookService.php`  
   fallback `paidAt` và ghi `paid_at` theo `now()`.  
   Ảnh hưởng: thời điểm thanh toán chuyển khoản.

Kết quả kiểm thử sau sửa: chạy trên `webshop_sim_history_test`, phiếu nhập và `paid_at` nằm trong cửa sổ lịch sử, không có mốc tương lai.

Lỗi seeder phát hiện trong lúc thử độc lập, đã sửa trước lần chạy PASS cuối:

- Lần chạy lại lấy tồn hiện tại làm tồn đầu, nên verify sai. Đã dựng lại tồn đầu = tồn hiện tại − tổng movement.
- Lịch đơn bị dồn vào 2026-06-22 → 2026-09-04. Đã trải từ 2026-06-22 đến 2026-12-18.
- Có lần hết cửa sổ thời gian ở đơn 99/100. Đã rút khoảng chuyển trạng thái và giữ mốc thời gian không đi lùi.

---

## 6. Các vấn đề chưa giải quyết

Chờ phê duyệt, không tự làm:

1. Có tạo module phiếu chi hay không.
2. Có thêm bảng lịch sử trạng thái đơn hay không.
3. Có đổi timezone ứng dụng từ UTC sang Asia/Ho_Chi_Minh hay không.
4. Có nhập giá vốn cho 24 biến thể đang bằng 0 hay không.
5. Có xử lý SP00011 đang bán dưới giá vốn hay không.
6. Có cấu hình SePay production hay không.
7. Có chấp nhận giả lập cộng thêm làm đổi tồn live 303 hay không.
8. Có chấp nhận rollback live bằng restore Golden Backup hay không.

Hai điểm còn lại của lần chạy độc lập:

- Chỉ có 2 phiếu nhập, vì lần nhập đầu +8 mỗi biến thể bán được đã đủ tồn cho 100 đơn.
- 2 đơn pending hiện là COD. Chưa có đơn chuyển khoản còn `pending`.

---

## 7. Kết quả test

Môi trường: `webshop_sim_history_test`, restore từ Golden Backup.  
Không chạy PHPUnit. Không kết nối ghi vào `webshop`.

| Kiểm tra | Kết quả |
|---|---|
| Golden Backup SHA-256 | PASS |
| Restore độc lập 41 bảng / 346 dòng, khớp live | PASS |
| Lệnh từ chối `--database=webshop` | PASS |
| Tạo 100 đơn / ~6 tháng | PASS |
| Chạy lại không tạo trùng | PASS |
| `--verify-only` | PASS |
| Không tồn kho âm | PASS |
| Tồn = tồn đầu + movement; tồn = tổng lớp FIFO | PASS |
| Cost layer hợp lệ | PASS |
| Allocation không vượt lớp | PASS |
| Đơn có chi tiết, subtotal khớp | PASS |
| COD `cod`; chuyển khoản hoàn thành/đang giao = `paid` và khớp tiền | PASS |
| Đơn hủy hoàn kho đúng số lượng | PASS |
| Không trùng mã phiếu; tổng phiếu khớp chi tiết | PASS |
| Doanh thu / COGS / lợi nhuận tính được | PASS |
| Không timestamp tương lai | PASS |
| Movement theo biến thể không đi lùi thời gian | PASS |
| Khách thật không bị đổi loyalty | PASS |
| Live `webshop` vẫn 0 đơn, 0 phiếu, tồn 303 | PASS |

Lần chạy lại idempotent: `skipped=true`, vẫn 100 đơn / 2 phiếu.

File kết quả: `laravel/storage/golden_backup_20261220/sim_history_result.json`

---

## 8. Kiểm tra tính nhất quán dữ liệu

Trên database độc lập sau giả lập:

- 100/100 đơn giả lập có payment và ít nhất một dòng hàng.
- Đơn không hủy: tổng phân bổ FIFO còn hiệu lực = số lượng dòng.
- Đơn hủy: movement hoàn kho = số lượng dòng.
- 0 biến thể tồn âm.
- 0 lệch tồn / lớp FIFO.
- 0 lớp `qty_remaining` âm hoặc lớn hơn `qty_initial`.
- Doanh thu chỉ gồm đơn `completed`. Đơn hủy 4,621,000 không cộng vào doanh thu.
- Khách `khachhang1@gmail.com` vẫn `loyalty_completed_orders = 0`.

Live sau toàn bộ kiểm thử:

- orders = 0
- receipts = 0
- movements = 0
- stock = 303
- layers = 51 `legacy_opening`
- users = 1

---

## 9. Rủi ro còn lại

1. Ghi live sẽ đổi tồn, lớp FIFO, `sold_count`. Đây là hệ quả bắt buộc của nhập/xuất đúng nghiệp vụ.
2. Phiếu nhập đã xác nhận không hủy được. Sai sau khi ghi live thì cách sạch nhất là restore Golden Backup.
3. Restore Golden Backup sẽ mất mọi dữ liệu live phát sinh sau 2026-12-20 12:00:31.
4. Giả lập không có phiếu chi, nên báo cáo chi phí vận hành vẫn trống.
5. Không có lịch sử trạng thái đơn theo từng bước, chỉ còn trạng thái cuối.
6. Timezone ứng dụng vẫn UTC. Dữ liệu giả lập được ghi theo Asia/Ho_Chi_Minh trong process lệnh.
7. SP00011 tiếp tục bán dưới giá vốn nếu được chọn vào đơn.
8. Nếu live phát sinh đơn/phiếu thật trước lúc triển khai, không được chạy giả lập lên baseline khác Golden Backup mà chưa audit lại.

---

## 10. Kế hoạch rollback

Database độc lập:

- Xóa và restore lại `webshop_sim_history_test` từ Golden Backup.
- Không đụng `webshop_golden_restore_test`.

Database thật, chỉ khi đã được phê duyệt ghi và cần hoàn tác:

1. Dừng ghi.
2. Xác minh lại SHA-256 Golden Backup.
3. Restore `webshop_golden_20261220.sql` vào `webshop`.
4. Đối chiếu 41 bảng, 346 dòng, tồn 303, 0 đơn.
5. Không tự restore khi chưa có phê duyệt riêng, vì restore ghi đè toàn bộ database thật.

Không dùng `migrate:fresh`, `db:wipe`, hay `Schema::dropAllTables()`.

---

## Việc cần bạn quyết định

Chưa ghi dữ liệu giả lập vào `webshop`.

Cần phê duyệt riêng nếu muốn:

1. Ghi bộ dữ liệu giả lập này vào database thật `webshop`.
2. Chấp nhận tồn live thay đổi theo nhập/xuất giả lập.
3. Chấp nhận rollback bằng restore Golden Backup nếu cần.
4. Có làm tiếp các đề xuất P1 ở mục 6 hay không.

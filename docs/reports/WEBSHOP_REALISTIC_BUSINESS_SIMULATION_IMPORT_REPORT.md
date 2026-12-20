# WEBSHOP — BÁO CÁO IMPORT MÔ PHỎNG KINH DOANH THỰC TẾ

Kết quả: **PASS WITH WARNINGS**

Ngày chạy live: 2026-12-20 12:38:04 Asia/Ho_Chi_Minh  
Batch: `SIMBIZ2026`  
Database: `webshop`

Bộ thử 100 đơn trước đó không được import. Bộ đó quá đều: 98/99 ngày chỉ có 1 đơn, 8 khách mua gần bằng nhau, chỉ 2 phiếu nhập, tồn cuối 671. Sau khi đánh giá, mô phỏng được làm lại trên `webshop_sim_history_test`, kiểm thử đạt, rồi mới ghi live.

---

## 1. Tổng quan mô phỏng

Mô phỏng cửa hàng thời trang nhỏ đã bán hàng khoảng 6 tháng.

Chuỗi nghiệp vụ:

1. Tạo khách giả lập.
2. Nhập hàng theo nhiều đợt, hai nhà cung cấp.
3. Phiếu nhập tạo movement và cost layer FIFO qua `StockReceiptService`.
4. Khách đặt hàng qua `CartSessionService` + `CheckoutService`.
5. Xuất kho và phân bổ FIFO theo service hiện có.
6. Thanh toán COD giữ `cod`; chuyển khoản đi qua `SepayWebhookService` khi đã thanh toán.
7. Admin xác nhận / giao / hoàn thành / hủy qua `OrderAdminService`.
8. Doanh thu, COGS, lợi nhuận lấy từ đơn hoàn thành và allocation, không ghi số báo cáo riêng.

Không tạo VNPay. Checkout hiện chỉ hỗ trợ COD và chuyển khoản.

Không bán `SP00592` / `SP00593`.

---

## 2. Thời gian mô phỏng

- Timezone process: Asia/Ho_Chi_Minh
- `now()` lúc import live: 2026-12-20 12:38:04
- Phiếu nhập: 2026-06-21 → 2026-12-04
- Đơn hàng: 2026-07-05 09:04:00 → 2026-12-19 21:32:00
- Không có timestamp tương lai
- Movement theo từng biến thể không đi lùi thời gian

Cảnh báo: tháng 6 có nhập hàng nhưng chưa có đơn. Cửa sổ 6 tháng bắt đầu khoảng 2026-06-20.

---

## 3. Số lượng khách hàng

- Khách thật giữ nguyên: 1 (`khachhang1@gmail.com`)
- Khách giả lập: 28, email `sim.biz.*@example.test`
- 12 khách mua 1 lần
- 8 khách mua từ 3 lần trở lên
- 6 khách quen mua 10 đơn

Tổng users live: 29

---

## 4. Số lượng nhà cung cấp

Dùng 2 nhà cung cấp đang active sẵn có. Không tạo nhà cung cấp giả.

- Supplier 1: 5 phiếu
- Supplier 2: 5 phiếu

---

## 5. Số phiếu nhập

10 phiếu, 10 ngày khác nhau:

| Mã | NCC | Ngày | SL |
|---|---:|---|---:|
| PN20260621001 | 1 | 2026-06-21 | 21 |
| PN20260707001 | 2 | 2026-07-07 | 20 |
| PN20260724001 | 1 | 2026-07-24 | 32 |
| PN20260811001 | 2 | 2026-08-11 | 19 |
| PN20260830001 | 1 | 2026-08-30 | 23 |
| PN20260919001 | 2 | 2026-09-19 | 21 |
| PN20261010001 | 1 | 2026-10-10 | 30 |
| PN20261101001 | 2 | 2026-11-01 | 23 |
| PN20261117001 | 1 | 2026-11-17 | 21 |
| PN20261204001 | 2 | 2026-12-04 | 21 |

---

## 6. Số dòng nhập

75 dòng nhập.

Số lượng dòng có 4 mức khác nhau. Giá nhập lấy từ `product_variants.cost_price` hiện tại. Sau import, giá vốn gốc không đổi.

---

## 7. Số đơn hàng

100 đơn, mã tự tăng của hệ thống, không trùng.

| Trạng thái | Số đơn |
|---|---:|
| pending | 3 |
| confirmed | 8 |
| packed | 8 |
| completed | 72 |
| cancelled | 9 |

Phân bố:

- 70 ngày có đơn
- 98 ngày trống trong khoảng đơn
- tối đa 4 đơn/ngày
- 50 ngày chỉ có 1 đơn

Theo tháng: 07=15, 08=17, 09=15, 10=20, 11=20, 12=13

---

## 8. Số dòng đơn hàng

162 dòng.

Bán chạy: SP00001 74, SP00011 62, SP00013 28, SP00012 23.  
Bán chậm: SP00009 2, SP00004 1. SP00010 không phát sinh đơn trong batch này.

---

## 9. Số thanh toán

100 payment, mỗi đơn đúng 1 dòng.

- COD / `cod`: 60
- Chuyển khoản / `paid`: 36
- Chuyển khoản / `pending`: 4
- VNPay: 0

Không có thanh toán trước thời điểm đặt đơn. COD giữ đúng nghiệp vụ hiện tại: status `cod`, không bị đánh dấu `paid`.

---

## 10. Số biến động kho

252 stock movements.

Gồm nhập phiếu, xuất đơn, hoàn kho khi hủy.

---

## 11. Số FIFO layer

- Trước import: 51 lớp `legacy_opening`
- Sau import: 126 lớp
- Lớp mới từ phiếu nhập: 75

Tồn từng biến thể khớp tổng `qty_remaining`.

---

## 12. Tồn kho đầu kỳ và cuối kỳ

- Đầu kỳ live: 303
- Cuối kỳ live: 333
- Không tồn âm
- Công thức đã kiểm: tồn đầu + tổng movement = tồn cuối

Tồn tăng nhẹ vì nhập bổ sung nhiều hơn lượng bán ròng sau hủy. Đây là kết quả nghiệp vụ, không phải số chỉnh tay.

---

## 13. Doanh thu

Doanh thu = tổng `orders.total` của đơn `completed`:

**54,558,000**

Đơn hủy 6,076,000 không cộng vào doanh thu.

---

## 14. COGS

COGS đơn hoàn thành: **41,583,000**

Khớp tổng `order_item_cost_allocations.line_cost` của đơn hoàn thành: 41,583,000

---

## 15. Lợi nhuận gộp

Doanh thu − COGS = **12,975,000**

SP00011 vẫn bán dưới giá vốn theo catalog hiện tại. Không đổi giá.

---

## 16. Chi phí nếu có

Hệ thống không có module phiếu chi. Không ghi chi phí vào bảng khác.

Chi phí vận hành: không có.

---

## 17. Kết quả kiểm thử

Đã chạy trên `webshop_sim_history_test` trước, rồi xác minh lại trên live.

| Kiểm tra | Kết quả |
|---|---|
| Isolated restore từ Golden Backup | PASS |
| Isolated seed + naturalness | PASS |
| Isolated verify-only | PASS |
| Isolated chạy lại không trùng | PASS |
| Live baseline trước import: 0 đơn, tồn 303 | PASS |
| Backup mới + SHA-256 | PASS |
| Live import | PASS |
| Live verify-only | PASS |
| Không tồn âm | PASS |
| Tồn khớp FIFO và movement | PASS |
| Allocation không vượt lớp | PASS |
| COGS khớp allocation | PASS |
| Giá vốn gốc không đổi | PASS |
| Khách thật không đổi loyalty | PASS |
| Golden Backup SHA không đổi | PASS |

Không chạy PHPUnit trên live.

---

## 18. Các lỗi đã phát hiện và sửa

1. Bộ thử đầu tiên không đủ tự nhiên. Không import bộ đó.
2. Lần chạy realistic đầu trên isolated bị verifier chặn vì chưa có ngày 3+ đơn và phân bố còn đều. Nguyên nhân: bước cắt bớt đơn đã xóa nhiều đơn cuối kỳ. Đã sửa lịch ngày cao điểm và cách cân số đơn, restore isolated, chạy lại đạt.
3. Timestamp phiếu nhập / SePay đã được chuyển sang `now()` từ giai đoạn trước, để clock giả lập điều khiển được thời gian.

Không sửa quy tắc bán hàng, FIFO, hủy đơn, hay thanh toán.

---

## 19. Các nghiệp vụ chưa được hệ thống hỗ trợ

1. Phiếu chi / danh mục chi.
2. Bảng lịch sử trạng thái đơn.
3. VNPay trên checkout.
4. Đánh dấu COD đã thu tiền riêng.
5. Phí vận chuyển: checkout hiện ghi `shipping_fee = 0`.
6. Voucher: live không có voucher active để mô phỏng giảm giá.

Các mục này không được giả lập bằng bảng mới hoặc sửa timestamp thủ công.

---

## 20. Các cảnh báo còn tồn tại

1. Timezone ứng dụng vẫn `UTC`. Batch này ghi theo Asia/Ho_Chi_Minh trong process lệnh.
2. 24 biến thể giá vốn 0 không được nhập.
3. SP00002 / SP00005 / SP00006 không có giá vốn và tồn 0 nên không bán.
4. SP00011 bán dưới giá vốn.
5. Tháng 6 chưa có đơn.
6. 6 khách quen đang có cùng 10 đơn, vẫn còn hơi đều.
7. Không có lịch sử từng bước trạng thái; chỉ còn trạng thái cuối và `updated_at` do service ghi.
8. Live rollback sạch cần restore backup, phải có phê duyệt riêng. Không tự restore.

---

## 21. Backup trước triển khai

Golden Backup giữ nguyên:

- `laravel/database/backups/webshop_golden_20261220.sql`
- SHA-256 `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2`

Backup mới ngay trước import:

- `laravel/database/backups/webshop_pre_simbiz_20261220_053748.sql`
- 124,415 bytes
- SHA-256 `c5475f1a91f0904a88bc03e17a1d4aa744d3c63eba9a0e88c211df16cd30a183`
- Header `Database: webshop`
- Dump completed

Không restore Golden Backup cũ để ghi đè live.

Kế hoạch rollback nếu bạn duyệt riêng:

1. Dừng ghi.
2. Đối chiếu SHA-256 backup pre-import.
3. Restore `webshop_pre_simbiz_20261220_053748.sql` vào `webshop`.
4. Xác minh lại 0 đơn, tồn 303, 1 user.

Nếu live phát sinh giao dịch thật sau import, restore sẽ mất các giao dịch đó. Khi ấy phải lập phương án khác, không tự xóa từng dòng giả lập.

---

## 22. Kết quả xác minh database live

Sau import, kết nối `webshop`:

- orders = 100, tất cả có marker `[SIMBIZ2026]`
- receipts = 10
- payments = 100
- movements = 252
- layers = 126
- stock = 333
- users = 29
- tồn âm = 0
- khách thật id 759 loyalty không đổi
- verify-only trên live: PASS

Nhận diện batch:

- marker `[SIMBIZ2026]` trên note đơn và phiếu nhập
- email `sim.biz.*@example.test`
- không thêm cột schema
- không sửa bản ghi thật để đánh dấu

---

## Kết luận

**PASS WITH WARNINGS**

Dữ liệu lịch sử đã nằm trên `webshop`, đi qua service nghiệp vụ hiện có, và đã được kiểm tồn / FIFO / doanh thu / COGS / thanh toán. Cảnh báo còn lại thuộc giới hạn module hiện tại và catalog sẵn có, không phải số liệu báo cáo ghi tách khỏi giao dịch.

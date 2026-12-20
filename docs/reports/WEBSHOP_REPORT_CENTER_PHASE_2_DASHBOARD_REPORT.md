# Report Center Phase 2 — Dashboard redesign

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** Phase 2 xong. Dừng chờ phê duyệt Phase 3.

Không migrate production. Không commit. Không push. Không deploy.

---

## 1. Phạm vi đã làm

Phase 2 thiết kế lại Dashboard tại `/admin` và `/admin/home`.

Đã làm:

- KPI và biểu đồ trên Dashboard
- Dùng chung `FifoProfitService` với trang `/admin/report`
- Chuẩn hóa timezone `Asia/Ho_Chi_Minh`
- Giữ doanh thu = `SUM(orders.total)` của đơn hoàn thành
- Tách doanh thu đơn hàng với tiền đã thu
- COD chưa xác minh không tính là tiền đã thu
- Mặc định chỉ hiện mã khách hàng trên Dashboard
- Nâng Chart.js từ `1.0.1-beta.4` lên `4.4.7`
- Schema thiếu hiện “Chưa triển khai trên production”
- Giữ nguyên `/admin/report`, xuất file Admin-only, và các chức năng Dashboard cũ

Chưa làm, đúng phạm vi được giao:

- `/admin/reports`
- Redirect `/admin/report`
- Report Center đầy đủ
- CSV
- Quyền xem chi tiết khách hàng
- Đổi nội dung xuất file khách hàng của Report Center
- Phase 3 trở đi

---

## 2. Quyết định nghiệp vụ đã áp dụng

| Quyết định | Cách làm ở Phase 2 |
|---|---|
| Doanh thu | Giữ `SUM(orders.total)` đơn `completed`. Không đổi định nghĩa. |
| Tiền đã thu | Chỉ cộng `payments.received_amount` khi `payments.status = paid`. |
| COD chưa xác minh | Hiện riêng, không cộng vào tiền đã thu. |
| Lợi nhuận gộp | Công thức FIFO của trang báo cáo: `SUM(line_subtotal) − COGS allocation`. |
| FIFO thiếu | Hiện “Chưa đầy đủ”. Không lấy `qty × cost_price` để suy diễn. |
| Timezone | `Asia/Ho_Chi_Minh`. Đầu ngày `00:00:00`, cuối ngày `23:59:59`, rồi đổi sang UTC để khớp `created_at`. |
| URL | Giữ `/admin/report`. Chưa tạo `/admin/reports`. |
| Xuất file | Vẫn chỉ Admin. Kiểm tra `ROLE_ADMIN` trong `ExportController`. |
| Khách hàng | Dashboard chỉ hiện `KH #<id>` hoặc “Khách vãng lai”. |
| Chart.js | Chỉ thay file Chart.js và các script biểu đồ admin liên quan. |
| Production schema | Nhóm đổi trả, hoàn tiền, xác minh COD, vận đơn: nếu thiếu bảng thì không hiện `0`. |

---

## 3. Công thức

### Doanh thu

```text
SUM(orders.total) WHERE status = 'completed' AND created_at trong kỳ UTC
```

Đây là giá trị đơn sau giảm giá. Không phải tiền đã thu.

### Tiền đã thu

```text
SUM(payments.received_amount)
WHERE orders.status = 'completed'
  AND payments.status = 'paid'
```

### COD chưa xác minh

Đơn hoàn thành không có payment `paid`. Giá trị lấy `orders.total`. Không suy diễn `received_amount`.

### Lợi nhuận gộp

Dùng `App\Services\Reporting\FifoProfitService`:

- Doanh thu hàng = `SUM(order_items.line_subtotal)` của đơn hoàn thành
- Giá vốn = `SUM(line_cost × (qty − qty_restored) / qty)` từ `order_item_cost_allocations`
- Lợi nhuận gộp = doanh thu hàng − giá vốn
- Nếu thiếu allocation: `gross_profit = null`, giao diện ghi “Chưa đầy đủ”

Dashboard và `/admin/report` cùng gọi service này.

Lợi nhuận gộp không dùng `orders.total − fifo_cost_total`. Đó là công thức Dashboard cũ.

---

## 4. Timezone

`ReportPeriod::TZ` và Dashboard đều dùng `Asia/Ho_Chi_Minh`.

- Bộ lọc hôm nay / 7 ngày / 30 ngày / tháng / năm / tùy chọn tính theo lịch Việt Nam
- Truy vấn `created_at` dùng chuỗi UTC
- Biểu đồ gom theo ngày địa phương bằng `CONVERT_TZ(..., '+00:00', '+07:00')`
- Thời điểm xuất file và một số mốc thời gian báo cáo hiện theo giờ Việt Nam

Ví dụ đã kiểm thử: ngày `2026-12-20` tương ứng UTC `2026-12-19 17:00:00` đến `2026-12-20 16:59:59`.

Đơn `00:30` giờ Việt Nam được tính vào hôm nay. Đơn `23:30` hôm trước không được tính vào hôm nay.

---

## 5. Dashboard mới

Giữ các khối cũ:

- Bộ lọc kỳ
- Đơn hàng, doanh thu, tổng sản phẩm, tổng khách
- Chờ xử lý, đang giao, hoàn thành, hủy, khách mới, sắp hết hàng
- Nhập kho, tồn kho, COGS, lợi nhuận gộp
- Cảnh báo kho, đơn chờ, thông báo
- Top sản phẩm, top khách, top danh mục
- Xuất PDF/Excel cho Admin

Bổ sung:

- Tiền đã thu
- COD chưa xác minh
- Biểu đồ doanh thu
- Biểu đồ số đơn
- Biểu đồ trạng thái đơn
- Thẻ đổi trả / hoàn tiền / xác minh COD / vận đơn

Trên production hiện tại, bốn thẻ này hiện “Chưa triển khai trên production” vì live chưa có các bảng đó.

Khách trên đơn chờ và top khách không còn hiện tên, email, số điện thoại.

---

## 6. Chart.js

File phục vụ Laravel: `laravel/public/assets/admin/js/chart.min.js` = Chart.js `4.4.7`.

Đã cập nhật:

- `admin-dashboard.js`
- script biểu đồ trong `admin/report/index.blade.php`
- `admin-ai-usage.js` vốn đã dùng API Chart.js mới, nên tương thích với bản 4

Hai bản sao cũ `assets/admin/js/chart.min.js` và `public/admin/js/chart.min.js` cũng đã được thay cùng bản 4.4.7.

Không nâng cấp Composer hay npm hàng loạt.

---

## 7. File chính

- `laravel/app/Services/Reporting/FifoProfitService.php`
- `laravel/app/Services/AdminDashboardService.php`
- `laravel/app/Services/ReportService.php`
- `laravel/app/Support/Admin/ReportPeriod.php`
- `laravel/app/Support/Admin/AdminPermission.php`
- `laravel/resources/views/admin/home/index.blade.php`
- `laravel/resources/views/admin/report/index.blade.php`
- `laravel/public/assets/admin/js/admin-dashboard.js`
- `laravel/public/assets/admin/js/chart.min.js`
- `laravel/public/assets/admin/css/admin-dashboard.css`
- `laravel/tests/Feature/Admin/DashboardPhase2Test.php`
- `laravel/tests/Unit/Admin/ReportPeriodTest.php`

Working tree payment và Phase 7.2 được giữ nguyên. Không gộp vào thay đổi Phase 2.

---

## 8. Kiểm thử

Trước PHPUnit:

- PHPUnit dùng `webshop_variant_checkout_e2e_test`
- Live `webshop` chỉ đọc
- Live vẫn 41 bảng sau Phase 2

Kết quả:

| Bộ test | Kết quả |
|---|---|
| `DashboardPhase2Test` | 9 tests, 177 assertions, pass |
| `ReportPeriodTest` | 2 tests, 5 assertions, pass |
| `AdminDashboardTest` | 10 tests, pass |
| `ReportTest` | 4 tests, pass |
| `ReportExportTest` | 5 tests, pass |
| `Phase5ReportsAiTest` | 18 tests, pass |
| Toàn bộ PHPUnit | **517 tests, 3934 assertions, 0 failed** |

Đã kiểm:

- Doanh thu chỉ cộng đơn hoàn thành
- Lọc ngày theo giờ Việt Nam, gồm cuối ngày
- Lợi nhuận gộp Dashboard khớp `FifoProfitService` và trang báo cáo
- Thiếu allocation thì lợi nhuận gộp “Chưa đầy đủ”
- COD chưa xác minh không làm tăng tiền đã thu
- User kho không thấy doanh thu / tiền đã thu / lợi nhuận gộp
- Mod xem Dashboard nhưng không xuất file
- Dashboard không lộ email và số điện thoại khách
- Chart.js 4.4.7, không còn API `.Line(`
- Số truy vấn Dashboard dưới 90, không load toàn bộ đơn vào PHP

HTTP trên máy local:

- `https://webshop.comm/admin/login` trả 200
- `https://webshop.comm/assets/admin/js/chart.min.js` đang phục vụ Chart.js 4.4.7

Không có công cụ trình duyệt trong phiên này, nên chưa click bộ lọc và biểu đồ trên giao diện đã đăng nhập. Hành vi trang đã đăng nhập được kiểm bằng PHPUnit trên database test.

---

## 9. Việc còn lại sau Phase 2

Chờ phê duyệt Phase 3. Phase 3 mới làm Report Center tại `/admin/reports` và giữ `/admin/report` tương thích.

Các quyết định đã duyệt nhưng chưa thuộc Phase 2:

- Quyền riêng để xem email, điện thoại, địa chỉ
- Xuất file mặc định không kèm thông tin liên hệ khách
- CSV
- Báo cáo đầy đủ cho các bảng chưa có trên production

Không tự chạy migration production cho các bảng đó.

---

## 10. Xác nhận

- Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`
- Không migrate live `webshop`
- Không tắt `TestDatabaseGuard`
- Không commit, không push, không deploy
- Không bắt đầu Phase 3

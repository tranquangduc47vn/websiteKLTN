# Report Center Phase 1 — Audit

**Ngày:** 2026-12-20 (Asia/Saigon)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** audit xong. Dừng chờ phê duyệt. Chưa sửa code, chưa cài package, chưa migration.

Phase này chỉ đọc. Database live `webshop` được đọc bằng `SELECT`. Không ghi dữ liệu.

---

## 1. Hiện trạng

Hệ thống đã có Dashboard và một trang thống kê, chưa có Report Center riêng.

| Khu vực | URL hiện tại | Vai trò |
|---|---|---|
| Dashboard | `/admin`, `/admin/home` | KPI, biểu đồ doanh thu, cảnh báo kho |
| Thống kê | `/admin/report` | Doanh thu đơn hoàn thành, trạng thái đơn, FIFO, biểu đồ |
| AI usage | `/admin/ai-usage` | Lượt gọi, token, biểu đồ |
| Audit log | `/admin/audit-logs` | Chỉ Admin |
| Xuất file | `/admin/export/excel/{module}`, `/pdf/{module}`, `/preview/{module}` | Chỉ Admin |

`/admin/reports` chưa tồn tại. Có thể dùng URL này sau khi được duyệt, vì không trùng route hiện tại.

Trang `/admin/report` đang vừa là thống kê vừa là báo cáo: có KPI, biểu đồ và bảng. Chưa tách Report Center.

Sidebar hiện có mục “Báo cáo” trỏ `/admin/report`, quyền `order.manage` cho Admin và Mod.

---

## 2. Chức năng đã có

### Dashboard

`HomeController` gọi `AdminDashboardService`.

Đã có:

- Lọc hôm nay, 7 ngày, 30 ngày, tháng, năm, khoảng ngày
- So sánh với kỳ trước
- KPI đơn, doanh thu đơn hoàn thành, chờ xử lý, đang giao, hoàn thành, hủy, khách mới, biến thể sắp hết
- Giá trị nhập kho, giá trị tồn FIFO, COGS, lợi nhuận gộp
- Biểu đồ doanh thu và số đơn
- Top sản phẩm, top khách, top danh mục
- Cảnh báo tồn thấp và hết hàng
- Đơn chờ xử lý

Chart.js đang dùng bản `1.0.1-beta.4` trong `public/assets/admin/js/chart.min.js`. API là `new Chart(ctx).Line(...)`, không phải Chart.js 3/4.

### Báo cáo và xuất file

`ReportService` đã có module: `orders`, `products`, `customers`, `inventory`, `voucher`, `revenue`, `top_products`, `dashboard`, `fifo_cost`.

Đã có Excel qua PhpSpreadsheet `5.10.0`, PDF qua mPDF `8.2.6`, và trang xem trước. Không có Laravel Excel, không có DomPDF, không có CSV.

Xuất file chỉ dành cho Admin. Mod xem được `/admin/report` nhưng không xuất được.

### AI

`AiUsageDashboardService` đếm lượt gọi, thành công, thất bại, token, model, thời gian phản hồi. `config('ai.usage_pricing')` đang để trống, nên chi phí hiển thị “Chưa có dữ liệu giá”.

### Quyền

- Admin level 0, Mod level 1, User kho level 2
- Dashboard `/admin` mở cho mọi tài khoản vào panel, số liệu bị cắt theo quyền
- `/admin/report` nằm trong `order.manage`: Admin và Mod
- User kho bị chuyển về `/admin`
- Export kiểm tra `ROLE_ADMIN` trong controller, không chỉ ẩn nút

---

## 3. Công thức đang dùng

### Doanh thu

Cả Dashboard và `ReportService` đều lấy `SUM(orders.total)` của đơn `status = completed`.

Đây là giá trị đơn sau giảm giá, chưa phải tiền đã thu.

Live hiện:

- 73 đơn hoàn thành
- Tổng `orders.total` hoàn thành: 54.626.000
- Tổng `line_subtotal` hoàn thành: 54.626.000
- 0 đơn có giảm giá

Hai số đang khớp vì live chưa có voucher. Khi có voucher, `orders.total` vẫn là số sau giảm, còn tổng `line_subtotal` là số trước giảm.

### Tiền đã thu

`ReportService::collectedAmount` chỉ cộng `payments.received_amount` khi `payments.status = paid`.

Live:

- Tiền `paid` của đơn hoàn thành: 19.866.000, toàn bộ là chuyển khoản lịch sử
- 42 đơn COD hoàn thành có `received_amount` NULL
- Báo cáo hiện không cộng 42 đơn này vào tiền đã thu

Ghi chú trên trang báo cáo nói COD hoàn thành lưu `received_amount = 0`. Dữ liệu live thực tế là NULL. Cả hai đều không được hiểu là đã thu.

Bảng `order_cod_verifications` của Phase 7.2C chưa có trên live. Chưa thể lấy “COD đã xác minh” từ production.

### Lợi nhuận gộp

Hai công thức đang khác nhau.

Dashboard:

- Doanh thu = `orders.total` đơn hoàn thành
- COGS = `fifo_cost_total` nếu `cost_method = fifo`, không thì `qty * cost_price`
- Lợi nhuận gộp = doanh thu − COGS

Báo cáo:

- Doanh thu hàng = tổng `line_subtotal` đơn hoàn thành
- COGS = allocation FIFO, trừ phần `qty_restored`
- Lợi nhuận gộp = doanh thu hàng − COGS
- Nếu thiếu bảng allocation thì không tính

Live hiện 0 dòng hoàn thành thiếu allocation. Hai công thức COGS vẫn có thể lệch nếu `fifo_cost_total` khác tổng allocation sau hoàn kho.

Lợi nhuận ròng chưa được tính. `net_profit_available = false`.

### Giá trị tồn

Cả hai nơi dùng `SUM(qty_remaining * unit_cost)` trên `inventory_cost_layers`.

Live: 76.320.000.

### Thời gian

`config('app.timezone')` là `UTC`. PHP CLI cũng đang UTC.

`ReportPeriod` lọc theo lịch `Asia/Saigon`, rồi đổi sang UTC để so với `created_at`.

Dashboard dùng `strtotime('today')` và `date()` theo timezone PHP, tức ngày UTC. “Hôm nay” trên Dashboard có thể lệch “Hôm nay” trên trang báo cáo.

Dashboard còn nạp toàn bộ đơn trong kỳ hiện tại và kỳ trước vào PHP rồi mới cộng. Với 102 đơn thì chưa nặng. Khi dữ liệu lớn, cách này không còn phù hợp.

---

## 4. Schema production và test

Live `webshop`:

| Hạng mục | Giá trị |
|---|---|
| Bảng | 41 |
| Đơn / payment | 102 / 102 |
| Tồn | 332 |
| Khách | 29 |
| Sản phẩm | 14 |
| FIFO | có |
| AI usage | có, 16 dòng |
| Voucher uses | có |
| `order_return_requests` | không có |
| `order_refunds` | không có |
| `order_cod_verifications` | không có |
| `order_shipments` | không có |
| `admin_audit_logs` | không có |

Test `webshop_variant_checkout_e2e_test` có 56 bảng, gồm return, refund, COD verification, shipment và audit log.

Nếu Dashboard hoặc Report Center hiện “0 yêu cầu trả” hay “0 hoàn tiền” trên production, số đó sẽ bị hiểu nhầm là đã có chức năng. Phải hiện “Chưa triển khai trên production”.

Không chạy migration trong phase này.

---

## 5. Phần còn thiếu so với yêu cầu

Dashboard chưa có:

- Số tiền COD đã xác minh
- Thống kê đổi trả và hoàn tiền
- Thống kê voucher
- Thống kê AI trên cùng Dashboard
- Biểu đồ phân bố trạng thái đơn
- Trạng thái “chưa triển khai” khi thiếu bảng

Report Center chưa có:

- Trang danh mục báo cáo riêng
- Báo cáo bán hàng tách tiền đơn và tiền đã thu
- Báo cáo đổi trả và hoàn tiền
- Báo cáo AI
- Báo cáo audit như một báo cáo trong Report Center
- CSV
- Lịch sử xuất file
- Phân trang trên trang `/admin/report` hiện tại
- In A4 tách khỏi layout Admin. Trang preview đang `@extends('layouts.admin.app')`, nên khi in vẫn có sidebar

Báo cáo khách hàng hiện xuất họ tên, email, điện thoại, địa chỉ, và lấy toàn bộ user không phân trang.

Báo cáo đơn xuất tên và số điện thoại khách.

---

## 6. Sai lệch tiềm ẩn

1. Dashboard và báo cáo dùng cùng doanh thu `orders.total` đơn hoàn thành, nhưng lợi nhuận gộp dùng hai công thức khác nhau.
2. Dashboard lọc ngày theo UTC. Báo cáo lọc theo `Asia/Saigon`.
3. Tiền đã thu hiện chỉ gồm payment `paid`. COD đã xác minh ở Phase 7.2C chưa có trên production.
4. Top sản phẩm trên Dashboard cộng `line_subtotal`, tức giá trước giảm. Doanh thu KPI lại dùng `orders.total`.
5. Nhãn Dashboard “Đơn đang giao” đang đếm trạng thái `packed`. Workflow hiện tại là `pending`, `confirmed`, `packed`, `completed`, `cancelled`. `packed` là đã đóng gói, chưa phải trạng thái vận chuyển.
6. Trạng thái giao hàng Phase 7.2A chưa có trên production.
7. Xuất Excel ghi chuỗi nguyên văn. Chưa có CSV nên chưa có lớp chống CSV injection, nhưng Excel cũng cần được rà khi làm Phase 4.
8. Preview in chưa phải trang in độc lập.

---

## 7. Rủi ro

### Database

- Không được migrate live để “cho báo cáo có số”
- PHPUnit mặc định sqlite `:memory:`. Feature test dùng `webshop_variant_checkout_e2e_test`
- Test báo cáo hiện có `ReportTest`, `ReportExportTest`, `AdminDashboardTest`, `Phase5ReportsAiTest`
- Một số test cũ tự xóa đơn trong `tearDown`. Phase sau phải giữ `TestDatabaseGuard`

### Bảo mật

- Export đã chặn Mod và User ở controller
- Preview cũng chỉ Admin
- Báo cáo khách hàng và đơn hàng đang chứa email, điện thoại, địa chỉ
- Chưa có file export lưu private storage, vì file được tải trực tiếp
- Nếu thêm lịch sử xuất, file phải nằm ngoài public và kiểm tra quyền khi tải

### Hiệu năng

- Dashboard nạp đơn theo kỳ vào bộ nhớ
- Báo cáo khách hàng lấy toàn bộ user
- Xuất Excel/PDF dựng toàn bộ definition trong bộ nhớ, chưa chunk

---

## 8. Dependency có thể dùng lại

Không cần cài package ở Phase 2 nếu giữ stack hiện tại:

- Laravel 12, PHP 8.2
- PhpSpreadsheet 5.10.0 cho Excel
- mPDF 8.2.6 cho PDF, đã hỗ trợ UTF-8
- Chart.js 1.0.1 đang có. Đủ cho biểu đồ đường hiện tại, nhưng API cũ. Nếu Phase 2 cần biểu đồ mới, phải quyết định giữ bản này hay thay bằng Chart.js mới hơn. Chưa cài.
- Queue mặc định `database`, cache `database`, disk local trỏ `storage/app/private`

Không nâng Laravel hoặc PHP.

---

## 9. Kiến trúc đề xuất

Giữ service hiện có, không viết lại từ đầu.

- `AdminDashboardService` tiếp tục phục vụ Dashboard, nhưng lấy chỉ số từ lớp báo cáo dùng chung
- `ReportService` tiếp tục là nơi định nghĩa báo cáo và dữ liệu xuất
- Tách dần query doanh thu, tiền thu, COGS, tồn kho thành các hàm dùng chung để Dashboard và Report Center không tự tính lại
- Thêm `ReportCenterController` cho `/admin/reports`
- Giữ `/admin/report` cho đến khi được duyệt chuyển hướng, để không làm gãy URL cũ
- `ExportController` và `ReportFileWriter` tiếp tục xuất Excel, PDF, preview
- CSV thêm sau, dùng cùng definition
- Blade không tự viết SQL

Quyền đề xuất, chưa đổi:

- Xem Dashboard và Report Center: giữ `order.manage` cho Admin và Mod, giống trang báo cáo hiện tại
- Xuất file: giữ chỉ Admin, trừ khi người dùng muốn mở cho Mod
- Audit: giữ `audit.view`, chỉ Admin
- User kho không vào Report Center

---

## 10. File dự kiến thay đổi ở các phase sau

Chưa sửa trong Phase 1.

- `laravel/app/Services/AdminDashboardService.php`
- `laravel/app/Services/ReportService.php`
- `laravel/app/Http/Controllers/Admin/HomeController.php`
- `laravel/app/Http/Controllers/Admin/ReportController.php`
- `laravel/app/Http/Controllers/Admin/ExportController.php`
- `laravel/app/Services/Export/ReportFileWriter.php`
- `laravel/app/Support/Admin/ReportPeriod.php`
- `laravel/app/Support/Admin/AdminPermission.php`
- `laravel/routes/web.php` — chỉ thêm route báo cáo, giữ nguyên thay đổi payment đang có
- `laravel/resources/views/admin/home/index.blade.php`
- `laravel/resources/views/admin/report/index.blade.php`
- `laravel/resources/views/admin/export/preview.blade.php`
- `laravel/resources/views/layouts/admin/sidebar.blade.php`
- `laravel/public/assets/admin/js/admin-dashboard.js`
- `laravel/public/assets/admin/css/admin-dashboard.css`
- Test dashboard, report, export

Không đụng checkout, payment routes, FIFO allocation, return, refund, shipment.

---

## 11. Kế hoạch Phase 2–7

**Phase 2 — Dashboard.** Thống nhất định nghĩa KPI với lớp báo cáo. Thêm bộ lọc, biểu đồ, trạng thái thiếu schema. Chưa làm Report Center đầy đủ.

**Phase 3 — Report Center.** `/admin/reports`, danh mục, trang chi tiết, bộ lọc, bảng, phân trang, tổng cộng, preview. Dùng `ReportService`.

**Phase 4 — Excel.** Mở rộng module xuất trên PhpSpreadsheet hiện có. Không cài Laravel Excel nếu bản hiện tại đủ.

**Phase 5 — PDF và in.** mPDF, A4, font tiếng Việt, trang in không kèm sidebar.

**Phase 6 — CSV.** UTF-8, chống CSV injection. Lịch sử xuất chỉ làm nếu cần lưu file. Nếu cần bảng mới, chỉ migration trên database test.

**Phase 7 — QA.** Đối chiếu Dashboard, Report Center và SQL độc lập. Kiểm tra RBAC, file, tiếng Việt, schema thiếu.

Mỗi phase dừng chờ duyệt.

---

## 12. Việc cần người dùng quyết định

1. Doanh thu báo cáo giữ `SUM(orders.total)` của đơn hoàn thành, hay đổi sang giá trị hàng sau phân bổ giảm giá.
2. Lợi nhuận gộp dùng công thức Dashboard hay công thức báo cáo FIFO hiện tại.
3. Dashboard có chuyển sang lịch `Asia/Saigon` giống trang báo cáo không.
4. `/admin/report` giữ nguyên, hay chuyển thành Report Center tại `/admin/reports`.
5. Mod được xuất Excel/PDF/CSV không. Hiện chỉ Admin được xuất.
6. Báo cáo khách hàng và đơn hàng có được hiện email, điện thoại, địa chỉ không.
7. Phase 2 giữ Chart.js 1.0.1 hay được phép thay thư viện biểu đồ.
8. Production chưa có bảng return, refund, COD verification, shipment, audit. Báo cáo các nhóm này sẽ hiện “Chưa triển khai trên production” cho đến khi có phê duyệt migrate riêng.

---

## 13. Xác nhận Phase 1

- Không sửa code ứng dụng
- Không cài package
- Không tạo migration
- Không chạy migration
- Không đổi database
- Không commit, không push
- Working tree payment và các phase 7.2 được giữ nguyên

Live sau audit vẫn 41 bảng, 102 đơn, 102 payment, tồn 332.

# Report Center Phase 4 — Excel Export

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** Phase 4 xong. Dừng chờ phê duyệt Phase 5 — PDF & Print.

Không migrate production. Không commit. Không push. Không deploy. Chưa làm PDF hoặc CSV.

---

## 1. Thư viện và phiên bản

Tái sử dụng package đã có. Không cài thêm package.

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.2.30 |
| Laravel | 12.70.0 |
| `phpoffice/phpspreadsheet` | 5.10.0 |
| PhpSpreadsheet yêu cầu PHP | `^8.2` |
| Writer | `PhpOffice\PhpSpreadsheet\Writer\Xlsx` |

`composer.json` đã khai báo `phpoffice/phpspreadsheet: 5.10.0`. `composer.lock` giữ reference `eb18727acf6b1f4cc67145a52ab04f9fd4c28d53`. Không cài Laravel Excel.

Export cũ `/admin/export/excel/{module}` vẫn giữ cho Admin. Phase 4 không dùng writer cũ vì file cũ chưa có freeze header, auto filter và định dạng VND theo chuẩn Report Center. Export khách hàng/đơn hàng cũ vẫn theo definition cũ. Report Center Excel mới không xuất email, điện thoại, địa chỉ.

---

## 2. File đã tạo và sửa

Tạo mới:

- `laravel/app/Services/Export/ReportCenterExcelWriter.php`
- `laravel/tests/Feature/Admin/ReportCenterExcelPhase4Test.php`
- `docs/reports/WEBSHOP_REPORT_CENTER_PHASE_4_EXCEL_EXPORT_REPORT.md`

Chỉnh sửa:

- `laravel/app/Services/Reporting/ReportCenterService.php` — thêm `export()`, chunk 200, giới hạn 5000 dòng
- `laravel/app/Http/Controllers/Admin/ReportCenterController.php` — endpoint Excel, chỉ Admin
- `laravel/routes/web.php` — `GET /admin/reports/{report}/excel`
- `laravel/resources/views/admin/reports/show.blade.php` — nút Xuất Excel cho Admin

Payment routes không đổi trong Phase 4. Working tree payment vẫn giữ nguyên.

---

## 3. Báo cáo hỗ trợ export

Chỉ 8 báo cáo đang hoạt động:

1. Sales Report
2. Order Report
3. Product Performance Report
4. Inventory Report
5. FIFO & Cost Report
6. Customer Report
7. Voucher Report
8. AI Usage Report

Không xuất:

- Return Report
- Refund Report
- COD Verification Report
- Shipment Report
- Admin Activity Report

Các slug này trả 404 trên endpoint Excel. Màn hình vẫn hiện “Chưa triển khai trên production” khi schema live chưa có. Không xuất số 0 giả.

Mỗi file một sheet, tên trùng tên báo cáo trên màn hình. Không tạo sheet phụ.

---

## 4. Nội dung file Excel

Mỗi file có:

- Tên webshop (`qD Design`)
- Tên báo cáo
- Thời gian xuất theo `Asia/Ho_Chi_Minh`
- Khoảng thời gian và điều kiện lọc đang áp dụng
- KPI cùng công thức với màn hình
- Tiêu đề cột tiếng Việt
- Header nền xanh, chữ trắng, in đậm
- Định dạng VND `#,##0" ₫"`
- Ngày `d/m/Y`, thời gian `d/m/Y H:i`
- Số lượng `#,##0`
- Freeze header
- Auto filter
- Độ rộng cột
- Tạm tính các cột số liệu phù hợp
- Tổng cộng theo bộ lọc
- Ghi chú nghiệp vụ

Khách hàng chỉ hiện `KH #<id>` hoặc “Khách vãng lai”.

---

## 5. Công thức và bộ lọc

Excel đọc cùng `ReportCenterService` với màn hình. Bộ lọc ngày, tìm kiếm, trạng thái và sắp xếp được giữ nguyên. Phân trang màn hình không cắt dữ liệu xuất: file lấy toàn bộ dòng khớp bộ lọc, tối đa 5000 dòng, mỗi lần đọc 200 dòng.

| Chỉ số | Công thức |
|---|---|
| Doanh thu | `SUM(orders.total)` đơn `completed` |
| Tiền đã thu | `SUM(payments.received_amount)` khi `payments.status = paid` |
| COD chưa xác minh | Đơn hoàn thành chưa có payment `paid`, giá trị lấy `orders.total` |
| Doanh thu hàng | `SUM(order_items.line_subtotal)` đơn hoàn thành |
| Giá vốn | FIFO allocation qua `FifoProfitService` |
| Lợi nhuận gộp | Doanh thu hàng − giá vốn FIFO |
| Thiếu FIFO | `gross_profit = null`, hiện “Chưa đầy đủ” |
| Chi phí AI | Không tính. Bảng giá `config('ai.usage_pricing')` đang trống |

Timezone: `Asia/Ho_Chi_Minh`. Đầu ngày `00:00:00`, cuối ngày `23:59:59`, rồi đổi sang UTC để khớp `created_at`.

Ngày lọc sai trả 422. Client gửi `_export=1&per_page=200` không nới phân trang màn hình.

---

## 6. Bảo mật

| Vai trò | Kết quả |
|---|---|
| Khách | `/admin/reports/sales/excel` chuyển về `/admin/login` |
| User kho | Bị middleware `order.manage` chuyển về `/admin`, không nhận file |
| Mod | Xem Sales Report được, gọi Excel bị 403, không thấy nút Xuất Excel |
| Admin | Xuất được 8 báo cáo đang hoạt động |

Quyền kiểm tra ở backend. Filter và ID đi qua cùng bộ validate của Report Center. File tạm ghi tại `storage/app/private/report-exports`, xóa ngay sau khi đọc bytes. Thư mục này không nằm trong `public`. Request `/storage/app/private/report-exports/secret.xlsx` trả 403. Response Excel có `Cache-Control: private` và `X-Content-Type-Options: nosniff`.

---

## 7. Kiểm thử file Excel thực tế

PHPUnit mở file bằng PhpSpreadsheet:

- Admin xuất Sales Excel thành công
- KPI doanh thu, tiền đã thu, COD chưa xác minh khớp màn hình cùng bộ lọc
- FIFO thiếu allocation hiện “Chưa đầy đủ”
- Customer Excel không chứa email, điện thoại, tên người mua thử
- 8 báo cáo đều tạo được workbook
- AI Usage không bịa chi phí
- File bắt đầu bằng chữ ký ZIP `PK`
- Có freeze pane và auto filter
- Ngày lọc hiện `d/m/Y`

Mở bằng Microsoft Excel trên máy local:

- File Sales Report mở được
- Sheet `Sales Report`
- A1 `qD Design`
- A2 `Sales Report`
- A3 thời gian xuất `20/12/2026 19:27 (Asia/Ho_Chi_Minh)`
- Freeze panes bật
- AutoFilter bật
- File có dữ liệu: 1 dòng, có `₫`, có ngày Việt Nam, không lộ email/điện thoại

LibreOffice không có trên máy này. Excel đã mở được file.

HTTP local: khách vào `/admin/reports/sales/excel`, `/admin/reports` và `/admin/report` đều 302 về `/admin/login`.

Không có công cụ trình duyệt trong phiên này, nên chưa click nút Xuất Excel trên giao diện đã đăng nhập. Nút và quyền được kiểm bằng PHPUnit.

---

## 8. Dữ liệu lớn và Queue

- Mỗi truy vấn xuất dùng `LIMIT 200`
- Tối đa 5000 dòng
- Test chèn 210 đơn trên database test, xuất hơn 200 dòng, xác nhận đọc theo chunk
- Query log của lần xuất đó dưới 80 câu
- File tạm bị xóa sau khi xuất

Queue: `.env.example` dùng `file`, mặc định config là `database`. Live `webshop` không có bảng `jobs`. Không có worker export riêng. Với 102 đơn live và giới hạn 5000 dòng, xuất đồng bộ là đủ. Phase 4 không thêm job Queue.

---

## 9. PHPUnit

Trước PHPUnit: database test là `webshop_variant_checkout_e2e_test`. Live `.env` vẫn là `webshop`. `TestDatabaseGuard` không bị tắt.

| Bộ test | Kết quả |
|---|---|
| `ReportCenterExcelPhase4Test` | 6 tests, 87 assertions, pass |
| `ReportCenterPhase3Test` | 9 tests, 77 assertions, pass |
| `ReportExportTest` | 5 tests, 53 assertions, pass |
| Toàn bộ PHPUnit | **532 tests, 4098 assertions, 0 failed** |

Phase 3 kết thúc với 526 tests, 4011 assertions. Phase 4 thêm 6 tests.

---

## 10. Database production trước / sau

Chỉ đọc `webshop`. Không ghi.

| Chỉ số | Trước Phase 4 | Sau Phase 4 |
|---|---|---|
| Bảng | 41 | 41 |
| Đơn | 102 | 102 |
| Payment | 102 | 102 |
| Tồn | 332 | 332 |
| User | 29 | 29 |
| Sản phẩm | 14 | 14 |
| Đơn hoàn thành | 73 | 73 |
| Doanh thu hoàn thành | 54.626.000 | 54.626.000 |
| Tiền đã thu paid | 19.866.000 | 19.866.000 |
| Đơn hoàn thành chưa paid | 43 | 43 |
| Bảng return / refund / COD verify / shipment / audit | Không có | Không có |
| `ai_usage_logs` | Có | Có |
| Bảng `jobs` | Không có | Không có |

Không chạy migration trên production.

---

## 11. Giới hạn còn lại

- Chưa làm PDF và Print
- Chưa làm CSV
- Chưa có lịch sử file đã xuất
- Chưa có quyền xem email / điện thoại / địa chỉ
- Xuất tối đa 5000 dòng; vượt hạn mức thì file ghi chú tổng dòng theo bộ lọc
- Mỗi trang chunk vẫn tính lại KPI của báo cáo; với dữ liệu live hiện tại việc này còn nhỏ
- Năm báo cáo sau bán và audit chưa xuất vì production chưa có schema
- Export cũ `/admin/export/excel/{module}` vẫn giữ definition cũ, gồm thông tin liên hệ ở một số module
- Chưa click giao diện đã đăng nhập vì không có công cụ trình duyệt

---

## 12. Xác nhận

- Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`
- Không migrate live `webshop`
- Không tắt `TestDatabaseGuard`
- Không sửa `.env`
- Không commit, không push, không deploy
- Không bắt đầu Phase 5
- Không làm PDF hoặc CSV

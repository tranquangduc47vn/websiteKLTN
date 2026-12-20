# Report Center Phase 5 — PDF & Print

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** Phase 5 xong. Dừng chờ phê duyệt Phase 6 — CSV & Export History.

Không migrate production. Không commit. Không push. Không deploy. Chưa làm CSV.

---

## 1. Thư viện và phiên bản

Tái sử dụng package đã có. Không cài thêm package. Không nâng cấp dependency.

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.2.30 |
| Laravel | 12.70.0 |
| `mpdf/mpdf` | 8.2.6 |
| mPDF yêu cầu PHP | `^5.6 \|\| ^7.0 \|\| ~8.0` đến `~8.5` |
| Font PDF | DejaVu Sans trong `vendor/mpdf/mpdf/ttfonts` |
| Logo | `public/upload/logo.png` |

`composer.json` đã khai báo `mpdf/mpdf: 8.2.6`. `composer.lock` giữ reference `dd30e3b01061cf8dfe65e7041ab4cc46d8ebdd44`.

PDF cũ `/admin/export/pdf/{module}` vẫn giữ. Phase 5 thêm luồng Report Center riêng, dùng cùng data layer với màn hình và Excel.

---

## 2. File tạo mới và chỉnh sửa

Tạo mới:

- `laravel/app/Services/Export/ReportCenterPdfWriter.php`
- `laravel/resources/views/admin/reports/preview.blade.php`
- `laravel/public/assets/admin/css/admin-report-print.css`
- `assets/admin/css/admin-report-print.css`
- `laravel/tests/Feature/Admin/ReportCenterPdfPhase5Test.php`
- `docs/reports/WEBSHOP_REPORT_CENTER_PHASE_5_PDF_PRINT_REPORT.md`

Chỉnh sửa:

- `laravel/app/Services/Reporting/ReportCenterService.php` — thêm người lập, logo, hướng giấy vào definition xuất
- `laravel/app/Http/Controllers/Admin/ReportCenterController.php` — preview và PDF, chỉ Admin
- `laravel/routes/web.php` — `/admin/reports/{report}/preview` và `/pdf`
- `laravel/resources/views/admin/reports/show.blade.php` — nút Preview, Print, Download PDF

Payment routes không đổi trong Phase 5.

---

## 3. Tám báo cáo được hỗ trợ

1. Sales Report — A4 portrait
2. Order Report — A4 landscape
3. Product Performance Report — A4 portrait
4. Inventory Report — A4 landscape
5. FIFO & Cost Report — A4 landscape
6. Customer Report — A4 portrait
7. Voucher Report — A4 landscape
8. AI Usage Report — A4 landscape

Admin có thể đổi Portrait/Landscape trên trang Preview.

Không xuất Return, Refund, COD Verification, Shipment, Admin Activity. Các slug này trả 404.

---

## 4. Font tiếng Việt

mPDF dùng `default_font = dejavusans`. DejaVu Sans có sẵn trong package, hỗ trợ dấu tiếng Việt. Preview trình duyệt dùng Segoe UI / Arial.

Ngày trên PDF và Preview: `d/m/Y` và `d/m/Y H:i`, timezone `Asia/Ho_Chi_Minh`.

Tiền: `88.000 ₫`.

Logo gốc 1603×1941 được thu nhỏ bằng GD vào `storage/app/mpdf/logo-report.png` trước khi nhúng PDF. File thu nhỏ không nằm trong public.

---

## 5. Bảng nhiều trang

- Header/footer mPDF lặp lại mỗi trang
- Footer: tên shop, tên báo cáo, `Trang x/y`
- `thead { display: table-header-group }` để lặp tiêu đề cột
- `page-break-inside: avoid` trên từng dòng
- Lề đủ để footer không đè dữ liệu
- `@page` chỉ dùng cho Preview/Print trên trình duyệt. Đưa `@page` vào HTML của mPDF từng làm vỡ phân trang, nên PDF không dùng rule này

Đã tạo PDF Inventory 40 dòng: 3 trang. Trang 2 lặp header cột và tiếp tục dữ liệu.

---

## 6. Print Preview và in trực tiếp

Trang Preview độc lập, không dùng sidebar/navbar Admin.

Có nút:

- Quay lại báo cáo
- Portrait
- Landscape
- Print
- Download PDF

Nút Print trên trang báo cáo mở Preview với `print=1` và gọi `window.print()`.

CSS `@media print` ẩn thanh công cụ `.no-print`. `@page` chọn khổ A4 portrait hoặc landscape.

---

## 7. Công thức

PDF và Preview đọc cùng `ReportCenterService::export()` với Excel.

| Chỉ số | Công thức |
|---|---|
| Doanh thu | `SUM(orders.total)` đơn `completed` |
| Tiền đã thu | payment `paid` |
| COD chưa xác minh | đơn hoàn thành chưa `paid` |
| Lợi nhuận gộp | `FifoProfitService` |
| Thiếu FIFO | hiện “Chưa đầy đủ” |
| Khách hàng | `KH #<id>` |
| Chi phí AI | không tự tính |

---

## 8. Kết quả kiểm tra PDF thực tế

Đã tạo PDF thật trên database test, render bằng Windows.Data.Pdf, rồi xem ảnh trang.

**Sales Report** — A4 portrait, 1 trang:

- Logo nhỏ, tên shop, tên báo cáo
- Ngày lập `20/12/2026 19:36 (Asia/Ho_Chi_Minh)`
- Người lập Admin Phase 5
- Khoảng ngày `20/12/2026`
- Doanh thu `88.000 ₫`, tiền đã thu `0 ₫`, COD chưa xác minh `88.000 ₫`
- Lợi nhuận gộp `Chưa đầy đủ`
- Tổng doanh thu `88.000 ₫`
- Footer `Trang 1/1`
- Không có email/điện thoại

**Inventory Report** — A4 landscape, 1 trang:

- Đủ 6 cột: SKU, Sản phẩm, Tồn, Tối thiểu, Giá trị FIFO, Trạng thái
- Tổng tồn khớp dòng xuất
- Footer không đè bảng

**FIFO & Cost Report** — A4 landscape, 1 trang:

- Lợi nhuận gộp `Chưa đầy đủ`
- Dòng thiếu allocation = 1
- Đủ cột giá vốn và giá trị FIFO còn lại

**Inventory nhiều trang** — 40 dòng, 3 trang:

- Trang 1 có header, KPI, tiêu đề cột
- Trang 2 lặp tiêu đề cột `SKU / Sản phẩm / Tồn / ...`
- Footer `Trang 2/3`

Font DejaVu có trong file PDF. Tiếng Việt có dấu trên ảnh render.

---

## 9. Print Preview

PHPUnit mở Preview Sales:

- Có Sales Report, qD Design, KPI, VND
- Có nút Print, Download PDF, Portrait, Landscape
- Có class `no-print`
- Không có `admin-sidebar`
- `print=1` gọi `window.print()`
- File CSS có `@media print` và `table-header-group`

HTTP local: CSS `/assets/admin/css/admin-report-print.css` trả 200. Khách vào preview/PDF bị chuyển về `/admin/login`.

Không có công cụ trình duyệt trong phiên này, nên chưa bấm Print trên Chrome đã đăng nhập. Hành vi Preview được kiểm bằng PHPUnit và CSS.

---

## 10. RBAC

| Vai trò | Kết quả |
|---|---|
| Khách | Preview và PDF chuyển về `/admin/login` |
| User kho | Middleware `order.manage` chặn, không nhận PDF |
| Mod | Xem báo cáo được, gọi Preview/PDF bị 403, không thấy nút |
| Admin | Preview, Print, Download PDF được |

Slug lạ và báo cáo chưa triển khai trả 404. Ngày lọc sai trả 422. `orientation=../../.env` bị bỏ qua, về portrait mặc định.

PDF stream trực tiếp, không lưu file PDF trong public. Request `/storage/app/mpdf/secret.pdf` trả 403.

---

## 11. PHPUnit

Trước PHPUnit: database test là `webshop_variant_checkout_e2e_test`. Live `.env` vẫn là `webshop`.

| Bộ test | Kết quả |
|---|---|
| `ReportCenterPdfPhase5Test` | 5 tests, 113 assertions, pass |
| `ReportCenterExcelPhase4Test` | 6 tests, 87 assertions, pass |
| Toàn bộ PHPUnit | **537 tests, 4211 assertions, 0 failed** |

Phase 4 kết thúc với 532 tests, 4098 assertions. Phase 5 thêm 5 tests.

---

## 12. Database production trước / sau

Chỉ đọc `webshop`. Không ghi.

| Chỉ số | Trước Phase 5 | Sau Phase 5 |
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

Không chạy migration trên production.

---

## 13. Giới hạn còn lại

- Chưa làm CSV
- Chưa làm Export History
- Logo PDF là bản thu nhỏ trong storage nội bộ
- Nhãn KPI trên Sales portrait có thể xuống dòng khi đủ 6 ô
- In trực tiếp phụ thuộc hộp thoại in của trình duyệt
- Chưa click Preview/Print trên giao diện đã đăng nhập vì không có công cụ trình duyệt
- PDF cũ `/admin/export/pdf/{module}` vẫn giữ definition cũ
- Năm báo cáo sau bán và audit chưa xuất vì production chưa có schema

---

## 14. Xác nhận

- Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`
- Không migrate live `webshop`
- Không tắt `TestDatabaseGuard`
- Không sửa `.env`
- Không commit, không push, không deploy
- Không bắt đầu Phase 6
- Không làm CSV

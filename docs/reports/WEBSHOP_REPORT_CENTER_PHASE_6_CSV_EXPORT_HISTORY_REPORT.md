# Report Center Phase 6 — CSV Export & Export History

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** PASS WITH WARNINGS. Dừng chờ phê duyệt Phase 7.

Không commit. Không push. Không merge. Không deploy. Không migrate production. Chưa làm Phase 7.

---

## 1. Tổng quan Phase 6

Đã triển khai:

- CSV cho 8 báo cáo đang hoạt động
- Export History cho Admin
- Ghi nhận xuất CSV, Excel và PDF
- CSV Injection protection
- RBAC và privacy giữ nguyên

CSV, Excel và PDF dùng chung `ReportCenterService::export()`.

Cảnh báo:

- Bảng `report_export_histories` đã tạo trên database test `webshop_variant_checkout_e2e_test`
- Production `webshop` chưa có bảng này vì Phase 6 không migrate live
- Trên live, trang Export History hiện **Chưa triển khai trên production**
- Xuất file trên live vẫn chạy; lịch sử chỉ được ghi khi bảng tồn tại
- Không có công cụ trình duyệt trong phiên này

---

## 2. File tạo mới và chỉnh sửa

Tạo mới:

- `laravel/app/Services/Export/ReportCenterCsvWriter.php`
- `laravel/app/Services/Export/ReportExportHistoryService.php`
- `laravel/app/Models/ReportExportHistory.php`
- `laravel/database/migrations/2026_12_20_240000_create_report_export_histories_table.php`
- `laravel/resources/views/admin/reports/exports.blade.php`
- `laravel/tests/Feature/Admin/ReportCenterCsvPhase6Test.php`
- `docs/reports/WEBSHOP_REPORT_CENTER_PHASE_6_CSV_EXPORT_HISTORY_REPORT.md`

Chỉnh sửa:

- `laravel/app/Http/Controllers/Admin/ReportCenterController.php`
- `laravel/routes/web.php`
- `laravel/resources/views/admin/reports/index.blade.php`
- `laravel/resources/views/admin/reports/show.blade.php`
- `laravel/public/assets/admin/css/admin-reports.css`
- `assets/admin/css/admin-reports.css`

Payment routes, FIFO, order workflow, tồn kho và giá vốn không đổi trong Phase 6.

---

## 3. Route mới

Giữ convention `/admin/reports/...`.

| Method | URL | Quyền |
|---|---|---|
| GET | `/admin/reports/{report}/csv` | Chỉ Admin |
| GET | `/admin/reports/exports` | Chỉ Admin |

`/admin/reports/exports` đứng trước `/admin/reports/{report}` để không bị hiểu thành slug báo cáo.

Excel, Preview, PDF giữ nguyên URL Phase 4–5. Xuất Excel/PDF nay cũng ghi lịch sử.

---

## 4. Thiết kế Export History

Bảng `report_export_histories`:

- `id`
- `admin_id`
- `admin_name`
- `report_key`
- `report_title`
- `format` (`csv`, `excel`, `pdf`)
- `filters_snapshot`
- `status` (`success`, `failed`)
- `row_count`
- `filename`
- `error_summary`
- `created_at`

Không lưu nội dung CSV, Excel hoặc PDF. Không lưu file lâu dài. Không có URL tải lại. History chỉ là nhật ký.

Giao diện `/admin/reports/exports`:

- Lọc theo báo cáo, định dạng, khoảng ngày
- Phân trang 20 dòng
- Mới nhất trước
- Hiện trạng thái Thành công / Thất bại
- Hiện bộ lọc đã dùng

Filters snapshot chỉ giữ `type`, `date_from`, `date_to`, `q`, `status`, `sort`, `dir`, `orientation`. Tham số lạ như `table=orders` bị bỏ.

Thời điểm lưu UTC, hiển thị `Asia/Ho_Chi_Minh`.

---

## 5. CSV Injection

File CSV:

- UTF-8 BOM
- Phân cách `;` để Excel tiếng Việt mở đúng cột
- `fputcsv` xử lý dấu phẩy, nháy kép, xuống dòng
- Tiền và số lượng xuất dạng số, ví dụ `88000`
- Ngày `d/m/Y`

Trường văn bản bắt đầu bằng `=`, `+`, `-`, `@`, tab hoặc CR được thêm tiền tố `'`.

Cột số hợp lệ không bị đổi thành chữ.

Không dùng `htmlspecialchars()` để bảo vệ CSV.

Test đã xuất sản phẩm `=CMD|"inject"` và SKU `+P6SKU`, file chứa `'=CMD` và `'+P6SKU`.

---

## 6. RBAC và privacy

| Vai trò | CSV | Export History |
|---|---|---|
| Khách | Chuyển `/admin/login` | Chuyển `/admin/login` |
| User kho | Bị chặn | Bị chặn |
| Mod | 403 | 403 |
| Admin | Được xuất | Được xem |

Backend kiểm tra `ROLE_ADMIN`. Không chỉ ẩn nút.

Khách hàng chỉ hiện `KH #<id>`. CSV Sales không chứa email `p6@example.test` hay điện thoại `0900555999`.

Không có route tải file lịch sử. `/admin/reports/exports/{id}` và `/download/1` trả 404.

Thông báo lỗi lịch sử chỉ là câu an toàn: `Bộ lọc hoặc báo cáo không hợp lệ.` Không đưa SQL ra giao diện.

---

## 7. Kết quả test từng báo cáo

PHPUnit `ReportCenterCsvPhase6Test`: 5 tests, 106 assertions, pass.

| Báo cáo | CSV | BOM | Lịch sử |
|---|---|---|---|
| Sales | Khớp KPI màn hình, tổng doanh thu, COD chưa xác minh | Có | Ghi success |
| Order | Xuất được | Có | Ghi success |
| Product Performance | Xuất được | Có | Ghi success |
| Inventory | Xuất được, chặn injection | Có | Ghi success |
| FIFO & Cost | Xuất được | Có | Ghi success |
| Customer | Không lộ email/điện thoại | Có | Ghi success |
| Voucher | Xuất được | Có | Ghi success |
| AI Usage | Không bịa chi phí | Có | Ghi success |

File CSV Sales thật trên database test:

- BOM UTF-8
- `Doanh thu đơn hoàn thành;88000`
- `Tiền đã thu;0`
- `COD chưa xác minh;88000`
- Ngày `20/12/2026`
- Thời gian xuất `20/12/2026 19:40 (Asia/Ho_Chi_Minh)`
- Không có email mẫu

Lọc sai `date_from=2026-13-40` trả 422 và ghi history `failed`.

Excel và PDF Sales cũng ghi history `success`.

---

## 8. PHPUnit tổng thể

Trước PHPUnit: kết nối test là `webshop_variant_checkout_e2e_test`. Live `.env` vẫn là `webshop`.

| Bộ test | Kết quả |
|---|---|
| `ReportCenterCsvPhase6Test` | 5 tests, 106 assertions, pass |
| `ReportCenterExcelPhase4Test` | 6 tests, pass |
| `ReportCenterPdfPhase5Test` | 5 tests, pass |
| `ReportCenterPhase3Test` | 9 tests, pass |
| Toàn bộ PHPUnit | **542 tests, 4317 assertions, 0 failed** |

Phase 5 kết thúc với 537 tests, 4211 assertions. Phase 6 thêm 5 tests.

---

## 9. Đối chiếu màn hình, Excel, PDF và CSV

Cùng `ReportCenterService::export()` và cùng bộ lọc.

Sales CSV lấy KPI từ cùng service với màn hình. Test so `revenue` và `unverified_cod` của màn hình với nội dung CSV.

Excel Phase 4 và PDF Phase 5 vẫn pass sau khi thêm CSV và history.

Công thức giữ nguyên:

- Doanh thu = `SUM(orders.total)` đơn `completed`
- Tiền đã thu = payment `paid`
- COD chưa xác minh tách riêng
- Lợi nhuận gộp = `FifoProfitService`
- Thiếu FIFO = `Chưa đầy đủ`
- AI không tự tính chi phí

---

## 10. Database before / after

### Production `webshop` — chỉ đọc

| Chỉ số | Trước | Sau |
|---|---|---|
| Bảng | 41 | 41 |
| `report_export_histories` | Không có | Không có |
| Đơn | 102 | 102 |
| Payment | 102 | 102 |
| Tồn | 332 | 332 |
| User | 29 | 29 |
| Sản phẩm | 14 | 14 |
| Đơn hoàn thành | 73 | 73 |
| Doanh thu hoàn thành | 54.626.000 | 54.626.000 |
| Tiền đã thu paid | 19.866.000 | 19.866.000 |
| Đơn hoàn thành chưa paid | 43 | 43 |

### Test `webshop_variant_checkout_e2e_test`

| Chỉ số | Trước | Sau |
|---|---|---|
| Bảng | 56 | 57 |
| `report_export_histories` | Không có | Có |

Trước khi migrate test đã xác nhận connected database là `webshop_variant_checkout_e2e_test`, không phải `webshop`.

---

## 11. Migration

Có tạo file:

`laravel/database/migrations/2026_12_20_240000_create_report_export_histories_table.php`

Đã chạy migration này trên database test đã xác minh.

Không chạy trên production.

Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`.

---

## 12. Git status trước / sau

Trước Phase 6:

- Nhánh `cursor/phase-6-graduation-docs-517f`
- Working tree đã bẩn: payment route removal, Phase 7.2, Report Center Phase 2–5

Sau Phase 6:

- Vẫn cùng nhánh
- Thay đổi cũ được giữ nguyên
- Thêm file CSV, history, migration, test, report
- Không commit, không push

---

## 13. Cảnh báo và việc chưa hoàn thành

- Production chưa có bảng lịch sử. Cần phê duyệt riêng nếu muốn migrate live.
- Export History trên live hiện “Chưa triển khai trên production”.
- Không lưu file để tải lại.
- CSV dùng dấu `;`. Excel máy cấu hình dấu `,` có thể cần mở bằng Data → From Text.
- Chưa click giao diện đã đăng nhập vì không có công cụ trình duyệt.
- Chưa làm Phase 7.

---

## 14. Xác nhận

- CSV đủ 8 báo cáo trên môi trường test
- Export History hoạt động trên database test
- RBAC và privacy đạt
- CSV Injection đã xử lý
- PHPUnit không có test thất bại
- Production không đổi ngoài dự kiến
- Kết luận: **PASS WITH WARNINGS** vì live chưa có bảng lịch sử

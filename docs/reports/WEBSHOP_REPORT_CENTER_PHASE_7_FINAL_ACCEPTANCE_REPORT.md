# Report Center Phase 7 — Final QA, Data Reconciliation & Acceptance

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** PASS WITH WARNINGS. Dừng chờ phê duyệt riêng.

Không commit. Không push. Không merge. Không deploy. Không migrate production. Không phát triển module mới.

---

## 1. Executive Summary

Phase 7 đã đối soát Report Center với Dashboard và database production, rồi đọc nội dung Excel, PDF và CSV của 8 báo cáo.

Số liệu production tại thời điểm kiểm thử khớp mốc đã xác nhận:

- 41 bảng
- 102 đơn
- 73 đơn completed
- Doanh thu completed 54.626.000đ
- Tiền đã thu paid 19.866.000đ

Dashboard, Sales Report và FIFO Report cùng kỳ `05/07/2026 – 20/12/2026` cho cùng doanh thu, tiền đã thu, COD chưa xác minh và lợi nhuận gộp.

Không phát hiện lỗi Report Center cần sửa. PHPUnit: 542 tests, 4317 assertions, 0 failed, 0 skipped.

---

## 2. Phạm vi đã kiểm thử

Đã đọc báo cáo Phase 1–6 và kiểm tra:

- Route `/admin/reports`, export, preview, PDF, CSV, Export History
- `ReportCenterController`, `ReportCenterService`, writers, `ReportCatalog`, RBAC
- Migration `report_export_histories`
- Schema live chỉ đọc và schema test

Đã kiểm thử:

- Đối soát số liệu
- Đối soát 4 định dạng
- RBAC và bảo mật
- Export History
- Module chưa triển khai
- Bộ lọc, phân trang, tìm kiếm, sắp xếp
- Dữ liệu lớn trên database test
- Regression PHPUnit

Không có công cụ trình duyệt trong phiên này. Kiểm thử giao diện đã đăng nhập dùng HTTP kernel Laravel với tài khoản live hiện có, cộng PHPUnit.

---

## 3. Data Reconciliation

Kỳ đối soát: `date_from=2026-07-05`, `date_to=2026-12-20`, timezone `Asia/Ho_Chi_Minh`. Đơn live nằm trong `2026-07-05 09:04:00` đến `2026-12-20 07:16:13` UTC.

| Chỉ tiêu | SQL live | Dashboard | Sales Report |
|---|---|---|---|
| Đơn completed | 73 | — | 73 |
| Doanh thu completed | 54.626.000 | 54.626.000 | 54.626.000 |
| Tiền đã thu paid | 19.866.000 | 19.866.000 | 19.866.000 |
| COD chưa xác minh | 34.760.000 | 34.760.000 | 34.760.000 |
| Lợi nhuận gộp FIFO | 12.915.000 | 12.915.000 | 12.915.000 |

FIFO live đầy đủ: `missing_allocations = 0`, COGS 41.711.000, merchandise 54.626.000.

Các báo cáo khác cùng kỳ:

| Báo cáo | Kết quả đối soát |
|---|---|
| Order Report | 102 đơn, tổng giá trị mọi trạng thái 71.789.000 |
| Product Performance | 8 sản phẩm, 172 số lượng bán, doanh thu dòng 54.626.000 |
| Inventory | 95 biến thể, tồn 332 |
| FIFO & Cost | merchandise 54.626.000, COGS 41.711.000, gross profit 12.915.000, giá trị tồn FIFO 76.320.000 |
| Customer | 24 khách, spent 54.626.000, chỉ mã KH |
| Voucher | 0 mã. Bảng `vouchers` có trên production, dữ liệu thật đang trống |
| AI Usage | 16 lượt, 2 thành công, 14 thất bại, 5344 token. Không có cột chi phí |

Công thức giữ nguyên:

- Revenue = `SUM(orders.total)` đơn completed
- Collected = payment `paid`
- COD chưa xác minh tách riêng
- Gross profit = `FifoProfitService`
- Không tính net profit
- AI không bịa chi phí vì `usage_pricing` trống

Dashboard mặc định 30 ngày, Report Center mặc định tháng hiện tại. Đối soát dùng cùng khoảng ngày tùy chọn, không so hai mặc định khác nhau.

---

## 4. Cross-format Reconciliation

Cùng bộ lọc `2026-07-05` đến `2026-12-20`. Mỗi báo cáo lấy màn hình, rồi xuất Excel, PDF, CSV từ cùng `ReportCenterService::export()`.

| Báo cáo | Dòng màn hình | Dòng xuất | CSV BOM | PDF trang | Excel/PDF/CSV KPI |
|---|---|---|---|---|---|
| Sales | 57 | 57 | Có | 2 | Khớp |
| Orders | 102 | 102 | Có | 5 | Khớp |
| Products | 8 | 8 | Có | 1 | Khớp |
| Inventory | 95 | 95 | Có | 5 | Khớp |
| FIFO | 95 | 95 | Có | 5 | Khớp |
| Customers | 24 | 24 | Có | 1 | Khớp |
| Vouchers | 0 | 0 | Có | 1 | Khớp |
| AI Usage | 8 | 8 | Có | 1 | Khớp |

Đã đọc nội dung thật:

- CSV có BOM UTF-8, dấu `;`, tiếng Việt, số tiền dạng số, ngày Việt Nam
- Excel mở bằng PhpSpreadsheet, KPI dạng số tính được
- PDF HTML có tiếng Việt, `54.626.000 ₫`, `Asia/Ho_Chi_Minh`
- PDF nhiều trang: Orders 5, Inventory 5, FIFO 5
- CSS PDF lặp `thead` bằng `table-header-group`
- Tổng và tạm tính có trong CSV

Không thấy thiếu hoặc trùng dòng so với tổng phân trang màn hình.

---

## 5. RBAC & Security Audit

Kiểm tra trên live bằng HTTP kernel và trên test bằng PHPUnit.

| Vai trò | Dashboard | 8 báo cáo | Export | Export History |
|---|---|---|---|---|
| Admin | 200 | 200, có nút xuất | CSV/Excel/PDF/Preview 200 | 200, live hiện chưa triển khai |
| Mod | được vào khu staff | Sales 200, không nút CSV | 403 | 403 |
| User kho | — | `/admin/reports` chuyển `/admin` | chuyển `/admin` | chuyển `/admin` |
| Khách | — | chuyển `/admin/login` | chuyển `/admin/login` | chuyển `/admin/login` |

Mod không mở Voucher Report: chuyển về `/admin/reports`.

Bảo mật đã kiểm:

- Sort `id;DROP TABLE orders` không đổi 102 đơn live
- Tham số `table=users&column=email` bị bỏ qua
- CSV Injection: `=`, `+`, `@` được thêm `'`
- Sales/CSV/PDF/Excel không chứa email hoặc điện thoại khách live
- AI report không lộ API key, không bịa chi phí
- `/storage/app/private/report-exports/secret.xlsx` trả 403
- History không có route tải file theo ID
- Report Center dùng GET, không có mass assignment form

Khách trên `https://webshop.comm` cũng chuyển `/admin/login` cho reports, CSV, PDF và exports.

---

## 6. Export History status

| Môi trường | Bảng | Hành vi |
|---|---|---|
| Test `webshop_variant_checkout_e2e_test` | Có | Ghi Admin ID, report key, format, filters, status, thời điểm |
| Live `webshop` | Chưa có | Trang hiện **Chưa triển khai trên production** |

CSV live của Admin vẫn trả 200 `text/csv`.

Đây đúng trạng thái Phase 6 đã duyệt. Không đánh dấu là lỗi production.

PHPUnit Phase 6: 5 tests, 106 assertions, pass. History không lưu email khách, không có IDOR download.

---

## 7. Production Readiness

Live không có các bảng:

- `order_return_requests`
- `order_refunds`
- `order_cod_verifications`
- `order_shipments`
- `admin_audit_logs`

Năm báo cáo Returns, Refunds, COD Verification, Shipment, Admin Activity đều hiện **Chưa triển khai trên production**. KPI và rows rỗng, không hiện số 0 giả.

Export các slug này trả 404 vì không nằm trong danh sách xuất.

Không migrate production.

Voucher hiện 0 vì bảng đã triển khai và chưa có mã. Đó là dữ liệu thật.

---

## 8. Performance & Large Data

Live, cùng kỳ đối soát:

| Báo cáo | Query màn hình | CSV | Excel | PDF | Peak memory |
|---|---|---|---|---|---|
| Sales | 20 | <1 ms | 82 ms | 254 ms | ~50 MB lúc đầu |
| Orders | 2 | <1 ms | 57 ms | 435 ms | — |
| Inventory | 5 | <1 ms | 67 ms | 398 ms | — |
| FIFO | 15 | <1 ms | 86 ms | 445 ms | — |

Query không tăng theo từng dòng. Orders 102 dòng dùng 2 query.

Phân trang Orders: trang 1 và 2 mỗi trang 20 dòng, không trùng ID. Sort `total desc` đúng. Search theo mã đơn trả đúng 1 dòng. Lọc ngày 20/12/2026 còn doanh thu 68.000, nhỏ hơn cả kỳ 54.626.000.

Stress test chỉ chạy trên database test đã xác minh:

- Thêm 220 đơn completed
- Xuất Orders CSV + Excel + PDF trong 981 ms
- PDF 9 trang
- CSV không chứa `p7load@example.test`
- Peak memory khoảng 84 MB
- Đã xóa 220 đơn thử, test DB còn 1 đơn như trước

Không tạo tải lớn trên production. Không đổi công thức để tăng tốc.

---

## 9. Regression Test Results

Trước PHPUnit đã xác nhận test DB là `webshop_variant_checkout_e2e_test`. Live `.env` vẫn là `webshop`. `TestDatabaseGuard` còn bật. `phpunit.xml` vẫn ép sqlite `:memory:` rồi Feature test chuyển sang allowlist.

| Bộ test | Kết quả |
|---|---|
| Toàn bộ PHPUnit | **542 tests, 4317 assertions, 0 failed, 0 skipped** |
| `ReportCenterCsvPhase6Test` | 5 tests, 106 assertions, pass |

Suite này gồm Dashboard, 8 báo cáo, Excel, PDF Preview/Download, Print, CSV, Export History, RBAC, FIFO, Payment và Order workflow.

Không có test thất bại.

---

## 10. Danh sách lỗi phát hiện

Không có lỗi Report Center cần sửa trong Phase 7.

Các điểm ghi nhận, không phải lỗi:

- Dashboard mặc định 30 ngày, Report Center mặc định tháng
- CSV dùng dấu `;`
- Export History live chưa migrate
- Voucher production đang trống

---

## 11. Các thay đổi đã thực hiện

Không sửa code ứng dụng trong Phase 7.

Chỉ tạo báo cáo nghiệm thu và script kiểm thử chỉ đọc / test DB trong `laravel/storage/golden_backup_20261220/`.

Payment routes, FIFO, order workflow và định nghĩa báo cáo không đổi.

---

## 12. Database before/after

### Production `webshop`

| Chỉ số | Trước | Sau |
|---|---|---|
| Kết nối | webshop | webshop |
| Bảng | 41 | 41 |
| `report_export_histories` | Không | Không |
| Đơn | 102 | 102 |
| Payment | 102 | 102 |
| Tồn | 332 | 332 |
| User | 29 | 29 |
| Sản phẩm | 14 | 14 |
| Đơn completed | 73 | 73 |
| Doanh thu completed | 54.626.000 | 54.626.000 |
| Tiền đã thu paid | 19.866.000 | 19.866.000 |
| Đơn completed chưa paid | 43 | 43 |

### Test `webshop_variant_checkout_e2e_test`

| Chỉ số | Trước | Sau |
|---|---|---|
| Bảng | 57 | 57 |
| History table | Có | Có |
| Đơn | 1 | 1 sau khi dọn dữ liệu stress |

Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`, không migrate production.

---

## 13. Git status before/after

Trước Phase 7:

- Nhánh `cursor/phase-6-graduation-docs-517f`
- Working tree đã bẩn từ các phase trước, khoảng 641 dòng status

Sau Phase 7:

- Vẫn cùng nhánh
- Thay đổi cũ được giữ
- Thêm báo cáo nghiệm thu và script QA
- Không commit, không push

---

## 14. Remaining Warnings

- Chưa click giao diện trên trình duyệt vì phiên này không có browser tools
- Export History trên production chưa migrate, đúng phạm vi đã duyệt
- CSV dùng `;` để Excel tiếng Việt mở đúng cột
- Dashboard và Report Center khác kỳ mặc định
- Production chưa có schema Returns, Refunds, COD Verification, Shipment, Admin Activity

---

## 15. Final Verdict

**PASS WITH WARNINGS**

Điều kiện chính đạt:

- Đối soát Dashboard, Report Center và database khớp
- 8 báo cáo khớp giữa màn hình, Excel, PDF và CSV
- RBAC và privacy đạt
- Module chưa triển khai không hiện số 0 giả
- PHPUnit không có test thất bại
- Production không đổi

Cảnh báo còn lại không phải lỗi số liệu hay bảo mật chưa xử lý.

Dừng sau Phase 7. Chờ phê duyệt riêng.

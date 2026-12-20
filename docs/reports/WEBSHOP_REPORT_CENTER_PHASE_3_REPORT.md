# Report Center Phase 3 — UI và Data Layer

**Ngày:** 2026-12-20 (Asia/Ho_Chi_Minh)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**Kết luận:** Phase 3 xong. Dừng chờ phê duyệt Phase 4.

Không migrate production. Không commit. Không push. Không deploy. Chưa làm Excel, PDF, CSV.

---

## 1. Chức năng đã hoàn thành

Report Center mới tại `/admin/reports`.

- Trang danh mục, phân nhóm Bán hàng / Kho / Sau bán / Hệ thống
- Trang chi tiết từng báo cáo
- Bộ lọc ngày theo `Asia/Ho_Chi_Minh`
- Tìm kiếm, sắp xếp, phân trang
- Bảng số liệu, tạm tính trang, tổng cộng
- Hiển thị điều kiện lọc hiện tại
- Loading khi gửi bộ lọc, empty state, error state
- Responsive

Các báo cáo đã mở:

1. Sales Report
2. Order Report
3. Product Performance Report
4. Inventory Report
5. FIFO & Cost Report
6. Customer Report
7. Voucher Report
8. AI Usage Report

Các báo cáo phụ thuộc schema production chưa có:

- Return Report
- Refund Report
- COD Verification Report
- Shipment Report
- Admin Activity Report

Trên live, năm báo cáo này hiện **Chưa triển khai trên production**. Không hiện số 0 thay cho dữ liệu chưa có.

`/admin/report` vẫn giữ nguyên. Sidebar có cả Report Center và Thống kê.

Không thêm nút xuất file trên Report Center.

---

## 2. File tạo mới

- `laravel/app/Http/Controllers/Admin/ReportCenterController.php`
- `laravel/app/Services/Reporting/ReportCenterService.php`
- `laravel/app/Services/Reporting/SalesMetricsService.php`
- `laravel/app/Services/Reporting/CollectedCashService.php`
- `laravel/app/Support/Admin/ReportCatalog.php`
- `laravel/resources/views/admin/reports/index.blade.php`
- `laravel/resources/views/admin/reports/show.blade.php`
- `laravel/public/assets/admin/css/admin-reports.css`
- `laravel/public/assets/admin/js/admin-reports.js`
- `laravel/tests/Feature/Admin/ReportCenterPhase3Test.php`
- `docs/reports/WEBSHOP_REPORT_CENTER_PHASE_3_REPORT.md`

## 3. File chỉnh sửa

- `laravel/routes/web.php` — thêm `/admin/reports` và `/admin/reports/{report}`
- `laravel/resources/views/layouts/admin/sidebar.blade.php` — thêm Report Center, giữ Thống kê
- `laravel/app/Support/Admin/AdminPermission.php` — slug `reports`
- `laravel/app/Services/AdminDashboardService.php` — tiền đã thu gọi `CollectedCashService`, không đổi giao diện Dashboard

`FifoProfitService` giữ nguyên công thức Phase 2. Payment routes không đổi.

---

## 4. Kiến trúc Reporting Data Layer

```text
Controller  -> ReportCenterService
                 -> ReportCatalog
                 -> ReportPeriod
                 -> SalesMetricsService
                 -> CollectedCashService
                 -> FifoProfitService
Blade chỉ nhận mảng đã tính sẵn
```

- Công thức FIFO không nằm trong Controller hay Blade
- Truy vấn có `LIMIT` / `OFFSET`
- Không tải toàn bộ bảng lên trình duyệt
- Dashboard Phase 2 dùng chung `CollectedCashService` và `FifoProfitService`

---

## 5. Công thức

| Chỉ số | Công thức |
|---|---|
| Doanh thu | `SUM(orders.total)` đơn `completed` |
| Tiền đã thu | `SUM(payments.received_amount)` khi `payments.status = paid` |
| COD chưa xác minh | Đơn hoàn thành chưa có payment `paid`, giá trị lấy `orders.total` |
| Doanh thu hàng | `SUM(order_items.line_subtotal)` đơn hoàn thành |
| Giá vốn | FIFO allocation, trừ `qty_restored` |
| Lợi nhuận gộp | Doanh thu hàng − giá vốn FIFO |
| Thiếu FIFO | `gross_profit = null`, hiện “Chưa đầy đủ” |
| Khách hàng | Chỉ `KH #<id>` hoặc “Khách vãng lai” |

Timezone: `Asia/Ho_Chi_Minh`. Đầu ngày `00:00:00`, cuối ngày `23:59:59`, rồi đổi sang UTC.

---

## 6. Kết quả kiểm thử

Trước PHPUnit: database test là `webshop_variant_checkout_e2e_test`.

| Bộ test | Kết quả |
|---|---|
| `ReportCenterPhase3Test` | 9 tests, 77 assertions, pass |
| `DashboardPhase2Test` | 9 tests, pass |
| `AdminDashboardTest` | 10 tests, pass |
| `ReportTest` | 4 tests, pass |
| `Phase5ReportsAiTest` | 18 tests, pass |
| Toàn bộ PHPUnit | **526 tests, 4011 assertions, 0 failed** |

Đã kiểm:

- Route `/admin/reports`
- Các trang báo cáo ưu tiên
- Bộ lọc ngày, timezone, pagination, sorting, search
- Doanh thu, tiền đã thu, COD chưa xác minh
- FIFO gross profit và thiếu allocation
- RBAC
- Schema thiếu không hiện 0 giả
- Query có `LIMIT 20`
- `/admin/report` và Dashboard vẫn mở được

HTTP local: khách vào `/admin/reports` và `/admin/report` đều bị chuyển về `/admin/login`.

---

## 7. RBAC

| Vai trò | Kết quả |
|---|---|
| Khách | Chuyển về đăng nhập |
| User kho | Chuyển về `/admin` |
| Mod | Vào Report Center, xem Sales/Order/Product/Inventory/FIFO/Customer/AI |
| Mod | Không xem Voucher Report và Admin Activity Report |
| Mod | Không xuất Excel |
| Admin | Xem đủ báo cáo theo quyền hiện có |

Quyền kiểm tra ở controller và `ReportCatalog`, không chỉ ẩn menu.

---

## 8. Đối chiếu Dashboard và Report Center

Test `test_sales_metrics_match_dashboard_for_the_same_local_day` so cùng ngày lịch `Asia/Ho_Chi_Minh`:

- Doanh thu Dashboard = Sales Report
- Tiền đã thu Dashboard = Sales Report
- COD chưa xác minh Dashboard = Sales Report
- Lợi nhuận gộp Dashboard = Sales Report = `FifoProfitService`

Dashboard `today` kết thúc tại thời điểm hiện tại. Report Center `day` lấy đủ `00:00:00`–`23:59:59`. Khi đối chiếu phải dùng cùng khoảng ngày tùy chọn.

---

## 9. Database production trước / sau

Chỉ đọc `webshop`. Không ghi.

| Chỉ số | Trước Phase 3 | Sau Phase 3 |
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

## 10. Việc còn thiếu

Chờ phê duyệt Phase 4. Chưa làm:

- Excel export
- PDF export
- CSV export
- Export history
- Quyền xem chi tiết email / điện thoại / địa chỉ
- Redirect `/admin/report` sang Report Center

Năm báo cáo sau bán và audit sẽ có số liệu thật khi production có schema. Phase này không tự migrate.

---

## 11. Rủi ro và giới hạn kiểm thử

- Không có công cụ trình duyệt trong phiên này, nên chưa click bộ lọc trên giao diện đã đăng nhập. Hành vi đã đăng nhập được kiểm bằng PHPUnit trên database test.
- Database test đã có bảng return/refund/shipment/audit, nên các trang đó hiện số liệu thật khi chạy test. Trạng thái “Chưa triển khai trên production” được kiểm bằng schema giả và view.
- Live hiện có 43 đơn hoàn thành chưa `paid`. Phase 1 từng ghi 42 đơn COD `received_amount` NULL. Số liệu live được đọc lại tại thời điểm Phase 3, không sửa dữ liệu.
- Product Performance dùng `line_subtotal`, nên tổng dòng có thể khác doanh thu `orders.total`.
- Working tree payment và Phase 7.2 được giữ nguyên.

---

## 12. Xác nhận

- Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`
- Không migrate live `webshop`
- Không tắt `TestDatabaseGuard`
- Không commit, không push, không deploy
- Không bắt đầu Phase 4

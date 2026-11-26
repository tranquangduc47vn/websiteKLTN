# ADMIN DASHBOARD LAYOUT REFINEMENT

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26

## Trước / sau

| Trước | Sau |
|-------|-----|
| KPI theo 3 nhóm chiếm nhiều chiều dọc | Hàng 4 thẻ tổng quan (đơn, doanh thu, SP, KH) |
| Biểu đồ full width, thấp | Card biểu đồ col-8, cao ~300px |
| Cảnh báo kho / thông báo danh sách `<ul>` / `<p>` rời | Cạnh biểu đồ: badge tồn + list SP; notify dạng hàng có icon |
| Bảng đơn full width | Đơn gần đây col-8 + Thông báo col-4 |
| Thiếu breadcrumb tiêu chuẩn | Breadcrumb + tiêu đề «Tổng quan quản trị» |

## File thay đổi

- `resources/views/admin/home/index.blade.php` — layout grid 12 cột, component tái sử dụng CSS có sẵn
- `assets/admin/css/admin-dashboard.css` — v16: chart height, stock list, pills, mini lists
- `app/Services/AdminDashboardService.php` — `totals` (COUNT products/users), `stock_alert_counts` (low/out), `outOfStockCount()`; **không** đổi logic doanh thu/COGS
- `tests/Feature/Admin/AdminDashboardTest.php` — tiêu đề trang

**Không đổi:** `admin-dashboard.js`, Chart.js query, routes, phân quyền.

## Dữ liệu thẻ tổng quan

1. **Đơn hàng / Doanh thu** — KPI kỳ hiện tại + % so kỳ trước (có sẵn).
2. **Tổng sản phẩm / Tổng khách hàng** — `COUNT(*)` thật trên `products` / `users` (chỉ khi có quyền module).

## Kiểm thử

```text
php artisan test --filter=AdminDashboardTest
```

## Chưa hoàn thiện

- Đồng bộ `laravel/public/assets/admin/css/admin-dashboard.css` nếu file bị lock.
- Top SP / KH / danh mục giữ ở hàng «phụ» dưới cùng (không trong mock chính).
- Đánh giá gần đây tạm ẩn khỏi layout chính (dữ liệu vẫn có trong service nếu cần bật lại).

## Phạm vi

Chỉ dashboard; không chỉnh module admin khác.
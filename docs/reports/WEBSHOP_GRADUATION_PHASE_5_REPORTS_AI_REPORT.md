# Webshop Laravel — Phase 5 Reports & AI Enhancement Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 5 — hoàn thiện báo cáo doanh thu, đơn hàng, sản phẩm, tồn kho, giá vốn FIFO / lợi nhuận gộp; rà soát AI mô tả sản phẩm, usage và bảo vệ API key. Giữ nguyên Phase 0a / 0a.1 / 0b / 2 / 3 / 4. Không đổi COD, FIFO, nhập kho, Order Workflow, RBAC ngoài phạm vi cần thiết, model AI production.  
**Kết luận:** **PASS**

Báo cáo đối chiếu được với nguồn dữ liệu. Đơn hủy không vào doanh thu. Không đếm trùng đơn khi join. COGS lấy từ `order_item_cost_allocations`. Lợi nhuận gộp không được gọi là lợi nhuận ròng. Export khớp số trên màn hình. AI lỗi không ghi đè mô tả cũ. API key không lộ. Full suite trên cây cô lập: **512 passed, 0 failed, 0 skipped** (3436 assertions). Live `webshop` không được migrate. Chờ phê duyệt bước tiếp theo. Không tự chuyển Phase 6.

---

## 1. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL (`LegacyMysqlTestCase`) |
| PHPUnit mặc định | sqlite `:memory:` | Unit |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`. Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`. Không gọi API AI thật trong PHPUnit.

Live lúc bắt đầu và sau suite (read-only, 2026-12-20):

| Chỉ số | Giá trị |
|--------|---------|
| Bảng | 41 |
| Orders | 102 |
| Payments | 102 |
| Tồn (`SUM(product_variants.stock)`) | 332 |
| FIFO remaining | 332 |
| Allocations | 154 dòng, `SUM(line_cost)` = 48.759.000, `qty_restored` = 0 |
| Giá trị lớp FIFO còn lại | 76.320.000 |
| `admin_audit_logs` | không có trên live |
| Model Gemini mặc định live | `gemini-3.5-flash` (không đổi) |

Không sửa số liệu đơn, thanh toán, tồn, FIFO hay audit để làm báo cáo đẹp hơn.

---

## 2. Audit hiện trạng báo cáo (5.1)

| Báo cáo | Hiện trạng trước Phase 5 | Nguồn dữ liệu | Thiếu sót đã xử lý |
|---------|--------------------------|---------------|---------------------|
| Doanh thu | Có `/admin/report`, chỉ đơn `completed` | `orders.total` | Nhãn “thực thu”; lọc ngày UTC; ngày sai vẫn 200; biểu đồ luôn 12 tháng năm hiện tại |
| Đơn hàng | Export `orders` | `orders` + payment method | Chưa tách trạng thái trên trang doanh thu |
| Sản phẩm bán chạy | Có trên trang report | `order_items` + `orders` | `LIMIT 1 unit_price`; chưa doanh thu dòng; chưa variant |
| Tồn kho | Export `inventory` theo variant | `product_variants` | Chưa giá trị FIFO còn lại |
| FIFO / lợi nhuận gộp | KPI dashboard | `fifo_cost_total` hoặc `qty × cost_price`; lớp còn lại | Trang report chưa có COGS từ allocation |
| Khách hàng / voucher / dashboard | Export sẵn | bảng tương ứng | Giữ nguyên, không tạo trùng |

Quyền hiện tại giữ nguyên: xem report = `order.manage` (Admin + Mod). Export = Admin. User không vào report. Không cấp thêm quyền.

---

## 3. Báo cáo đã hoàn thiện

Trang `/admin/report` và export dùng lại `ReportService`. Thêm module export `fifo_cost`. Không tạo module báo cáo song song.

### 3.1 Doanh thu và đơn hàng

- Lọc `type=day|week|month|year` hoặc `date_from` / `date_to`.
- Ngày theo lịch **Asia/Saigon**, rồi đổi sang UTC để khớp `created_at` (app timezone = UTC).
- Ngày sai, kỳ sai, `date_from` > `date_to`, khoảng > 366 ngày: HTTP 422.
- Tổng đơn hoàn thành, số lượng bán, doanh thu đơn hoàn thành.
- Số đơn và giá trị theo trạng thái: pending, confirmed, packed, completed, cancelled.
- Đơn đang xử lý = pending + confirmed + packed. Không tính vào doanh thu.
- Biểu đồ theo ngày hoặc tháng của kỳ đang lọc.

### 3.2 Sản phẩm

- Bán chạy theo số lượng đơn `completed`.
- Doanh thu sản phẩm = `SUM(order_items.line_subtotal)`.
- Bán theo variant / màu / size.
- Sản phẩm không phát sinh đơn hoàn thành trong kỳ.
- Biến thể sắp hết: `stock <= min_stock`.

### 3.3 Tồn kho và FIFO

- Tồn theo variant (export inventory sẵn có).
- Giá trị tồn FIFO = `SUM(qty_remaining × unit_cost)` lớp còn lại.
- Giá vốn gốc × tồn hiển thị riêng, không dùng làm COGS.
- COGS và lợi nhuận gộp trên cùng trang report.

---

## 4. Công thức và nguồn dữ liệu

| Chỉ số | Công thức | Nguồn |
|--------|-----------|--------|
| Doanh thu đơn hoàn thành | `SUM(orders.total)` với `status = completed` | `orders` |
| Số lượng bán | `SUM(order_items.qty)` join đơn completed | `order_items`, `orders` |
| Doanh thu hàng bán | `SUM(order_items.line_subtotal)` đơn completed | `order_items` |
| Tiền đã ghi nhận thu | `SUM(payments.received_amount)` đơn completed và `payments.status = paid` | `payments` |
| Giá trị đơn đang xử lý | `SUM(orders.total)` pending/confirmed/packed | `orders` |
| Giá trị đơn hủy | `SUM(orders.total)` cancelled | `orders` |
| COGS | `SUM(line_cost × (qty − qty_restored) / qty)` allocation của đơn completed | `order_item_cost_allocations` |
| Giá trị tồn FIFO | `SUM(qty_remaining × unit_cost)` với `qty_remaining > 0` | `inventory_cost_layers` |
| Giá vốn gốc × tồn | `SUM(stock × cost_price)` variant active | `product_variants` |
| Lợi nhuận gộp | Doanh thu hàng bán − COGS | hai nguồn trên |

Không lấy giá bán làm giá vốn. Không lấy `cost_price` thay allocation khi đã có FIFO.

Doanh thu đơn hoàn thành (`orders.total`) gồm phí ship / giảm giá trên đơn. Lợi nhuận gộp dùng doanh thu hàng bán từ `line_subtotal`, không dùng tổng đơn.

Không join `order_items` hay `payments` vào câu `COUNT/SUM` doanh thu cấp đơn, nên không đếm trùng.

---

## 5. Quy tắc loại trừ đơn hủy và tiền thu

- Doanh thu chỉ đơn `completed`.
- Đơn `cancelled` hiện trên bảng trạng thái, không cộng vào doanh thu.
- Đơn pending / confirmed / packed là giá trị đang xử lý.
- COD pending hoặc `payments.status = cod` không được coi là tiền đã thu.
- Live: 73 đơn completed, tổng 54.626.000. Trong đó 30 đơn `paid` có `received_amount` 19.866.000; 42 đơn COD completed có `received_amount` 0 và tổng đơn 34.692.000. Schema có `received_amount`, nhưng COD hoàn thành hiện không ghi số đã thu. Báo cáo nêu giới hạn này, không suy diễn COD đã thu đủ.

---

## 6. FIFO COGS và giới hạn lợi nhuận

- Live: 0 dòng `order_items` của đơn completed thiếu allocation.
- Dashboard vẫn dùng `fifo_cost_total` / fallback `cost_price` như Phase trước. Phase 5 không đổi FIFO. Trang report dùng allocation.
- Lợi nhuận gộp không phải lợi nhuận ròng.
- Chưa có chi phí vận hành, vận chuyển, marketing nên **chưa tính được lợi nhuận ròng**.
- 51 variant live có `SUM(stock_movements.qty_change) <> stock`. Không tạo movement lịch sử, không sửa cost layer, không kết luận số liệu sai. Báo cáo đánh dấu giới hạn truy vết.

---

## 7. Export và quyền

- Export kiểm tra Admin ở backend trước khi ghi file.
- Mod xem được report, không thấy nút xuất, gọi export bị 403.
- User bị chuyển về `/admin`.
- Bộ lọc ngày được validate trước export.
- File export lấy cùng `ReportService::page()` / definition với màn hình.
- Export doanh thu có tổng khớp `data-revenue`.
- Không thêm email/SĐT/API key vào export báo cáo Phase 5. Export khách hàng cũ giữ nguyên quyền Admin.

---

## 8. AI workflow

Giữ Gemini. Không thêm GPT. Không thêm provider mới. Không đổi model production.

| Hạng mục | Hiện trạng |
|----------|------------|
| Config mặc định env | `gemini-3.5-flash-lite` |
| Model mặc định live trong `ai_models` | `gemini-3.5-flash` |
| Đề bài nêu `gemini-3.1-flash-lite` | Cấu hình hiện tại không còn xác nhận model này. Không tự đổi. |

Quy trình mô tả sản phẩm:

1. Admin/Mod có `product.manage` gọi `/admin/products/ai-description`.
2. AI trả HTML nháp.
3. Admin xem trước, sửa, rồi mới chèn vào editor.
4. Lưu sản phẩm theo form hiện có.
5. Endpoint AI không ghi `products.content`.

Prompt cấm bịa chất liệu / xuất xứ / thông số và cấm đưa giá vào mô tả.

Lỗi timeout, rate limit, key sai, model lỗi, response rỗng: trả lỗi, giữ nội dung cũ.

---

## 9. AI usage tracking

Dashboard đã có request, thành công/thất bại, model, input/output/total tokens, chi phí ước tính khi `config/ai.php` `usage_pricing` có giá.

Phase 5 bổ sung:

- Sửa `AiUsageRecorder` dùng `effective_model_id` từ kết quả provider. Trước đó biến `$raw` không tồn tại, ghi log có thể bị nuốt lỗi.
- Hiển thị thời gian xử lý.
- Phân biệt token thực tế từ provider với trường hợp thiếu metadata (để trống, không ước lượng).
- Chi phí chỉ là ước tính khi có bảng giá. `usage_pricing` hiện để trống nên dashboard ghi “Chưa có dữ liệu giá”. Không tự đặt giá token. Không có chi phí thực tế đã xác minh.
- Lọc ngày usage theo Asia/Saigon.
- `ai_usage_logs` không có cột API key.

---

## 10. AI security

- API key chỉ xử lý backend, lưu mã hóa, form dùng ô password, không đưa key đầy đủ ra HTML.
- Response AI và trang model không chứa key test.
- Log Gemini chỉ ghi status/model, không ghi key. Thông báo lỗi được lọc chuỗi dạng `AIza…`.
- User không gọi được `/admin/products/ai-description` và `/admin/ai-models/discover`.
- Discovery nằm trong `ai.manage`.
- Thêm throttle `ai-admin` 20 request/phút cho tạo mô tả, discovery và test model.
- Input mô tả đã validate độ dài / ảnh.
- Audit Phase 4 ghi `api_key_changed`, không ghi giá trị key.
- Live chưa có `admin_audit_logs`; không migrate live trong phase này.

---

## 11. File sửa / thêm

- `laravel/app/Support/Admin/ReportPeriod.php` (mới)
- `laravel/app/Services/ReportService.php`
- `laravel/app/Http/Controllers/Admin/ReportController.php`
- `laravel/app/Http/Controllers/Admin/ExportController.php`
- `laravel/resources/views/admin/report/index.blade.php`
- `laravel/app/Services/Ai/AiUsageRecorder.php`
- `laravel/app/Services/Ai/AiUsageDashboardService.php`
- `laravel/app/Services/Ai/ProductDescriptionService.php`
- `laravel/app/Services/Ai/Providers/GeminiProvider.php`
- `laravel/app/Providers/AppServiceProvider.php`
- `laravel/routes/web.php`
- `laravel/resources/views/admin/ai/usage/index.blade.php`
- `laravel/tests/Feature/Admin/ReportTest.php`
- `laravel/tests/Feature/Admin/ReportExportTest.php`
- `laravel/tests/Feature/Admin/Phase5ReportsAiTest.php` (mới)
- `docs/reports/WEBSHOP_GRADUATION_PHASE_5_REPORTS_AI_REPORT.md`

Không tạo migration. Tái sử dụng bảng hiện có.

---

## 12. Kết quả test

| Bộ | Kết quả |
|----|---------|
| `Phase5ReportsAiTest` | 18 passed |
| `ReportTest` | 4 passed |
| `ReportExportTest` | 5 passed |
| `ProductAiDescriptionTest` | 8 passed |
| `AiUsageTrackingTest` | 9 passed |
| `AiSecurityTest` | 3 passed |
| **Full PHPUnit** | **512 passed, 0 failed, 0 skipped, 3436 assertions** |

18 test mới phủ: doanh thu theo ngày, loại đơn hủy, không đếm trùng, variant, COGS allocation, giá trị lớp còn lại, không gọi lợi nhuận ròng, export khớp, User không vào report, ngày sai 422, AI tạo nháp, timeout giữ nội dung cũ, key không lộ response/log, User không gọi AI admin, token metadata, model lỗi an toàn, AI không ghi đè mô tả công khai.

Full suite chạy trên cây đã cô lập file dirty không thuộc Phase 5. DB test: sqlite `:memory:` và MySQL `webshop_variant_checkout_e2e_test`. Guard không bị tắt.

Không có browser automation trong phiên này. UI report được kiểm bằng feature test HTTP.

Checkout COD, Order, Inventory, FIFO, RBAC và Audit Log nằm trong full suite và PASS.

---

## 13. Migration và live

| Việc | Trạng thái |
|------|------------|
| Migration mới | Không |
| Chạy migrate live | Không |
| Live còn 41 bảng, 102/102/332/332 | Xác nhận read-only sau suite |

---

## 14. Điều kiện kết thúc

- Số liệu đối chiếu được với `orders`, `order_items`, `payments`, allocation và cost layer.
- Không đếm trùng đơn. Đơn hủy không vào doanh thu.
- COGS theo allocation. Không gọi lợi nhuận gộp là lợi nhuận ròng.
- Export khớp báo cáo.
- AI lỗi không mất nội dung cũ. API key không lộ. Usage ghi token khi provider trả metadata.
- Test mới PASS. Full suite không regression.
- Live database không bị thay đổi.

**PASS.** Dừng tại đây, chờ phê duyệt. Không tự chuyển Phase 6.

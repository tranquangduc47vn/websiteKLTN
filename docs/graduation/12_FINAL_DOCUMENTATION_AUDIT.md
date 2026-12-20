# 12 — Kiểm tra tài liệu cuối Phase 6

**Ngày:** 2026-12-20 (Asia/Saigon)  
**Phạm vi:** Chỉ tài liệu trong `docs/graduation/`. Không sửa code nghiệp vụ. Không migrate. Không đổi live.

## 1. Deliverables

| File | Có |
|------|----|
| `01_PROJECT_OVERVIEW.md` | Có |
| `02_REQUIREMENT_ANALYSIS.md` | Có |
| `03_USE_CASES.md` | Có |
| `04_SYSTEM_ARCHITECTURE.md` | Có |
| `05_DATABASE_DESIGN.md` | Có |
| `06_BUSINESS_PROCESSES.md` | Có |
| `07_FEATURE_DOCUMENTATION.md` | Có |
| `08_TESTING_DOCUMENTATION.md` | Có |
| `09_LIMITATIONS_AND_FUTURE_WORK.md` | Có |
| `10_INSTALLATION_GUIDE.md` | Có |
| `WEBSHOP_GRADUATION_DEFENSE_SLIDES.md` | Có |
| `WEBSHOP_GRADUATION_DEFENSE_SLIDES.pptx` | Có, 15 slide |
| `11_DEFENSE_QA.md` | Có, 40 câu |
| `12_FINAL_DOCUMENTATION_AUDIT.md` | Có |

## 2. Link nội bộ

Các link `.md` giữa file graduation và báo cáo Phase 5 đã được đối chiếu với file tồn tại. `12_FINAL_DOCUMENTATION_AUDIT.md` được tạo sau các file khác; link tới file này từ `01` và `09` hợp lệ sau bước này.

## 3. Tên bảng / cột

Đối chiếu `SHOW TABLES` / `SHOW COLUMNS` live và test:

- Dùng `orders`, không dùng tên bảng CI3 cũ.
- Dùng `order_items`, `payments.received_amount`, `product_variants.stock`, `inventory_cost_layers`, `order_item_cost_allocations.qty_restored`.
- 4 bảng Phase 2/3/4 chỉ ghi là có trên test DB, chưa có trên live.
- Không thêm bảng không tồn tại.

## 4. Route / service / role

- Checkout: `/thanh-toan`, `CheckoutService`.
- Giỏ: `/gio-hang`, `custom_cart`, `CartController` yêu cầu đăng nhập.
- Chat AI gửi tin: `AiAssistantController::loginRequired`.
- Đơn admin: `OrderAdminService`, `order.manage`.
- FIFO: `FifoInventoryService::allocateForOrderItem`.
- Báo cáo: `ReportService`, `/admin/report`.
- Role: Admin 0, Mod 1, User 2.
- `product.review` chỉ Admin. Tài liệu không giao quyền duyệt nội dung cho Mod.
- User kho chỉ xem kho, không nhập/kiểm đếm.

## 5. Công thức báo cáo

Khớp `ReportService` và báo cáo Phase 5:

- Doanh thu = `SUM(orders.total)` completed
- COGS từ allocation, trừ `qty_restored`
- Lợi nhuận gộp = `SUM(line_subtotal)` − COGS
- Tiền thu chỉ `payments.status = paid`

## 6. Trạng thái đơn và FIFO

- Trạng thái: pending, confirmed, packed, completed, cancelled
- Accept / ship / complete / cancel khớp `OrderAdminService`
- Khách hủy pending/confirmed khớp `CheckoutService::cancel`
- FIFO lấy lớp theo `received_at`, `id`; một dòng nhiều lớp

## 7. Kết quả test

- Dùng kết quả Phase 5: 512 passed, 0 failed, 0 skipped, 3436 assertions
- Phase 6 không chạy lại full suite
- Không dùng 476 method trên working tree bẩn thay 512
- Ghi rõ sqlite `:memory:`, allowlist MySQL, `TestDatabaseGuard`, không test trên `webshop`
- Không có GitHub Actions

## 8. Số liệu và giới hạn

SELECT live 2026-12-20:

| Chỉ số | Giá trị |
|--------|---------|
| Bảng live | 41 |
| Orders / payments | 102 / 102 |
| Tồn / FIFO remaining | 332 / 332 |
| Allocations | 154 dòng, tổng line_cost 48.759.000 |
| Giá trị lớp còn lại | 76.320.000 |
| COD completed chưa có tiền thu | 42 đơn, tổng 34.692.000, `received_amount` NULL |
| Completed paid | 30 đơn, 19.866.000 |
| Movement gap | 51 variant |
| Model mặc định live | `gemini-3.5-flash` |

Lệch đã ghi: Phase 5 viết `received_amount = 0`; live lưu NULL.

## 9. Mâu thuẫn đã xử lý trong tài liệu

| Chủ đề | Cách ghi thống nhất |
|--------|---------------------|
| Checkout COD vs commit Phase 5 | Runtime working tree COD; HEAD còn route cũ |
| Giỏ hàng Guest | Cart yêu cầu đăng nhập |
| Live thiếu bảng | Mọi file liên quan đều nói chưa migrate live |
| Model Gemini | Production live = `gemini-3.5-flash` |
| Lợi nhuận | Chỉ lợi nhuận gộp |
| Quyền Mod duyệt đề xuất | Không; chỉ Admin `product.review` |

## 10. Secret

Hướng dẫn cài đặt chỉ có placeholder trống. Không có mật khẩu, API key, token thật.

## 11. Việc Phase 6 không làm

- Không sửa code nghiệp vụ
- Không chạy migration
- Không sửa dữ liệu live
- Không merge PR stacked
- Không deploy

## 12. Kết luận kiểm tra

Tài liệu phản ánh code, schema và giới hạn đã xác minh. Các điểm chưa xác minh được ghi rõ: Phase 6 không chạy lại PHPUnit, không có browser automation, live chưa migrate 4 bảng.

**Kết luận Phase 6: PASS** với các giới hạn đã công khai ở mục 8 và file 09.

Dừng sau báo cáo này. Chờ bước tiếp theo. Không tự merge, không migrate live, không deployment.

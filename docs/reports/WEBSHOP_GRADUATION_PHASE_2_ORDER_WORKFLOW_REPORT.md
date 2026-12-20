# Webshop Laravel — Phase 2 Order Workflow Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 2 — lịch sử trạng thái đơn, theo dõi đơn phía khách, quản lý trạng thái Admin/Mod, hủy đơn an toàn, chống request lặp. Giữ nguyên Phase 0a / 0a.1 / 0b. Không đổi COD, tồn kho, FIFO.  
**Kết luận:** **PASS**

Lịch sử trạng thái ghi cùng transaction với đổi trạng thái. Khách chỉ xem đơn của mình. Admin/Mod đổi trạng thái theo rule hiện có và RBAC 0b. Hủy lặp không hoàn kho lần hai. Full suite: **464 passed, 0 failed, 0 skipped** (3189 assertions). Live `webshop` không đổi và **chưa** được migrate.

Chờ phê duyệt bước tiếp theo. Không tự chuyển Phase 3.

---

## 1. Hiện trạng trước khi triển khai

- Trạng thái thực tế: `pending`, `confirmed`, `packed`, `completed`, `cancelled`.
- Admin/Mod đổi trạng thái qua `OrderAdminService`: accept `pending→confirmed`, ship `confirmed→packed`, complete từ `confirmed` hoặc `packed`, cancel khi chưa `packed`/`completed`.
- Khách hủy qua `CheckoutService::cancel` khi `pending` hoặc `confirmed`; đã có `lockForUpdate` và từ chối hủy lần hai.
- Khách xem `/user/order_detail/{id}` đã kiểm tra chủ đơn; trang chưa có timeline.
- Chưa có bảng lịch sử trạng thái. Audit ghi `order_status_history` chưa tồn tại.
- RBAC 0b: `/admin/orders/*` yêu cầu `order.manage` (Admin + Mod). User panel bị chặn.

Không suy diễn lịch sử cho 102 đơn live hiện có.

---

## 2. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL; đã migrate bảng mới |
| PHPUnit mặc định | sqlite `:memory:` | Unit + `TestDatabaseGuard` |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`. Không `migrate:fresh`, không `db:wipe`.

### Migration

Lý do: cần bảng append-only để lưu lịch sử; schema `orders` hiện tại không có chỗ lưu from/to/actor/time.

Bảng mới `order_status_histories`:

| Cột | Ý nghĩa |
|-----|---------|
| `id` | Khóa chính |
| `order_id` | Mã đơn, FK `orders.id`, cascade khi xóa đơn test |
| `from_status` | Trạng thái cũ, null khi tạo đơn |
| `to_status` | Trạng thái mới |
| `actor_type` | `admin` / `customer` / `system` |
| `actor_id` | Id admin hoặc khách, nullable |
| `actor_name` | Tên snapshot |
| `note` | Ghi chú / lý do hủy |
| `created_at` | Thời điểm |

Tương thích dữ liệu hiện tại: chỉ thêm bảng, không sửa/xóa đơn cũ, không backfill.

Đã chạy **chỉ** trên `webshop_variant_checkout_e2e_test` sau khi xác minh `SELECT DATABASE()`. Backup test DB: `laravel/storage/golden_backup_20261220/webshop_variant_checkout_e2e_test_before_phase2.sql`.

Rollback test: restore file backup đó, hoặc `migrate:rollback` trên đúng DB test.

**Chưa chạy trên live.** Live vẫn 41 bảng, chưa có `order_status_histories`. Code bỏ qua ghi lịch sử nếu bảng chưa có, nên checkout/admin live không gãy trước khi được duyệt migrate.

Phương án live sau này: backup golden + SHA256, migrate staging/test trước, rồi mới live khi được phê duyệt. Không làm trong phase này.

---

## 3. Quy tắc chuyển trạng thái

Giữ nguyên logic hiện có, không thêm trạng thái mới.

| Từ | Sang | Ai | Điều kiện backend |
|----|------|----|-------------------|
| (tạo đơn) | `pending` | Khách | Checkout COD thành công |
| `pending` | `confirmed` | Admin/Mod | `accept` |
| `confirmed` | `packed` | Admin/Mod | `ship` |
| `confirmed` hoặc `packed` | `completed` | Admin/Mod | `complete` — đúng `OrderAdminService` hiện tại |
| `pending` hoặc `confirmed` | `cancelled` | Admin/Mod | `cancel` |
| `pending` hoặc `confirmed` | `cancelled` | Chủ đơn | storefront cancel |
| `packed` / `completed` / `cancelled` | `cancelled` | — | Từ chối |

Chuyển không hợp lệ bị từ chối ở service, không chỉ ẩn nút. Request lặp accept/cancel không ghi thêm lịch sử.

`complete` từ `confirmed` vẫn được backend chấp nhận như trước Phase 2; UI admin vẫn chỉ hiện nút hoàn thành khi `packed`. Không đổi ý nghĩa trạng thái.

---

## 4. Cấu trúc lịch sử trạng thái

Mỗi lần trạng thái đổi hợp lệ ghi 1 dòng trong cùng `DB::transaction` với cập nhật đơn.

- Không ghi nếu `from_status === to_status`.
- Model chặn `update` / `delete` từ ứng dụng.
- Đơn cũ không có dòng lịch sử: trang khách/admin hiện “Chưa có lịch sử trạng thái cho đơn này.”
- Khách thấy nhãn trạng thái, thời gian, `Bạn` / `Cửa hàng` / `Hệ thống`, ghi chú. Không thấy email/id nội bộ admin.
- Admin/Mod thấy thêm actor type, id, tên.

Hủy vẫn dùng `releaseStock` / `FifoInventoryService::restoreForOrderItem` / `InventoryService::restoreForOrder` hiện có.

---

## 5. File đã sửa / thêm

| File | Việc |
|------|------|
| `laravel/database/migrations/2026_12_20_180000_create_order_status_histories_table.php` | Tạo bảng lịch sử |
| `laravel/app/Models/OrderStatusHistory.php` | Model append-only |
| `laravel/app/Services/OrderStatusHistoryService.php` | Ghi/đọc timeline |
| `laravel/app/Models/Transaction.php` | Quan hệ `statusHistories` |
| `laravel/app/Services/OrderAdminService.php` | Ghi lịch sử khi accept/ship/complete/cancel |
| `laravel/app/Services/CheckoutService.php` | Ghi lịch sử khi đặt COD và khách hủy |
| `laravel/app/Http/Controllers/Storefront/UserController.php` | Truyền timeline khách |
| `laravel/app/Http/Controllers/Admin/TransactionController.php` | Truyền timeline admin |
| `laravel/resources/views/site/user/order_detail.blade.php` | Timeline khách |
| `laravel/resources/views/admin/orders/detail.blade.php` | Bảng lịch sử admin |
| `assets/site/css/account-luxury.css` | Style timeline |
| `laravel/public/assets/site/css/account-luxury.css` | Bản public của CSS trên |
| `laravel/tests/Feature/Order/OrderWorkflowPhase2Test.php` | 14 test Phase 2 |
| `docs/reports/WEBSHOP_GRADUATION_PHASE_2_ORDER_WORKFLOW_REPORT.md` | Báo cáo này |

Không đổi thuật toán FIFO, nhập hàng, AI, payment gateway, return/exchange.

---

## 6. Chức năng đã hoàn thành

- **2.1** Lịch sử trạng thái: mã đơn, from, to, actor, thời điểm, ghi chú.
- **2.2** Chi tiết đơn khách: mã, ngày, dòng hàng/biến thể, tổng, trạng thái, timeline. GET/POST/JSON đơn người khác → 404.
- **2.3** Bảng chuyển trạng thái + chặn backend + RBAC 0b.
- **2.4** Hủy khách chỉ `pending`/`confirmed`, đúng chủ đơn, hoàn kho bằng service hiện tại.
- **2.5** Accept/cancel lặp không tạo lịch sử trùng, không hoàn kho/FIFO lần hai.

Quy tắc hủy đã rõ từ code/test hiện có: khách và admin hủy được khi chưa giao shipper; `packed`/`completed` không hủy. Không cần đổi rule.

---

## 7. Kết quả kiểm thử

### Phase 2

`OrderWorkflowPhase2Test`: **14 passed** (97 assertions).

| # | Case | Kết quả |
|---|------|---------|
| 1 | Đổi trạng thái hợp lệ tạo lịch sử | PASS |
| 2 | Accept lặp không tạo lịch sử trùng | PASS |
| 3 | Ship/complete từ `pending` bị từ chối | PASS |
| 4 | Khách xem đơn mình + timeline | PASS |
| 5 | Khách không xem đơn người khác (GET/POST/JSON) | PASS |
| 6 | User panel không gọi endpoint quản trị | PASS |
| 7 | Mod accept/ship trong quyền; voucher vẫn cấm | PASS |
| 8 | Khách không hủy đơn `packed` | PASS |
| 9 | Hủy lặp không hoàn kho/history/FIFO lần hai | PASS |
| 10 | Accept sau khi đã hủy không ghi lịch sử `confirmed` | PASS |
| 11 | Checkout COD vẫn tạo đơn `pending` | PASS |
| 12 | Sau hủy, stock và FIFO remaining khớp | PASS |

Thêm: không sửa/xóa được dòng lịch sử; đơn cũ không bị backfill.

### Hồi quy liên quan

Batch order/account/RBAC/inventory/FIFO/voucher/guard: **87 passed** (859 assertions).

Gồm `OrderTest` COD, `AccountTest` hủy idempotent, `OrderCustomerTest`, `RbacHardeningTest`, `InventoryTest`, `FifoInventoryTest`.

### Full suite

**`464 passed, 0 failed, 0 skipped`** (3189 assertions), 44.22s.

Phase 0b trên cùng cây git: 450 passed. Thêm 14 test Phase 2.

### Checkout COD

`OrderTest::test_cod_checkout_creates_order_and_clears_cart` và `OrderWorkflowPhase2Test::test_cod_checkout_still_creates_pending_order` PASS. Payment của đơn COD là `cod`.

### Inventory / FIFO

Hủy đơn hoàn stock về mức trước checkout. `qty_remaining` tăng lại đúng số đã bán. Duplicate cancel không tăng stock movement `in`. `FifoInventoryTest` PASS.

Xác minh UI trình duyệt không chạy được trong môi trường này; hành vi trang được kiểm bằng HTTP feature test (`assertSee` timeline, 404 đơn người khác).

---

## 8. Xác minh database live

Read-only trước migrate test, sau full suite:

| Chỉ số | Trước | Sau |
|--------|------:|----:|
| orders | 102 | 102 |
| payments | 102 | 102 |
| stock | 331 | 331 |
| FIFO `qty_remaining` | 331 | 331 |
| tables | 41 | 41 |
| `order_status_histories` | không có | không có |

---

## 9. Vấn đề còn tồn tại

- Live chưa có bảng lịch sử. Cần phê duyệt riêng trước khi migrate `webshop`.
- Đơn tạo trước khi có bảng sẽ không có timeline cho đến khi phát sinh đổi trạng thái mới; không backfill.
- `complete` vẫn cho phép từ `confirmed` ở backend, khớp code cũ; UI chỉ hiện nút khi `packed`.
- Accept/ship/complete admin vẫn là GET theo CI3.
- `HistorySimulationService` không đi qua checkout/admin transition nên không tự ghi lịch sử.
- Deny RBAC panel vẫn redirect + flash, giữ Phase 0b.
- Working tree máy local còn thay đổi chưa commit ngoài Phase 2 (payment/UI cũ); không đưa vào commit phase này.

Không tự triển khai Phase 3.

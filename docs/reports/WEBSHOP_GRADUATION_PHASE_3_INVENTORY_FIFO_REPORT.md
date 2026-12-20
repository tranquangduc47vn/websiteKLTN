# Webshop Laravel — Phase 3 Inventory & FIFO Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 3 — audit kho/FIFO, cảnh báo tồn theo biến thể, đối soát kiểm đếm, hardening FIFO retry, bảo vệ giá vốn. Giữ nguyên Phase 0a / 0a.1 / 0b / 2. Không đổi COD, order workflow, AI, cổng thanh toán.  
**Kết luận:** **PASS**

Cảnh báo tồn thấp theo `min_stock` của biến thể. Phiếu đối soát không tự đổi tồn; chỉ Admin phê duyệt mới điều chỉnh kho và ghi `stock_movements`. FIFO giữ thuật toán cũ, thêm chặn phân bổ trùng khi request lặp. Nhập kho không ghi đè giá vốn gốc. Full suite: **481 passed, 0 failed, 0 skipped** (3276 assertions). Live `webshop` không được migrate. Chờ phê duyệt bước tiếp theo. Không tự chuyển Phase 4.

---

## 1. Kết quả audit ban đầu

Audit chỉ đọc trên live `webshop` lúc bắt đầu Phase 3, trước khi triển khai:

| Hạng mục | Kết quả | Rủi ro | Đề xuất |
|----------|---------|--------|---------|
| Đối chiếu baseline | 102 orders, 102 payments, tồn 331, FIFO remaining 331, 41 bảng | Thấp | Dùng làm mốc đầu phase |
| Tồn theo variant | 95 biến thể active, không tồn âm | Thấp | Giữ `product_variants.stock` là nguồn tồn |
| FIFO vs tồn | 0 biến thể lệch; 126 layer, 88 open, 38 depleted; không layer âm hoặc remaining > initial | Thấp | Không sửa dữ liệu live |
| Allocation | 155 dòng; không orphan; không cặp trùng; không allocation vượt qty dòng | Thấp | Giữ nguyên lịch sử |
| Layer / allocation | 16 dòng `cost_method=fifo` không còn allocation, tất cả thuộc đơn `cancelled` | Thấp | Đúng hành vi hủy: hoàn FIFO rồi xóa allocation |
| Movement vs tồn | 51 biến thể có `SUM(qty_change)` khác `stock`; mọi gap đều dương | Trung bình | Tồn đầu kỳ có 51 layer `legacy_opening`; không bịa movement để khớp |
| Tồn âm / xuất vượt | Code chặn `stock < qty` và `new_qty < 0` | Thấp | Giữ nguyên |
| Movement không cập nhật tồn | Các luồng nhập/xuất/điều chỉnh hiện ghi cả hai trong cùng thao tác | Thấp | Đối soát mới cũng đi qua `adjustStock` |
| Cập nhật tồn không movement | `adjustStock`, receipt, checkout, cancel đều ghi movement | Thấp | Giữ transaction hiện có |
| Giao dịch trùng | Confirm phiếu lần hai bị chặn; hủy đơn lần hai bị chặn | Trung bình | `allocateForOrderItem` chưa idempotent nếu gọi lại cùng dòng |
| Cảnh báo tồn thấp | Đã có `/admin/inventory/low-stock` theo `min_stock`; dashboard dùng tổng sản phẩm ≤ 10 | Trung bình | Thống nhất theo biến thể và `min_stock` |
| Đối soát | Chỉ có kiểm kê từng biến thể; chưa có phiếu kiểm đếm / người duyệt | Trung bình | Thêm phiếu pending → Admin approve |
| Giá vốn | Receipt lấy `cost_price` hiện tại; `receiveStock` vẫn ghi lại `cost_price`; catalog/pricing chỉ Admin | Trung bình | Ngừng ghi đè giá vốn khi nhập; chặn Mod/User sửa giá vốn gốc |

Không sửa dữ liệu live trong bước audit.

### Lệch live phát hiện sau audit, không sửa

Trong lúc triển khai, live đổi vì thao tác đơn hàng thật, không phải migration Phase 3:

- 2026-12-20 17:42 (Asia/Saigon): đơn `#1401` chuyển `completed`
- 2026-12-20 17:43 (Asia/Saigon): đơn `#1400` chuyển `cancelled`, movement `#1039` hoàn 1 sản phẩm variant `321`

Số liệu live sau đó: 102 orders, 102 payments, tồn **332**, FIFO remaining **332**, allocations 154, movements 255, vẫn 41 bảng. Tồn và FIFO vẫn khớp. Không tự hoàn tác hay chỉnh số liệu này.

51 biến thể vẫn lệch movement lịch sử so với tồn. Đây là dữ liệu cũ, chỉ báo cáo.

---

## 2. Lỗi / rủi ro đã xử lý trong code

1. Dashboard và trang kho dùng hai ngưỡng khác nhau. Đã thống nhất cảnh báo theo `min_stock` từng biến thể.
2. Trang low-stock trước đây tái sử dụng danh sách kho và thiếu lọc màu/size. Đã tách trang cảnh báo, phân biệt hết hàng và sắp hết, hiện tồn thực tế.
3. Chưa có phiếu đối soát. Đã thêm kiểm đếm và phê duyệt tách quyền.
4. `allocateForOrderItem` có thể phân bổ lại nếu gọi lần hai trên cùng dòng. Đã trả kết quả cũ khi allocation còn đủ số lượng.
5. `receiveStock` ghi đè `product_variants.cost_price`. Đã ngừng ghi đè; giá vốn layer vẫn lưu theo lần nhập.
6. `saveVariantEdits` có thể đổi giá vốn nếu payload gửi lên. Đã chỉ cho phép admin có `product.price`.

Không viết lại thuật toán FIFO. Không đổi checkout COD hay order workflow.

---

## 3. File đã sửa hoặc thêm

**Sửa**

- `laravel/app/Http/Controllers/Admin/InventoryController.php`
- `laravel/app/Services/AdminDashboardService.php`
- `laravel/app/Services/Inventory/FifoInventoryService.php`
- `laravel/app/Services/InventoryService.php`
- `laravel/app/Services/ProductAdminService.php`
- `laravel/resources/views/admin/home/index.blade.php`
- `laravel/resources/views/admin/inventory/index.blade.php`
- `laravel/resources/views/layouts/admin/sidebar.blade.php`
- `laravel/routes/web.php`

**Thêm**

- `laravel/database/migrations/2026_12_20_190000_create_inventory_reconciliations_tables.php`
- `laravel/app/Models/InventoryReconciliation.php`
- `laravel/app/Models/InventoryReconciliationLine.php`
- `laravel/app/Services/Inventory/InventoryReconciliationService.php`
- `laravel/app/Http/Controllers/Admin/InventoryReconciliationController.php`
- `laravel/resources/views/admin/inventory/low-stock.blade.php`
- `laravel/resources/views/admin/inventory/reconciliation-index.blade.php`
- `laravel/resources/views/admin/inventory/reconciliation-create.blade.php`
- `laravel/resources/views/admin/inventory/reconciliation-show.blade.php`
- `laravel/tests/Feature/Inventory/InventoryFifoPhase3Test.php`
- `laravel/tests/Feature/Admin/InventoryPhase3AdminTest.php`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_3_INVENTORY_FIFO_REPORT.md`

---

## 4. Chức năng đã hoàn thành

### 3.2 Cảnh báo tồn thấp

- Ngưỡng theo `product_variants.min_stock`
- Trang `/admin/inventory/low-stock` hiện tồn thực tế, hết hàng (`stock <= 0`) và sắp hết (`stock > 0` và `stock <= min_stock`)
- Lọc tên, SKU, màu, size
- User/Mod/Admin có `inventory.view` xem được; trang chỉ đọc, không đổi tồn
- Dashboard đếm biến thể, không gửi thông báo ngoài

### 3.3 Đối soát

- Mod/Admin (`inventory.count`) lập phiếu: tồn hệ thống, FIFO remaining, số kiểm đếm, chênh lệch, lý do, người kiểm, thời gian
- Lập phiếu không đổi tồn
- Chỉ Admin (`inventory.adjust`) phê duyệt
- Phê duyệt gọi `adjustStock` trong transaction, ghi movement, lưu người duyệt
- Nếu tồn đã đổi sau kiểm đếm, từ chối áp dụng số cũ
- Không xóa lịch sử phiếu
- User không vào được đối soát

### 3.4 FIFO

Giữ thứ tự `received_at`, `id`. Một dòng đơn vẫn lấy nhiều layer. Không lấy quá `qty_remaining`. Retry cùng dòng không tạo allocation mới. Rollback transaction không để allocation dở. Hủy lần hai không hoàn FIFO/kho lần hai.

### 3.5 Giá vốn

- Giá vốn gốc vẫn nằm ở `product_variants.cost_price`
- Chi phí từng lần nhập nằm ở `inventory_cost_layers.unit_cost`
- Lịch sử đổi giá vốn vẫn ở `product_variant_cost_price_history`
- Nhập kho không đổi giá vốn gốc
- Mod và User không sửa được giá vốn gốc
- Không đổi giá vốn dữ liệu hiện có

---

## 5. Kết quả kiểm tra FIFO

- Live sau biến động đơn thật: tồn 332 = FIFO remaining 332
- Không layer invalid, không allocation trùng, không allocation vượt qty
- Test mới: FIFO lấy layer cũ trước, phân bổ nhiều layer, chặn vượt layer, retry không nhân allocation, rollback sạch, hủy/restore lần hai không cộng kho thêm

Không có bằng chứng cần đổi thuật toán FIFO.

---

## 6. Kết quả kiểm tra cost price integrity

- Receipt live: `unit_cost` layer receipt khớp `cost_price` biến thể tại thời điểm audit
- Báo cáo/dashboard giá vốn vẫn lấy FIFO/`cost_price`, không lấy giá bán
- Test: nhập kho với `unit_cost` khác không đổi `cost_price` gốc; layer vẫn lưu chi phí lần nhập
- Test: Mod và User gọi đổi giá vốn không làm đổi `cost_price`

---

## 7. Kết quả kiểm thử

Test liên quan đã chạy trước full suite:

- `InventoryFifoPhase3Test`: 12 passed
- `InventoryPhase3AdminTest`: 5 passed
- `FifoInventoryTest`: 17 passed
- `InventoryTest`: 5 passed
- `StockReceiptPhase3Test`: 12 passed
- `OrderWorkflowPhase2Test`: 14 passed
- `ProductCatalogTest`: 7 passed
- `ProductSubmissionPhase5Test`: 12 passed

Các case Phase 3.6:

1. Nhập kho hợp lệ — PASS  
2. Xuất kho hợp lệ — PASS  
3. Chặn xuất vượt tồn — PASS  
4. Chặn tồn kho âm — PASS  
5. FIFO lấy layer đúng thứ tự — PASS  
6. FIFO phân bổ nhiều layer — PASS  
7. Không phân bổ vượt layer — PASS  
8. Retry không tạo allocation trùng — PASS  
9. Rollback không để dữ liệu một phần — PASS  
10. Hủy/restore không hoàn hai lần — PASS  
11. Điều chỉnh kho có movement — PASS  
12. User không điều chỉnh/đối soát được — PASS  
13. Mod/User không sửa giá vốn gốc — PASS  
14. Cảnh báo tồn thấp đúng biến thể — PASS  

COD checkout và Order Workflow Phase 2 vẫn PASS trên suite đầy đủ.

---

## 8. Full PHPUnit

**481 passed, 0 failed, 0 skipped** (3276 assertions).

Phase 2 trước đó: 464 passed. Phase 3 thêm 17 test.

---

## 9. Database dùng để test

| Vai trò | Tên | Kết nối |
|---------|-----|---------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL |
| PHPUnit mặc định | sqlite `:memory:` | Unit + FIFO sqlite tests |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`. Không `migrate:fresh`, không `db:wipe`.

Backup test DB trước migration Phase 3: `laravel/storage/golden_backup_20261220/webshop_variant_checkout_e2e_test_before_phase3.sql`.

---

## 10. Live database

Phase 3 không migrate live, không tạo bảng đối soát trên live, không chỉnh tồn/FIFO/allocation/giá vốn live.

Live vẫn 41 bảng, chưa có `inventory_reconciliations`, chưa có `order_status_histories`.

Thay đổi live trong phiên này đến từ đơn `#1400` hủy và `#1401` hoàn thành lúc 17:42–17:43 Asia/Saigon. Đã ghi nhận, không sửa.

---

## 11. Migration

Lý do: schema hiện tại không có chỗ lưu phiếu kiểm đếm, người đếm, người duyệt, chênh lệch.

Bảng mới:

- `inventory_reconciliations`: `id`, `code`, `status`, `counted_by`, `counted_at`, `approved_by`, `approved_at`, `note`, timestamps
- `inventory_reconciliation_lines`: `reconciliation_id`, `variant_id`, `system_qty`, `counted_qty`, `variance`, `fifo_remaining`, `reason`, `stock_movement_id`, `created_at`

Tương thích: không đổi bảng cũ, không backfill. Live chưa chạy migration nên màn đối soát trên live sẽ báo chưa có bảng cho đến khi được phê duyệt migrate.

Đã tạo bảng **chỉ** trên `webshop_variant_checkout_e2e_test` sau khi `SELECT DATABASE()` trả đúng tên test.

Rollback: `down()` xóa `inventory_reconciliation_lines` rồi `inventory_reconciliations`. Không đụng tồn kho.

---

## 12. Chưa hoàn thành / chờ phê duyệt

- Chưa migrate live
- Chưa gửi thông báo tồn thấp ra ngoài
- Chưa làm return/exchange, báo cáo lợi nhuận tổng, Phase 4
- 51 biến thể live lệch movement lịch sử: chỉ báo cáo
- Màn đối soát trên live cần migrate sau khi được duyệt

Dừng tại đây. Chờ phê duyệt. Không tự chuyển Phase 4.

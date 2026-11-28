# Phase 5.1 — FIFO Hardening

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phase trước:** [STOCK_RECEIPT_FIFO_PHASE_5_REPORT.md](./STOCK_RECEIPT_FIFO_PHASE_5_REPORT.md)  
**Phạm vi:** Điều chỉnh tồn + lớp FIFO, hoàn một phần, COGS dashboard — **không** migrate staging/production.

---

## 1. Tóm tắt hoàn thành

| Hạng mục | Trạng thái | Ghi chú |
|---------|------------|---------|
| **A. Điều chỉnh tồn** | ✅ | `adjustStock` đồng bộ lớp FIFO trong cùng transaction |
| **B. Hoàn một phần** | ✅ | `restorePartialForOrderItem` + `qty_restored` |
| **C. Dashboard COGS** | ✅ | `sumCogs` dùng `fifo_cost_total` khi `cost_method = fifo` |
| **D. MySQL concurrency** | ⚠️ | Chưa có MySQL staging — chỉ SQLite PHPUnit |
| **E. Bảo toàn dữ liệu** | ✅ | Không sửa đơn cũ, không chạy migrate prod/staging |

---

## 2. A — Điều chỉnh tồn × FIFO

### Hành vi mới (`InventoryService::adjustStock`)

1. Cập nhật `product_variants.stock` + ghi `stock_movements` (như cũ).
2. Nếu FIFO bật (`inventory_cost_layers` tồn tại):
   - **Tăng (`delta > 0`):** tạo lớp `source_type = adjustment_in`, **không** `stock_receipt_item_id`; `unit_cost` = `variant.cost_price` hoặc TB trọng số các lớ còn lại; tham chiếu movement qua `source_reference_type = stock_movement`, `source_reference_id`.
   - **Giảm (`delta < 0`):** `consumeLayersForQty` — tiêu thụ lô **cũ nhất trước** (giống bán).
   - **`assertLayersMatchStock`:** `SUM(qty_remaining)` phải bằng tồn mới; lệch → exception → rollback transaction.

### Rollback

- Mọi lỗi `RuntimeException` từ FIFO trong `adjustStock` được bắt ngoài transaction → stock và movement không commit.

### Giới hạn / rủi ro

- Trước cutover, nếu tồn vật lý và tổng lớp đã lệch (Phase 5), **giảm tồn có thể thất bại** cho đến khi đối chiếu (Phase 6).
- Điều chỉnh tăng dùng giá vốn ước lượng (`cost_price` / TB lớ) — không thay thế phiếu nhập mua.

---

## 3. B — Hoàn hàng một phần

### Schema

Migration `2026_11_27_210000_fifo_hardening_phase_5_1.php`:

- `order_item_cost_allocations.qty_restored` (default 0)
- `inventory_cost_layers.source_reference_type`, `source_reference_id` (movement / nguồn lớ)

### API (`FifoInventoryService`)

| Phương thức | Mô tả |
|-------------|--------|
| `restorePartialForOrderItem($orderItemId, $qty)` | Hoàn theo allocation gốc, **LIFO** trên các dòng allocation; không đổi `order_items.fifo_cost_total` |
| `restorableQtyForOrderItem($orderItemId)` | `SUM(qty - qty_restored)` |
| `restoreForOrderItem` | Hoàn phần còn lại rồi xóa allocation (hủy đơn — như Phase 5) |

### Đảm bảo nghiệp vụ

- Không hoàn vượt số đã phân bổ (`qty - qty_restored`).
- Nhiều lần hoàn cùng `OrderItem` được hỗ trợ (cộng dồn `qty_restored`).
- Hoàn đúng **lớ và `unit_cost` gốc** trên từng allocation.

### Chưa nối UI / admin

- `CheckoutService` / `OrderAdminService` vẫn gọi **full** `restoreForOrderItem` khi hủy đơn. Partial chỉ sẵn sàng ở service layer cho Phase 6 (hoàn từng phần dòng đã giao).

---

## 4. C — Dashboard COGS

### `AdminDashboardService`

**COGS (`sumCogs`):**

```sql
CASE
  WHEN o.cost_method = 'fifo' AND o.fifo_cost_total IS NOT NULL
    THEN o.fifo_cost_total
  ELSE o.qty * COALESCE(o.cost_price, 0)
END
```

- Chỉ đơn `status = completed` (giữ nghiệp vụ cũ).
- Không cộng trùng: mỗi dòng chọn **một** nguồn giá vốn.
- Đơn legacy / `cost_method` NULL: vẫn `qty × cost_price`.

**Giá trị tồn (`inventoryValue`):**

- Khi có bảng lớ: `SUM(qty_remaining × unit_cost)`.
- Ngược lại: `SUM(stock × cost_price)` trên biến thể.

**Lợi nhuận gộp:** Doanh thu completed − COGS (thực tế hơn với đơn FIFO sau cutover).

### Báo cáo khác

- `ReportService` doanh thu/bán chạy không tính COGS — không đổi trong 5.1.

---

## 5. D — Kiểm thử

### SQLite (đã chạy)

```bash
cd laravel
php artisan test --filter=FifoInventoryTest
```

| Case | |
|------|---|
| Phase 5 regression (8) | ✓ |
| Điều chỉnh tăng → lớ `adjustment_in` | ✓ |
| Điều chỉnh giảm FIFO + đồng bộ tồn | ✓ |
| Giảm khi thiếu lớ → rollback | ✓ |
| Hoàn partial 2 lần, giữ `fifo_cost_total` | ✓ |
| Không hoàn vượt allocation | ✓ |
| Partial multi-layer LIFO | ✓ |

**14 tests, 40 assertions — PASS**

### Chưa xác minh (cần MySQL staging)

- `lockForUpdate` dưới contention thật
- Hai đơn đồng thời cùng SKU
- Không phân bổ trùng lớ giữa session
- Rollback transaction đa connection

---

## 6. File thay đổi

| File |
|------|
| `database/migrations/2026_11_27_210000_fifo_hardening_phase_5_1.php` |
| `app/Services/Inventory/FifoInventoryService.php` |
| `app/Services/InventoryService.php` |
| `app/Services/AdminDashboardService.php` |
| `app/Support/Inventory/FifoLayerSource.php` |
| `app/Models/InventoryCostLayer.php`, `OrderItemCostAllocation.php` |
| `tests/Feature/Inventory/FifoInventoryTest.php` |

---

## 7. E — Bảo toàn dữ liệu (xác nhận)

- Không rewrite `order_items` đơn cũ.
- Không chạy migration trên staging/production trong session này.
- Không tạo lô giả kiểu receipt cho điều chỉnh.
- Không xóa `stock_movements`.
- `writeMovement` trả về `id` (nội bộ) — không đổi schema movement.

---

## 8. Rủi ro còn lại

1. **Lệch tồn vs lớ trước backfill/adjust** — giảm tồn FIFO sẽ từ chối thay vì “âm thầm” lệch thêm.
2. **Partial return chưa gắn luồng admin/storefront** — chỉ tested ở service.
3. **MySQL concurrency** — chưa stress-test.
4. **Migration 5.1 chưa deploy** — production không có `qty_restored`; code partial yêu cầu cột này.

---

## 9. Đề xuất Phase 6 (chưa triển khai)

1. **Migrate staging:** backup → Phase 2 price approval → Phase 5 FIFO → Phase 5.1 hardening → smoke nhập/bán/điều chỉnh/hủy.
2. **Trang đối chiếu:** `variant.stock` vs `SUM(qty_remaining)` + nút “tạo lớ điều chỉnh” có kiểm soát.
3. **Hoàn hàng UI:** admin giảm số lượng dòng / RMA → `restorePartialForOrderItem` + `restoreForOrder` đúng `qty`.
4. **MySQL stress test:** 2 checkout song song cùng SKU; assert không double-allocate.
5. **Báo cáo P&amp;L mở rộng:** tách lợi nhuận dự kiến (list − variant cost) vs thực tế (completed − FIFO COGS); voucher/discount giữ logic hiện tại.
6. **Production cutover checklist:** legacy_opening disclaimer, training điều chỉnh tồn, monitor COGS dashboard sau go-live.

---

*Phase 5.1 code-complete + PHPUnit (SQLite). Không thay đổi dữ liệu production.*
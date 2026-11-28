# Phase 5 — FIFO giá vốn hàng bán

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phase trước:** [STOCK_RECEIPT_PRICE_APPROVAL_PHASE_4_REPORT.md](./STOCK_RECEIPT_PRICE_APPROVAL_PHASE_4_REPORT.md)  
**Phạm vi:** Lớp tồn FIFO + phân bổ `order_items` — **chưa** migrate staging/production.

---

## 1. Audit luồng hiện tại (trước Phase 5)

| Luồng | Ghi tồn | Ghi giá vốn (trước FIFO) |
|--------|---------|---------------------------|
| **Nhập kho xác nhận** | `InventoryService::receiveStock` (+movement `receipt`) | Cập nhật `product_variants.cost_price` = giá nhập **mới nhất** |
| **Đặt hàng** (`CheckoutService::place`) | `deductForOrder` trước khi tạo dòng | `order_items.cost_price` = `variant.cost_price` tại thời điểm đặt |
| **COD / chuyển khoản** | Giống nhau khi `place` | Giống nhau — stock trừ ngay, không phụ thuộc thanh toán |
| **Hủy đơn (khách/admin)** | `restoreForOrder` (+movement) | **Không** đổi `cost_price` đã lưu trên dòng cũ |
| **Xóa dòng đơn admin** | `releaseLine` nếu đơn `new` | Không sửa lịch sử cost dòng đã xóa |
| **Kiểm kê / điều chỉnh** | `adjustStock` (movement `adjustment`) | Không tạo lô FIFO |
| **Phiếu nhập nháp** | Không đổi tồn | — |

**Kết luận audit:** Giá vốn bán thực tế chưa theo lô; một SKU nhiều giá nhập bị “đè” bởi `cost_price` biến thể. Movement không phân biệt lô.

---

## 2. Schema Phase 5

| Bảng / cột | Mô tả |
|------------|--------|
| `inventory_cost_layers` | Lô tồn: `variant_id`, `stock_receipt_item_id` (nullable), `source_type`, `qty_initial/remaining`, `unit_cost`, `received_at`, `status` |
| `order_item_cost_allocations` | Chi tiết phân bổ: `order_item_id`, `cost_layer_id`, `qty`, `unit_cost`, `line_cost` |
| `order_items.fifo_cost_total` | Tổng giá vốn FIFO dòng (đơn mới sau migrate) |
| `order_items.cost_method` | `fifo` \| `legacy_variant` \| NULL (đơn cũ) |

**Migration:** `database/migrations/2026_11_27_200000_add_fifo_inventory_cost_layers.php`

### Legacy / opening inventory

- `up()` tạo **một lớp / biến thể** có `stock > 0`: `source_type = legacy_opening`, `unit_cost = product_variants.cost_price`, **không** `stock_receipt_item_id`.
- Minh bạch: đây **không** phải lịch sử nhập thật — chỉ cho phép FIFO vận hành sau cutover.
- **Không** chạy trên production trong Phase 5 (theo chỉ đạo).

### Nguồn lô mới

- Mỗi dòng phiếu nhập xác nhận → một lớp `source_type = receipt` gắn `stock_receipt_item_id`.

---

## 3. Luồng phân bổ

```
Nhập kho → receiveStock → inventory_cost_layers (+qty)
Đặt hàng → deductForOrder → tạo order_item → FifoInventoryService::allocateForOrderItem
           (ORDER BY received_at, id LOCK) → order_item_cost_allocations
           → fifo_cost_total, cost_price (đơn giá TB dòng)
Hủy / hoàn kho → restoreForOrderItem (hoàn qty_remaining lô) → restoreForOrder
```

- **COD vs QR:** Không tách — tồn trừ lúc `place` (đơn `new`), FIFO ghi cùng lúc.
- **Đơn cũ:** `cost_method` NULL / `legacy_variant` — **không** sửa `cost_price` đã lưu.
- **Báo cáo:**
  - Lợi nhuận dự kiến: giá bán − `variant.cost_price` (như cũ).
  - Lợi nhuận thực tế (đơn FIFO): doanh thu dòng − `fifo_cost_total`.

---

## 4. File thay đổi

| File |
|------|
| `app/Services/Inventory/FifoInventoryService.php` |
| `app/Models/InventoryCostLayer.php`, `OrderItemCostAllocation.php` |
| `app/Support/Inventory/FifoLayerSource.php` |
| `app/Services/InventoryService.php` — tạo lớp khi nhập |
| `app/Services/StockReceiptService.php` — truyền `stock_receipt_item_id` |
| `app/Services/CheckoutService.php` — phân bổ FIFO khi có bảng |
| `app/Services/OrderAdminService.php` — hoàn lớp khi hủy/hoàn dòng |
| `app/Models/OrderItem.php` — `fifo_cost_total`, `cost_method` |
| `tests/Feature/Inventory/FifoInventoryTest.php` |

---

## 5. Nghiệp vụ đặc biệt (xử lý / giới hạn)

| Tình huống | Xử lý |
|-----------|--------|
| Điều chỉnh tồn | Chỉ movement; **không** tự sinh lô (có thể lệch tổng lớp vs `variant.stock` — cần tool đối chiếu Phase 6) |
| Hoàn một phần dòng | `restoreForOrderItem` hiện **full dòng**; hoàn từng phần chi tiết → Phase 6 |
| Hai đơn đồng thời | `lockForUpdate` trên lớp trong transaction đặt hàng; **chưa** stress-test MySQL |
| Thiếu lô (FIFO bật) | `place` fail — không bán vượt lô |
| FIFO tắt (chưa migrate) | Hành vi cũ: `cost_price` biến thể |

---

## 6. Kiểm thử (SQLite)

```bash
cd laravel
php artisan test --filter=FifoInventoryTest
php artisan test --filter=StockReceiptPhase3Test
```

| Case | Test |
|------|------|
| Bán qua nhiều lô (10+2 = 6.2M) | ✓ `example multi layer` |
| Một lô | ✓ `single layer sale` |
| Hủy hoàn lớp | ✓ `restore after cancel` |
| Vượt tồn lô | ✓ `cannot allocate more than layers` |
| Nhập tạo lớp | ✓ `receive stock creates fifo layer` |
| Legacy đánh dấu riêng | ✓ `legacy opening layer` |
| Rollback allocate | ✓ `allocate failure rolls back` |
| Tồn lô sau bán | ✓ `layer remaining qty` |

**Chưa test tự động:** concurrent 2 orders (MySQL), COD/QR E2E, partial return, đối chiếu dashboard COGS.

---

## 7. Rủi ro

1. **Chưa migrate** — production vẫn `legacy_variant`.
2. **legacy_opening** — giá vốn lô cũ chỉ đúng mức `cost_price` snapshot, không phải FIFO lịch sử thật.
3. **Điều chỉnh tồn** — không cập nhật lớp → cần báo cáo lệch trước go-live.
4. **Tổng `qty_remaining` vs `variant.stock`** — sau cutover nên có job đối chiếu (Phase 6).

---

## 8. Đề xuất Phase 6

1. Trang admin đối chiếu tồn vs lớp FIFO + cảnh báo lệch.
2. Hoàn hàng một phần theo `order_item_cost_allocations`.
3. Báo cáo lãi/lỗ dùng `fifo_cost_total` + trạng thái đơn (chỉ completed = doanh thu thực).
4. Migrate staging: backup → Phase 2 → Phase 5 → smoke nhập/bán/hủy.
5. Stress test concurrency MySQL.

---

*Phase 5 code-complete + PHPUnit (SQLite). Không thay đổi dữ liệu production.*
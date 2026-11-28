# Phase 6C.1.1 — Partial Return Inventory Consistency Fix

**Ngày:** 2026-11-27  
**Tham chiếu:** [6C.1 Smoke](./STOCK_RECEIPT_FIFO_PHASE_6C_1_FUNCTIONAL_SMOKE_REPORT.md)

---

## Kết luận: **PASS**

Hoàn một phần đồng bộ **layers + `product_variants.stock` + `stock_movements`**; hủy đơn FIFO **không** cộng kho hai lần.

---

## 1. Audit (trước sửa)

| Thành phần | Vấn đề |
|------------|--------|
| `restorePartialForOrderItem` | Chỉ tăng `qty_remaining` lớ, không `restoreForOrder` |
| `CheckoutService::releaseStock` | `restoreForOrderItem` + `restoreForOrder(full qty)` → **double stock** khi FIFO |
| `OrderAdminService::releaseLine` | Giống checkout |
| `qty_restored` | Ghi nhận hoàn FIFO; dùng làm **returned qty** |

---

## 2. Thay đổi code

| File | Thay đổi |
|------|----------|
| `FifoInventoryService` | `returnedQtyForOrderItem()`; `restorePartialForOrderItem()` trong `DB::transaction`, lock dòng đơn + variant, layers rồi `InventoryService::restoreForOrder`, `assertLayersMatchStock`; tách `restorePartialLayersLocked()` |
| `FifoInventoryService::restoreForOrderItem` | Transaction; gọi partial (đã gồm stock) cho phần còn lại |
| `CheckoutService::releaseStock` | FIFO dòng: chỉ `restoreForOrderItem`; legacy: `restoreForOrder` |
| `OrderAdminService::releaseLine` | Giống checkout |
| `tests/Feature/Inventory/FifoInventoryTest.php` | +4 test, cập nhật test partial/cancel |

**Không migration mới** — dùng `qty_restored` + movement.

---

## 3. Hành vi sau sửa

### Hoàn một phần

1. Lock `order_items` + allocations + layers.  
2. Kiểm tra `restorable` **trong** transaction.  
3. Khôi phục lớ (LIFO allocation).  
4. Lock variant → `restoreForOrder` (movement `in`, ref order).  
5. `assertLayersMatchStock`.  
6. **Không** đổi `fifo_cost_total`.

### Hủy đơn (dòng `cost_method = fifo`)

- `restoreForOrderItem` hoàn phần FIFO **còn lại** (kèm stock).  
- **Không** gọi thêm `restoreForOrder` full qty.

### Return quantity

- `returnedQtyForOrderItem()` = `SUM(qty_restored)` trên allocations.

---

## 4. Test SQLite — **17 passed**

| Test | Mục đích |
|------|----------|
| `partial_restore_syncs_stock_with_layer_sum` | stock = layer sau partial |
| `partial_restore_twice_*` | Nhiều lần hoàn + stock |
| `restore_for_order_item_after_partial_*` | Hủy phần còn: 1 movement thêm, stock = 10 |
| `partial_restore_rolls_back_when_stock_restore_fails` | Mock `restoreForOrder` fail → layers/qty_restored không đổi |
| Các test Phase 5/5.1/6 | Regression |

```bash
cd laravel && php artisan test --filter=FifoInventoryTest
```

---

## 5. Test MySQL staging (`webshop_fifo_staging`)

```bash
php storage/framework/run_fifo_phase_6c_1_1_staging.php
```

| Check | Kết quả |
|-------|---------|
| Partial 2 / qty 5, stock 5→7 | stock = layer = **7** |
| Movement | +**1** |
| `returnedQty` | **2** |
| `restoreForOrderItem` (phần còn) | stock = layer = **10** |
| Cleanup marker | OK |

---

## 6. SQL đối chiếu (sau partial thành công)

```sql
-- Trên staging, variant test tại thời điểm kiểm tra:
SELECT v.stock, COALESCE(SUM(l.qty_remaining),0) AS layer_sum
FROM product_variants v
LEFT JOIN inventory_cost_layers l ON l.variant_id = v.id
WHERE v.sku = 'FIFO_PHASE_6C_1_1-SKU'
GROUP BY v.id, v.stock;
```

Kỳ vọng: `stock = layer_sum`.

---

## 7. Cảnh báo còn lại

- **UI admin** hoàn partial — chưa; gọi service từ API/admin sau.  
- **Legacy** dòng (`cost_method` không fifo) — vẫn `restoreForOrder` full khi hủy.  
- **Concurrency** — chưa stress MySQL.  
- **Bảng return history riêng** — dùng `stock_movements` + `qty_restored`; không thêm bảng mới.

---

## 8. Điều kiện PASS (đạt)

- [x] `stock = SUM(qty_remaining)` sau hoàn thành công.  
- [x] Không hoàn vượt / trùng (qty_restored + transaction).  
- [x] `fifo_cost_total` giữ nguyên.  
- [x] Hủy sau partial không double stock.  
- [x] Rollback khi stock fail.

---

*Không cutover production. Không UI. Không migration.*
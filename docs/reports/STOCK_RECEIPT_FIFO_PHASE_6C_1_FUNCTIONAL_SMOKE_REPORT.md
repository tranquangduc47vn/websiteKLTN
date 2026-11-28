# Phase 6C.1 — FIFO Functional Smoke Test

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Database:** `webshop_fifo_staging` (MySQL)  
**Tham chiếu:** [6B.1 Staging Setup](./STOCK_RECEIPT_FIFO_PHASE_6B_1_STAGING_SETUP_REPORT.md)  
**Marker dữ liệu test:** `FIFO_PHASE_6C`

---

## Kết luận: **PASS WITH WARNINGS**

| Mục | Kết quả |
|-----|---------|
| Nhập 2 lô FIFO | **PASS** |
| Điều chỉnh tăng/giảm + `adjustment_in` | **PASS** |
| Đặt hàng (`CheckoutService::place`) + allocation | **PASS** |
| Hủy đơn (`CheckoutService::cancel`) | **PASS** |
| Hoàn một phần (service layer) | **PASS** (cảnh báo tồn vật lý) |
| Rollback allocate | **PASS** |
| Cleanup marker | **PASS** |
| Concurrency MySQL | **Không test** (ngoài phạm vi) |
| `webshop` production | **Không ghi** |

**Cảnh báo:** `restorePartialForOrderItem` chỉ hoàn **lớ FIFO**, không tự hoàn `product_variants.stock` — sau partial test có thể `stock` ≠ `SUM(qty_remaining)` cho đến khi nối luồng hoàn kho vật lý (đã biết, UI Phase sau).

---

## 1. An toàn

- Mọi bước: `SELECT DATABASE() = webshop_fifo_staging`.
- Fixture riêng: `products.code = FIFO_PHASE_6C_SMOKE`, SKU `FIFO_PHASE_6C-V1`, user `fifo_phase_6c@test.invalid`.
- **Không** sửa đơn/tồn restore từ production (order #1–36, movement #74, …).
- Cuối script: xóa chỉ bản ghi marker (`marker_orders_left = 0`, `marker_products_left = 0`).

**Chạy lại:**

```bash
cd laravel
php storage/framework/run_fifo_phase_6c1_smoke.php
```

Artefact: `storage/framework/fifo_6c1_smoke_output.json`

---

## 2. Kiểm thử nhập hàng

**Luồng:** `StockReceiptService::createConfirmed` × 2 (lô A, lô B).

| Bước | Trước | Sau | SQL / kiểm tra |
|------|-------|-----|----------------|
| Lô A 10 × 100 | stock 0, lớ 0 | stock 10 | 1 lớ `source_type=receipt`, `unit_cost=100` |
| Lô B 10 × 120 | stock 10 | stock 20 | 2 lớ receipt, FIFO order by `received_at`,`id` → 100 rồi 120 |

**Đối chiếu:** `SUM(qty_remaining)=20` = `variant.stock`.

---

## 3. Kiểm thử điều chỉnh tồn

### Tăng +2

| | Giá trị |
|---|--------|
| Stock | 20 → **22** |
| Lớ mới | `adjustment_in`, qty 2, `source_reference_id` → `stock_movements.id` (type `adjust`) |
| Không có | `stock_receipt_item_id` / phiếu mua giả |

### Giảm −3 (FIFO consume)

| | Giá trị |
|---|--------|
| Stock | 22 → **19** |
| Lô cũ nhất (receipt 100) | `qty_remaining` 10 → **7** |
| Lô 120 | vẫn **10** |
| `adjustment_in` | không đổi **2** |

**Đối chiếu:** `stock === SUM(qty_remaining)` = 19.

---

## 4. Kiểm thử bán hàng

**Luồng:** `CheckoutService::place` (COD), qty **12**.

| Kiểm tra | Kết quả |
|----------|---------|
| Trừ stock | 19 → **7** |
| `cost_method` | `fifo` |
| `fifo_cost_total` | **1300** (= 7×100 + 5×120 sau adjust −3) |
| Allocations | **2** dòng: 700 + 600 |
| Lô đầu tiết hết | receipt@100 → `qty_remaining=0` |

**SQL logic:** allocate `ORDER BY received_at, id`.

---

## 5. Hủy và hoàn một phần

### Hoàn một phần (`FifoInventoryService::restorePartialForOrderItem`)

- Đơn test qty 5, hoàn 2 → `qty_restored=2`, **`fifo_cost_total` không đổi**.
- Hoàn vượt (10) → **exception** «Không thể hoàn…».
- Hoàn trùng sau khi hết phần còn lại → trả **0**, stock **không** tăng thêm.

**Cảnh báo:** chỉ lớ FIFO tăng; `variant.stock` **không** tăng theo partial (đặt hàng đã trừ kho). Trạng thí sau partial: `stock` có thể **<** tổng lớ.

### Hủy đơn (`CheckoutService::cancel`, qty 1)

- Snap stock + lớ **trước** và **sau** hủy **khớp nhau** (hoàn đủ stock + allocation qua `releaseStock`).

---

## 6. Rollback

| Bước | Kết quả |
|------|---------|
| `allocateForOrderItem(…, 99999)` trong transaction | Exception «thiếu …» |
| Snap lớ / stock sau | **Không đổi** vs trước |
| `order_item_cost_allocations` count | **Không tăng** |

---

## 7. Cleanup

| Đã xóa (marker) | Số lượng |
|-----------------|----------|
| `stock_receipts` (note marker) | 2 |
| Orders (note/email marker) | 3 |
| Product + variant test | 1 + 1 |
| User test | 1 |

Legacy trên staging (29 đơn restore, movement #74, …): **giữ nguyên**.

---

## 8. Chưa kiểm chứng

- Hai đơn đồng thời cùng SKU (MySQL lock).
- Hoàn một phần + đồng bộ tồn vật lý (chờ UI/admin).
- E2E qua browser.

---

## 9. Bước tiếp

1. Smoke hoàn partial gắn `restoreForOrder` + qty (Phase UI).
2. Concurrency test staging (6C.2 hoặc tương đương).
3. Quyết định cutover `webshop` (ngoài phạm vi).

---

*Phase 6C.1 — MySQL staging smoke hoàn tất; kết luận PASS WITH WARNINGS do partial restore chưa đồng bộ stock vật lý.*
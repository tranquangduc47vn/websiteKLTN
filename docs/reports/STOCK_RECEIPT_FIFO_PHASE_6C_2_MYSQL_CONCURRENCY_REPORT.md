# Phase 6C.2 — MySQL FIFO Concurrency Test

**Ngày:** 2026-11-27  
**Database:** `webshop_fifo_staging` (duy nhất)  
**Fixture marker:** `FIFO_PHASE_6C_2`  
**Tham chiếu:** [6C.1.1 Partial return](./STOCK_RECEIPT_FIFO_PHASE_6C_1_1_PARTIAL_RETURN_FIX_REPORT.md)

---

## Kết luận: **PASS**

Đã chạy **2 PHP process độc lập / case** (mỗi process = connection MySQL riêng), đồng bộ bằng `flock` trên file barrier. Không oversell, không over-return, stock khớp FIFO layers sau mỗi case. **`webshop` không bị ghi** (13 sản phẩm trước/sau giữ nguyên). Không thấy deadlock/lock timeout.

---

## 1. Audit (read-only, trước test)

| Thành phần | Khóa / transaction | Rủi ro concurrency |
|------------|-------------------|----------------------|
| `CheckoutService::place` | `DB::transaction`; `deductByVariant` sort `variant_id`; `deductForOrder` → `lockForUpdate` variant; `allocateForOrderItem` → `lockForUpdate` layers (`received_at`, `id`) | Hai checkout cùng variant: serialize trên variant + FIFO; thất bại allocate → rollback cả deduct |
| `InventoryService::deductForOrder` | Lock variant, kiểm tra `stock >= qty` | Không oversell vật lý nếu lock giữ đến commit |
| `FifoInventoryService::allocateForOrderItem` | Lock tất cả layer còn dư theo thứ tự FIFO | Thiếu layer → exception → rollback checkout |
| `FifoInventoryService::restorePartialForOrderItem` | Transaction; lock `order_items`; `restorePartialLayersLocked`; lock variant; `restoreForOrder` | Hai partial: serialize trên `order_items`; `restorable` check trong transaction |
| `InventoryService::adjustStock` | Transaction; lock variant; FIFO consume/increase; `assertLayersMatchStock` | Cùng variant với checkout: serialize trên variant lock |
| `restoreForOrderItem` / `returnedQtyForOrderItem` | Full restore gọi partial cho phần còn; returned = `SUM(qty_restored)` | Đã harden 6C.1.1 — không double stock |

**Không chỉnh logic production** trong phase này (chưa có lỗi tái hiện).

---

## 2. Cách chạy concurrency

| Hạng mục | Giá trị |
|----------|---------|
| Orchestrator | `laravel/storage/framework/run_fifo_phase_6c2_concurrency.php` |
| Worker | `laravel/storage/framework/fifo_6c2_worker.php` |
| PHP binary | `C:\ServBay\packages\php\current\php.exe` |
| Process / case | **2** (`proc_open`, cwd riêng, bootstrap Laravel riêng → connection pool riêng) |
| Đồng bộ | Parent `flock(LOCK_EX)` trên `fifo_6c2_barrier_<mode>.lock` → spawn workers → `usleep(150ms)` → `LOCK_UN` → workers chờ barrier rồi chạy |
| Kết quả JSON | `laravel/storage/framework/fifo_6c2_concurrency_report.json` |

```bash
cd laravel
php storage/framework/run_fifo_phase_6c2_concurrency.php
```

Mỗi case: `SELECT DATABASE()` phải là `webshop_fifo_staging`; cleanup marker giữa các case.

---

## 3. Case A — Hai checkout đồng thời

**Fixture:** stock = FIFO layer sum = **5**; mỗi worker checkout qty **4** (tổng 8 > 5).

| Worker | Kết quả |
|--------|---------|
| Slot 0 | **Thành công** — order #1316, sold 4 |
| Slot 1 | **Thất bại** — còn 1 tồn (validate cart / không đủ kho) |

**SQL đối chiếu (sau case):**

```sql
-- stock vs layers (variant fixture Case A)
SELECT pv.stock, COALESCE(SUM(icl.qty_remaining), 0) AS layer_sum
FROM product_variants pv
LEFT JOIN inventory_cost_layers icl ON icl.variant_id = pv.id
WHERE pv.sku LIKE 'FIFO_PHASE_6C_2_A%'
GROUP BY pv.id, pv.stock;
-- Kết quả chạy: stock=1, layer_sum=1
```

| Tiêu chí | Kết quả |
|----------|---------|
| Oversell | **Không** (sold_qty=4, stock=1) |
| Layer / stock âm | **Không** |
| `stock = SUM(qty_remaining)` | **Có** |
| Checkout thành công | **1** (≤1 mong đợi) |

**PASS**

---

## 4. Case B — Hai partial return đồng thời

**Fixture:** checkout 6 / 10 (order_item #633), hai worker `restorePartialForOrderItem(4)`.

| Worker | Kết quả |
|--------|---------|
| Slot 0 | restored **4** |
| Slot 1 | **Lỗi:** chỉ còn 2 restorable (không over-return) |

| Kiểm tra | Giá trị |
|----------|---------|
| `returnedQtyForOrderItem` | 4 (≤ 6) |
| `fifo_cost_total` | 600.00 → 600.00 |
| `SUM(qty_change)` movement partial | 4 |
| Inbound movements thêm | 1 |
| stock / layers | 8 / 8 |

**PASS**

---

## 5. Case C — Checkout và điều chỉnh kho đồng thời

**Fixture:** stock 10; worker 0 checkout **3**; worker 1 `adjustStock` → target **6**.

Thứ tự hoàn tất: adjust → 6, checkout → **3** (final).

| Tiêu chí | Kết quả |
|----------|---------|
| stock âm / layer âm | **Không** |
| `stock = layer_sum` (master reconciliation) | **3 = 3** |
| sold_qty | 3 |

**PASS** — không mất cập nhật; FIFO assert sau adjust.

---

## 6. Case D — Deadlock / timeout

| Mục | Kết quả |
|-----|---------|
| Deadlock (1213) / lock wait timeout | **Không quan sát** trong stdout/stderr workers |
| Thứ tự khóa | Documented trong audit §1; allocate/consume FIFO theo `received_at,id` |
| Retry | **Không thêm** — chưa cần cho hành vi đã đo |

**PASS** (observation only; không ép deadlock).

---

## 7. Lỗi / ghi chậm trong harness (đã xử lý)

| Vấn đề | Xử lý |
|--------|--------|
| Assertion Case B `movements_added === returned` | Sai nghiệp vụ — một movement có `qty_change=4`. Đổi sang `SUM(qty_change)` theo note partial = returned |
| Cột `stock_movements.type` | Staging dùng `movement_type` — đã sửa orchestrator |

---

## 8. Cleanup & an toàn `webshop`

| Kiểm tra | Kết quả |
|----------|---------|
| Sản phẩm marker còn lại | **0** |
| `webshop.products` count | **13** (baseline = after) |
| FIFO tables trên `webshop` | Không có (schema chưa migrate) |
| Migration / truncate | **Không chạy** |

---

## 9. Tiêu chí PASS (checklist)

- [x] Không oversell (Case A)
- [x] Không over-return (Case B)
- [x] Không double movement/allocation sai lệch qty (Case B)
- [x] Không stock/layer âm
- [x] `product_variants.stock = SUM(inventory_cost_layers.qty_remaining)` sau case thành công
- [x] Transaction thất bại checkout → không order thừa (Case A slot 1)
- [x] Cleanup marker sạch
- [x] `webshop` không đổi
- [x] Concurrency thật trên **MySQL staging**, không chỉ SQLite / tuần tự một connection

---

## 10. Tệp bổ sung (dev tooling, không production)

- `laravel/storage/framework/fifo_6c2_bootstrap.php`
- `laravel/storage/framework/fifo_6c2_worker.php`
- `laravel/storage/framework/run_fifo_phase_6c2_concurrency.php`
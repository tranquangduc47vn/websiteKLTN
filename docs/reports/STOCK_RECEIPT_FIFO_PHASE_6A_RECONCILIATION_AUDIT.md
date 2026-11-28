# Phase 6A — FIFO Inventory Reconciliation Audit

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Tham chiếu:** [Phase 5](./STOCK_RECEIPT_FIFO_PHASE_5_REPORT.md) · [Phase 5.1](./STOCK_RECEIPT_FIFO_PHASE_5_1_HARDENING_REPORT.md)  
**Phạm vi:** Chỉ đọc dữ liệu — **không** migration, **không** ghi DB.

---

## Kết luận

| Verdict | **PASS WITH WARNINGS** |
|---------|-------------------------|
| MySQL | Kết nối được (read-only) |
| Đối chiếu tồn vs lớ FIFO | **Không thực hiện được** — bảng Phase 5 chưa tồn tại trên DB được audit |
| Đối chiếu allocation / COGS FIFO | **Không thực hiện được** — cùng lý do |
| Đối chiếu movements + COGS legacy | **Đã thực hiện** trên dữ liệu hiện có |
| Code vs migration | **Tương thích** — runtime FIFO **tắt** cho đến khi migrate |

**Không** kết luận “đối chiếu FIFO thành công” trên production. Sau migrate staging, **bắt buộc** chạy lại audit (script read-only bên dưới).

---

## 1. Database và môi trường đã kiểm tra

| Mục | Giá trị |
|-----|---------|
| `APP_ENV` | `local` |
| Driver | `mysql` |
| Host / port | `127.0.0.1` / `3306` |
| Database | **`webshop`** (theo `.env` Laravel local — dữ liệu thật) |
| Kết nối | OK (PDO) |
| Thao tác | `SELECT` only qua `storage/framework/fifo_phase_6a_readonly_audit.php` |
| Thời điểm snapshot | `2026-11-27T15:45:32+00:00` |

**Không** ghi credential. **Không** dùng SQLite để kết luận đối chiếu production.

### Trạng thái migration (đọc `migrate:status`)

| Migration | Trên `webshop` |
|-----------|----------------|
| `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | **Pending** |
| `2026_11_27_200000_add_fifo_inventory_cost_layers` | **Pending** |
| `2026_11_27_210000_fifo_hardening_phase_5_1` | **Pending** |

---

## 2. Schema thực tế vs code

| Đối tượng | Trên `webshop` | Code Phase 5/5.1 kỳ vọng |
|-----------|----------------|---------------------------|
| `inventory_cost_layers` | **Không** | Có sau Phase 5 |
| `order_item_cost_allocations` | **Không** | Có sau Phase 5 |
| `order_items.fifo_cost_total` | **Không** | Có sau Phase 5 |
| `order_items.cost_method` | **Không** | Có sau Phase 5 |
| `qty_restored`, `source_reference_*` | **Không** | Có sau Phase 5.1 (phụ thuộc bảng lớ) |

**`FifoInventoryService::isEnabled()`** → `false` trên DB này → ứng dụng giữ hành vi **legacy** (COGS `qty × cost_price`, nhập kho không tạo lớ, điều chỉnh không đụng FIFO).

---

## 3. Đối chiếu tồn kho × FIFO layers

| Chỉ số | Giá trị |
|--------|---------|
| Variants đối chiếu | **86** (toàn bộ `product_variants`) |
| Khớp stock = `SUM(qty_remaining)` | **N/A** (không có lớ) |
| Không khớp | **N/A** |
| Variants `stock > 0` | **45** |
| Variants có tồn nhưng không lớ | **45** (mọi variant có tồn — vì **0** lớ) |
| Layer còn qty nhưng variant `stock = 0` | **N/A** |

### Layer theo `source_type`

| source_type | Số lớ | Tổng qty_remaining |
|-------------|-------|---------------------|
| *Không có bảng* | 0 | 0 |

### Bất thường lớ (qty âm, remaining > initial, status lạ)

**Không đánh giá được** — bảng absent.

### Ghi chú nghiệp vụ (read-only movements)

- Tổng tồn hệ thống: **288** đơn vị (`SUM(stock)`).
- Sau Phase 5 `up()`, migration sẽ backfill **`legacy_opening`** (một lớ/biến thể có `stock > 0`) — **chưa** chạy trên DB này; cần audit lại ngay sau migrate staging.

---

## 4. Đối chiếu stock movements

Tổng hợp read-only `stock_movements`:

| movement_type | reference_type | Số bản ghi | Tổng qty_change |
|---------------|----------------|------------|-----------------|
| in | receipt | 55 | +338 |
| out | order | 38 | −75 |
| in | order | 10 | +20 (hoàn kho đơn) |
| adjust | adjustment | 1 | +5 |

### Nguồn FIFO / movement (Phase 5.1)

| Kiểm tra | Kết quả |
|----------|---------|
| Lớ `adjustment_in` + `source_reference_*` | **N/A** — chưa migrate |
| Movement `adjust` (+5) có lớ tương ứng | **Không** (FIFO chưa bật lịch sử) — **không phải lỗi code** trên schema cũ |
| Movement nhập `receipt` = phiếu mua | **55** movement — đúng nghiệp vụ; sau migrate mỗi dòng nhập **mới** (có `stock_receipt_item_id`) mới tạo lớ `receipt` |
| Movement hoàn `in` + `order` | 10 — vật lý tăng tồn; sau migrate cần đối chiếu với `restoreForOrderItem` / allocation |

**Không** coi mọi movement `in` là một lô mua — đúng với thiết kế Phase 5.

---

## 5. Đối chiếu order allocations

| Chỉ số | Giá trị |
|--------|---------|
| Tổng `order_items` | **36** |
| `cost_method = fifo` | **0** (cột chưa tồn tại → toàn legacy) |
| Legacy / NULL cost_method | **36** |
| FIFO thiếu allocation | **N/A** |
| Allocation trùng / vượt qty bán | **N/A** |
| `qty_restored` / hoàn một phần | **N/A** |
| Xác minh partial không đổi `fifo_cost_total` | **N/A** (chỉ đã test SQLite trong Phase 5.1) |

Đơn cũ tiếp tục **`qty × cost_price`** trên dòng — phù hợp chỉ đạo Phase 5.

---

## 6. Dashboard COGS và inventory value

### Công thức trong code (`AdminDashboardService`)

- **COGS (`sumCogs`):** Nếu có cột FIFO → `CASE fifo … fifo_cost_total ELSE qty×cost_price`; hiện tại trên `webshop` chỉ nhánh legacy.
- **Inventory value:** Nếu có `inventory_cost_layers` → `SUM(qty_remaining × unit_cost)`; hiện tại → `SUM(stock × cost_price)` active variants.

### Số liệu read-only (toàn bộ đơn `completed`)

| Chỉ số | Giá trị (VND) |
|--------|----------------|
| COGS theo công thức dashboard hiện tại | **9,208,000** |
| COGS `qty × cost_price` (cùng kết quả khi chưa FIFO) | **9,208,000** |
| Nguy cơ double-count FIFO+legacy | **0** (không có dòng FIFO) |
| Giá trị tồn (active, `stock × cost_price`) | **55,329,010** |
| Giá trị tồn theo lớ | **N/A** |

### Lợi nhuận dự kiến vs thực tế

| Loại | Trên dashboard hiện tại |
|------|-------------------------|
| **Thực tế (completed)** | Doanh thu completed − COGS (legacy) |
| **Dự kiến từng SKU** | Không có KPI riêng “list − variant cost” trong `sumCogs`; vẫn dùng snapshot `cost_price` trên dòng đơn |

Sau cutover FIFO: lợi nhuận gộp kỳ sẽ phản ánh `fifo_cost_total` trên đơn mới; đơn completed trước cutover giữ legacy — **chưa** có dữ liệu FIFO để đối chiếu chênh lệch thực tế vs dự kiến trên DB này.

---

## 7. Rà soát code và migration (không chạy migrate)

| Thành phần | Đánh giá |
|------------|----------|
| `FifoInventoryService` | Bật theo schema; allocate / restore / partial / adjust hooks an toàn khi bảng absent |
| `InventoryService::adjustStock` | FIFO chỉ khi `isEnabled()`; rollback khi lệch lớ |
| `InventoryService::receiveStock` | Lớ chỉ khi có `stock_receipt_item_id` |
| `CheckoutService::place` | Allocate trong transaction đặt hàng; legacy cost khi FIFO tắt |
| `OrderAdminService` / hủy đơn | `restoreForOrderItem` khi FIFO bật |
| `AdminDashboardService` | COGS và inventory value có nhánh schema-aware |
| Phase 5 migration | `legacy_opening` backfill chunk — **sẽ** tạo lớ cho 45 variant có tồn khi chạy |
| Phase 5.1 migration | Phụ thuộc bảng Phase 5; thêm `qty_restored`, `source_reference_*` |

**Tương thích:** Code deploy trên `webshop` **không đổi** hành vi cho đến migrate. **Rủi ro sau migrate:** điều chỉnh tồn lịch sử (+5) không có lớ `adjustment_in` → có thể lệch lớ vs stock nếu không tool đối chiếu (Phase 6B).

---

## 8. Sai lệch cần xử lý (không tự sửa trong 6A)

| # | Sai lệch / việc | Mức | Gợi ý sau migrate staging |
|---|-----------------|-----|-----------------------------|
| 1 | **45** variant có tồn, **0** lớ FIFO | Chờ migrate | Chạy Phase 5 → verify backfill vs `stock` |
| 2 | **1** movement `adjust` +5 không có lớ | Trung bình | Đối chiếu post-migrate; cân nhắc lớ điều chỉnh thủ công có kiểm soát (Phase 6B) |
| 3 | Phase 2–5.1 migrations **Pending** trên prod-like DB | Cao | Backup → staging clone → migrate → rerun 6A |
| 4 | Không có order FIFO để test allocation vs COGS | Chờ cutover | Smoke: 1 nhập → 1 bán → đối chiếu allocation = `fifo_cost_total` |
| 5 | Inventory value dashboard sẽ **đổi công thức** khi có lớ | Thông tin | So sánh hai công thức ngay sau backfill (legacy_opening dùng `cost_price` snapshot) |

---

## 9. Chưa thể xác minh

1. Khớp từng `variant_id`: `stock` vs `SUM(qty_remaining)`.
2. Phân bố lớ theo `receipt` / `legacy_opening` / `adjustment_in`.
3. Layer âm / `remaining > initial`.
4. `fifo_cost_total` vs `SUM(allocation.line_cost)`.
5. Hoàn một phần + `qty_restored` trên dữ liệu thật.
6. `adjustment_in.source_reference_id` → `stock_movements.id`.
7. MySQL `lockForUpdate` / 2 đơn song song (cần staging + test tải).
8. COGS double-count khi có mix legacy + FIFO completed trong cùng kỳ.

---

## 10. Tóm tắt chỉ số báo cáo

| # | Chỉ số | Giá trị |
|---|--------|---------|
| 1 | DB kiểm tra | `webshop` @ 127.0.0.1:3306 |
| 2 | Variants đối chiếu | **86** |
| 3 | Khớp / không khớp tồn–lớ | **N/A** / **N/A** |
| 4 | Lớ theo source_type | **N/A** |
| 5 | Order items FIFO / legacy | **0** / **36** |
| 6 | Allocation lỗi / thiếu | **N/A** (0 lỗi có thể đếm) |
| 7 | COGS completed (legacy) | **9,208,000** |
| 8 | Inventory value (active) | **55,329,010** |

---

## 11. Tái chạy audit (read-only)

```bash
cd laravel
php storage/framework/fifo_phase_6a_readonly_audit.php
```

Artifact mẫu: `storage/framework/fifo_phase_6a_audit_output.json` (local, không commit credential).

---

## 12. Bước tiếp (ngoài phạm vi 6A)

1. Clone **staging** + backup → migrate Phase 2 → 5 → 5.1.
2. Chạy lại script 6A trên staging.
3. Tool đối chiếu lệch (UI/API) — **không** auto-fix production.
4. Stress MySQL concurrency trước cutover.

---

*Phase 6A hoàn thành: audit read-only + báo cáo. Không migration, không sửa dữ liệu `webshop`.*
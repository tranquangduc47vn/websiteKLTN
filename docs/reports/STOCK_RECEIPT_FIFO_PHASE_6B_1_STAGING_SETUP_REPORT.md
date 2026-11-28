# Phase 6B.1 — Dedicated FIFO Staging Setup

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Tham chiếu:** [6B](./STOCK_RECEIPT_FIFO_PHASE_6B_STAGING_REPORT.md) · [6A](./STOCK_RECEIPT_FIFO_PHASE_6A_RECONCILIATION_AUDIT.md)

---

## Kết luận: **PASS WITH WARNINGS**

| Hạng mục | Trạng thái |
|----------|------------|
| Tạo `webshop_fifo_staging` | **Đã tạo** (utf8mb4 / utf8mb4_0900_ai_ci) |
| Backup `webshop` | **Đã tạo** (read-only source) |
| Restore → staging | **Khớp** metrics |
| Migrate `--path` (3 file) | **Thành công** trên staging only |
| `webshop` production-like | **Không migrate** — FIFO vẫn Pending |
| Post-migrate audit | **PASS** — 86/86 variant khớp tồn–lớ |
| Cảnh báo | Script audit 6A thiếu `FROM inventory_cost_layers` — **đã sửa** (chỉ công cụ audit) |

---

## 1. Database nguồn và đích

| Vai trò | Tên | Ghi chú |
|---------|-----|---------|
| **Nguồn** | `webshop` | `.env` không đổi; chỉ đọc + logical backup |
| **Đích** | `webshop_fifo_staging` | Tạo mới trong phase này |
| Host | `127.0.0.1:3306` | User `root` (không ghi password) |

**Không** dùng `webshop_ai_model_staging` / `webshop_phase2_audit`.

---

## 2. Backup

| File | Bytes | SHA-256 |
|------|-------|---------|
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql` | 133 704 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` |
| Alias FIFO: `webshop_pre_fifo_staging_20261127-155245.sql` | 133 704 | (cùng hash — bản copy) |

- Phương thức: `run_webshop_backup.php` (PDO logical).
- `database_source`: `webshop`.
- 34 bảng, có `CREATE TABLE` + `INSERT`.
- **Không** xóa backup cũ.

---

## 3. Restore và đối chiếu (trước migrate)

| Metric | `webshop` | `webshop_fifo_staging` | Khớp |
|--------|-----------|------------------------|------|
| Bảng | 34 | 34 | ✓ |
| products | 13 | 13 | ✓ |
| product_variants | 86 | 86 | ✓ |
| orders | 29 | 29 | ✓ |
| order_items | 36 | 36 | ✓ |
| stock_receipts | 19 | 19 | ✓ |
| stock_receipt_items | 55 | 55 | ✓ |
| stock_movements | 104 | 104 | ✓ |
| migrations (rows) | 2 | 2 | ✓ |
| Tổng `SUM(stock)` | 288 | 288 | ✓ |

### Movement #74 (variant 263)

| Trường | Nguồn / staging (giống nhau) |
|--------|------------------------------|
| qty_change | +5 |
| before → after | 5 → 10 |
| note | Test kiểm kê manual |

Restore: **107** câu lệnh SQL thực thi; `restore_diff`: **[]**.

---

## 4. Migration staging (`--path` only)

Kết nối đích: `SELECT DATABASE() = webshop_fifo_staging` trước mỗi lệnh. **Không** `migrate` full; **không** VNPay / AI.

| # | File | Kết quả |
|---|------|---------|
| 1 | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` | **DONE** |
| 2 | `2026_11_27_200000_add_fifo_inventory_cost_layers.php` | **DONE** |
| 3 | `2026_11_27_210000_fifo_hardening_phase_5_1.php` | **DONE** |

### Post-migrate schema check

| Kiểm tra | Staging |
|----------|---------|
| `inventory_cost_layers` | ✓ |
| `order_item_cost_allocations` | ✓ |
| `order_items.fifo_cost_total` / `cost_method` | ✓ |
| `qty_restored` | ✓ |
| `source_reference_*` on layers | ✓ |
| `FifoInventoryService::isEnabled()` | **true** |

### `webshop` sau phase (xác minh)

- `2026_11_27_*` migrations: **Pending**.
- Không có bảng `inventory_cost_layers` trên `webshop`.
- Guard vẫn chặn `migrate` trên `webshop` nếu không có live unlock flags.

---

## 5. Post-migration audit (`fifo_phase_6a_readonly_audit.php`)

Chạy:

```bash
php storage/framework/fifo_phase_6a_readonly_audit.php webshop_fifo_staging
```

(Tham số DB — **không** sửa `.env`.)

### Tồn vs lớ FIFO

| Chỉ số | Giá trị |
|--------|---------|
| Variants | **86** |
| Khớp stock = `SUM(qty_remaining)` | **86** |
| Không khớp | **0** |
| `stock > 0` không có lớ | **0** |

### Lớ theo `source_type`

| source_type | Số lớ | sum_remaining |
|-------------|-------|---------------|
| `legacy_opening` | 45 | 288 |
| `receipt` | 0 | — |
| `adjustment_in` | **0** | — |

**Movement điều chỉnh +5:** vẫn chỉ là `stock_movements` #74; **không** có lớ `adjustment_in` trùng — đúng thiết kế (backfill gộp tồn vào `legacy_opening`, không nhân đôi +5).

### Allocation / COGS

- Order items FIFO: **0** (đơn cũ).
- Legacy: **36**.
- Layer anomalies: **0**.

---

## 6. Lỗi / cảnh báo trong phase

1. **Audit 6A SQL** — thiếu `FROM inventory_cost_layers` trong query `inventory_value` (chỉ xảy ra khi FIFO bật). Đã sửa trong `fifo_phase_6a_readonly_audit.php`; không đổi dữ liệu staging.
2. Lần chạy `run_fifo_staging_6b1.php full` đầu báo `ok: false` ở bước audit (trước khi sửa script audit); migrate và restore **đã thành công** trước đó.
3. **MySQL concurrency** — chưa test.
4. **Cutover production** — không thực hiện.

---

## 7. Artefact & tái chạy

| Script | Mục đích |
|--------|----------|
| `storage/framework/run_fifo_staging_6b1.php` | Pipeline (precheck / backup / restore / migrate / audit) |
| `storage/framework/fifo_phase_6a_readonly_audit.php [database]` | Audit read-only |
| `storage/framework/fifo_6a_staging_audit.json` | Output audit staging (local) |
| `storage/framework/fifo_6b1_run_output.json` | Log chạy full |

**Không** chạy lại `full` khi staging đã có dữ liệu — precheck sẽ **BLOCKED** (37 bảng).

---

## 8. Bước tiếp (ngoài 6B.1)

1. Smoke trên staging: nhập kho → lớ `receipt`, đặt hàng → allocation, điều chỉnh → `adjustment_in`.
2. MySQL concurrency test (2 đơn cùng SKU).
3. Báo cáo 6C / cutover plan — **không** migrate `webshop` cho đến khi operator quyết định.

---

*Phase 6B.1: staging FIFO riêng sẵn sàng kiểm thử. `webshop` không bị migrate FIFO.*
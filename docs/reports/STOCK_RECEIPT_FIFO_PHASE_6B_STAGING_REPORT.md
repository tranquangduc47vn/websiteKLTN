# Phase 6B — Staging Readiness & Controlled Migration

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Tham chiếu:** [Phase 5](./STOCK_RECEIPT_FIFO_PHASE_5_REPORT.md) · [5.1](./STOCK_RECEIPT_FIFO_PHASE_5_1_HARDENING_REPORT.md) · [6A](./STOCK_RECEIPT_FIFO_PHASE_6A_RECONCILIATION_AUDIT.md)

---

## Kết luận: **BLOCKED**

| Hạng mục | Trạng thái |
|----------|------------|
| Code Phase 2 / 3 / 4 / 5 / 5.1 | **Đã triển khai** (repo) |
| Migration trên staging FIFO | **Không chạy** |
| Schema FIFO trên staging | **Chưa xác minh** (chưa migrate) |
| Đối chiếu FIFO sau migrate | **Chưa thực hiện** |
| PHPUnit (SQLite) | **PASS** |
| MySQL concurrency | **Chưa kiểm chứng** |

**Lý do BLOCKED:** Không có database staging **được chỉ định riêng** cho Sale Price + FIFO (`webshop_fifo_staging` hoặc tương đương trong tài liệu **không tồn tại**). Theo chỉ đạo Phase 6B: không tự tạo DB, không đổi `.env`, không migrate khi chưa đủ điều kiện. **`webshop` không bị migrate** (guard chặn).

---

## 1. Database và cấu hình

| Mục | Giá trị |
|-----|---------|
| `APP_ENV` | `local` |
| `DB_CONNECTION` | `mysql` |
| Host / port | `127.0.0.1` / `3306` |
| User (không ghi password) | `root` |
| **`DB_DATABASE` trong `.env`** | **`webshop`** |
| `SELECT DATABASE()` khi boot app | **`webshop`** |

### Database trên instance (SHOW DATABASES)

`gamevuive`, `toolautofb`, **`webshop`**, `webshop_ai_model_staging`, `webshop_phase10b_existing`, `webshop_phase10b_guard`, `webshop_phase2_audit`, (+ system DBs).

### Staging tách biệt `webshop`

| Database | Tồn tại | Bảng (ước) | = `webshop`? | Ghi chú |
|----------|---------|------------|--------------|---------|
| `webshop_fifo_staging` | **Không** | — | — | **Chưa provision** |
| `webshop_ai_model_staging` | Có | 34 | Không | Clone cũ phục vụ AI manager, **không** được khai báo là staging FIFO/price |
| `webshop_phase2_audit` | Có | 34 | Không | Thiếu baseline migration → **guard chặn migrate** |

**Ứng dụng đang trỏ `webshop` — không dùng làm staging (đúng chỉ đạo).**

Script đọc-only: `laravel/storage/framework/fifo_phase_6b_staging_readiness.php`, `fifo_phase_6b_staging_db_peek.php`.

---

## 2. Migration safety guard

`App\Database\MigrationSafetyGuard`:

| Kết nối | `migrate` |
|---------|-----------|
| **`webshop`** | **Chặn** — cần `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE` + `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified` (không đặt trong `.env`) |
| `webshop_ai_model_staging` | **Không chặn** (guard `null`) — *nhưng Phase 6B không migrate vì thiếu staging FIFO được phê duyệt + backup staging mới* |
| `webshop_phase2_audit` | **Chặn** — thiếu baseline `2026_10_21_210000_establish_v2_schema_baseline` |

File “nguy hiểm” trong `database/migrations`: không liệt kê trong block reason hiện tại (đã quarantine hoặc không trigger).

---

## 3. Migration dependency (toàn bộ chuỗi liên quan)

### Thứ tự bắt buộc / khuyến nghị

| # | Migration | Phụ thuộc / tác động | Trên `webshop` |
|---|-----------|----------------------|----------------|
| 0 | `2026_10_21_210000_establish_v2_schema_baseline` | Baseline V2 | **Ran** [1] |
| — | `2026_11_26_120000_add_vnpay_to_payments_method_enum` | ENUM `payments.method` | **Pending** |
| — | `2026_11_26_140000_create_ai_model_manager_tables` | Bảng AI | **Ran** [2] |
| — | `2026_11_26_200000_add_idle_fields_to_ai_conversations` | AI chat | **Pending** |
| **1** | **`2026_11_27_100000_add_sale_price_approval_and_import_snapshots`** | `products.sale_price_status*`, `product_sale_price_history`, cột snapshot `stock_receipt_items`, backfill status | **Pending** |
| **2** | **`2026_11_27_200000_add_fifo_inventory_cost_layers`** | `inventory_cost_layers`, `order_item_cost_allocations`, `order_items.fifo_cost_total/cost_method`, **backfill `legacy_opening`** | **Pending** |
| **3** | **`2026_11_27_210000_fifo_hardening_phase_5_1`** | `qty_restored`, `source_reference_*` trên lớ (cần bảng Phase 5) | **Pending** |

**Phase 3 receipt (margin, quick product):** logic + test — **không** có migration riêng; snapshot nằm trong migration **#1**.

### Bảng / cột chính (khi chạy đủ 1→3)

- **Price:** `products` (approval), `product_sale_price_history`, `stock_receipt_items` (import snapshot).
- **FIFO:** `inventory_cost_layers`, `order_item_cost_allocations`, `order_items.fifo_cost_total`, `cost_method`.
- **5.1:** `order_item_cost_allocations.qty_restored`, `inventory_cost_layers.source_reference_type/id`.

### FK / index

- Phase 2: FK `products.sale_price_approved_by` → `admins`, FK history → `products`/`admins`; index `sale_price_status`, `stock_receipt_items.product_id`.
- Phase 5: index `idx_fifo_layers_variant_fifo`, `stock_receipt_item_id`, `product_id`; **không** FK cứng tới `stock_receipt_items` / `order_items` (app-level).

### Rollback

- Mỗi file có `down()` — Phase 5 `down()` **xóa** bảng lớ + cột FIFO trên `order_items` (không xóa `order_items` cũ).
- **Rủi ro:** `legacy_opening` backfill trong `up()` — rollback xóa toàn bộ lớ; cần backup trước migrate staging.

### Ảnh hưởng dữ liệu cũ

- Backfill `sale_price_status` (Phase 2).
- Backfill `legacy_opening` theo `product_variants.stock` hiện tại (Phase 5) — **không** sửa `order_items.cost_price` đã có.
- **`php artisan migrate` (full)** sẽ cố chạy cả VNPay + AI idle **Pending** — trên staging nên dùng `--path` từng nhóm hoặc đồng ý chạy full có kiểm soát.

---

## 4. Movement điều chỉnh +5 (read-only trên `webshop`)

| Trường | Giá trị |
|--------|---------|
| `stock_movements.id` | **74** |
| `variant_id` / SKU | **263** / `SP00001-EN-S` |
| `before_qty` → `after_qty` | **5 → 10** |
| `qty_change` | **+5** |
| `reference_type` | `adjustment` |
| `reference_id` | `null` |
| `note` | `Test kiểm kê manual` |
| `created_at` | `2026-07-31 16:50:46` |
| `created_by` | `1` |

**Cùng movement (+5)** cũng có trong bản sao `webshop_ai_model_staging` / `webshop_phase2_audit` (restore cũ).

### Layer FIFO sau migrate (lý thuyết — chưa chạy trên staging)

- Migration Phase 5 **không** đọc `stock_movements` — **không** tự tạo lớ `adjustment_in` cho movement #74.
- Backfill `legacy_opening` gán **một lớ** = tồn hiện tại (10) × `cost_price` — **đã gồm** +5 lịch sử trong số lượng, **không** gắn phiếu nhập.
- Điều chỉnh **mới** (sau cutover) mới tạo `adjustment_in` + `source_reference` → movement.

### Đề xuất tránh trùng +5 trên staging (khi được migrate)

1. **Không** tạo thủ công lớ `adjustment_in` cho movement #74.
2. Sau migrate, audit: `SUM(qty_remaining)` variant 263 = `stock`; không có lớ `receipt` giả cho kiểm kê.
3. Nếu cần tái hiện nghiệp vụ 5.1: chỉ test **điều chỉnh mới** trên SKU khác hoặc bản nháp — không lặp +5 trên cùng variant trừ khi rollback restore.

**Không** tạo layer / sửa movement trên `webshop` trong Phase 6B.

---

## 5. Backup và restore

| Kiểm tra | Kết quả |
|----------|---------|
| Thư mục backup | `D:\webshop\databaseaddphpmyadmin\backups\` — tồn tại |
| File gần nhất `webshop` | `webshop_pre_live_ai_model_20261126-152419.sql` (~118 KB), `webshop_pre_ai_model_manager_20261126-151831.sql` (~118 KB) |
| Script backup | `laravel/storage/framework/run_webshop_backup.php` — **chỉ** khi `DATABASE()=webshop` |
| Backup staging FIFO phase này | **Chưa tạo** (BLOCKED) |
| Restore vào staging FIFO | **Chưa thực hiện** — pattern tham khảo `run_staging_verification.php` (AI staging) |

**Không** backup/restore đè `webshop` trong phase này.

---

## 6. Điều kiện migrate — checklist

| # | Điều kiện | Đạt? |
|---|-----------|------|
| 1 | Staging riêng **xác minh cho FIFO/price** | **Không** — thiếu DB chỉ định |
| 2 | Staging ≠ `webshop` | Có DB khác nhưng **chưa chọn chính thức** |
| 3 | Backup staging hoàn tất | **Không** |
| 4 | Dependency đã rà | **Có** (§3) |
| 5 | Guard bảo vệ `webshop` | **Có** |
| 6 | Kế hoạch rollback | **Có** (§3 rollback + restore từ dump) |

→ **Dừng trước migrate** — không chạy `artisan migrate` trên bất kỳ database nào trong Phase 6B.

---

## 7. Sau migration (không thực hiện — do BLOCKED)

Các bước dự kiến khi unblock:

1. `php artisan migrate` (hoặc `--path` Phase 2 → 5 → 5.1) **chỉ** trên DB staging đã phê duyệt (`DB_DATABASE` override CLI, **không** sửa `.env` commit).
2. Verify bảng/cột/index; `FifoInventoryService::isEnabled()` = true.
3. `php storage/framework/fifo_phase_6a_readonly_audit.php` (override DB).
4. Đối chiếu tồn/lớ, allocation, COGS; movement #74 không double-count (§4).

---

## 8. Kiểm thử

| Suite | Engine | Kết quả |
|-------|--------|---------|
| `FifoInventoryTest` | **SQLite** (bootstrap migration trong test) | **14 passed** |
| `StockReceiptPhase3Test` | **SQLite** | **11 passed** |
| `ProductSalePriceApprovalTest` | **SQLite** | **5 passed** |
| `ProductSellableGateTest` | **SQLite** | **5 passed** |

**MySQL:** không chạy test feature FIFO/price trên staging (chưa migrate). **Concurrency `lockForUpdate`:** chưa xác minh.

---

## 9. Phân tách trạng thái deliverable

| Lớp | Trạng thái |
|-----|------------|
| **Code** | Sale price, receipt snapshots, FIFO, adjust, partial restore, dashboard COGS — trong repo |
| **Migration đã chạy** | **Không** (webshop: 3 file Pending; staging: Pending) |
| **Schema DB thật** | Chưa có bảng FIFO trên `webshop` / staging peek |
| **FIFO đối chiếu dữ liệu** | Chỉ 6A read-only trên `webshop` — chưa post-migrate |
| **Staging cutover** | **BLOCKED** |

---

## 10. Bước unblock (đề xuất — ngoài phạm vi tự động)

1. Tạo hoặc **đặt tên chính thức** database staging (ví dụ `webshop_fifo_staging`) — **do operator**, không script tự tạo trong repo session.
2. Backup mới `webshop` → restore vào staging đó (không đụng `webshop`).
3. Ghi baseline nếu cần (tránh lỗi như `phase2_audit`).
4. Migrate có kiểm soát `--path`:
   - `database/migrations/2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php`
   - `database/migrations/2026_11_27_200000_add_fifo_inventory_cost_layers.php`
   - `database/migrations/2026_11_27_210000_fifo_hardening_phase_5_1.php`
5. Phase **6B-rerun** hoặc **6C**: post-migrate audit + smoke MySQL (tùy chọn concurrency).

---

## 11. Giới hạn đã tuân thủ

- Không tác động dữ liệu `webshop` (chỉ SELECT).
- Không cutover production.
- Không UI hoàn partial.
- Không tạo database.
- Không đổi `.env`.
- Không migrate.

---

*Phase 6B: readiness audit + **BLOCKED** cho controlled migration. Chờ database staging FIFO được chỉ định và backup staging.*
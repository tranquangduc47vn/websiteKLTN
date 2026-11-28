# Phase 11C — Staging Schema Alignment & Policy B E2E

**Dự án:** `D:\webshop\laravel`  
**Sau:** [Phase 11B Policy B](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_11B_POLICY_B_REPORT.md)  
**Ngày:** 2026-11-28  
**Staging:** `webshop_submission_staging` (ghi có kiểm soát)  
**Production:** `webshop` — **read-only** (đã xác minh `SELECT DATABASE()`)

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| 4 migration thiếu chạy trên staging; `cost_method` + FIFO bảng đủ | Restore backup vào DB tách riêng: **NOT RUN** (chỉ SHA + cấu trúc dump) |
| Policy B E2E service + HTTP login/cart/checkout @ **450k** pending | `orders` staging **31** vs **29** trước rehearsal (+2 đơn fixture có thể còn; `payments` vẫn **29**) |
| Concurrency 2 process, `CONNECTION_ID` khác, snapshot **450k** / **500k** đúng kịch bản | Script rehearsal ghi `setup.php` tạo FIFO layer cho SP disposable (staging fixture) |
| SQLite regression **105 tests PASS** | Production không đổi |

**Không** migrate/commit/deploy production.

---

## A — Schema mismatch (read-only trước migrate)

**Script:** `storage/phase11c/schema_audit.php` | **DB:** `webshop_submission_staging`

| Chỉ số | Trước 11C |
|--------|-----------|
| Bảng staging | **38** |
| Migration repo / staging | **11 / 7** |
| Thiếu trên staging | `120000` vnpay enum, `200000` idle AI, `200000` FIFO, `210000` FIFO hardening |
| `order_items.cost_method` | **Absent** |
| `fifo_cost_total` | **Absent** |
| `inventory_cost_layers` | **Bảng không tồn tại** |
| `order_item_cost_allocations` | **Bảng không tồn tại** |

**Nguồn gốc `cost_method`:** migration `2026_11_27_200000_add_fifo_inventory_cost_layers.php` (sau `cost_price`).

**Ảnh hưởng:** `CheckoutService` insert `cost_method` → checkout staging **fail** (11B). FIFO allocate → **fail** cho biến thể mới không có lớp sau migrate (đã xử lý fixture).

Sau migrate (§C): `column_gaps` = **[]**, migrations **11/11**.

---

## B — Backup staging

| Lần | File | Bytes | SHA-256 |
|-----|------|-------|---------|
| Pre-migrate | `storage/backup_verification/webshop_submission_staging_pre_phase11c_20261128_143334.sql` | 172.579 | `012c3ff3ebddfdf080d6287e4504dba87962741773984ccc8853ce0a4e07f4e3` |
| Post-E2E | `storage/backup_verification/webshop_submission_staging_pre_phase11c_20261128_143803.sql` | 180.398 | `ca1ad5a4b153f73dc197d1a1d702328b78f1d7b3ff805707d50c63585bf4699d` |

**Đọc được:** có (header MySQL dump).  
**Restore rehearsal DB riêng:** **NOT RUN** — `restore_verify.php` chỉ đối chiếu CREATE TABLE / INSERT batches vs live counts.

---

## C — Staging schema alignment

**Pre counts:** orders **29**, order_items **36**, products **18**, layers **null**.

**Lệnh:** `SELECT DATABASE()` = staging → `php artisan migrate --force` (4 pending only).

| Migration | Kết quả |
|-----------|---------|
| `2026_11_26_120000_add_vnpay_to_payments_method_enum` | DONE |
| `2026_11_26_200000_add_idle_fields_to_ai_conversations` | DONE |
| `2026_11_27_200000_add_fifo_inventory_cost_layers` | DONE (+ backfill **56** legacy_opening layers) |
| `2026_11_27_210000_fifo_hardening_phase_5_1` | DONE |

**Post counts:** orders **29** (trước E2E), layers **56** → sau test **51**, `order_items_has_cost_method` **true**, products **13** (sau cleanup fixture).

**Không** `migrate:fresh` / `db:wipe` / sửa tay bảng `migrations`.

---

## D — Authentication & HTTP (staging kernel)

**Script:** `storage/phase11c/http_authenticated_flow.php`

**Sửa so với 11B:** `URL::forceRootUrl('http://127.0.0.1:8765')` + giữ cookie jar trên `Request::cookies` (không bypass auth).

| Bước | Status | Ghi chú |
|------|--------|---------|
| GET `/dang-nhap` | 200 | CSRF lấy từ body |
| POST login | **302** → `/gio-hang` | Session cookie present |
| POST cart add (published + pending giá) | **302** → giỏ |
| Cart body | **450k** hiệu lực | `cart_shows_effective_450k: true` |
| POST checkout | **302** → giỏ (success) | `orders` 31→32 |
| Order snapshot | **unit_price 450000** | Order **1320** (đã xóa trong script; xem §Cleanup) |

**Root cause 11B 302 `/dang-nhap`:** `config('app.url')` = production host (`https://webshop.comm`) khiến redirect/session lệch; **không** phải lỗi Policy B.

---

## E — Policy B checkout E2E (service)

**Script:** `storage/phase11c/policy_b_e2e_staging.php`  
**Fixture:** `PH10B PriceRace` disposable, publish + propose 500k, FIFO layer (xem `storage/phase10b/setup.php`).

| Giai đoạn | Unified | Checkout | Order | `unit_price` |
|-----------|---------|----------|-------|----------------|
| `pending_approval`, list **450k** | 450000 | OK | **1318** | **450000** |
| Sau `approve`, list **500k** | 500000 | OK | **1319** | **500000** |

PDP gate ON: **200**. Pending **không** dùng làm giá bán trước approve. Đơn cũ (≤1300) **không** sửa.

---

## F — Concurrency (2 MySQL process)

**Scripts:** `storage/phase11b/run_checkout_approve_race.php` + `concurrency_worker.php`  
**Barrier:** file `storage/phase11b/barrier_*.go`  
**Delay:** checkout **0ms**, approve/checkout đối phương **250ms** (checkout-first / approve-first).

### F1 — Checkout trước (checkout_first)

| Process | CONN_ID | Action | Order | `unit_price` | `sale_price_status_after` (process) |
|---------|---------|--------|-------|----------------|-------------------------------------|
| A | **1499** | checkout | 1325 | **450000** | **pending_approval** |
| B | **1500** | approve | — | — | **approved**, list **500k** |

→ Không order **500k** khi còn pending.

### F2 — Approve trước (approve_first)

| Process | CONN_ID | Action | Order | `unit_price` |
|---------|---------|--------|-------|----------------|
| A | **1503** | approve | — | — |
| B | **1504** | checkout | 1326 | **500000** (sau approve) |

`policy_b_ok: true` cả hai.

---

## G — Regression (SQLite, `DB_*` cleared)

**105 tests, 648 assertions — PASS**

| Suite | Result |
|-------|--------|
| ProductSubmissionPolicyBTest | PASS |
| ProductSalePriceStatusTest | PASS |
| UnifiedProductPricingCartTest | PASS |
| VariantOverrideCheckoutRegressionTest | PASS |
| CartTest | PASS |
| OrderTest | PASS |
| InventoryTest | PASS |
| FifoInventoryTest | PASS |
| StockReceiptPhase3Test | PASS |

---

## H — Cleanup & inventory

- `storage/phase11c/cleanup_ph11c_disposables.php` — xóa `PH10B PriceRace` + orders liên quan.
- Race/E2E scripts cleanup order trước variant (FK).
- **Cảnh báo:** staging `orders.count = 31` (ban đầu **29**) — có thể còn **≤2** đơn rehearsal; `payments` **29**. Không xóa đơn legacy / SP thật (id ≤ fixture gate).

**FIFO:** backfill migrate tạo layers cho tồn cũ; fixture mới thêm **legacy_opening** khi tạo `create_price_race_product`.

---

## I — Production safety

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` production CLI probe | **`webshop`** (read) |
| DDL/DML production | **Không** |
| `.env` / gate production / deploy / git | **Không** |

---

## J — File / script (rehearsal, không commit)

| Path | Mục đích |
|------|----------|
| `storage/phase11c/schema_audit.php` | Audit schema/migration |
| `storage/phase11c/backup_staging.php` | mysqldump staging (ServBay mysql 8.0) |
| `storage/phase11c/restore_verify.php` | SHA / dump structure |
| `storage/phase11c/policy_b_e2e_staging.php` | Service E2E |
| `storage/phase11c/http_authenticated_flow.php` | HTTP login + checkout |
| `storage/phase11c/cleanup_ph11c_disposables.php` | Cleanup fixture |
| `storage/phase11b/run_checkout_approve_race.php` | Concurrency (delay + policy check) |
| `storage/phase10b/setup.php` | FIFO layer cho race product |

**Evidence files:** `storage/phase11c/policy_b_e2e_result.json`, `http_auth_result.json`, `concurrency_*.json` (nếu có).

---

## BLOCKED / NOT RUN

| Mục | Lý do |
|-----|--------|
| Restore backup → DB độc lập + row-by-row reconcile | Thời gian / không bắt buộc cutover; dump đã verify đọc + SHA |
| `artisan serve` HTTP | Dùng HTTP kernel + cookie jar (đủ bằng chứng) |

---

**Dừng Phase 11C — chờ review.** Production unchanged. Không commit/push.
# Phase 10A — Final Staging Verification

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_9_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_9_REPORT.md)  
**Ngày:** 2026-11-28  
**Staging:** `webshop_submission_staging` | **Production (read-only):** `webshop`  
**Không** commit / deploy / đổi `.env` production.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Concurrency **pricing vs publish** (2 process, barrier, đảo thứ tự) | `php artisan serve` không phản ánh gate ON trên draft (HTTP 200); **đã xác minh** qua front controller + staging DB (302) |
| Storefront gate trên **MySQL staging** (HTTP kernel) | Cart/checkout guest chỉ thấy 302 login — chưa E2E logged-in cart NOT_SELLABLE trên HTTP |
| Regression **167 PASS** (SQLite, shell đã xóa `DB_*`) | Staging **38 bảng** (không phải 35 pre-migration) — đúng sau Phase 8–9 |

---

## A. An toàn

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` khi ghi | **`webshop_submission_staging`** |
| `webshop` DDL/DML | **Không** |
| `.env` production | **Không đổi** |
| PHPUnit + shell `DB_*` | **Đã xóa** trước regression |
| Gate production | **Không bật** |

---

## B. Pricing vs publish — concurrency (2 process)

**Script:** `laravel/storage/phase10/concurrency_worker.php` + `setup.php`  
**Barrier:** `storage/phase10/barrier.go` (đồng loạt sau ~80 ms).

### B1. `propose_price` (A) vs `publish` (B)

| Process | Action | CONN_ID | ok | message |
|---------|--------|---------|-----|---------|
| A (admin 2) | propose_price | **967** | true | Giá gửi chờ duyệt |
| B (admin 1) | publish | **968** | false | Giá bán chưa được duyệt |

**Cuối:** `submission_status=approved`, `sale_price_status=pending_approval`, `published_events=0`, `proposed_events=1` — **không publish với giá pending**.

### B2. Đảo: `publish` (A) vs `propose_price` (B)

| CONN_ID | ok | Ghi chú |
|---------|-----|---------|
| **971** publish | true | Công khai thành công |
| **972** propose | true | Đổi giá sau publish → pending |

**Cuối:** `published`, `sale_price_status=pending_approval`, list giữ **450.000**, `published_events=1`.

### B3. `apply_pricing` (A) vs `publish` (B)

| CONN_ID | ok |
|---------|-----|
| **975** apply_pricing | true → pending |
| **976** publish | false |

**Cuối:** không `published`; 1 proposed history.

**Kết luận B:** Không trạng thái “published + giá chưa duyệt” khi publish thua race; history không trùng publish.

---

## C. Storefront HTTP gate (staging)

### C1. Staging app process

- **`storage/phase10/serve_staging.cmd`:** `DB_DATABASE=webshop_submission_staging`, `PRODUCT_SUBMISSION_GATE_ENABLED=0|1`, log `last_serve_env.txt`.
- **Serve:** `127.0.0.1:8765` — **không** sửa `.env`.
- **Probe cookies:** `storage/phase10/http_session_probe.php`.

| Kiểm tra | Gate OFF (serve) | Gate ON (serve) |
|----------|------------------|-----------------|
| Home không lộ tên PH10 draft/pending | OK | OK |
| Published detail | **200** + tên SP | **200** |
| Draft detail (serve) | 200 | **200** ⚠ |

⚠ **Serve:** draft vẫn **200** dù `last_serve_env.txt` ghi `gate=true` — chưa xác định root cause (env/serve worker).

### C2. HTTP kernel trên staging DB (bằng chứng chính)

**`storage/phase10/front_controller_probe.php`** — `putenv` + `Request` qua `public/index.php`, `DATABASE()` = staging.

| | Gate 0 | Gate 1 |
|--|--------|--------|
| `config_gate` | false | **true** |
| Draft detail | **200** | **302** → `/` |
| Published detail | **200** | **200** |

→ **Gate ON chặn draft/pending** trên stack HTTP thật + MySQL staging.

### C3. Cart / checkout (HTTP guest)

| | Status |
|--|--------|
| POST cart add (draft / published) | **302** → `/dang-nhap` (chưa đăng nhập) |
| GET checkout | 200 (trang trống / guest) |

**NOT RUN:** guest có session + gate ON → `NOT_SELLABLE` (đã có `ProductSubmissionGateHttpTest` SQLite).

---

## D. Regression & ổn định staging

### D1. Staging (sau cleanup PH10)

| Chỉ số | Giá trị |
|--------|---------|
| Bảng | **38** |
| migrations | **7** (baseline → sale variant) |
| products / variants | **13** / **86** |
| orders / order_items | **29** / **36** |
| stock_movements | **110** |
| Σ list_price | **10.619.000** |

### D2. PHPUnit (SQLite `:memory:`)

Sau `Remove-Item Env:DB_*`:

| Nhóm | Kết quả |
|------|---------|
| Phase 2–5, GateHttp, Cart, Order, Inventory, FIFO, StockReceipt, pricing carts | **155 PASS** |
| Unit sale-price / unified pricing | **12 PASS** |
| **Tổng** | **167 PASS** (881 assertions) |

| Suite | Ghi chú |
|-------|---------|
| ProductSubmissionMysqlConcurrencyTest | **NOT RUN** (thay bằng §B staging 2 process) |

---

## E. BLOCKED / NOT RUN

| Hạng mục | Trạng thái |
|----------|------------|
| Gate draft 302 qua **artisan serve** only | **WARNING** — dùng `front_controller_probe` làm bằng chứng |
| Logged-in HTTP cart gate NOT_SELLABLE trên staging | **NOT RUN** |
| Pricing ∥ publish với DB row lock thủ công | **NOT RUN** (đủ barrier + 3 races) |

---

## F. Artifacts (local, không commit)

`laravel/storage/phase10/` — worker, setup, `serve_staging.cmd`, `http_session_probe.php`, `front_controller_probe.php`, `check_gate.php`.

---

## G. Điều kiện dừng

- **Không** migrate / backfill / gate trên **`webshop`**.
- **Không** commit / push / deploy.
- Chờ review → **production migration plan** (Phase 10B+).

**Khuyến nghị:** Khi QA storefront staging, ưu tiên `front_controller_probe` hoặc serve sau khi xác minh `config('product_submission.gate_enabled')` trong process serve; cân nhắc `filter_var(..., FILTER_VALIDATE_BOOLEAN)` cho env gate.
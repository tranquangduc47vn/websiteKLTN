# Phase 13A — Production Cutover Dry Run

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-28  
**Tiền đề:** [Phase 12.1](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_12_1_FINAL_CUTOVER_PREPARATION_REPORT.md)  
**Phạm vi:** Dry run — **không** cutover thực, **không** backup production trong phase (theo chỉ thị).

---

## Final verdict

# **BLOCKED**

Cutover **không** được xem xét cho đến khi **production `webshop` được khôi phục** và môi trường kiểm thử **cách ly** khỏi DB live.

---

## CRITICAL INCIDENT (phát sinh trong Phase 13A)

Trong quá trình chuẩn bị Go/No-Go, đã chạy nhầm:

`php artisan test --filter=ProductSubmissionPolicyBTest`

`ProductSubmissionPolicyBTest::bootstrapWorkflowSchema()` gọi **`Schema::dropAllTables()`** trên connection mặc định (`.env` → **`webshop`**, không phải SQLite `:memory:` của `phpunit.xml`).

### Baseline **trước** sự cố (artifact hợp lệ)

File: `laravel/storage/phase13a/production_baseline.json` (ghi **trước** lần chạy test):

| Metric | Giá trị |
|--------|--------|
| Database | `webshop` |
| Tables | **35** |
| Migrations recorded | **3** |
| Products | **13** |
| Orders | **29** |
| Workflow columns | **không** |
| Gate | **OFF** |

### Trạng thái **sau** sự cố (read-only 2026-11-28)

| Metric | Quan sát |
|--------|----------|
| Bảng còn lại | ~7 (test stub: `products`, `product_variants`, `categories`, `admins`, `order_items`, `product_images`, `product_sale_price_history`, `product_submission_history`) |
| `migrations` | **không tồn tại** |
| `orders`, `payments`, `stock_movements`, … | **mất** |
| `products` count | **1** (dữ liệu test) |
| Cột workflow | **có** (`submission_status`, `sale_price_status`, …) từ migration trong test bootstrap |

**Staging `webshop_submission_staging`:** **không bị ảnh hưởng** (read-only: 40 bảng, 13 SP, 31 orders).

**Hành động Phase 13A:** **Không** restore tự động; **không** migrate; user cần **khôi phục `webshop` từ backup ngoài repo** (trong repo **không** có dump `webshop` production).

**Khuyến nghị ngay:** Tắt mọi `php artisan test` khi `DB_DATABASE=webshop`; chỉ test với `DB_DATABASE=:memory:` hoặc DB test riêng (`WEBSHOP_TEST_DATABASE` / `LegacyMysqlTestCase` guard).

---

## 1. Executive summary

Dry run **source-level** cho Bundle A (6 migration), backup plan, rollback matrix và Go/No-Go **đã soạn**. Production baseline **đã chụp** rồi **mất tính hiện hữu** do sự cố test. **Policy B** không xác nhận lại bằng PHPUnit trên máy này (đã gây hại prod); tham chiếu **staging read-only** + **147 tests SQLite (Phase 11D)**.

**Verdict BLOCKED** thay vì READY: không đủ production baseline live; không backup prod trong phase; production hiện **không** đạt trạng thái Phase 12.1.

---

## 2. Production baseline (pre-incident, frozen artifact)

**Connection evidence** (`production_baseline.json`):

- `SELECT DATABASE()` → `webshop`
- `@@hostname` → `DucTran`, port **3306**, connection `mysql`
- PHP **8.2.30**, Laravel **12.70.0**, MySQL **8.0.46**
- Gate: `config product_submission.gate_enabled` = **false**

**Row counts (pre-incident):** products 13, variants 86, orders 29, order_items 36, payments 29, stock_movements 110.

Dùng artifact này làm **đối chiếu sau cutover** khi prod được restore.

---

## 3. Environment readiness

| Hạng mục | Kết quả |
|----------|---------|
| PHP ^8.2 | **8.2.30** (đo được) |
| Laravel 12 | **12.70.0** |
| MySQL | **8.0.46** on prod (artifact) |
| Disk D: | ~**93 GB** free / ~177 GB (đo được) |
| `storage/backup_verification/` | **có**; ~1.3 MB staging SQL (11C/11D), **không** dump prod |
| `mysqldump` on PATH | **không** (`where mysqldump` fail); **ServBay** `8.0` và `8.4` **có** (`C:\ServBay\packages\mysql\...\mysqldump.exe`) |
| MigrationSafetyGuard | Có; yêu cầu unlock env cho `migrate` trên `webshop` |
| Production DB hiện tại | **INCIDENT** — không ready |

---

## 4. Migration execution matrix (Bundle A — code audit only)

Thứ tự cutover (theo timestamp, không gồm VNPay/AI idle):

| # | Migration | Deps | Schema / data impact | Backfill in `up()` | Lock / risk | Rollback `down()` |
|---|-----------|------|---------------------|--------------------|-------------|-------------------|
| 1 | `2026_11_27_100000` | `products`, `stock_receipt_items`, `admins` | +`sale_price_*`, `pending_*`; bảng `product_sale_price_history`; optional cột receipt | **Có** — 7 approved + 7 history `backfill`; 6 `pending_approval`; **không đổi list_price** | ALTER `products` + UPDATE all rows; history INSERT | Drop cols/tables; mất history |
| 2 | `2026_11_28_140000` | `product_variants`, `admins` | Bảng `product_variant_cost_price_history` | Không | CREATE TABLE low | Drop table |
| 3 | `2026_11_28_160000` | `product_variants` | `sale_price` column | Không | **No-op prod** (cột đã có pre-incident) | Drop column if exists |
| 4 | `2026_11_28_180000` | `products`, `admins` | +submission cols; `product_submission_history` | **Có** — `ProductSubmissionBackfillService::run(enforceProtectedDatabase: false)` → **13 published**, **0** history | FK + UPDATE 13 rows | Drop history + cols; backfill không revert |
| 5 | `2026_11_27_200000` | variants, `order_items` | FIFO tables; +`fifo_cost_total`, `cost_method` on `order_items` | **Có** — layers `legacy_opening` từ variant `stock>0` | INSERT layers; ALTER order_items | Drop FIFO; legacy cost on old items unchanged |
| 6 | `2026_11_27_210000` | FIFO tables | `source_reference_*`, `qty_restored` | Không | ALTER nhẹ | Drop cols |

**Production compatibility (pre-incident):** Thiếu workflow/FIFO; có `product_variants.sale_price`; `order_items` **không** có `cost_method` / `fifo_cost_total` — migration 200000 **thêm nullable**, **không sửa** `unit_price` / 36 dòng cũ.

**Không** chạy `migrate --pretend` (có side-effect nếu chạy thật).

**Rollback thực tế:** Sau `100000`+`180000`+FIFO, **`migrate:rollback` không khôi phục business data** — cần **backup restore** có kiểm soát.

---

## 5. Backup dry-run plan (không thực thi prod)

### Tooling

- Binary: `$MYSQLDUMP_PATH` hoặc `C:\ServBay\packages\mysql\8.0\bin\mysqldump.exe` (fallback 8.4).
- Pattern tham chiếu: `storage/phase11c/backup_staging.php`.

### Lệnh dự kiến (placeholder — **không** nhúng mật khẩu)

```text
mysqldump ^
  --host=<HOST> --port=<PORT> --user=<USER> ^
  --single-transaction --routines=false --triggers=false ^
  --result-file=<DIR>\webshop_pre_cutover_YYYYMMDD_HHMMSS.sql ^
  webshop
```

- Mật khẩu: file option `--defaults-extra-file=` hoặc prompt tương tác — **không** ghi vào report.
- **Stderr:** Đọc riêng pipe STDERR; chỉ ghi stdout vào file SQL; nếu stderr có lỗi hoặc file không chứa `MySQL dump` / `CREATE TABLE` → **bỏ file**, không coi là backup.
- SHA-256: `Get-FileHash -Algorithm SHA256 <file>` hoặc `hash_file('sha256', $path)`.
- Restore rehearsal: DB tên mới `webshop_cutover_verify_YYYYMMDD`; `mysql ... < file`; đối chiếu counts với `production_baseline.json`.

### Convention filename

`storage/backup_verification/webshop_pre_cutover_YYYYMMDD_HHMMSS.sql`

**Phase 13A:** backup production **NOT RUN** (theo chỉ thị + sau incident restore là ưu tiên).

---

## 6. Backfill rehearsal

### A. Production (pre-incident simulation — read-only, Phase 12)

- **13/13 → published** (`resolveLegacyStatus`)
- **7 approved / 6 pending_approval** (logic `100000`)
- Không submission history từ backfill `180000` (chỉ UPDATE)

### B. Staging proxy (read-only 13A)

Script: `storage/phase13a/staging_backfill_readonly.php`  
DB: `webshop_submission_staging` only

| Metric | Staging (sau migrate đầy đủ) |
|--------|------------------------------|
| Products | 13 |
| `submission_status=published` | **13** |
| `draft` | **0** |
| `sale_price approved` / `pending_approval` | **7** / **6** |
| `product_submission_history` rows | **0** (backfill không tạo) |
| FIFO layers / remaining | **51** / **303** |
| Orders | 31 (gồm rehearsal 1309/1315) |

**Cost = 0** on SP 2,5,6,7: unchanged on staging/prod logic — không auto-fix trong backfill.

**Không** ghi staging/production trong 13A.

---

## 7. Rollback matrix (thiết kế)

| Scenario | Trigger | Detect | Contain | Code rollback | Gate | Schema/data |
|----------|---------|--------|---------|---------------|------|-------------|
| **A** Deploy code, chưa migrate | Binary mới lỗi | Health 500 | Giữ binary cũ | Revert deploy | N/A | DB unchanged |
| **B** Migrate xong, gate OFF | Counts lệch | `migration-status`, SQL counts | Stop traffic admin | Optional revert binary | OFF | Forward-fix hoặc restore backup |
| **C** Gate ON, listing lỗi | SP biến mất | Listing count, logs | `PRODUCT_SUBMISSION_GATE_ENABLED=0` | If needed | **OFF first** | DB giữ |
| **D** Gate ON, cart/checkout | Wrong price / FIFO | E2E, logs | Gate OFF | Revert if bug | OFF | DB giữ |
| **E** FIFO schema, checkout fail | allocate exception | Checkout error spike | Stop checkout | Hotfix / gate | OFF | Layers — forward fix; rollback migration **mất** layers |
| **F** Backfill sai | published ≠ 13 | SQL audit | Stop gate | N/A | OFF | **Không** rollback migrate nhẹ; SELECT snapshot trước/sau; restore **chỉ** nếu không forward-fix; **không** restore đè đơn mới |

**Preserves orders after backup:** Rollback DB chỉ tới snapshot; đơn sinh sau backup **giữ** bản ghi và xử lý thủ công nếu cần.

---

## 8. Timing estimate

| Bước | Phân loại | Ghi chú |
|------|-----------|---------|
| Production backup + SHA | Chưa xác định (prod) | Phụ thuộc size thật; staging dump ~MB → vài giây |
| Bundle A migrate (13 SP) | Ước lượng kỹ thuật | **< 2 min** (staging đã chạy tương tự; **chưa đo prod**) |
| Verify counts / smoke | Ước lượng | 15–30 min manual |
| Gate ON + smoke | Ước lượng | 15–30 min |
| Restore rehearsal | Có số liệu 11D | **PASS** trên staging backups (vài phút) |

---

## 9. Go / No-Go checklist

| Điều kiện GO | Phase 13A |
|--------------|-----------|
| Production backup + SHA | **NO** (not run; **prod damaged**) |
| Restore rehearsal | Staging **YES** (11D); prod **NO** |
| Migration deps verified | **YES** (code) |
| Policy B tests PASS | **NO** on this host (destructive run); **YES** 11D SQLite suite |
| 13-product backfill mapping | **YES** (sim + staging read-only) |
| Rollback plan reviewed | **YES** (doc) |
| No critical price/stock/FIFO risk | **NO** — **prod integrity lost** |

**GO:** **Không.** **NO-GO** toàn bộ cutover cho đến restore prod.

---

## 10. Remaining risks

1. **Production `webshop` không còn V2 live data** — BLOCKER #1.  
2. Test suite có thể `dropAllTables()` nếu `.env` trỏ live — BLOCKER #2 (quy trình).  
3. Migrate `100000` tạo history backfill rows (khác `180000` không history).  
4. FIFO bật theo schema — checkout prod cần layer sanity sau migrate.  
5. 6 SP `pending_approval` — OK với Policy B.  
6. Không có dump prod trong repo — phụ thuộc backup operator.

---

## 11. Artifacts (Phase 13A)

| File | Mục đích |
|------|----------|
| `storage/phase13a/production_baseline.json` | **Pre-incident** prod snapshot |
| `storage/phase13a/production_baseline_audit.php` | Read-only baseline script |
| `storage/phase13a/staging_backfill_readonly.php` | Staging read-only |
| `storage/phase12/production_audit_utf8.json` | Legacy 13-product detail |

---

## 12. Kết thúc

Phase 13A dry-run **tài liệu** hoàn tất; **cutover thực và Phase 13B không được bắt đầu tự động**.

**Đã làm:** Code audit Bundle A, backup plan, rollback matrix, staging rehearsal đọc, baseline pre-incident.

**Không làm:** Prod backup, migrate, gate, deploy, commit.

**Cần user:** Khôi phục `webshop` từ backup; xác nhận lại baseline; cấm test trên `DB_DATABASE=webshop`; sau đó mới lặp dry-run / Go-No-Go.
# Phase 7 — Prepare Isolated Staging Database (`webshop_submission_staging`)

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_6_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_6_REPORT.md)  
**Ngày:** 2026-11-28  
**Phạm vi:** Clone MySQL; **không** migration/backfill/concurrency; **không** sửa `.env` / production; **không** commit.

---

## Verdict

**PASS**

| Đạt | Ghi chú |
|-----|--------|
| DB đích mới `webshop_submission_staging` tạo thành công; đối chiếu bảng/dòng khớp nguồn; `webshop` chỉ đọc qua `mysqldump` | Không có bảng FIFO riêng trên schema hiện tại (chỉ `stock_movements`); backup file **cũ hơn** một bảng so với bản ghi Phase backup (34→35) — clone dùng **live dump**, không chỉ file backup |

---

## A. Audit trước clone

| Mục | Kết quả |
|-----|---------|
| MySQL server | **8.0.46** (`127.0.0.1:3306`) |
| Client tools | **8.4.8** (ServBay: `mysql` / `mysqldump`) |
| Nguồn (Laravel `.env` `DB_DATABASE`) | **`webshop`** |
| User kết nối | `root` (mật khẩu **không** ghi trong báo cáo) |
| Charset/collation DB `webshop` | `utf8mb4` / `utf8mb4_0900_ai_ci` (schema) |
| Số bảng `webshop` | **35** |
| Dung lượng ước lượng | **~1.58 MB** |
| Engine | **InnoDB** (các bảng kiểm tra) |
| DB đích `webshop_submission_staging` trước clone | **Không tồn tại** |

### Backup `webshop_full_20261128-101000.sql`

| Mục | Giá trị |
|-----|---------|
| Đường dẫn | `laravel/storage/backup_verification/webshop_full_20261128-101000.sql` |
| Tồn tại / đọc được | **Có** |
| Kích thước | **148,636** bytes |
| SHA-256 | `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b` (khớp [`WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md`](WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md)) |
| Ghi chú | Backup xác minh lúc 10:10; **clone Phase 7 dùng live `mysqldump`** để khớp trạng thái hiện tại (35 bảng) |

### Các DB `webshop%` trên cùng instance (tham khảo)

`webshop`, `webshop_variant_checkout_e2e_test`, `webshop_backup_verify_*`, `webshop_fifo_staging`, `webshop_phase2_audit`, … — **không** ghi đè; tạo DB mới riêng.

---

## B. Quy tắc an toàn

| Quy tắc | Tuân thủ |
|---------|----------|
| Không DDL/DML trên `webshop` | **Có** — chỉ `mysqldump --single-transaction` (đọc) |
| Không xóa DB đích có sẵn | **Có** — đích chưa tồn tại mới `CREATE DATABASE` |
| Không migration/backfill/gate/deploy/commit | **Có** |
| Không đổi `.env` | **Có** — `DB_DATABASE` vẫn `webshop` |

---

## C. Clone

**Phương pháp:**  
`CREATE DATABASE webshop_submission_staging …` → pipe  
`mysqldump --single-transaction --routines --triggers --set-gtid-purged=OFF webshop` → `mysql webshop_submission_staging`

**Exit code clone:** **0**

### Đối chiếu sau clone

| Chỉ số | `webshop` (nguồn) | `webshop_submission_staging` |
|--------|-------------------|-------------------------------|
| Số bảng | 35 | **35** |
| Dung lượng ~MB | 1.58 | **1.58** |
| products | 13 | **13** |
| product_variants | 86 | **86** |
| orders | 29 | **29** |
| order_items | 36 | **36** |
| stock_movements | 110 | **110** |
| stock_receipts | 20 | **20** |
| stock_receipt_items | 61 | **61** |
| FK constraints | 34 | **34** |
| Index trên `products` | 3 | **3** |

**Workflow submission:** `products.submission_status` — **0** cột (chưa migrate — đúng kỳ vọng Phase 7).

**FIFO:** Không có bảng `inventory_fifo_layers` / tên `*fifo*` trên `webshop`; tồn kho thể hiện qua `stock_movements` + variants.

---

## D. Độc lập

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` khi `USE webshop_submission_staging` | **`webshop_submission_staging`** |
| Laravel `.env` default | Vẫn **`webshop`** — app production **không** trỏ staging |
| `phpunit.xml` `WEBSHOP_TEST_DATABASE` | **`webshop_variant_checkout_e2e_test`** — khác staging |
| `ProductSubmissionBackfillService::PROTECTED_DATABASES` | Vẫn chặn **`webshop`**; staging **chưa** trong danh sách chặn (cho phép Phase 8 rehearsal **nếu** dùng connection tường minh) |

**Khuyến nghị Phase 8:** Chỉ chạy migrate/backfill với `DB_DATABASE=webshop_submission_staging` trên session Artisan **một lần**, không đổi file `.env` production; xác minh `SELECT DATABASE()` trước mỗi lệnh.

---

## E. Vấn đề / rủi ro còn lại

| # | Mô tả |
|---|--------|
| 1 | Clone trên **cùng instance** MySQL local — không phải host remote production (nếu prod remote, cần clone tương tự trên host đó). |
| 2 | Staging chứa **bản sao dữ liệu shop** (users/orders…) — Phase 8 chỉ dùng nội bộ, không log PII trong báo cáo. |
| 3 | Chưa có connection name Laravel riêng cho staging (cấu hình tạm khi test). |

---

## F. Điểm dừng Phase 7

- **Không** chạy migration Phase 2.  
- **Không** backfill.  
- **Không** concurrency test.  
- **Không** thay đổi `webshop` dữ liệu/schema.  
- **Không** deploy / commit / push.

**Sẵn sàng Phase 8 (sau review):** migrate + dry-run backfill + MySQL concurrency trên **`webshop_submission_staging`**.
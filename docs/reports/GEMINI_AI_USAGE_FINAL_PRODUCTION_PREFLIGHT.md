# AI Usage Dashboard — Final Production Preflight

**Ngày:** 2026-11-28  
**Loại:** Audit & chuẩn bị hồ sơ — **không** migrate / không deploy hosting / không DML live  
**Kết luận tổng thể:** **PASS WITH WARNINGS** (sẵn sàng trình phê duyệt; còn điều kiện hosting backup)

**Artifacts:**  
`laravel/storage/ai_usage_final_preflight.json`  
Các báo cáo trước: [GEMINI_AI_USAGE_REAL_API_STAGING_REPORT](./GEMINI_AI_USAGE_REAL_API_STAGING_REPORT.md), [GEMINI_AI_USAGE_PRODUCTION_READINESS_REPORT](./GEMINI_AI_USAGE_PRODUCTION_READINESS_REPORT.md), [GEMINI_AI_USAGE_PRODUCTION_PREPARATION_REPORT](./GEMINI_AI_USAGE_PRODUCTION_PREPARATION_REPORT.md), [GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK](./GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md), [WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT](./WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md)

---

## A — Trạng thái hiện tại

| Hạng mục | Kết quả | Ghi chú |
|----------|---------|---------|
| Môi trường Laravel đang kết nối | **PASS** | `DB_HOST=127.0.0.1`, `DB_DATABASE=webshop`, `SELECT DATABASE()` = `webshop` |
| MySQL server | **PASS** | **8.0.46** |
| Migration `create_ai_usage_logs` | **PASS** (đúng kỳ vọng pre-migrate) | `migrate:status` = **Pending** |
| Bảng `ai_usage_logs` trên `webshop` | **PASS** | **Chưa tồn tại** |
| Gemini trên live DB | **PASS** | 1 model active/default `gemini-3.1-flash-lite`, `last_test_status=ok` |
| Bindings live | **PASS** | `chat`, `product_description`, `content_writer` → model id 1 |
| Staging dashboard / usage | **PASS** | DB `webshop_ai_model_staging`: bảng usage có; **2** row sau real API smoke **PASS** ([artifact](../../../laravel/storage/ai_usage_real_api_staging_smoke.json)) |
| Xác nhận “production hosting” | **WARNING** | Preflight này chứng minh **instance local** trỏ `webshop`; **chưa** xác nhận DB production trên hosting remote (nếu khác) |

**Kết luận A:** **WARNING** (blocking chỉ khi production DB không phải instance đã kiểm tra — cần xác nhận từ hosting).

---

## B — Backup

| Hạng mục | Kết quả |
|----------|---------|
| Báo cáo `WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md` | **PASS** (2026-11-28 EXECUTE) |
| Backup + restore rehearsal | **PASS** — `mysqldump --single-transaction`, SHA-256, restore vào `webshop_backup_verify_*`, counts khớp |
| File tham chiếu | `laravel/storage/backup_verification/webshop_full_20261128-101000.sql` |
| Phạm vi backup | **WARNING** — chỉ chứng minh trên **127.0.0.1** / máy dev |

**Kết luận B:** **WARNING** — Local PASS **không thay thế** backup mysqldump trực tiếp trên **MySQL production hosting** ngay trước migrate (nếu hosting ≠ local).

---

## C — Migration

| Kiểm tra | Kết quả |
|----------|---------|
| Chỉ `CREATE TABLE ai_usage_logs` | **PASS** |
| ALTER/DROP bảng nghiệp vụ | **PASS** — không có |
| Indexes | **PASS** — `created_at`, `(feature, created_at)`, `(model_id, created_at)`, `(success, created_at)` |
| Engine/charset (staging đã migrate) | **PASS** — InnoDB, utf8mb4_unicode_ci |
| Rollback `down()` | **PASS** — `dropIfExists('ai_usage_logs')` |
| Idempotency `hasTable` trong `up()` | **PASS** |
| AI khi chưa có bảng | **PASS** — `AiUsageRecorder::tableReady()` false → no-op; lỗi ghi log không làm hỏng response |

**Kết luận C:** **PASS**

---

## D — Deploy readiness (code)

| Hạng mục | Kết quả |
|----------|---------|
| Route | **PASS** — `GET admin/ai-usage`, `admin.auth` + `admin.permission:ai.manage` |
| Dashboard khi thiếu bảng | **PASS** — view `admin.ai.usage.setup` |
| Sidebar | **PASS** — link AI Usage chỉ khi `$can('ai.manage')` |
| Cache `distinctModelIds` | **PASS** — TTL config; invalidate khi đổi AI Model |
| Retention | **PASS** — `ai:usage-prune`; `AI_USAGE_LOG_RETENTION_DAYS=0` = no-op; chặn purge live |
| PHPUnit (2026-11-28) | **PASS** — `AiUsageTrackingTest` 9, `AiUsageRetentionTest` 2, `AiUsageDashboardCacheTest` 1, `GeminiUsageMetadataTest` 2, `AiModel*` 17 |

### Thứ tự deploy đề xuất (an toàn)

1. **Deploy code** lên hosting (đã chứa recorder + dashboard; chưa có bảng vẫn OK).
2. **Backup** `webshop` trên **đúng server MySQL production** + checksum.
3. **Migrate một file:** `2026_11_28_120000_create_ai_usage_logs_table.php`.
4. Smoke: 1 chat + 1 product description + `/admin/ai-usage` vs SQL (runbook §7–9).
5. **Không** bật purge/cron cho đến khi policy retention được duyệt.

**Kết luận D:** **PASS** (triển khai hosting thực tế = bước sau phê duyệt, không làm trong preflight).

---

## E — Tổng hợp kết luận theo mục

| Mục | Kết luận |
|-----|----------|
| A Trạng thái | **WARNING** |
| B Backup | **WARNING** |
| C Migration | **PASS** |
| D Deploy code/tests | **PASS** |
| **Tổng** | **PASS WITH WARNINGS** |

**BLOCKED:** Không có blocker kỹ thuật trên repo/local DB cho migration **khi** hosting = instance đã kiểm tra và backup hosting đã làm.

---

## Checklist trước khi phê duyệt triển khai (người vận hành)

- [ ] **Xác nhận hosting:** Production MySQL có phải `127.0.0.1` / DB này không? Nếu **không** → lặp preflight + backup trên server thật.
- [ ] **Backup production hosting:** `mysqldump --single-transaction` + SHA-256 **ngay trước** migrate (không chỉ dùng file local 20261128-101000).
- [ ] **Phê duyệt ticket** migrate (tên, ngày, người chịu trách nhiệm).
- [ ] **Cửa sổ vận hành** đã thông báo (downtime ~0).
- [ ] Runbook đã đọc: [GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK](./GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md).
- [ ] Sau migrate: smoke chat + mô tả + dashboard (trong 24h).
- [ ] **Chưa bật** `AI_USAGE_ALLOW_LIVE_PURGE` / cron prune trừ khi có policy.

---

## Ràng buộc đã tuân thủ trong preflight này

Không migration, không purge, không DML live, không đổi Gemini/key/bindings, không deploy hosting, không xóa/ghi đè backup.

---

## Tham chiếu file đã kiểm tra

- `database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php`
- `app/Services/Ai/AiUsageRecorder.php`, `AiUsageDashboardService.php`, `AiCompletionService.php`
- `app/Http/Controllers/Admin/AiUsageController.php`
- `app/Console/Commands/AiUsagePruneCommand.php`
- `app/Support/Ai/AiUsageDashboardCache.php`
- `config/ai.php`
- `routes/web.php` (nhóm `ai.manage`)
- `resources/views/admin/ai/usage/*`, `resources/views/layouts/admin/sidebar.blade.php`
# AI Usage — Production Migration Preparation

**Ngày:** 2026-11-28  
**Kết luận:** **PASS WITH WARNINGS** — đủ điều kiện **trình phê duyệt** migration; chưa tự phê duyệt / chưa migrate live.

**Runbook:** [GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md](./GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md)

---

## Tổng quan

Phase xử lý cảnh báo hiệu năng (cache `distinctModelIds`, retention batch), benchmark trên staging, rehearsal backup/restore, regression PHPUnit và tài liệu runbook. **Không** migrate / purge / ghi trên `webshop` live.

---

## A — Hiệu năng & retention (đã triển khai code)

### `distinctModelIds()`

| Thay đổi | Chi tiết |
|----------|-----------|
| Cache | `Cache::remember` TTL `AI_USAGE_DISTINCT_MODELS_CACHE_SECONDS` (mặc định **600s**) |
| Query | `GROUP BY model_id` thay `DISTINCT` full scan lặp lại mỗi request |
| Merge | Union với `ai_models` (Gemini) — **chỉ dropdown filter**, không đổi `summary` / aggregates |
| Invalidate | `AiUsageDashboardCache::forgetDistinctModelIds()` sau store/update/destroy/setDefault/saveBindings |

**File:** `AiUsageDashboardService.php`, `AiUsageDashboardCache.php`, `AiModelController.php`, `config/ai.php`

### Retention

| Thành phần | Hành vi |
|------------|---------|
| `AI_USAGE_LOG_RETENTION_DAYS=0` | `php artisan ai:usage-prune` → **no-op** (mặc định an toàn) |
| `AiUsageRetentionService::pruneBatch()` | Xóa theo batch (mặc định 500), cutoff `now() - retention days` |
| Live guard | DB tên trong `AI_USAGE_LIVE_DATABASES` (mặc định `webshop`) → **refuse** trừ khi `AI_USAGE_ALLOW_LIVE_PURGE=true` |
| Purge live | **Không chạy** trong phase này |

**PHPUnit:** `AiUsageRetentionTest`, `AiUsageDashboardCacheTest`

---

## B — Benchmark staging

**Script:** `laravel/storage/framework/ai_usage_staging_perf_benchmark.php`  
**DB:** `webshop_ai_model_staging` only — rows `model_id=bench-synthetic-model`, cleaned sau benchmark  
**Artifact:** `laravel/storage/ai_usage_staging_perf_benchmark.json`

| Scale | Total rows | summary | daily | paginate | distinct (cold) | distinct (warm) |
|-------|------------|---------|-------|----------|-----------------|---------------|
| 10k | 10,000 | 58 ms | 17 ms | 7 ms | 24 ms | 8 ms |
| 100k | 100,000 | 418 ms | 138 ms | 33 ms | 178 ms | **7 ms** |

- Retention batch thử trên staging: **500 rows / ~21–25 ms**.
- **1M rows:** không chạy trong môi trường dev (ước lượng: summary có thể ~3–5s; cache warm vẫn ~ms). Khuyến nghị monitor sau 6 tháng production.

**EXPLAIN (100k):** summary dùng `ai_usage_logs_created_at_index` (range); `GROUP BY model_id` dùng `model_id_created_at` index.

---

## C — Backup / restore rehearsal

| Phương pháp | Kết quả |
|-------------|---------|
| `mysqldump` CLI trên máy dev | **BLOCKED** — `mysqldump` không có trong PATH Windows local |
| PDO clone staging → `webshop_ai_usage_prep_rehearsal` | **PASS** — 35 bảng, counts khớp, SHA-256 counts payload |

**Artifact:** `laravel/storage/ai_usage_backup_restore_rehearsal.json`  
**Production:** Runbook yêu cầu **mysqldump trên server** (Linux) + restore verify — cần phê duyệt riêng trước backup live.

---

## D — Kế hoạch backup production (chưa thực hiện)

| Hạng mục | Kế hoạch |
|----------|-----------|
| Phương pháp | `mysqldump --single-transaction` full `webshop` |
| Dung lượng | ~kích thước backup `webshop` hiện tại (bảng mới rỗng ban đầu) |
| Lưu trữ | Thư mục backup nội bộ + checksum |
| Verify | SHA-256 + restore vào DB tạm |
| Phê duyệt | DBA/DevOps — **chưa thực hiện** |

---

## E — Migration runbook

Đã tạo đầy đủ checklist §1–11 tại [GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md](./GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md).

---

## F — Regression PHPUnit

| Suite | Kết quả |
|-------|---------|
| `AiUsageTrackingTest` | 9 passed |
| `AiUsageRetentionTest` | 2 passed (**mới**) |
| `AiUsageDashboardCacheTest` | 1 passed (**mới**) |
| `GeminiUsageMetadataTest` | 2 passed |
| `--filter=AiModel` | 17 passed |
| `ChatIdleTimeoutTest` | 9 passed |
| `ProductDescriptionImageMemoryTest` | 1 passed |
| `AiModelManagerPermissionTest` | passed |

---

## Rủi ro & cảnh báo

| Mức | Mô tả |
|-----|--------|
| Warning | Backup production **chưa** chạy — cần ticket phê duyệt |
| Warning | Restore rehearsal local không dùng mysqldump — production phải rehearsal trên server |
| Warning | Benchmark **1M** chưa đo |
| Warning | Cache distinct model tối đa 10 phút trễ hiển thị model mới trong filter (đủ cho admin) |
| Info | `AI_USAGE_LOG_RETENTION_DAYS=0` giữ toàn bộ log cho đến khi policy purge được duyệt |

**Không có blocker** bảo mật / tương thích.

---

## File thay đổi (chuẩn bị)

| File | Mục đích |
|------|----------|
| `app/Services/Ai/AiUsageDashboardService.php` | Cache + GROUP BY distinct models |
| `app/Support/Ai/AiUsageDashboardCache.php` | Cache key / forget |
| `app/Services/Ai/AiUsageRetentionService.php` | Batch purge |
| `app/Console/Commands/AiUsagePruneCommand.php` | `ai:usage-prune` |
| `app/Http/Controllers/Admin/AiModelController.php` | Invalidate cache |
| `config/ai.php` | TTL cache, batch size |
| `tests/Feature/Admin/AiUsageRetentionTest.php` | Retention tests |
| `tests/Unit/Ai/AiUsageDashboardCacheTest.php` | Cache tests |
| `storage/framework/ai_usage_staging_perf_benchmark.php` | Benchmark tool |
| `storage/framework/ai_usage_backup_restore_rehearsal_php.php` | Rehearsal tool |

---

## Điều kiện chuyển phase Migration Production

1. **Phê duyệt** có chữ ký / ticket (không tự động).
2. Backup `webshop` + checksum + **restore verify trên server**.
3. Thực thi runbook §4–9 trong cửa sổ đã duyệt.
4. (Tuỳ chọn sau ổn định) Bật retention + cron prune theo policy.

---

## Kết luận tiêu chí

**PASS WITH WARNINGS** — Sẵn sàng đưa lên **phê duyệt migration**; các cảnh báo còn lại là vận hành (backup live, benchmark 1M, mysqldump trên môi trường deploy).
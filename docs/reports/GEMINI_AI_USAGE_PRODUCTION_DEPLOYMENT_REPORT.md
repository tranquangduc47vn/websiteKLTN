# AI Usage Dashboard — Production Deployment Report

**Ngày:** 2026-11-28  
**Môi trường:** `https://webshop.comm` (ServBay), DB `127.0.0.1` / `webshop`, MySQL **8.0.46**  
**Kết luận:** **PASS WITH WARNINGS** (migrate + smoke + dashboard service + PHPUnit **PASS**; UI browser chưa xác thực thủ công)

**Artifact:** `laravel/storage/ai_usage_production_deploy.json`

---

## PHASE 1 — Final backup

| Mục | Kết quả |
|-----|---------|
| `SELECT DATABASE()` | `webshop` |
| `ai_usage_logs` trước backup | **Không** |
| Migration pending | **Có** |
| Phương pháp | `mysqldump --single-transaction` (ServBay MySQL 8.4 client) |
| File mới (không ghi đè bản cũ) | `laravel/storage/backup_verification/webshop_pre_ai_usage_20261128-101508.sql` |
| Kích thước | **148,636** bytes |
| SHA-256 | `d7949b178d3a92275b9707fa67031dcc93174c787ebf10300ea3d249627948a7` |
| Readable | **Có** |

---

## PHASE 2 — Migration

| Mục | Kết quả |
|-----|---------|
| File | `2026_11_28_120000_create_ai_usage_logs_table.php` **only** |
| Guard | `WEBSHOP_ALLOW_LIVE_MIGRATE` + `WEBSHOP_MIGRATIONS_UNLOCK` set **chỉ trong process** deploy (không ghi `.env`) |
| Artisan | **DONE** (~82 ms) |
| Bảng | `ai_usage_logs` — InnoDB, utf8mb4_unicode_ci |
| Indexes | PRIMARY + 4 secondary (created_at, feature+created_at, model_id+created_at, success+created_at) |
| Nghiệp vụ | `orders=29`, `products=13` **không đổi** |

---

## PHASE 3 — Production smoke (2 API thật)

| Luồng | OK | Feature | Model | Tokens (in/out/total) |
|-------|-----|---------|-------|------------------------|
| Chat | ✓ | `customer_chat` | `gemini-3.1-flash-lite` | 12 / 1 / 13 |
| Mô tả SP | ✓ | `product_description` | `gemini-3.1-flash-lite` | 27 / 80 / 107 |

- **2** dòng mới trong `ai_usage_logs` (không trùng).
- Log **không** chứa prompt/chat/API key (chỉ metadata token + status).
- Token từ pipeline `GeminiUsageMetadata` (response thật).

---

## PHASE 4 — Dashboard verification

| Kiểm tra | Kết quả |
|----------|---------|
| `AiUsageDashboardService` summary (hôm nay) | 2 requests, 39 in / 81 out / 120 total |
| SQL đối chiếu | **Khớp** (total, input, output) |
| Daily series / feature breakdown | 1 ngày, 2 features |
| `/admin/ai-usage` browser | **WARNING** — chưa login admin thủ công; **PHPUnit** `test_dashboard_requires_ai_manage_permission` + `test_dashboard_summary_reflects_logged_requests` = PASS |
| Permission `ai.manage` | Covered by feature tests |

---

## PHASE 5 — Regression PHPUnit

| Suite | Kết quả |
|-------|---------|
| `AiUsageTrackingTest` | 9 passed |
| `GeminiUsageMetadataTest` | 2 passed |
| `AiUsageRetentionTest` | 2 passed |
| `AiUsageDashboardCacheTest` | 1 passed |
| `--filter=AiModel` | 17 passed |
| `ChatIdleTimeoutTest` | 9 passed |
| `ProductDescriptionImageMemoryTest` | 1 passed |

---

## Cảnh báo / ghi chú

1. **UI dashboard:** Chưa có bước QA browser với tài khoản admin thật sau deploy — khuyến nghị mở `/admin/ai-usage` và đối chiếu thẻ với SQL (đã khớp qua service layer).
2. **Guard migrate:** Lần chạy deploy đầu bị `MigrationSafetyGuard` chặn; lần hai dùng cờ process-only (pattern `run_live_ai_migration.php`).
3. **Purge:** `AI_USAGE_LOG_RETENTION_DAYS=0` — **không** chạy purge.

---

## Rollback (nếu cần)

- `DROP TABLE ai_usage_logs;` + xóa dòng migration tương ứng (chỉ khi chấp nhận mất log usage đã ghi).
- Khôi phục DB từ `webshop_pre_ai_usage_20261128-101508.sql` nếu cần full rewind.

---

## Tổng kết tiêu chí

| Tiêu chí | Đạt |
|----------|-----|
| Backup mới + SHA | ✓ |
| Migration một bảng | ✓ |
| Smoke 2 API | ✓ |
| Dashboard vs SQL (service) | ✓ |
| PHPUnit | ✓ |
| Browser QA | ○ (khuyến nghị) |

**PASS WITH WARNINGS** — Triển khai kỹ thuật **hoàn tất**; nên xác nhận UI admin một lần trên `https://webshop.comm/admin/ai-usage`.
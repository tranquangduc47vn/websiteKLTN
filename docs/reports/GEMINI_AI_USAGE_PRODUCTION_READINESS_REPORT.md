# AI Usage Dashboard — Production Readiness Audit

**Ngày:** 2026-11-28  
**Phạm vi:** AUDIT ONLY — **không** migrate / không ghi / không đổi cấu hình trên DB live `webshop`  
**Kết luận:** **PASS WITH WARNINGS**

**Tiền đề đã đạt (staging):** [GEMINI_AI_USAGE_REAL_API_STAGING_REPORT.md](./GEMINI_AI_USAGE_REAL_API_STAGING_REPORT.md)

---

## Tổng quan

Hệ thống AI Usage Dashboard đã được triển khai trong code Laravel: ghi log qua `AiCompletionService` → `AiUsageRecorder`, admin xem tại `/admin/ai-usage` (quyền `ai.manage`). Trên **production** `webshop`, bảng `ai_usage_logs` **chưa tồn tại**; ứng dụng vẫn chạy AI bình thường và hiển thị trang setup dashboard.

Triển khai production được đánh giá là **an toàn về dữ liệu và bảo mật** với migration CREATE TABLE độc lập, rollback đơn giản, downtime gần như **không đáng kể**. Các cảnh báo chủ yếu về **vận hành dài hạn** (retention, quy mô bảng lớn) — không chặn migration nếu có kế hoạch vận hành.

**Artifact read-only:** `laravel/storage/ai_usage_production_readiness_audit.json` (MySQL **8.0.46**, charset **utf8mb4** / **utf8mb4_unicode_ci**).

---

## A — Kiểm tra migration

**File:** `database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php`

### Cấu trúc

| Cột | Kiểu | Nullable / default | Ghi chú |
|-----|------|-------------------|---------|
| id | bigint unsigned AI | PK | Đủ cho hàng triệu dòng |
| provider | varchar(32) | NOT NULL | |
| ai_model_id | bigint unsigned | NULL | **Không FK** — không khóa bảng khác |
| model_id | varchar(128) | NOT NULL | Denormalized cho filter |
| feature | varchar(64) | NOT NULL | |
| input/output/thinking/cached/total_tokens | int unsigned | NULL | Không ước lượng khi thiếu metadata |
| http_status | smallint unsigned | NULL | |
| success | tinyint(1) | default 0 | |
| error_code | varchar(64) | NULL | Mã lỗi ngắn, không prompt |
| duration_ms | int unsigned | NULL | |
| created_at | datetime | NOT NULL, CURRENT_TIMESTAMP | Không `updated_at` — append-only |

### Index

- `created_at`
- `(feature, created_at)`
- `(model_id, created_at)`
- `(success, created_at)`

Phù hợp filter dashboard: `whereBetween(created_at, …)` + optional feature/model/status.

### MySQL 8.0.46 / charset

Đối chiếu **staging** (đã migrate): `ENGINE=InnoDB`, `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` — khớp `config/database.php`.

### Phụ thuộc & lock

- `up()`: `Schema::hasTable` → idempotent; **chỉ** `CREATE TABLE` mới — **không** ALTER bảng business.
- **Không** phụ thuộc dữ liệu bảng khác.
- **Rollback `down()`:** `dropIfExists('ai_usage_logs')` — an toàn khi bảng chỉ chứa log usage (chưa có FK inbound).

### Production vs staging

| | `webshop` (live) | `webshop_ai_model_staging` |
|---|------------------|----------------------------|
| Bảng `ai_usage_logs` | **Không** | **Có** (schema như trên) |
| Migration row | **Không** | `2026_11_28_120000_create_ai_usage_logs_table` batch 3 |

---

## B — Tương thích code production

### Luồng ghi nhận

| Thành phần | Vai trò |
|------------|---------|
| `GeminiClient` | Delegate `AiCompletionService` (chat + product desc) |
| `AiCompletionService::invokeRaw` | **Một** lần `usageRecorder->record` / API call |
| `GeminiProvider::post` | Gắn `usage` từ `GeminiUsageMetadata::fromResponse` |
| `AiUsageRecorder` | `tableReady()` false → **no-op**; lỗi insert → `Log::warning` only |

**Không có bảng:** AI vẫn OK; dashboard → `admin.ai.usage.setup`.

**Không ghi:** API key, prompt, chat body, PII — chỉ token + metadata call.

**Không trùng log:** Một record mỗi lần `invokeRaw` (đã kiểm chứng staging + PHPUnit).

**Token null:** `GeminiUsageMetadata` + recorder giữ null khi thiếu field.

### Admin & routing

- `routes/web.php`: `GET admin/ai-usage` trong `admin.auth` + `admin.permission:ai.manage`.
- `AiUsageController::index` — **GET only**, không endpoint sửa/xóa log.
- Sidebar: link AI Usage chỉ khi `$can('ai.manage')`.

### Dashboard & filter

- `AiUsageDashboardService::parseFilters` — preset cố định; `feature` whitelist `AiUsageFeature::filterable()`; `status` chỉ `ok`/`fail`; `model_id` trim + `where` parameterized.
- `paginateLogs(..., 25)` — không tải full history.
- View: output Blade `{{ }}` / `@json` cho chart — không raw HTML từ user input trên log.

### Pricing

- `config/ai.php` → `usage_pricing` mặc định **rỗng** → 「Chưa có dữ liệu giá」.

### File đã rà soát

`AiCompletionService.php`, `AiUsageRecorder.php`, `AiUsageDashboardService.php`, `AiUsageCostEstimator.php`, `AiUsageController.php`, `AiUsageLog.php`, `GeminiClient.php`, `Providers/GeminiProvider.php`, `Support/Ai/GeminiUsageMetadata.php`, `Support/Ai/AiUsageFeature.php`, `resources/views/admin/ai/usage/*`, `layouts/admin/sidebar.blade.php`, `routes/web.php`, `config/ai.php`.

---

## C — Hiệu năng

### Truy vấn chính (staging EXPLAIN, 2 rows — pattern tương đương production)

| Truy vấn | Index sử dụng | Ghi chú |
|----------|----------------|---------|
| Aggregate trong khoảng ngày | `ai_usage_logs_created_at_index` (range) | Tốt cho filter 7d/30d |
| GROUP BY `DATE(created_at)` | `created_at` + **Using temporary** | Chấp nhận được ở quy mô admin; cảnh báo khi rất lớn |
| Paginate `ORDER BY id DESC LIMIT 25` | PRIMARY (backward scan) + filter created_at | Ổn với default page size |

### Ước lượng quy mô (lý thuyết, không seed live)

| Rows | Ước lượng | Ghi chú |
|------|-----------|---------|
| 10k | ~ vài MB | Không đáng kể |
| 100k | ~ tens of MB | Dashboard 30 ngày vẫn ổn với index `created_at` |
| 1M | ~ 100–200 MB+ | `distinctModelIds()` scan DISTINCT toàn bảng khi mở dashboard — **cảnh báo**; nên thêm retention hoặc cache model list sau này |

**Ảnh hưởng AI Chat / mô tả:** Thêm một INSERT nhỏ sau HTTP (try/catch) — không chặn response khi DB lỗi.

---

## D — Bảo mật

| Mục | Kết quả |
|-----|---------|
| `ai.manage` | PHPUnit: guest redirect; user không quyền không vào AI routes |
| Auth | Route trong `admin.auth` |
| CSRF | Dashboard GET — không form POST mutate |
| SQL injection | Eloquent bindings; feature whitelist |
| XSS | Blade escape trên model_id, labels, error title |
| Mass assignment | Không có API tạo log từ HTTP request |
| IDOR | Không route `ai-usage/{id}` |
| Lộ key / prompt | Không lưu trong `ai_usage_logs`; log exception chỉ provider/feature (`record_failed`) |
| Truy cập trực tiếp URL | Guest → login; user không `ai.manage` → middleware deny |

---

## E — Regression (PHPUnit, không API thật thêm)

| Suite | Kết quả |
|-------|---------|
| `AiUsageTrackingTest` | 9 passed |
| `GeminiUsageMetadataTest` | 2 passed |
| `--filter=AiModel` | 17 passed |
| `ChatIdleTimeoutTest` | 9 passed |
| `ProductDescriptionImageMemoryTest` | 1 passed |
| `AiModelManagerPermissionTest` (lặp trong batch) | passed |

**Tổng:** Không regression phát hiện trong phạm vi audit.

---

## F — Kế hoạch triển khai production (chưa thực hiện)

### 1. Điều kiện trước migrate

- [ ] Duyệt nghiệm vụ chính thức (báo cáo audit này + staging real API PASS).
- [ ] Backup `webshop` hoàn chỉnh và **verify restore** trên DB tách (môi trường không production).
- [ ] Xác nhận `php artisan migrate:status` trên server production: migration **Pending**.
- [ ] Cửa sổ triển khai (có thể ngoài giờ cao điểm — rủi ro thấp).

### 2. Backup

```bash
mysqldump -u … -p --single-transaction --routines --triggers webshop > webshop_pre_ai_usage_YYYYMMDD-HHMMSS.sql
```

Lưu checksum/kích thước file; kiểm tra restore vào DB test.

### 3. Migration dự kiến

```bash
cd /path/to/laravel
php artisan migrate --path=database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php --force
```

**Không** dùng `migrate:fresh` / `rollback` toàn cục trên live.

### 4. Xác nhận sau migrate

```sql
SHOW TABLES LIKE 'ai_usage_logs';
SHOW INDEX FROM ai_usage_logs;
SHOW CREATE TABLE ai_usage_logs;
SELECT * FROM migrations WHERE migration LIKE '%ai_usage_logs%';
```

So sánh DDL với staging (audit JSON).

### 5. Smoke production (sau cutover)

1. Một tin nhắn **AI Chat** storefront (nội dung QA, không PII).
2. Một lần **tạo mô tả SP** admin (text-only tối thiểu).
3. Kiểm tra **2 dòng** `ai_usage_logs` (`customer_chat`, `product_description`).
4. Admin mở `/admin/ai-usage` — thẻ thống kê khớp `COUNT(*)` / `SUM(tokens)` SQL trong preset hôm nay.

### 6. Rollback

- Nếu chỉ mới có log usage (không phụ thuộc nghiệp vụ): `DROP TABLE ai_usage_logs;` + xóa dòng migration tương ứng (thủ công, có backup).
- Nếu đã phụ thuộc báo cáo: **không drop** — chỉ tắt dashboard / giữ bảng.

### 7. Ảnh hưởng & downtime

| Hạng mục | Ảnh hưởng |
|----------|-----------|
| Bảng orders/products/… | **Không** |
| AI Chat / mô tả | Bật ghi log sau migrate; hành vi AI không đổi |
| Downtime | **~ 0** (CREATE TABLE online; không lock bảng lớn) |

### 8. Sau go-live (khuyến nghị)

- Cấu hình `AI_USAGE_LOG_RETENTION_DAYS` + job purge (hiện config `0` = **chưa có job** trong code).
- Tùy chọn điền `usage_pricing` cho model production.

---

## Rủi ro & cảnh báo

| Mức | Mô tả | Mitigation |
|-----|--------|------------|
| **Warning** | `usage_log_retention_days = 0` — không purge tự động | Lập job xóa log cũ hoặc partition sau ~6–12 tháng |
| **Warning** | `distinctModelIds()` có thể chậm khi **≫ 100k** rows | Cache hoặc DISTINCT trên cửa sổ thời gian |
| **Warning** | Ngày custom invalid có thể làm `Carbon::parse` lỗi | Validate date trong filter (cải tiến tương lai) |
| **Info** | Pre-migrate production không ghi usage | Báo cáo lịch sử chỉ từ ngày migrate trở đi |

**Không phát hiện blocker** bảo mật, migration, hoặc tương thích AI hiện tại.

---

## Điều kiện chuyển sang phase Migration Production

Cho phép khi:

1. Phê duyệt vận hành (backup + rollback đã đọc).
2. Backup `webshop` mới & **đã thử restore**.
3. Chạy đúng **một** migration path như mục F.3.
4. Hoàn thành smoke production mục F.5 trong **24h** sau migrate.
5. (Khuyến nghị) Lịch xử lý retention trong backlog 30 ngày.

---

## Kết luận tiêu chí

| Tiêu chí | Đánh giá |
|----------|----------|
| Migration an toàn trên MySQL 8.0.46 | ✓ |
| Code tương thích khi chưa có bảng | ✓ |
| Bảo mật admin / không lộ secrets | ✓ |
| PHPUnit regression | ✓ |
| Kế hoạch backup / rollback | ✓ |
| Vận hành dài hạn | ⚠ cần retention / scale plan |

**PASS WITH WARNINGS** — Sẵn sàng **đề xuất** phase migration production sau phê duyệt; không tự động triển khai trong audit này.
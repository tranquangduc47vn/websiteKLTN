# AI Model Manager — Pre-Migration Safety Audit

**Dự án:** `D:\webshop\laravel`  
**Ngày audit:** 2026-11-26  
**Phạm vi:** AUDIT ONLY — không migrate, không ghi schema/dữ liệu trên `webshop`  
**Tham chiếu:** [AI_MODEL_MANAGER_READINESS.md](./AI_MODEL_MANAGER_READINESS.md)

---

## 1. Kết luận tổng thể

### **NOT READY** (thực thi migration trên database `webshop` ngay bây giờ)

| Tiêu chí | Đánh giá |
|----------|----------|
| File migration (kỹ thuật) | Đạt — additive, không xung đột tên bảng |
| Code / test sau hardening | Đạt — 21 test PASS |
| Database `webshop` sẵn sàng | Đạt — chưa có hai bảng AI Model Manager |
| **Điều kiện vận hành / guard / backup** | **Chưa đạt** — xem §3–§6 |

**Không BLOCKED:** Kết nối DB thành công, đọc schema OK, không đổi cấu hình.

**Sẵn sàng ở mức kỹ thuật** sau khi hoàn tất runbook (backup mới, unlock guard có kiểm soát, xác nhận `database()=webshop`, migrate `--path` chỉ file AI, QA sau migrate). Audit **không** tự chuyển sang phase migration.

---

## 2. Chi tiết migration

**File:** `laravel/database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php`  
**Không chỉnh sửa** trong phase audit.

### 2.1 Bảng `ai_models`

| Cột | Kiểu (Laravel → MySQL) | Ghi chú |
|-----|-------------------------|---------|
| `id` | `bigint unsigned` PK AI | Chuẩn Laravel `id()` |
| `name` | `varchar(120)` | |
| `provider` | `varchar(32)` | |
| `model_id` | `varchar(128)` | |
| `api_key_encrypted` | `text` | Lưu **ciphertext** `Crypt::encryptString`, không plaintext |
| `is_active` | `boolean` (tinyint) | default `true` |
| `is_default` | `boolean` | default `false` |
| `last_test_status` | `varchar(32)` nullable | |
| `last_tested_at` | `datetime` nullable | |
| `notes` | `text` nullable | |
| `created_at` / `updated_at` | `datetime` nullable | Khớp pattern V2 nullable timestamps |
| Index | `(provider, is_active)` | Không unique |

**Không có:** unique constraint `is_default` (logic ứng dụng).

### 2.2 Bảng `ai_feature_bindings`

| Cột | Kiểu | Ghi chú |
|-----|------|---------|
| `feature` | `varchar(64)` **PRIMARY** | |
| `ai_model_id` | `unsignedBigInteger` nullable | FK → `ai_models.id` |
| `updated_at` | `datetime` nullable | Không `created_at` |

**FK:** `nullOnDelete()` — xóa model → binding về NULL.

### 2.3 `up()` / `down()`

- `up()`: `Schema::hasTable` guard từng bảng — idempotent nếu chạy lại khi đã có bảng.
- Thứ tự tạo: `ai_models` trước, `ai_feature_bindings` sau (đúng cho FK).
- `down()`: `dropIfExists(ai_feature_bindings)` rồi `dropIfExists(ai_models)` — **đúng** thứ tự phụ thuộc FK.
- **Rollback:** chỉ xóa hai bảng do migration này tạo; không ALTER bảng V2 khác.

### 2.4 Xung đột schema hiện tại (`webshop`)

| Kiểm tra | Kết quả |
|----------|---------|
| Tên `ai_models` / `ai_feature_bindings` đã tồn tại trên `webshop` | **Không** |
| Bảng AI hiện có | `ai_conversations`, `ai_faqs`, `ai_messages`, `ai_settings` — **khác tên**, không xung đột |
| Cột trùng trên bảng khác | Không áp dụng (CREATE mới) |
| Engine / collation | DB mẫu `ai_settings`: **InnoDB**, **utf8mb4_unicode_ci** — phù hợp FK InnoDB |

### 2.5 Rủi ro migration

| Rủi ro | Mức | Mitigation |
|--------|-----|------------|
| Gián đoạn giữa hai `CREATE` (chỉ một bảng) | Thấp | Code `tablesReady()` yêu cầu **cả hai**; UI không CRUD; fallback `.env` |
| `down()` xóa toàn bộ cấu hình AI trong DB | Trung bình | Backup trước migrate; không rollback tùy tiện trên live |
| Bảng `migrations` trống trên `webshop` (0 row) | **Cao (vận hành)** | Sau migrate cần ghi nhận batch đúng; xem runbook §9 |

---

## 3. Chi tiết MigrationSafetyGuard

**File:** `laravel/app/Database/MigrationSafetyGuard.php`  
**Hook:** `AppServiceProvider` → `CommandStarting` → `blockReason()` → throw `MigrationBlockedException`.

### 3.1 Lệnh bị giám sát

`migrate`, `migrate:fresh`, `migrate:install`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `schema:load`.

**Migration AI** chạy qua `php artisan migrate` / `migrate --path=...` → **cùng guard**, không có ngoại lệ cho file `2026_11_26_140000_*`.

### 3.2 Kết quả trên môi trường audit (`php artisan webshop:migration-status`)

| Chỉ số | Giá trị |
|--------|---------|
| `database` | **webshop** |
| `v2_schema` | yes |
| `baseline_recorded` | **no** |
| `dangerous_files` | 0 |
| `migrate` | **blocked** |

Thông báo chặn (tóm tắt): kết nối đang là **webshop**; cần biến môi trường tạm (không đặt trong `.env`):

- `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE`
- `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`

Cùng cờ `WEBSHOP_MIGRATIONS_UNLOCK` cũng thỏa nhánh «V2 có schema nhưng chưa baseline trong `migrations`».

### 3.3 Đường bỏ qua guard

| Đường | Guard? |
|-------|--------|
| Artisan schema commands | Có |
| SQL DDL thủ công (mysql client) | **Không** — rủi ro quy trình, không khuyến nghị |
| `Artisan::call('migrate')` trong PHPUnit | Có sự kiện `CommandStarting`; test AI dùng DB `webshop_phase2_audit` và thường **đã có** bảng → không gọi migrate trên `webshop` |

### 3.4 Phạm vi tác động

Guard **không** chặn request HTTP. Migration AI **chỉ** thêm 2 bảng — không nằm trong `DANGEROUS_FILES`, không `migrate:fresh` trừ khi operator cố ý.

---

## 4. Trạng thái database `webshop`

**Nguồn:** cấu hình Laravel hiện tại (read-only). **Không** đọc `api_key_encrypted`, mật khẩu user, hay nội dung bí mật trong `ai_settings`.

### 4.1 Kết nối

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` | **webshop** |
| MySQL | 8.0.46 |
| Host | 127.0.0.1:3306 |

### 4.2 Schema

| Chỉ số | Giá trị |
|--------|---------|
| Số bảng (`table_schema = DATABASE()`) | **32** |
| `ai_models` | **Không tồn tại** |
| `ai_feature_bindings` | **Không tồn tại** |
| Bảng `ai_*` khác | `ai_conversations`, `ai_faqs`, `ai_messages`, `ai_settings` |
| `migrations` (bảng) | Có |
| Số dòng trong `migrations` | **0** |
| Row `2026_11_26_140000_create_ai_model_manager_tables` | **Không** |
| Row `2026_10_21_210000_establish_v2_schema_baseline` | **Không** |

`php artisan migrate:status` (read-only): migration AI — **Pending**.

### 4.3 Xung đột với migration

**Không có xung đột tên.** Sau migrate, FK từ `ai_feature_bindings` trỏ `ai_models` — cần InnoDB (đã khớp DB).

**Lưu ý vận hành:** Bảng `migrations` **trống** trong khi schema V2 đã có 32 bảng — lịch sử Laravel migration không phản ánh thực tế. Phase migration tiếp theo **bắt buộc** xác nhận cách ghi batch (path migrate + kiểm tra 1 row mới), tránh `migrate` full không kiểm soát.

---

## 5. Backup và khả năng phục hồi

**Thư mục:** `D:\webshop\databaseaddphpmyadmin\backups`

| File | Dung lượng | LastWriteTime (local) |
|------|------------|------------------------|
| `phase9a_webshop_legacy_pre_v2_20261021-060713.sql` | ~105 KB | 2026-10-21 13:07 |
| `phase9a_webshop_phase2_audit_20261021-060713.sql` | ~136 KB | 2026-10-21 13:07 |
| `phase9a_webshop_restore_phase8a_*.sql` | ~123 KB | 2026-10-21 13:07 |
| `phase9a_webshop_v2_migration_20261021-060713.sql` | ~123 KB | 2026-10-21 13:07 |
| `phase9c_webshop_v2_cutover_20261021-140646.sql` | ~1.6 KB | 2026-10-21 21:06 |
| `webshop_v2_post_cutover_20261021-121200.sql` | ~123 KB | 2026-10-21 12:12 |

### 5.1 Cấu trúc file SQL

- File `webshop_v2_post_cutover_*.sql`: header **mysqldump 8.0.46**, `Database: webshop`, có `CREATE TABLE` và `INSERT INTO` cho bảng V2 (cấu trúc + dữ liệu).
- **Không** có `CREATE TABLE` cho `ai_models` / `ai_feature_bindings` trong toàn bộ thư mục backup (đúng với thời điểm trước feature).

### 5.2 Đánh giá

| Tiêu chí | Kết quả |
|----------|---------|
| Backup tồn tại | Có (lô phase9, cutover 2026-10-21) |
| Phản ánh schema `webshop` hiện tại (32 bảng, không AI Model Manager) | **Gần đúng** — nhưng **cũ** (~2+ tháng trước audit) |
| Backup mới trước migration AI | **Chưa có** — **bắt buộc** trước phase migration |

### 5.3 Restore verification

**CHƯA XÁC MINH RESTORE** — không restore vào DB thật; không có môi trường tạm độc lập được xác nhận trong audit này.

**An toàn thông tin:** File backup chứa dữ liệu nhạy cảm (hash mật khẩu admin, v.v.). Báo cáo **không** trích nội dung đó. Giữ backup ngoài git, hạn chế quyền truy cập.

---

## 6. Kiểm tra bảo mật API key (code)

| Kênh | Trạng thái |
|------|------------|
| Lưu DB | `api_key_encrypted` + `Crypt::encryptString` |
| HTML admin | `maskedApiKey()`; form `type=password` |
| JSON test connection | Chỉ `ok`, `message` (+ CSRF meta) |
| Provider logs (`GeminiProvider` / `OpenAIProvider`) | Chỉ `status` / `provider`; **không** key |
| `AiModelController` | `tablesReady()` guard; không serialize ciphertext |
| Phân quyền | User → redirect; Admin/Mod → `ai.manage` |

**Không** phát hiện đường code tự `Schema::create` / `Artisan::migrate` trong `app/` (ngoài migration file và test).

**Fallback `.env`:** `AIModelManager::resolveForFeature()` → `fromEnvGemini()` khi `!tablesReady()` hoặc không có model active; hardening + test đã xác nhận.

---

## 7. Kết quả test

Chạy trong audit (không API thật; PHPUnit `WEBSHOP_TEST_DATABASE=webshop_phase2_audit`, **không** ghi `webshop` — `LegacyMysqlTestCase` + `DatabaseTransactions`).

| Suite | PASS | FAIL | SKIPPED |
|-------|------|------|---------|
| `AiModelManagerTest` | 8 | 0 | 0 |
| `AiModelManagerPermissionTest` | 3 | 0 | 0 |
| `ProductAiDescriptionTest` | 7 | 0 | 0 |
| `AIModelManagerTablesReadyTest` | 2 | 0 | 0 |
| `MigrationSafetyTest` | 1 | 0 | 0 |
| **Tổng** | **21** | **0** | **0** |

Lệnh:

```text
php artisan test tests/Feature/Admin/AiModelManagerTest.php
  tests/Feature/Admin/AiModelManagerPermissionTest.php
  tests/Feature/Admin/ProductAiDescriptionTest.php
  tests/Unit/Ai/AIModelManagerTablesReadyTest.php
  tests/Feature/MigrationSafetyTest.php
```

Duration ~1.8s (môi trường audit).

---

## 8. Rủi ro còn tồn tại (sau audit)

| # | Rủi ro | Mức |
|---|--------|-----|
| 1 | Backup cũ, chưa có snapshot ngay trước migrate | Cao |
| 2 | `migrations` trống trên `webshop` — theo dõi batch kém | Cao |
| 3 | Guard chặn migrate thường — cần unlock đúng quy trình | Trung bình |
| 4 | Import legacy từ `.env` ghi row + `ai_settings` ngay sau migrate | Trung bình |
| 5 | `APP_KEY` đổi → không decrypt key DB | Cao (vận hành dài hạn) |
| 6 | Test connection prod gọi HTTP thật | Trung bình |
| 7 | OpenAI E2E chưa trong CI | Thấp |
| 8 | Restore chưa kiểm chứng | Trung bình |

---

## 9. Runbook đề xuất — phase migration tiếp theo

**Chỉ thực hiện khi user xác nhận phase tiếp theo.** Audit **không** chạy các bước dưới.

### 9.1 Điều kiện cần

- [ ] Đã đọc báo cáo này và [AI_MODEL_MANAGER_READINESS.md](./AI_MODEL_MANAGER_READINESS.md)
- [ ] Backup logical **mới** của `webshop` (tên file + timestamp)
- [ ] `php artisan webshop:migration-status` → hiểu lý do block
- [ ] Cửa sổ bảo trì / staging đã thử trước (khuyến nghị mạnh)

### 9.2 Backup

```text
# Ví dụ mysqldump (chạy ngoài Laravel, không commit file)
mysqldump -h 127.0.0.1 -u ... --single-transaction --routines=false webshop > backup_pre_ai_model_YYYYMMDD.sql
```

Xác nhận file > 0 byte, mở đầu mysqldump, có `CREATE TABLE` cho `orders`, `ai_settings`, v.v.

### 9.3 Xác nhận đúng database

```text
php artisan webshop:migration-status
# database=webshop
```

Trong session migrate: `SELECT DATABASE();` phải trả `webshop`.

### 9.4 Chạy migration (chỉ file AI)

**Không** đặt unlock trong `.env`. Chỉ biến tạm trong shell (PowerShell ví dụ):

```text
$env:WEBSHOP_ALLOW_LIVE_MIGRATE="I_UNDERSTAND_THIS_IS_LIVE"
$env:WEBSHOP_MIGRATIONS_UNLOCK="baseline-verified"
cd D:\webshop\laravel
php artisan migrate --path=database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php --force
```

Sau đó **xóa** biến môi trường unlock khỏi session.

### 9.5 Kiểm tra sau migration

```text
php artisan migrate:status   # migration AI = Ran
php artisan db:table ai_models
php artisan db:table ai_feature_bindings
SELECT COUNT(*) FROM migrations WHERE migration LIKE '%ai_model%';
```

Ứng dụng:

- Admin (Mod) → `/admin/ai-models` — không lỗi SQL; có thể import 1 row từ `.env`
- Không lộ plaintext key (DevTools)
- Tạo mô tả SP — vẫn hoạt động
- User (level 2) — không vào được AI Model Manager

### 9.6 Nếu migration thất bại

1. **Không** chạy `migrate:fresh` / `db:wipe` trên `webshop`.
2. Ghi log lỗi Artisan / MySQL.
3. Nếu chỉ một bảng được tạo: **không** sửa tay trừ khi có runbook; có thể `down()` **chỉ** khi hai bảng ở trạng thái do migration tạo và đã backup — file `down()` drop 2 bảng.
4. Khôi phục từ backup **mới** nếu schema/data hỏng.
5. Rollback release code nếu cần; bảng có thể giữ hoặc drop theo quyết định có backup.

---

## 10. Danh sách file đã đọc / đã tạo

### Đã đọc (tiêu biểu)

- `laravel/database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php`
- `laravel/app/Database/MigrationSafetyGuard.php`
- `laravel/app/Database/V2SchemaBaseline.php`
- `laravel/app/Providers/AppServiceProvider.php`
- `laravel/app/Console/Commands/MigrationStatusCommand.php`
- `laravel/app/Http/Controllers/Admin/AiModelController.php`
- `laravel/app/Services/Ai/AIModelManager.php`
- `laravel/app/Services/Ai/AiCompletionService.php`
- `laravel/app/Services/Ai/AIProviderManager.php`
- `laravel/app/Services/Ai/Providers/GeminiProvider.php`
- `laravel/app/Services/Ai/Providers/OpenAIProvider.php`
- `laravel/routes/web.php` (nhóm `ai.manage`)
- `laravel/tests/Feature/MigrationSafetyTest.php`
- `laravel/tests/Feature/Admin/AiModelManagerTest.php`
- `laravel/tests/Feature/Admin/AiModelManagerPermissionTest.php`
- `laravel/tests/Feature/Admin/ProductAiDescriptionTest.php`
- `laravel/tests/Unit/Ai/AIModelManagerTablesReadyTest.php`
- `laravel/tests/LegacyMysqlTestCase.php`
- `laravel/phpunit.xml`
- `docs/reports/AI_MODEL_MANAGER_READINESS.md`
- `databaseaddphpmyadmin/backups/*` (metadata + header/cấu trúc SQL, không trích dữ liệu nhạy cảm)

### Đã tạo

- `docs/reports/AI_MODEL_MANAGER_PRE_MIGRATION_AUDIT.md` (báo cáo này)

### Script tạm (đã xóa)

- `laravel/storage/framework/pre_migration_audit_readonly.php` — chỉ `SELECT` / `information_schema`; đã xóa sau khi chạy.

---

## Xác nhận tuân thủ audit

| Yêu cầu | Trạng thái |
|---------|------------|
| Không `migrate` / destructive SQL trên `webshop` | Đạt |
| Không đổi `.env` / API key | Đạt |
| Không gọi API AI thật | Đạt |
| Không tự chuyển phase migration | Đạt |

**Chờ xác nhận của bạn** để bắt đầu phase migration thực thi.
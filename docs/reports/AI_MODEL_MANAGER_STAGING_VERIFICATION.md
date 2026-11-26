# AI Model Manager — Backup & Staging Verification

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Tham chiếu:** [AI_MODEL_MANAGER_PRE_MIGRATION_AUDIT.md](./AI_MODEL_MANAGER_PRE_MIGRATION_AUDIT.md)

**Phạm vi phase:** Backup mới từ `webshop`, restore lên staging độc lập, thử migration AI trên staging. **Không** migrate `webshop`, **không** bật unlock live/guard, **không** sửa `.env`.

---

## 1. Kết luận tổng thể

### **NOT READY** (live migration)

| Hạng mục | Kết quả |
|----------|---------|
| Backup mới `webshop` | **Đạt** (PHP/PDO logical; xem §2) |
| Restore lên staging | **Đạt** — đối chiếu §4 |
| Migration AI trên staging (`artisan migrate --path`) | **BLOCKED** — `MigrationSafetyGuard` (§5, §8) |
| Database `webshop` không đổi | **Xác nhận** — §9 |

**Tiếp theo:** Chuẩn bị **chiến lược migration history** (§8), rồi phase migration live có kiểm soát (unlock chỉ khi operator quyết định, không trong audit này).

---

## 2. Backup mới

### 2.1 Phương thức

| Thử | Kết quả |
|-----|---------|
| `C:\xampp\mysql\bin\mysqldump.exe` | **Thất bại** — lỗi plugin `caching_sha2_password` (client XAMPP không tương thích MySQL 8 server) |
| **PHP/PDO logical backup** (Laravel, `REPEATABLE READ` transaction) | **Thành công** |

Script dùng một lần: `laravel/storage/framework/run_webshop_backup.php` (không ghi mật khẩu ra log).

### 2.2 File backup

| Thuộc tính | Giá trị |
|------------|---------|
| Đường dẫn | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261126-151831.sql` |
| Dung lượng | **120 737** bytes (~118 KiB) |
| SHA-256 | `b220d60f485216937f25aa2194c6148f24814f3045c868c14abd4521b5232f29` |
| Nguồn | `SELECT DATABASE()` = **webshop** |
| Bảng | **32** (31 bảng có dữ liệu INSERT) |
| Kiểm tra mẫu | Có `CREATE TABLE` và `INSERT INTO` |
| Triggers / routines / events | Đã xử lý trong script (bỏ qua lỗi trigger/event nếu không có trên DB) |

**Không** ghi đè backup cũ trong thư mục.

---

## 3. Kết quả restore

### 3.1 Database staging

| Thuộc tính | Giá trị |
|------------|---------|
| Tên | **`webshop_ai_model_staging`** |
| Trạng thái ban đầu | **Chưa tồn tại** → `CREATE DATABASE` (utf8mb4 / utf8mb4_unicode_ci) |
| Đích restore | Chỉ staging — **không** restore vào `webshop` |
| Câu lệnh SQL thực thi (ước lượng) | 100 batch (CREATE + INSERT gộp) |

### 3.2 Kết quả

| Kiểm tra | Restore staging | `webshop` (nguồn lúc backup) |
|----------|-----------------|-------------------------------|
| Số bảng | 32 | 32 |
| `orders` | 29 | 29 |
| `order_items` | 36 | 36 |
| `payments` | 29 | 29 |
| `products` | 13 | 13 |
| `product_variants` | 86 | 86 |
| `users` | 2 | 2 |

### 3.3 Ràng buộc & engine (mẫu `orders` + tổng hợp schema)

| Chỉ số | `webshop` | `webshop_ai_model_staging` | Khớp |
|--------|-----------|----------------------------|------|
| PRIMARY KEY (số constraint) | 32 | 32 | Có |
| FOREIGN KEY | 33 | 33 | Có |
| UNIQUE | 18 | 18 | Có |
| `orders` ENGINE | InnoDB | InnoDB | Có |
| `orders` collation | utf8mb4_unicode_ci | utf8mb4_unicode_ci | Có |

**Không** xuất dữ liệu cá nhân / bí mật trong báo cáo.

**RESTORE VERIFICATION:** Đạt trong phạm vi số bảng, số dòng bảng nghiệp vụ chính, PK/FK/UNIQUE tổng hợp, engine/collation mẫu. Chưa đối chiếu byte-for-byte toàn file SQL.

---

## 4. Database staging sử dụng

- **`webshop_ai_model_staging`** — tạo mới trong phase này, chứa bản sao restore từ backup §2.
- **`webshop`** — chỉ đọc backup + xác nhận cuối phase; **không** có `ai_models` / `ai_feature_bindings` sau phase.

---

## 5. Kết quả migration AI trên staging

### 5.1 Điều kiện trước migrate

| Kiểm tra | Kết quả |
|----------|---------|
| Laravel kết nối staging (khi chạy bước migrate) | `database()` = `webshop_ai_model_staging` |
| `ai_models` / `ai_feature_bindings` | **Chưa có** |
| `migrations` (số dòng) | **0** |
| `php artisan migrate` (guard) | **Blocked** |

**Lý do chặn (staging):**

```text
Migration bị chặn: database webshop_ai_model_staging đã có schema V2 nhưng bảng migrations chưa có baseline
2026_10_21_210000_establish_v2_schema_baseline. ...
```

**Không** đặt `WEBSHOP_ALLOW_LIVE_MIGRATE` / `WEBSHOP_MIGRATIONS_UNLOCK` (theo phase). **Không** `artisan migrate --path` thành công.

### 5.2 Sau khi cố migrate (thực tế: không chạy được)

| Kiểm tra | Kết quả |
|----------|---------|
| `ai_models` / `ai_feature_bindings` | Vẫn **không** |
| `migrations` | Vẫn **0** dòng |
| Dữ liệu nghiệp vụ (bảng §3) | **Không đổi** so với ngay sau restore |

### 5.3 DDL dự kiến (chưa áp dụng trên staging do guard)

Từ file migration (tham chiếu): `api_key_encrypted` → **TEXT**; FK `ai_feature_bindings.ai_model_id` → `ai_models.id` (`nullOnDelete`).

**Cấu trúc hai bảng mới:** **CHƯA XÁC MINH TRÊN STAGING** (blocked). Đã xác minh trên code + test PHPUnit (học migrate trên `webshop_phase2_audit` trong CI).

---

## 6. Trạng thái bảng `migrations`

| Database | Số dòng | Ghi chú |
|----------|---------|---------|
| `webshop` | 0 | Schema V2 đủ 32 bảng, không lịch sử Laravel |
| `webshop_ai_model_staging` (sau restore) | 0 | Giống nguồn |
| Sau thử migrate staging | 0 | Migrate không chạy |

---

## 7. Đánh giá rủi ro migration history (mục F)

### 7.1 Vì sao V2 không có lịch sử migration?

Schema `webshop` được đưa vào bằng quy trình V2 (dump SQL / cutover 2026-10-21, xem backup cũ trong `databaseaddphpmyadmin\backups`), **không** qua chuỗi `php artisan migrate` đầy đủ trên live. Bảng `migrations` tồn tại nhưng **trống**.

### 7.2 Chạy riêng migration AI — rủi ro sau này

Nếu chỉ ghi **một** dòng `2026_11_26_140000_create_ai_model_manager_tables` vào `migrations` (sau migrate thành công):

- `php artisan migrate` không baseline vẫn bị **MigrationSafetyGuard** chặn (trừ khi unlock).
- Các file pending khác (`2026_10_21_210000_establish_v2_schema_baseline`, `2026_11_26_120000_add_vnpay_to_payments_method_enum`, …) vẫn **Pending** trong code — nếu sau này migrate **không** `--path`, Laravel có thể cố chạy chúng → **rủi ro** (VNPay enum ALTER, baseline no-op).

### 7.3 Laravel xử lý migration cũ pending

- `migrate` (full): chạy mọi file chưa trong `migrations` theo thứ tự tên.
- `migrate --path=.../2026_11_26_140000_...`: chỉ file AI — **đúng** cho cutover AI nếu guard cho phép.

### 7.4 Có cần baseline migration history?

**Khuyến nghị (không thực hiện trong phase):**

1. **Chính sách rõ:** live chỉ `migrate --path` từng feature (AI, VNPay riêng phase), **không** `migrate` full.
2. **Tùy quy trình:** ghi baseline `2026_10_21_210000_establish_v2_schema_baseline` vào `migrations` **một lần** trên staging trước, kiểm thử, rồi mới live — cần quyết định operator (audit **không** tự ghi batch).
3. Giữ guard; unlock chỉ trong cửa sổ vận hành có backup, không đưa vào `.env`.

### 7.5 Staging lesson

Restore + V2 schema **đủ** để test dữ liệu, nhưng **guard chặn mọi** `migrate` trên DB có V2 mà không baseline/unlock — kể cả staging. Để test `artisan migrate --path` trên staging cần **một trong**:

- Chiến lược baseline/unlock **chỉ trên staging** (operator, không phải live), **hoặc**
- Cơ chế guard riêng cho DB tên `*_staging` (thay đổi code — ngoài phase này).

---

## 8. Bảo mật API key (xác nhận lại)

- Backup chứa dữ liệu kinh doanh; **không** trích nội dung nhạy cảm vào báo cáo.
- Code hardening không đổi trong phase; không gọi API AI thật.

---

## 9. Xác nhận `webshop` không bị thay đổi

Sau toàn bộ phase (kết nối Laravel mặc định = `webshop`):

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` | **webshop** |
| Số bảng | **32** |
| `ai_models` | **Không** |
| `ai_feature_bindings` | **Không** |
| `webshop:migration-status` | `migrate=blocked` (live guard) — không đổi so với pre-migration audit |

**Không** chạy migration, DROP, TRUNCATE trên `webshop`.

---

## 10. Kiểm thử PHPUnit (không đổi)

Chạy trên `WEBSHOP_TEST_DATABASE=webshop_phase2_audit` (không ghi `webshop`):

| Suite | PASS | FAIL | SKIPPED |
|-------|------|------|---------|
| AiModelManagerTest | 8 | 0 | 0 |
| AiModelManagerPermissionTest | 3 | 0 | 0 |
| ProductAiDescriptionTest | 7 | 0 | 0 |
| MigrationSafetyTest | 1 | 0 | 0 |
| **Tổng** | **19** | **0** | **0** |

---

## 11. Rủi ro còn tồn tại

1. **Artisan migrate blocked** trên mọi DB V2 không baseline (staging + live).
2. **`migrations` trống** trên live — pending VNPay + baseline nếu migrate nhầm full.
3. Client **mysqldump** XAMPP không dùng được với MySQL 8 auth — cần client 8.x hoặc PHP backup cho lần sau.
4. **Chưa verify DDL** `ai_models` trên staging (do guard).
5. Staging DB **đang tồn tại** — không xóa trong phase; lần sau nếu đã có dữ liệu → dừng theo runbook.

---

## 12. Runbook đề xuất — live migration (chờ user duyệt phase tiếp)

1. Backup mới (PHP logical hoặc mysqldump 8.x tương thích) — lưu SHA-256.
2. `php artisan webshop:migration-status` — xác nhận `database=webshop`.
3. **Quyết định migration history:** baseline staging test / chỉ `--path` AI / ghi batch có kiểm soát (không tự động trong agent).
4. Cửa sổ vận hành: biến môi trường **tạm** unlock (theo [PRE_MIGRATION_AUDIT](./AI_MODEL_MANAGER_PRE_MIGRATION_AUDIT.md)) — **chỉ** khi operator chấp nhận rủi ro baseline.
5. `php artisan migrate --path=database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php --force`
6. Kiểm tra: hai bảng, FK, `api_key_encrypted` TEXT, **một** dòng migration AI, counts bảng nghiệp vụ không đổi.
7. QA `/admin/ai-models`, mô tả SP, quyền User.
8. Rollback: `down()` chỉ nếu backup mới còn; không `migrate:fresh`.

---

## 13. File đã đọc / tạo / dùng

### Đã tạo

- `docs/reports/AI_MODEL_MANAGER_STAGING_VERIFICATION.md` (báo cáo này)
- `databaseaddphpmyadmin/backups/webshop_pre_ai_model_manager_20261126-151831.sql` (artifact backup)

### Script tạm (staging verification)

- `laravel/storage/framework/run_webshop_backup.php`
- `laravel/storage/framework/run_staging_verification.php`
- `laravel/storage/framework/compare_webshop_staging.php`

### Đã đọc (tiêu biểu)

- `database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php`
- `app/Database/MigrationSafetyGuard.php`
- Báo cáo pre-migration audit & readiness

---

**Kết thúc phase.** Không thực hiện live migration. Chờ xác nhận phase tiếp theo.
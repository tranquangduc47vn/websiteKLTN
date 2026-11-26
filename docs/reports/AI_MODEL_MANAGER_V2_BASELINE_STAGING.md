# V2 Migration Baseline Strategy — Staging Trial

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Database staging:** `webshop_ai_model_staging` only  
**Database live:** `webshop` — **không thay đổi** trong phase này  

**Tham chiếu:** READINESS, PRE_MIGRATION_AUDIT, STAGING_VERIFICATION reports; backup `webshop_pre_ai_model_manager_20261126-151831.sql` (SHA-256 `b220d60f485216937f25aa2194c6148f24814f3045c868c14abd4521b5232f29`).

---

## 1. Kết luận

### **READY FOR LIVE MIGRATION** (có điều kiện runbook)

| Hạng mục | Kết quả |
|----------|---------|
| Đối chiếu migration ↔ schema V2 | Hoàn tất (§2) |
| Baseline strategy trên staging | **Thành công** — ghi history, không chạy `up()` cũ |
| Migration AI `--path` trên staging | **Thành công** (guard cho phép sau baseline) |
| Dữ liệu nghiệp vụ (số dòng) | **Không đổi** |
| `webshop` live | **32 bảng**, `migrations` **0**, không `ai_models` |

**Live vẫn cần:** backup mới, `WEBSHOP_ALLOW_LIVE_MIGRATE` (tạm, không `.env`), baseline history giống staging, `migrate --path` **chỉ** AI — **không** `migrate` full (VNPay vẫn pending).

---

## 2. Migration inventory

### 2.1 Đang dùng (`database/migrations/`)

| File | Mục đích |
|------|----------|
| `2026_10_21_210000_establish_v2_schema_baseline.php` | V2: cài SQL trên DB trống; DB đã có V2 → **no-op** `install()` |
| `2026_11_26_120000_add_vnpay_to_payments_method_enum.php` | `ALTER payments.method` thêm `vnpay` |
| `2026_11_26_140000_create_ai_model_manager_tables.php` | `ai_models`, `ai_feature_bindings` |

### 2.2 Cách ly (`database/migrations_quarantine/`)

Không nằm trong `database/migrations` → Laravel **không** nạp. **Không baseline**, không coi là đã chạy.

---

## 3. Bảng đối chiếu migration ↔ schema V2 (staging / webshop trước phase)

| Migration | Bảng/cột/index thay đổi | Schema hiện tại (bằng chứng) | Kết luận |
|-----------|-------------------------|------------------------------|----------|
| `2026_10_21_210000_establish_v2_schema_baseline` | 31 bảng V2 (`V2SchemaBaseline::TABLES`) | `V2SchemaBaseline::present()` = true; `missingTables()` = **[]**; 32 bảng (31 V2 + `migrations`) | **APPLIED** (schema khớp; `up()` trên DB này là no-op) |
| `2026_11_26_120000_add_vnpay_to_payments_method_enum` | `payments.method` ENUM thêm `vnpay` | `information_schema`: `enum('cod','bank_transfer')` (staging & live) | **NOT APPLIED** — **không baseline** |
| `2026_11_26_140000_create_ai_model_manager_tables` | Tạo `ai_models`, `ai_feature_bindings` | Trước phase: bảng **không** tồn tại | **NOT APPLIED** (đến khi chạy trên staging) |
| Quarantine Laravel skeleton | `users`, `cache`, `jobs` mới | V2 `users` đã có `password_hash`; không có `cache`/`jobs` | **NOT APPLIED** (và không migrate) |
| Quarantine `transaction` bank transfer | Cột trên `transaction` | Bảng `transaction` **không** tồn tại | **NOT APPLIED** (legacy) |

**Không** có mục **UNKNOWN** trong inventory hiện tại.

---

## 4. Baseline strategy được chọn

### Phương án: **Ghi history batch 1, không chạy `artisan migrate` cho baseline V2**

**Lý do (ít rủi ro):**

1. `V2SchemaBaseline::install()` trên DB đã V2 chỉ **kiểm tra** `missingTables()` — không ALTER/CREATE nếu đủ bảng.
2. Chạy `migrate` full cho baseline vẫn an toàn về schema nhưng **không cần** và dễ nhầm với migration khác.
3. **INSERT** một dòng `migrations` cho `2026_10_21_210000_establish_v2_schema_baseline` là bằng chứng “schema V2 đã có trước Laravel history” — khớp `MigrationSafetyGuard::baselineRecorded()`.
4. **Không** INSERT VNPay — enum chưa có `vnpay` → giữ **pending** để Phase VNPay riêng.
5. **Không** ghi tất cả migration cũ.

**MigrationSafetyGuard:** Sau INSERT baseline, `blockReason('migrate')` = **null** trên staging (không cần `WEBSHOP_MIGRATIONS_UNLOCK` vì `baseline_recorded=yes`).

**Laravel `migrate` (full) trên staging sau baseline:** chỉ còn pending **VNPay** (+ file không baseline) — **không chạy full** trong phase; chỉ `--path` AI.

**Rollback:** baseline `down()` throw; VNPay/AI có `down()` riêng — tránh `migrate:rollback` trên live.

---

## 5. Migration history trước / sau (staging)

| Thời điểm | `migrations` rows |
|-----------|-------------------|
| Trước | 0 |
| Sau baseline (INSERT) | 1 — `2026_10_21_210000_establish_v2_schema_baseline`, batch **1** |
| Sau AI `--path` | 2 — thêm `2026_11_26_140000_create_ai_model_manager_tables`, batch **2** |

**VNPay:** vẫn **pending** (không có dòng, enum chưa đổi).

**`php artisan migrate:status` (staging):** kỳ vọng — baseline **Ran**, VNPay **Pending**, AI **Ran** (override `DB_DATABASE=webshop_ai_model_staging` khi gọi CLI).

---

## 6. Kết quả thử baseline (staging)

**Điều kiện trước ghi:**

- `SELECT DATABASE()` = `webshop_ai_model_staging`
- `v2_missing_tables` = `[]`
- Guard trước: blocked (chưa baseline)

**Thao tác:** `INSERT INTO migrations` (baseline only) — script `laravel/storage/framework/run_staging_baseline_ai.php`

**Sau baseline:**

- `guard_after_baseline` = **null** (cho phép migrate)
- Schema nghiệp vụ: số dòng bảng §7 không đổi

---

## 7. Kết quả migration AI (staging)

**Lệnh:** `php artisan migrate --path=database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php --force`  
**Không** sửa guard; **không** unlock live; **không** SQL tay.

**Kết quả:** `DONE` (~110ms).

### Kiểm tra schema

| Kiểm tra | Kết quả |
|----------|---------|
| `ai_models` | Có — 12 cột |
| `ai_feature_bindings` | Có — PK `feature`, FK → `ai_models.id` |
| `api_key_encrypted` | `text`, NOT NULL |
| Index `ai_models` | PRIMARY `id`; `(provider, is_active)` |
| FK bindings | `ai_feature_bindings_ai_model_id_foreign` → `ai_models.id` |

### Đối chiếu dữ liệu nghiệp vụ

| Bảng | Trước | Sau |
|------|-------|-----|
| orders | 29 | 29 |
| order_items | 36 | 36 |
| payments | 29 | 29 |
| products | 13 | 13 |
| product_variants | 86 | 86 |
| users | 2 | 2 |

| Chỉ số schema | Trước | Sau |
|---------------|-------|-----|
| Bảng (tổng) | 32 | 34 (+2 AI) |
| PK constraints | 32 | 34 |
| FK constraints | 33 | 34 |

`payments.method` vẫn `enum('cod','bank_transfer')`.

---

## 8. Kiểm tra tương thích (PHPUnit)

**Môi trường:** `WEBSHOP_TEST_DATABASE=webshop_phase2_audit` (không ghi `webshop` / staging).

| Suite | PASS | FAIL | SKIPPED |
|-------|------|------|---------|
| AiModelManagerTest | 8 | 0 | 0 |
| AiModelManagerPermissionTest | 3 | 0 | 0 |
| ProductAiDescriptionTest | 7 | 0 | 0 |
| AIModelManagerTablesReadyTest | 2 | 0 | 0 |
| MigrationSafetyTest | 1 | 0 | 0 |
| **Tổng** | **21** | **0** | **0** |

Không gọi API thật. Staging có bảng AI — hành vi UI/CRUD đã được cover bởi test trên DB test riêng.

---

## 9. Rủi ro còn lại

| # | Rủi ro | Ghi chú |
|---|--------|---------|
| 1 | Live `database=webshop` vẫn cần **`WEBSHOP_ALLOW_LIVE_MIGRATE`** dù đã baseline | Khác staging |
| 2 | `php artisan migrate` **full** sẽ chạy **VNPay** pending | Chỉ dùng `--path` AI trên live |
| 3 | Baseline INSERT trên live phải có **cùng bằng chứng** V2 đủ bảng | Sai → dữ liệu không khớp history |
| 4 | Staging đã thay đổi; lần restore sau cần backup/restore hoặc drop có kiểm soát | Không động live |
| 5 | `migrations` live vẫn **0** sau phase | Đúng yêu cầu |

---

## 10. Runbook đề xuất — live (chờ user duyệt phase)

1. Backup mới `webshop` + SHA-256.
2. `php artisan webshop:migration-status` — `database=webshop`.
3. Kiểm tra `V2SchemaBaseline::missingTables()` = `[]` (read-only / tinker staging script pattern).
4. **INSERT** (hoặc migrate no-op baseline — ưu tiên INSERT như staging) **chỉ** `2026_10_21_210000_establish_v2_schema_baseline`, batch 1 — **không** INSERT VNPay nếu enum chưa có `vnpay`.
5. Cửa sổ shell tạm: `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE` (live only; không ghi `.env`).
6. `php artisan migrate --path=database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php --force`
7. Kiểm tra: 2 bảng AI, 2 dòng `migrations` (baseline + AI), counts nghiệp vụ không đổi.
8. QA `/admin/ai-models`, import legacy tùy chọn, quyền User.
9. **Không** chạy migrate full cho đến khi phase VNPay được duyệt riêng.

---

## 11. Xác nhận `webshop` không đổi

| Kiểm tra | Sau phase |
|----------|-----------|
| `database` | `webshop` |
| Số bảng | 32 |
| `migrations` | 0 dòng |
| `ai_models` / `ai_feature_bindings` | Không |
| Guard live | Vẫn blocked (chưa baseline + live unlock) |

---

## 12. Artifact / script

- `laravel/storage/framework/run_staging_baseline_ai.php` — baseline INSERT + AI migrate trên staging only (có kiểm tra `DATABASE()`).

---

**Kết thúc phase.** Không live migrate. Chờ xác nhận người dùng.
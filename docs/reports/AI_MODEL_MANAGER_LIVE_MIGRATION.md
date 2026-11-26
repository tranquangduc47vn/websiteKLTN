# AI Model Manager — Live Migration Report

**Dự án:** `D:\webshop\laravel`  
**Database:** `webshop` (live)  
**Thực hiện:** 2026-11-26 (UTC `2026-11-26T15:24:19` → `15:24:20`)  
**Tham chiếu:** [AI_MODEL_MANAGER_V2_BASELINE_STAGING.md](./AI_MODEL_MANAGER_V2_BASELINE_STAGING.md)

---

## Kết luận: **SUCCESS**

Live đã có baseline V2 trong `migrations` (batch 1) và migration AI (batch 2). Dữ liệu nghiệp vụ **không đổi** (số dòng). VNPay **vẫn Pending**. PHPUnit **19 PASS**. QA UI **chưa hoàn tất** (yêu cầu đăng nhập admin).

---

## 1. Preflight (Giai đoạn A)

| Kiểm tra | Kết quả |
|----------|---------|
| `SELECT DATABASE()` | **webshop** |
| Host / port | **127.0.0.1** / **3306** |
| MySQL | **8.0.46** |
| Không staging | Đúng (≠ `webshop_ai_model_staging`) |
| `V2SchemaBaseline::present()` | yes |
| `missingTables()` | **[]** |
| Số bảng | **32** (trước migrate) |
| `ai_models` / `ai_feature_bindings` | **Chưa có** |
| `migrations` | **0** dòng |
| `payments.method` | `enum('cod','bank_transfer')` (VNPay **chưa** áp dụng) |
| Guard trước baseline | blocked (live, chưa unlock — **mong đợi**) |

### Snapshot nghiệp vụ (trước)

| Bảng | Số dòng |
|------|---------|
| orders | 29 |
| order_items | 36 |
| payments | 29 |
| products | 13 |
| product_variants | 86 |
| users | 2 |
| stock_movements | 104 |

PK constraints: 32 | FK: 33

---

## 2. Backup live (Giai đoạn B)

| Thuộc tính | Giá trị |
|------------|---------|
| Phương pháp | **PHP/PDO logical** (mysqldump XAMPP không tương thích MySQL 8 auth — giống phase staging) |
| File | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_live_ai_model_20261126-152419.sql` |
| Dung lượng | **120 721** bytes |
| SHA-256 | `e4a17478c0e59327fa79ab7acb018720a862ca91ad37e4978c4f8a75a643ad6f` |
| Cấu trúc | Có `CREATE TABLE` và `INSERT INTO` |

**Không** ghi đè backup trước đó (`webshop_pre_ai_model_manager_20261126-151831.sql` vẫn giữ nguyên).

---

## 3. Baseline V2 (Giai đoạn C)

| Thao tác | Chi tiết |
|----------|----------|
| Cách làm | **INSERT** một dòng — **không** gọi `up()` |
| Migration | `2026_10_21_210000_establish_v2_schema_baseline` |
| Batch | **1** |
| VNPay / AI trong history | **Không** ghi |

Sau baseline: vẫn **32** bảng; số dòng nghiệp vụ **giống** preflight.

---

## 4. Migration AI (Giai đoạn D)

| | |
|--|--|
| Unlock | Chỉ **putenv** trong tiến trình PHP chạy script (không `.env`, không Git) |
| Biến | `WEBSHOP_ALLOW_LIVE_MIGRATE=I_UNDERSTAND_THIS_IS_LIVE`, `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified` |
| Lệnh | `migrate --path=database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php --force` |
| Guard trước migrate | **null** (cho phép) |
| Kết quả | **DONE** (~121 ms) |
| Unlock | Đã **xóa** khỏi process sau migrate |

**Không** chạy `php artisan migrate` full. **Không** chạy VNPay.

---

## 5. Kiểm tra sau migration (Giai đoạn E)

### Schema AI

| Kiểm tra | Kết quả |
|----------|---------|
| `ai_models` | Có |
| `ai_feature_bindings` | Có |
| `api_key_encrypted` | **text**, NOT NULL |
| FK | `ai_feature_bindings_ai_model_id_foreign` → `ai_models.id` |
| Tổng bảng | **34** (+2) |
| PK / FK | 34 / 34 |

Khớp staging ([V2 baseline staging report](./AI_MODEL_MANAGER_V2_BASELINE_STAGING.md)).

### Migration history

| Migration | Batch | Status |
|-----------|-------|--------|
| `2026_10_21_210000_establish_v2_schema_baseline` | 1 | **Ran** |
| `2026_11_26_140000_create_ai_model_manager_tables` | 2 | **Ran** |
| `2026_11_26_120000_add_vnpay_to_payments_method_enum` | — | **Pending** |

`php artisan webshop:migration-status`: `baseline_recorded=yes`, `migrate=blocked` (không unlock — **đúng** sau phase).

### Dữ liệu nghiệp vụ (sau)

| Bảng | Trước | Sau |
|------|-------|-----|
| orders | 29 | 29 |
| order_items | 36 | 36 |
| payments | 29 | 29 |
| products | 13 | 13 |
| product_variants | 86 | 86 |
| users | 2 | 2 |
| stock_movements | 104 | 104 |

`payments.method` vẫn `enum('cod','bank_transfer')`.

---

## 6. PHPUnit (Giai đoạn F — một phần)

**DB test:** `webshop_phase2_audit` (không ghi live).

| Suite | PASS | FAIL |
|-------|------|------|
| AiModelManagerTest | 8 | 0 |
| AiModelManagerPermissionTest | 3 | 0 |
| ProductAiDescriptionTest | 7 | 0 |
| MigrationSafetyTest | 1 | 0 |
| **Tổng** | **19** | **0** |

Không gọi API AI thật.

---

## 7. QA UI

**URL:** `https://webshop.comm/admin/ai-models`

**Kết quả:** Redirect tới **`/admin/login`** — **chưa QA thủ công** (không có thông tin đăng nhập trong scope).

**Không** tạo model, **không** nhập API key, **không** test connection thật trong phase này.

**Khuyến nghị sau deploy:** Admin/Mod đăng nhập → `/admin/ai-models` → xác nhận không lỗi SQL, import legacy từ `.env` (nếu có), mask API key.

---

## 8. Lỗi / rủi ro còn lại

| # | Mục |
|---|-----|
| 1 | QA UI admin chưa xong |
| 2 | VNPay migration vẫn **Pending** — không chạy `migrate` full trên live |
| 3 | Mọi `migrate` trên `webshop` vẫn cần unlock live tạm thời |
| 4 | Backup PDO thay cho mysqldump 8.x — nên có client mysqldump 8.x cho lần sau |
| 5 | `MigrationSafetyTest` dùng DB test không baseline — vẫn pass (giữ guard) |

---

## 9. Khôi phục (nếu cần sau này)

1. Dừng traffic ghi nếu có sự cố.
2. Khôi phục từ `webshop_pre_live_ai_model_20261126-152419.sql` (verify SHA-256 trước khi import).
3. **Không** `migrate:fresh` / rollback tự động trên live.
4. Chờ operator xác nhận trước SQL phục hồi.

---

## 10. Artifact

- Script thực thi (live only checks): `laravel/storage/framework/run_live_ai_migration.php`
- Báo cáo: `docs/reports/AI_MODEL_MANAGER_LIVE_MIGRATION.md`

---

## 11. Phân loại kết thúc

| Mức | Lý do |
|-----|--------|
| **SUCCESS** | Preflight + backup + baseline + AI migrate + schema + row counts + history đạt mục tiêu |
| UI QA | Ngoài scope đăng nhập → ghi nhận riêng, **không** hạ mức migration |

**Không** chạy VNPay, **không** cấu hình Gemini/OpenAI, **không** tạo model trong DB.

**Chờ xác nhận** phase tiếp theo (QA thủ công / VNPay / cấu hình AI).
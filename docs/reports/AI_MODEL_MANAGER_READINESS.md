# AI Model Manager — Readiness Review

**Dự án:** `D:\webshop\laravel`  
**Ngày rà soát:** 2026-11-26  
**Cập nhật hardening:** 2026-11-26  
**Báo cáo triển khai gốc:** [AI_MODEL_MANAGER_IMPLEMENTATION.md](./AI_MODEL_MANAGER_IMPLEMENTATION.md)  
**Phạm vi review:** Đọc code + test tự động (không migrate live, không gọi API thật, không ghi DB `webshop`)

---

## Kết luận

| Mức | Đánh giá |
|-----|----------|
| **Vận hành UI `/admin/ai-models` trên DB mục tiêu hiện tại** | **NOT READY** |
| **Sẵn sàng triển khai code (sau migration + QA thủ công)** | **READY** |

**Lý do NOT READY (vận hành):** Migration `2026_11_26_140000_create_ai_model_manager_tables` đang **Pending** trên kết nối DB mặc định (`php artisan migrate:status`). Mọi route `/admin/ai-models/*` redirect hoặc JSON 503 với thông báo rõ khi chưa có đủ hai bảng. Cho đến khi migration được áp dụng theo runbook và QA thủ công trên staging, không nên coi AI Model Manager là đã vận hành trên production.

**Lý do READY (code):** Sau phase hardening — guard `tablesReady()` toàn route mutating; test phân quyền Admin/Mod/User; hồi quy env khi thiếu bảng / thiếu model active; **20 tests passed** (không HTTP thật).

---

## 1. Đối chiếu báo cáo triển khai ↔ code

| Hạng mục trong báo cáo | Xác minh |
|------------------------|----------|
| `AIModelManager` + import legacy + resolve feature | Có — `app/Services/Ai/AIModelManager.php` |
| `AiCompletionService` → `AIProviderManager` → Gemini/OpenAI | Có |
| Admin CRUD + bindings + test JSON | `AiModelController`, views `admin/ai/models/*` |
| Sidebar «Quản lý AI Model» | `layouts/admin/sidebar.blade.php` + `ai.manage` |
| `GeminiClient` / `ProductDescriptionService` qua completion | Có |
| Migration chưa chạy live | **Đúng** — status Pending |

---

## 2. Migration `ai_models` và `ai_feature_bindings`

**File:** `laravel/database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php`

| Kiểm tra | Kết quả |
|----------|---------|
| `ai_models`: name, provider, model_id, `api_key_encrypted` (text), is_active, is_default, last_test_*, notes, timestamps | Đúng |
| Index `(provider, is_active)` | Có |
| `ai_feature_bindings`: PK `feature`, FK `ai_model_id` → `ai_models`, `nullOnDelete()` | Đúng |
| `up()` idempotent (`hasTable` guard) | Có |
| `down()` drop bindings rồi models | Có |
| Ràng buộc «chỉ một default» ở DB | **Không** — chỉ logic app (`setDefault()` clear toàn bộ rồi set 1) |

**Trạng thái DB review:** Không chạy migration trên `webshop`. `migrate:status` ghi nhận migration AI **Pending**.

---

## 3. Import cấu hình Gemini từ `.env`

Luồng: `AIModelManager::importLegacyGeminiFromEnvIfNeeded()`:

1. Bỏ qua nếu thiếu bảng.
2. Bỏ qua nếu `ai_settings.setting_key = ai_models_legacy_imported` = `1`.
3. Nếu đã có bất kỳ row `ai_models` → chỉ set flag import, không tạo row.
4. Nếu DB trống + `AiModelCredentials::fromEnvGemini()` (từ `config/ai.php` / `GEMINI_*`) → tạo row «Gemini (từ .env)», `is_default = true`, key mã hóa.

**Điểm gọi import:** `AiModelController::index()` **và** mọi `resolveForFeature()` (mô tả SP, chat, v.v.). Lần đầu sau migrate, import có thể xảy ra khi admin mở `/admin/ai-models` **hoặc** khi có request AI đầu tiên — không cần mở UI trước.

**Rủi ro vận hành:** Import ghi DB + flag trong `ai_settings`; cần backup trước migrate. Không xóa biến `.env` sau import (fallback vẫn dùng env khi không có model active/default).

---

## 4. API Key — mã hóa Laravel Crypt

| Kiểm tra | Kết quả |
|----------|---------|
| Lưu | `AiModel::encryptApiKey()` → `Crypt::encryptString()` |
| Đọc backend | `decryptedApiKey()` |
| UI | `maskedApiKey()` (mask + 4 ký tự cuối) |
| Test tự động create + decrypt round-trip | Pass trong `AiModelManagerTest` |

**Lưu ý:** Phụ thuộc `APP_KEY` cố định. Đổi key app làm không giải mã được ciphertext cũ — cần nhập lại key trong admin.

`AiModel` **không** có `$hidden` cho `api_key_encrypted`; hiện không có JSON API list model. Chỉ test connection trả `ok` + `message`.

---

## 5. API Key không lộ frontend / JSON / log

| Kênh | Xác minh |
|------|----------|
| HTML index/form | Chỉ `maskedApiKey()`; input key loại `password` (`form.blade.php`) |
| `POST .../test` JSON | Chỉ `ok`, `message`, CSRF meta — `AiModelController::testConnection` |
| JS test | Hiển thị `data.message` / «OK» — không chứa key (`index.blade.php`) |
| Provider log | `GeminiProvider`: `Log::warning` với `provider` / `status` only; **không** log key |
| Feature tests | `assertStringNotContainsString(KEY)` trên HTML và JSON encode |

**Chưa quét toàn bộ log lịch sử** trên server (không thực hiện trong review).

---

## 6. Phân quyền Admin — route AI

| Lớp | Chi tiết |
|-----|----------|
| Nhóm route | `Route::prefix('admin')` → `middleware(['admin.auth'])` |
| AI routes | `middleware('admin.permission:ai.manage')` — toàn bộ `ai-models/*`, `ai-assistant/*` trong cùng group |
| Quyền `ai.manage` | `AdminPermission`: **Admin (0) và Mod (1)** — `$isStaff`; **User (2) không** |
| Guest | `test_guest_cannot_access_ai_models` — redirect |

**Test (sau hardening):** `AiModelManagerPermissionTest` — User redirect `admin.home` + flash; Mod và Admin CRUD/bindings/test/xóa; không mở rộng quyền ngoài `ai.manage` (= staff).

---

## 7. CRUD, mặc định, gán feature

| Năng lực | Code / test |
|----------|-------------|
| Thêm model | `store()` — bắt buộc key; model đầu tiên hoặc tick `is_default` → `setDefault()` |
| Sửa | `update()` — key trống → `storeApiKeyOnModel` không đổi ciphertext |
| Xóa | `destroy()` — **chặn** xóa model đang `is_default` |
| Đặt mặc định | `setDefault()` — chỉ model **active** |
| Gán feature | `saveBindings()` + `AiFeature::all()` |
| Resolve | Binding → model active; else default active; else env Gemini |
| Model inactive | Test: fallback env khi default inactive |

**tablesReady() (sau hardening):** Toàn bộ action `AiModelController` gọi `redirectIfTablesMissing()` hoặc `jsonIfTablesMissing()` (HTTP 503 cho test JSON). `AIModelManager::tablesReady()` yêu cầu **cả** `ai_models` **và** `ai_feature_bindings` (unit test trường hợp chỉ một bảng). Fallback Gemini `.env` trong `resolveForFeature()` **không đổi** khi thiếu bảng.

---

## 8. Test kết nối — gọi Provider backend

| Kiểm tra | Kết quả |
|----------|---------|
| Route | `POST /admin/ai-models/{id}/test` |
| Luồng | `AiCompletionService::testModel()` → `credentialsFromModel()` → `GeminiProvider::testConnection()` (payload ping, HTTP thật trong prod) |
| Cập nhật DB | `last_test_status`, `last_tested_at` |
| Test CI | `Http::fake` + assert header `x-goog-api-key` gửi đi; response JSON không chứa key |

**Review này:** Không gọi API thật (theo yêu cầu). Thiết kế **có** gọi provider từ backend khi vận hành.

---

## 9. `ProductDescriptionService` và Gemini hiện tại

| Kiểm tra | Kết quả |
|----------|---------|
| Gọi AI | `generateFromUserParts(AiFeature::PRODUCT_DESCRIPTION, ...)` qua `AiCompletionService` |
| Prompt / output | Không đổi (`ProductDescriptionPrompt`, `ProductDescriptionOutput` theo báo cáo triển khai) |
| Không có bảng | `resolveForFeature` → `fromEnvGemini()` — hành vi legacy |
| Hồi quy test | `ProductAiDescriptionTest` — 7 passed; gồm mô tả SP khi `tablesReady() === false` vẫn dùng env |

Tương thích **đã xác minh bằng test**; chưa xác minh trên DB live sau migrate.

---

## 10. Rủi ro migration (lần đầu vs đã có dữ liệu)

### Lần đầu trên DB đã V2 (vd. `webshop`)

- `MigrationSafetyGuard` chặn `migrate` thông thường trên `webshop` trừ khi có unlock + backup runbook (xem `laravel/app/Database/MigrationSafetyGuard.php`, `webshop:migration-status`).
- Migration AI **chỉ thêm** 2 bảng — không ALTER bảng hiện có; rollback `down()` xóa 2 bảng (mất cấu hình AI trong DB).
- Nếu bảng `migrations` chưa có baseline V2: phải xử lý baseline trước (cùng pattern VNPay Phase 2 trong báo cáo triển khai).

### Sau khi có bảng, DB trống `ai_models`

- Mở `/admin/ai-models` hoặc request AI → import 1 row từ `.env` nếu có `GEMINI_API_KEY` + model.
- Ghi `ai_models_legacy_imported=1` vào `ai_settings`.

### Đã có row cấu hình thủ công

- Import **không** ghi đè; chỉ set flag nếu đã có row.
- Xóa model → binding FK `nullOnDelete` (feature về default).

### Rủi ro khác

| Rủi ro | Mức | Ghi chú |
|--------|-----|---------|
| Nhiều `is_default=1` do sửa DB tay | Thấp | `resolveForFeature` lấy `first()` — không deterministic |
| `APP_KEY` đổi | Cao | Keys DB không decrypt được |
| OpenAI cho mô tả có ảnh | Trung bình | Cần model vision — đã ghi trong báo cáo triển khai |
| Test connection trên prod | Trung bình | Gửi request thật tới Google/OpenAI — dùng có kiểm soát |

---

## Vấn đề cần xử lý trước khi vận hành

1. **Bắt buộc:** Chạy migration trên staging (rồi production) theo runbook + backup; ghi nhận trong bảng `migrations`.
2. **Bắt buộc:** QA thủ công `/admin/ai-models` (CRUD, test, bindings) sau migrate.
3. ~~Khuyến nghị guard `tablesReady()`~~ — **Đã xử lý** (phase hardening).
4. ~~Test Mod/User~~ — **Đã xử lý** (`AiModelManagerPermissionTest`).
5. **Tùy quy trình:** Cập nhật `v2-baseline.sql` khi cutover schema.
6. **Tùy nhu cầu:** E2E OpenAI test connection + mô tả SP qua OpenAI (chưa có trong CI).

---

## Các bước migration an toàn (tóm tắt)

1. Backup logical DB mục tiêu (không ghi đè `webshop` không kiểm soát).
2. `php artisan webshop:migration-status` — xác nhận baseline / unlock cần thiết.
3. Trên **staging** trước: áp dụng chỉ migration AI (theo runbook nội bộ / VNPay Phase 2 — path file, biến unlock nếu DB là `webshop`).
4. Xác nhận bảng: `ai_models`, `ai_feature_bindings` tồn tại; migration ghi **Ran**.
5. Kiểm tra `.env`: `GEMINI_API_KEY`, `GEMINI_MODEL`, `APP_KEY` ổn định.
6. Đăng nhập Admin → `/admin/ai-models`: xác nhận import legacy (nếu DB trống) hoặc danh sách đúng; **không** lộ plaintext key.
7. (Tùy chọn) Test kết nối từ UI staging với key thật **một lần** — không bắt buộc trong review readonly.
8. Sau ổn staging → lặp trên production trong cửa sổ bảo trì nếu cần.

**Trong review này:** Không thực hiện bước 3–8 trên `webshop` live.

---

## Các bước kiểm thử trên local

```text
cd D:\webshop\laravel
php artisan test tests/Feature/Admin/AiModelManagerTest.php
php artisan test tests/Feature/Admin/AiModelManagerPermissionTest.php
php artisan test tests/Feature/Admin/ProductAiDescriptionTest.php
php artisan test tests/Unit/Ai/AIModelManagerTablesReadyTest.php
```

(Sau migrate local hoặc test DB — test tự migrate path AI trong `setUp` nếu thiếu bảng.)

**Checklist thủ công (sau khi local/staging có bảng):**

- [ ] Guest → redirect khỏi `/admin/ai-models`
- [ ] Admin/Mod → index, thêm/sửa/xóa (non-default), đặt default
- [ ] Bindings `product_description` / `chat` / `content_writer`
- [ ] Nút Test → JSON OK/Lỗi, không key trong DevTools
- [ ] Tạo mô tả SP từ admin products — vẫn ra HTML sanitize
- [ ] Tắt model default → xác nhận fallback `.env` (nếu còn cấu hình env)

---

## Hạng mục chưa xác minh trong review

| Hạng mục | Lý do |
|----------|--------|
| Gọi Gemini/OpenAI thật từ nút Test | Yêu cầu không gửi API request thật |
| Trạng thái bảng trên DB production `webshop` | Không migrate / không query destructive; chỉ `migrate:status` Pending |
| QA UI production | Chưa có bảng trên DB mặc định review |
| Quyền Mod/User trên route | Đã có test HTTP; chưa QA thủ công trên staging |
| Log server lịch sử có lộ key | Không audit log files |
| OpenAI provider live | Chỉ code + Gemini tests |
| Hành vi `MigrationSafetyGuard` trên môi trường deploy cụ thể | Cần chạy `webshop:migration-status` trên máy deploy |

---

## Tóm tắt checklist yêu cầu (1–10)

| # | Yêu cầu | Trạng thái review |
|---|---------|-------------------|
| 1 | Báo cáo ↔ code | Đạt |
| 2 | Migration hai bảng | Đạt (file); **chưa apply** trên DB review |
| 3 | Import `.env` | Đạt (logic); side effect ghi DB sau migrate |
| 4 | Crypt | Đạt |
| 5 | Không lộ key UI/JSON/log code path | Đạt (code + tests) |
| 6 | Admin phân quyền routes | Đạt (`ai.manage` = staff) |
| 7 | CRUD / default / bindings | Đạt (code + tests) |
| 8 | Test connection → provider | Đạt thiết kế + test fake HTTP |
| 9 | ProductDescriptionService | Đạt (tests) |
| 10 | Rủi ro migration | Đã liệt kê |

---

## Phase hardening (2026-11-26)

### File đã sửa / thêm

| File | Thay đổi |
|------|----------|
| `laravel/app/Http/Controllers/Admin/AiModelController.php` | `redirectIfTablesMissing()` / `jsonIfTablesMissing()` trên index, create, store, edit, update, destroy, setDefault, saveBindings, testConnection |
| `laravel/tests/Feature/Admin/AiModelManagerTest.php` | Fallback env khi không có model active; guard routes khi mock `tablesReady()` false |
| `laravel/tests/Feature/Admin/AiModelManagerPermissionTest.php` | **Mới** — Admin, Mod, User trên toàn bộ thao tác AI Model |
| `laravel/tests/Feature/Admin/ProductAiDescriptionTest.php` | Mô tả SP khi bảng AI chưa sẵn sàng (mock manager) |
| `laravel/tests/Unit/Ai/AIModelManagerTablesReadyTest.php` | **Mới** — chỉ một trong hai bảng → `tablesReady()` false |

### Kết quả test (hardening)

```text
Tests: 20 passed (111 assertions), ~2.6s
```

Không chạy migration trên `webshop`; không gọi API thật; không đổi prompt/model.

### Phân quyền `ai.manage` (xác nhận test)

| Vai trò | Kết quả |
|---------|---------|
| **Admin (0)** | Được: list, thêm, bindings; không lộ key trên HTML |
| **Mod (1)** | Được: list, create, sửa, xóa (non-default), đặt mặc định, bindings, test JSON |
| **User (2)** | Không: redirect `admin.home`, flash «Bạn không có quyền truy cập khu vực này!» |

Chính sách giữ nguyên `AdminPermission`: `ai.manage` = `$isStaff` (Admin + Mod).

### `tablesReady()` (xác nhận)

- Thiếu **một hoặc cả hai** bảng → redirect `/admin/ai-assistant/settings` + `message_fail` (HTML) hoặc JSON `503` + `ok: false` (test kết nối).
- `AIModelManager::importLegacyGeminiFromEnvIfNeeded()` và `resolveForFeature()` vẫn bỏ qua DB khi `tablesReady()` false → **Gemini `.env` không bị ảnh hưởng**.

### Việc còn lại trước migration

1. Chạy migration AI trên staging/production (runbook + `MigrationSafetyGuard`).
2. QA thủ công UI sau migrate (checklist § kiểm thử local).
3. `v2-baseline.sql`, OpenAI E2E, audit log production (tùy quy trình).

---

**Chữ ký:** Review ban đầu read-only; hardening có sửa code + test, **không** migrate live / đổi API key.
# AI Model Manager — triển khai

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Menu:** Admin → Cấu hình → **Quản lý AI Model** (`/admin/ai-models`)

---

## 1. Kiến trúc trước / sau

| Trước | Sau |
|-------|-----|
| `GEMINI_API_KEY` + `GEMINI_MODEL` cố định trong `.env` / `config/ai.php` | Nhiều cấu hình model trong DB (`ai_models`), key mã hóa |
| `GeminiClient` gọi HTTP trực tiếp | `AiCompletionService` → `AIProviderManager` → adapter (`GeminiProvider`, `OpenAIProvider`) |
| Một model cho mọi tính năng | Gán model theo feature (`ai_feature_bindings`) + **model mặc định** |
| Không UI quản lý key | Admin CRUD, test kết nối, không lộ key |

**Tương thích:** Nếu chưa có bảng hoặc chưa có row → `AIModelManager::resolveForFeature()` **fallback** `AiModelCredentials::fromEnvGemini()` (giữ hành vi cũ). Lần đầu mở trang (có bảng, DB trống, có env) → import 1 row «Gemini (từ .env)» mặc định.

**Không** tự fallback sang model khác khi lỗi API.

---

## 2. Provider đã hỗ trợ

| Provider | Adapter | Endpoint |
|----------|---------|----------|
| `gemini` | `GeminiProvider` | `config('ai.gemini_endpoint')` + `{modelId}:generateContent` (cố định trong code) |
| `openai` | `OpenAIProvider` | `https://api.openai.com/v1/chat/completions` (cố định) |

Không nhận URL do client gửi (chống SSRF).

---

## 3. Database (migration — **chưa chạy trên `webshop` live**)

File: `database/migrations/2026_11_26_140000_create_ai_model_manager_tables.php`

- **`ai_models`:** name, provider, model_id, api_key_encrypted, is_active, is_default, last_test_status, last_tested_at, notes, timestamps
- **`ai_feature_bindings`:** feature (PK), ai_model_id nullable, updated_at

**Triển khai live:** backup → kiểm tra `MigrationSafetyGuard` → chạy `--path` migration trên DB staging trước; ghi batch `migrations` nếu bảng `migrations` rỗng (giống runbook VNPay Phase 2).

---

## 4. Mã hóa API Key

- Lưu: `Crypt::encryptString()` (`AiModel::encryptApiKey`)
- Đọc: chỉ backend (`decryptedApiKey()`)
- UI: `maskedApiKey()` — `••••••••••••` + 4 ký tự cuối
- JSON test/create/edit: **không** trả plaintext
- Log provider: chỉ status, không key

---

## 5. Lựa chọn model

1. `ai_feature_bindings.feature = product_description|chat|content_writer` → model active gắn riêng (nếu set)
2. Ngược lại → model `is_default = 1` và `is_active = 1`
3. Ngược lại → `.env` Gemini (legacy)

`ProductDescriptionService` → feature `product_description`.  
`GeminiClient::complete()` → feature `chat` (storefront chat).

---

## 6. Kiểm tra kết nối

- `POST /admin/ai-models/{id}/test` (middleware `ai.manage`, CSRF)
- Backend: `AiCompletionService::testModel()` — ping tối giản, timeout ngắn
- Cập nhật `last_test_status`, `last_tested_at`
- **Không** tự bật `is_active` khi test OK

---

## 7. File chính

| File |
|------|
| `app/Contracts/Ai/AiProviderInterface.php` |
| `app/Services/Ai/AIProviderManager.php` |
| `app/Services/Ai/AIModelManager.php` |
| `app/Services/Ai/AiCompletionService.php` |
| `app/Services/Ai/Providers/GeminiProvider.php` |
| `app/Services/Ai/Providers/OpenAIProvider.php` |
| `app/Models/AiModel.php`, `AiFeatureBinding.php` |
| `app/Http/Controllers/Admin/AiModelController.php` |
| `resources/views/admin/ai/models/index.blade.php`, `form.blade.php` |
| `routes/web.php` (nhóm `ai.manage`) |
| `resources/views/layouts/admin/sidebar.blade.php` |
| `app/Services/Ai/ProductDescriptionService.php`, `GeminiClient.php` |

Prompt mô tả SP: **không đổi** (`ProductDescriptionPrompt`).

---

## 8. Kết quả kiểm thử

```text
php artisan test tests/Feature/Admin/AiModelManagerTest.php
Tests: 6 passed

php artisan test tests/Feature/Admin/ProductAiDescriptionTest.php
Tests: 6 passed (hồi quy mô tả SP + Http::fake Gemini)
```

Bao phủ: thêm/sửa model, giữ key khi không nhập mới, test connection JSON, gán feature, model inactive + fallback env, không lộ key trên HTML/JSON.

**Chưa test E2E OpenAI thật** trong CI (Http::fake đủ cho Gemini test connection).

---

## 9. Việc chưa hoàn thành / vận hành

- [ ] Chạy migration trên môi trường staging/production (theo runbook, **không** tự chạy trên `webshop` dev trong phase này)
- [ ] Cập nhật `v2-baseline.sql` khi cutover schema (tùy quy trình V2)
- [ ] QA thủ công trang `/admin/ai-models` sau khi có bảng
- [ ] OpenAI vision: đã map ảnh base64; cần model vision khi dùng mô tả SP qua OpenAI

---

## 10. Xác nhận Gemini legacy

| Hạng mục | Trạng thái |
|----------|------------|
| `config/ai.php` gemini_* | Giữ nguyên |
| Không có DB | Mô tả SP + chat dùng env như trước |
| Có DB + import | Tự nhập 1 lần từ env, không xóa `.env` |
| `GEMINI_MODEL` / endpoint | Không đổi trong config |

**Điều kiện hoàn thành phase (code):** Admin có UI và API nội bộ quản lý model; tích hợp mô tả SP qua `AiCompletionService`; test pass; migration sẵn sàng deploy.
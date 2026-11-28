# AI Provider Auto Validation & Dynamic Model Discovery

**Ngày:** 2026-11-28  
**Kết luận:** **PASS** (Gemini + OpenAI; không migration DB; PHPUnit green)

---

## 1. Hiện trạng trước nâng cấp

- Admin nhập **Model ID thủ công** trên form `admin/ai-models/create`.
- `testConnection` chỉ chạy sau khi đã lưu model (POST `/admin/ai-models/{id}/test`), ping một model cụ thể — **không** liệt kê model từ API.
- Provider: **Gemini**, **OpenAI** (`AiProviderType::allowed()`).
- API Key: `AiModel::encryptApiKey()` / `Crypt` (Laravel), hiển thị `maskedApiKey()`.
- Bindings / default model / `AIModelManager::tablesReady()` — giữ nguyên hành vi.
- Bảng `ai_models`, `ai_feature_bindings`, `ai_settings` — **không thêm migration** trong phase này.

---

## 2. File đã thay đổi / thêm

| Loại | File |
|------|------|
| Discovery | `app/Services/Ai/Discovery/GeminiModelDiscovery.php`, `OpenAiModelDiscovery.php` |
| Orchestration | `app/Services/Ai/AiProviderDiscoveryService.php`, `AiModelDiscoveryGate.php`, `AiModelDiscoveryProofService.php` |
| Contract | `app/Contracts/Ai/AiProviderDiscoveryInterface.php` |
| Support | `app/Support/Ai/AiDiscoveryError.php`, `AiModelCapabilityMapper.php` |
| Controller | `app/Http/Controllers/Admin/AiModelController.php` — `discoverModels()`, validate lưu |
| Route | `POST admin/ai-models/discover` (middleware `ai.manage`) |
| UI | `resources/views/admin/ai/models/form.blade.php`, `public/assets/admin/js/ai-models-form.js`, `ai-model-form.css` |
| Config | `config/ai.php` — `gemini_discovery_endpoint`, `discovery_timeout` |
| Tests | `tests/Feature/Admin/AiProviderDiscoveryTest.php`, cập nhật `AiModelManager*Test.php`, `tests/Unit/Ai/AiModelDiscoveryProofTest.php` |

---

## 3. Provider hỗ trợ discovery

| Provider | Xác thực / list | Ghi chú |
|----------|------------------|---------|
| **OpenAI** | `GET https://api.openai.com/v1/models` + Bearer | Embedding: nhận diện qua `id` có `embedding` |
| **Google Gemini** | `GET https://generativelanguage.googleapis.com/v1beta/models` + `key` | `supportedGenerationMethods`: `generateContent` / `embedContent` |
| Anthropic, Custom | **Chưa** | Không có trong `AiProviderType` hiện tại — không giả lập |

---

## 4. Kiểm tra API Key

- Endpoint admin: **`POST /admin/ai-models/discover`** (JSON), tham số `provider`, `api_key`.
- Mã lỗi chuẩn hóa: `INVALID_API_KEY`, `PERMISSION_DENIED`, `RATE_LIMITED`, `QUOTA_EXCEEDED`, `CONNECTION_TIMEOUT`, `PROVIDER_UNAVAILABLE`, `MODEL_DISCOVERY_FAILED`, `UNKNOWN_ERROR`.
- Timeout cấu hình: `config('ai.discovery_timeout', 25)`.
- **Không** ghi API Key vào log (transport warning không chứa key).
- **Không** lưu DB khi discovery thất bại.

---

## 5. Lấy danh sách model

- Không hardcode danh sách — chỉ model từ response API.
- Gemini: chuẩn hóa `models/{id}` → `model_id`.
- OpenAI: `data[].id`.
- Sắp xếp theo ID (A–Z).
- UI: tìm kiếm client-side, chọn radio, hidden `model_id`.

---

## 6. Phân loại khả năng

- `AiModelCapabilityMapper`: `chat`, `vision`, `embeddings`, `audio`, `tools`, `structured_output` — giá trị `supported` / `unsupported` / `unknown`.
- Gemini: `generateContent` → chat; `embedContent` → embeddings.
- OpenAI list: embedding theo pattern `id`; chat cho model còn lại; **vision/tools: unknown** (không suy từ tên).
- `compatible_features` map sang `AiFeature` (chat / mô tả SP / content writer) chỉ khi chat supported (mô tả SP cần chat hoặc vision supported).

---

## 7. Lưu cấu hình

- **Bắt buộc** `discovery_proof` (token mã hóa Laravel, **không** chứa API Key) + model nằm trong proof sau discovery thành công.
- Fallback session/cache gate (`AiModelDiscoveryGate`) hỗ trợ cùng fingerprint SHA-256(`provider|api_key`).
- Chỉnh provider / model_id / api_key khi sửa → cần discovery lại; đổi tên/ghi chú không bắt buộc.
- **Không** tự đổi default khi chỉ thêm model mới (checkbox `is_default` như cũ).

---

## 8. Database

**Không thay đổi schema** — dùng bảng `ai_models` hiện có.

---

## 9. PHPUnit

```bash
cd laravel
php artisan test --filter=AiModel
php artisan test tests/Feature/Admin/AiProviderDiscoveryTest.php
php artisan test tests/Unit/Ai/AiModelDiscoveryProofTest.php
```

- **23 tests** (15 AiModel* + 8 discovery + 1 unit proof) — **passed** (mock HTTP, không gọi API thật).
- Regression: bindings, default, `tablesReady`, không lộ key, guest/mod permissions.

---

## 10. Bảo mật

- Key chỉ xử lý backend; response discover không trả key.
- Proof token không chứa plaintext key.
- SSRF: discovery URL cố định (OpenAI / Google), không custom URL.
- Quyền: `ai.manage` unchanged.

---

## 11. Hạn chế

- Chưa hỗ trợ **Anthropic** / Custom API discovery (chưa có provider adapter).
- Vision trên nhiều model = **unknown** trừ khi API cung cấp metadata rõ (Gemini chưa map vision từ metadata).
- Lần chạy discovery thứ hai trong cùng PHPUnit test cần `Http::fake` callback — đã xử lý trong test; production mỗi lần discover là request độc lập.

---

## 12. Hướng dẫn Admin

1. Vào **AI Model → Thêm mới**.
2. Chọn **Provider**, nhập **API Key** (nút Hiện/Ẩn).
3. Bấm **Kiểm tra kết nối & lấy model**.
4. Tìm và **chọn model** trong danh sách.
5. Điền tên cấu hình → **Lưu** (không gõ Model ID tay).
6. Muốn đổi model/key → discovery lại trước khi lưu.

---

## 13. Kết luận nghiệm thu

| Tiêu chí | Trạng thái |
|----------|------------|
| Tự xác thực key + list model | ✅ |
| Chọn model không nhập ID tay | ✅ |
| Không lộ key | ✅ |
| Không ảnh hưởng AI Assistant / bindings | ✅ |
| PHPUnit (mock) | ✅ |
| Migration live | ❌ không chạy |
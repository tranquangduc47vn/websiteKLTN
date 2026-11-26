# Gemini Configuration & Product Description Integration

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Chỉ `product_description` — không chat, không content_writer  
**Tham chiếu:** [AI_MODEL_MANAGER_POST_MIGRATION_QA.md](./AI_MODEL_MANAGER_POST_MIGRATION_QA.md)

---

## Tổng quan kết luận

| Mức | Đánh giá |
|-----|----------|
| **Sẵn sàng kỹ thuật (code + DB + prompt)** | **PASS** |
| **Tích hợp vận hành (UI, test thật, binding, mô tả SP thử)** | **BLOCKED** — cần Admin/Mod đăng nhập và thao tác theo runbook |

**Model hiện tại có thể dùng cho mô tả SP (lý thuyết):** **CÓ** — default Gemini active, ciphertext key trong DB, `resolveForFeature(product_description)` trả provider `gemini`, `model_id` `gemini-3.1-flash-lite`, `has_key` = true (không xác minh HTTP thật trong phase).

**Không** gọi Gemini thật, **không** sửa `.env`, **không** migration, **không** ghi API key.

---

## A – Cấu hình hiện tại

| Hạng mục | Giá trị / trạng thái |
|----------|----------------------|
| Provider (DB default) | `gemini` |
| Model ID (DB) | `gemini-3.1-flash-lite` |
| Tên model | «Gemini (từ .env)» — legacy import |
| Default / active | default = **yes**, active = **yes** |
| `ai_feature_bindings.product_description` | **null** (dùng **model mặc định** khi resolve) |
| `ai_feature_bindings` chat / content_writer | không đổi (0 row) |
| Key trong DB | **Có ciphertext** (`looks_encrypted`: Laravel payload) — **không** đọc/ghi plaintext |
| `.env` fallback | `gemini_model` và key **được cấu hình** (boolean only) — dự phòng nếu DB không dùng được |
| Endpoint | `https://generativelanguage.googleapis.com/v1beta/models` (config, không client-supplied) |
| Request | `GeminiProvider` — `{modelId}:generateContent`, header `x-goog-api-key` (backend only) |
| Timeout mô tả SP | `config('ai.product_description.timeout')` = **120** s (khác `config('ai.timeout')` = 10) |
| Temperature SP | 0.45, max_output_tokens 2048 |
| Encryption | `AiModel::encryptApiKey` / `Crypt::encryptString` |
| Error handling | Provider: missing key, timeout, 401, 429, 5xx → mã lỗi; `ProductDescriptionService::humanError` |
| `last_test_status` (live) | **null** — chưa Test Connection trên UI |

---

## B – Admin UI

| Hạng mục | Kết quả |
|----------|---------|
| `https://webshop.comm/admin/ai-models` | **BLOCKED** → redirect `/admin/login` |
| Xem legacy model, mask, Test | **NOT TESTED** |

### Hướng dẫn operator (thủ công)

1. Đăng nhập **Admin** hoặc **Mod** (`ai.manage`).
2. Mở **Cấu hình → Quản lý AI Model**.
3. Kiểm tra dòng «Gemini (từ .env)», provider Gemini, model ID, cột API Key **chỉ mask**.
4. (Tùy chọn) **Sửa** — nhập key mới nếu cần rotate; để trống key khi chỉ đổi tên/model ID.
5. Bấm **Test** — xác nhận JSON chỉ `ok` / `message` (DevTools).

---

## C – Cấu hình Gemini (sau khi user nhập key)

| Hạng mục | Kết quả phase |
|----------|---------------|
| Lưu key qua UI | **NOT TESTED** (BLOCKED login) |
| Verify Crypt trong DB | **PASS** (read-only: đã có ciphertext từ import) |
| Giữ key khi update trống | **PASS** (PHPUnit `test_update_without_new_key_keeps_existing_key`) |

**Lưu ý:** Không tự đổi `model_id` trên live. Nếu Test báo model không hợp lệ, operator chọn model được Google hỗ trợ trên cùng project API.

---

## D – Test connection thật

| Hạng mục | Kết quả |
|----------|---------|
| Gọi provider thật | **NOT TESTED** — chưa có phiên Admin + không gọi API trong agent |
| JSON an toàn | **PASS** (feature test `Http::fake`) |

**Sau khi user lưu key:** dùng nút **Test** trên UI một lần. Nếu billing/quota → dừng, không tự bật billing.

---

## E – Feature binding `product_description`

| Hạng mục | Kết quả |
|----------|---------|
| Gán explicit binding trên live | **NOT TESTED** — chờ Test OK + xác nhận user |
| Hành vi hiện tại | Binding **null** → `AIModelManager` dùng **model default** (cùng Gemini legacy) — **đã đủ** để mô tả SP qua DB |
| `chat` / `content_writer` | **Không thay đổi** |

**Khuyến nghị (operator, sau Test OK):** form «Gán model theo tính năng» → **Tạo mô tả sản phẩm** → chọn model Gemini (hoặc để «Dùng model mặc định»). Chỉ lưu khi xác nhận model phù hợp.

---

## F – Product Description (prompt & pipeline)

| Hạng mục | Kết quả |
|----------|---------|
| Luồng | `ProductDescriptionService` → `AiCompletionService` → `AiFeature::PRODUCT_DESCRIPTION` → `GeminiProvider` |
| Prompt anti-hallucination | **PASS** (code review `ProductDescriptionPrompt`) — không bịa chất liệu/xuất xứ/brand/stock; thiếu field → bỏ qua; giữ tên/giá/màu/size từ DỮ LIỆU HỆ THỐNG |
| Phong cách qD Design / thời trang VN | **PASS** (system instruction) |
| HTML sanitize | `HtmlSanitizer` + `ProductDescriptionOutput` — có test |
| Storefront UI | **Không đổi** |

**Unit:** `ProductDescriptionPromptTest` (3), `ProductDescriptionOutputTest` (3) — **PASS**.

---

## G – Test sản phẩm thật (Gemini)

| Hạng mục | Kết quả |
|----------|---------|
| Gọi admin «AI mô tả» trên SP live | **NOT TESTED** — không gọi API thật; không ghi đè mô tả SP |
| Độ chính xác nội dung | **NOT TESTED** |

### Runbook operator (sau Test Connection OK)

1. Admin → sản phẩm có đủ tên, danh mục, giá, màu/size (nếu có).
2. Dùng **Tạo mô tả AI** (không lưu vào DB trừ khi đồng ý nội dung).
3. So khớp giá/tên/màu/size với form; không chấp nhận chất liệu/xuất xứ tự bịa.
4. Thử một SP **thiếu** màu/size — mô tả không được khẳng định số liệu giả.

---

## H – Regression (PHPUnit)

**DB test:** `webshop_phase2_audit` — không ghi `webshop`. **Http::fake** — không API thật.

| Suite | PASS |
|-------|------|
| AiModelManagerTest | 8 |
| AiModelManagerPermissionTest | 3 |
| ProductAiDescriptionTest | 7 |
| ProductDescriptionPromptTest | 3 |
| ProductDescriptionOutputTest | 3 |
| **Tổng** | **24** |

**AIProviderManager / AiCompletionService:** không có file test riêng — hành vi qua feature tests.

---

## Bảo mật

| Hạng mục | Kết quả |
|----------|---------|
| Key không in báo cáo / log grep mẫu | **PASS** |
| Mask UI / JSON test | **PASS** (code + tests) |
| Endpoint cố định config | **PASS** |

---

## Fallback

| Tình huống | Hành vi |
|------------|---------|
| Không binding | Default active model (hiện tại: Gemini DB) |
| Không model active / không bảng | `.env` Gemini (`AiModelManagerTest`, `ProductAiDescriptionTest`) |
| Thiếu key | `missing_api_key`, không gửi HTTP |

---

## Các mục chưa kiểm tra

- UI production sau login  
- Test Connection HTTP thật  
- Binding explicit `product_description` (tùy chọn sau Test)  
- Mô tả SP end-to-end trên 1 product live  
- Billing / quota Google  

---

## Rủi ro còn lại

1. `last_test_status` null — chưa xác nhận key/model với Google.  
2. Model ID `gemini-3.1-flash-lite` phải khớp project API (Test Connection).  
3. Binding null vs explicit — hành vi giống default nhưng QA nên lưu binding sau xác nhận.  
4. Legacy row không xóa (đúng yêu cầu) — operator có thể thêm model mới sau nếu cần, không bắt buộc phase này.

---

## Lỗi code đã sửa

**Không có** — không chỉnh sửa code trong phase.

---

## Kết thúc phase

| Trạng thái | Ý nghĩa |
|------------|---------|
| **BLOCKED** (vận hành) | Chưa hoàn tất UI + test thật + thử SP |
| **PASS** (nền tảng) | DB, resolve path, prompt, PHPUnit |

**Không** tích hợp chatbot, **không** gán `chat`, **không** content writer, **không** migration, **không** `.env`.

**Chờ xác nhận** phase tiếp theo sau khi operator hoàn tất B–D–G theo runbook.
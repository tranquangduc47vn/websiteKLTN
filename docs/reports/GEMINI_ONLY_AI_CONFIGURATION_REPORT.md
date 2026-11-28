# Gemini-only AI Model Configuration

**Ngày:** 2026-11-28  
**Kết luận:** **PASS** (UI + vận hành chỉ Gemini; OpenAI giữ trong source; không migration live)

---

## 1. Hiệ trạng trước thay đổi

| Hạng mục | Trạng thái |
|----------|------------|
| AI Model Manager | Cho phép **Gemini + OpenAI** (`AiProviderType::allowed()`) |
| Runtime chat / mô tả SP | `AIModelManager::resolveForFeature()` → binding → default → `.env` Gemini |
| OpenAI trong code | `OpenAIProvider`, `OpenAiModelDiscovery`, discovery service map |
| DB | Bảng `ai_models`, `ai_feature_bindings`, `ai_setting` — **không đổi schema** |

---

## 2. Mục tiêu đã thực hiện

1. **Admin chỉ quản lý Google Gemini** (thêm/sửa/discover/bindings).
2. **Thu hồi OpenAI khỏi vận hành** an toàn: `is_active=false`, `is_default=false` — **không DELETE**, giữ `api_key_encrypted`.
3. **Đặt Gemini làm default** khi default đang là OpenAI hoặc không hợp lệ.
4. **Bindings** trỏ sang Gemini mặc định nếu đang gắn OpenAI/inactive.
5. **Chat + tạo mô tả sản phẩm** tiếp tục qua `resolveForFeature` → Gemini.
6. **Giữ nguyên** adapter/discovery OpenAI trong source (PHPUnit discovery vẫn test được khi `AI_MANAGER_PROVIDERS=gemini,openai`).

---

## 3. Thay đổi kỹ thuật

| File | Thay đổi |
|------|----------|
| `config/ai.php` | `manager_providers` (mặc định `gemini`, override `AI_MANAGER_PROVIDERS`) |
| `AiProviderType` | `allowedForManager()` |
| `GeminiOnlyConfigurator` | `reconcile()`, `managerModelsQuery()` |
| `AiModelController` | UI providers, lọc danh sách, auto-reconcile lần đầu, validate bindings |
| `AiProviderSetupGuide` | Cards theo `allowedForManager()` |
| `AiGeminiOnlyCommand` | `php artisan ai:gemini-only [--dry-run] [--force]` |
| `admin/ai/models/index.blade.php` | Subtitle Gemini-only |

Cờ DB (không migration): `ai_setting.ai_gemini_only_v1 = 1` sau lần đồng bộ thành công.

---

## 4. Cách thu hồi OpenAI (an toàn)

```
1. Tìm ai_models.provider = openai
2. is_active = 0, is_default = 0 (giữ api_key_encrypted)
3. Nếu không có default Gemini active → đặt default model Gemini active đầu tiên
4. ai_feature_bindings gắn OpenAI/inactive → gán lại model Gemini default (hoặc null)
5. Ghi ai_gemini_only_v1
```

Tự chạy khi admin mở **Quản lý AI Model** lần đầu sau deploy. Hoặc thủ công:

```powershell
cd D:\webshop\laravel
php artisan ai:gemini-only --dry-run
php artisan ai:gemini-only
php artisan ai:gemini-only --force
```

**Không** chạy migration trên live.

---

## 5. Kiểm thử PHPUnit

```powershell
cd D:\webshop\laravel
php artisan test tests/Feature/Admin/GeminiOnlyConfigurationTest.php
php artisan test --filter=AiModel
php artisan test tests/Feature/Admin/AiProviderDiscoveryTest.php
php artisan test tests/Unit/Ai/AiProviderSetupGuideTest.php
```

| Suite | Kết quả |
|-------|---------|
| `GeminiOnlyConfigurationTest` (4 tests) | PASS — tắt OpenAI, list chỉ Gemini, resolve chat + mô tả SP |
| `AiModelManager*` + unit | PASS |
| `AiProviderDiscoveryTest` | PASS (setUp cho phép cả hai provider để test adapter OpenAI) |

---

## 6. Kiểm tra chức năng Webshop

| Chức năng | Đường resolve |
|-----------|----------------|
| AI Chat khách | `ChatService` → `GeminiClient` → `AiCompletionService::complete(AiFeature::CHAT)` |
| AI mô tả sản phẩm | `ProductDescriptionService` → `AiFeature::PRODUCT_DESCRIPTION` |
| Model mặc định | `ai_models.is_default` (chỉ Gemini active sau reconcile) |
| Bindings | `product_description`, `chat`, `content_writer` — chỉ chọn model Gemini active trên form |

Không còn **cấu hình OpenAI đang hoạt động** sau reconcile (active + default + binding).

---

## 7. Hạn chế / ghi chú

- Bản ghi OpenAI **vẫn trong DB** (tắt), phục vụ audit — không xóa lịch sử tin nhắn / log AI.
- Muốn bật lại OpenAI trên Manager: `AI_MANAGER_PROVIDERS=gemini,openai` + bật lại model trong admin.
- Môi trường **chưa có Gemini active** và không có `GEMINI_API_KEY` trong `.env`: reconcile cảnh báo, vẫn ẩn OpenAI trên UI; cần thêm cấu hình Gemini thủ công.

---

## 8. Hướng dẫn Admin

1. Vào **Quản lý AI Model** — hệ thống tự đồng bộ Gemini-only (một lần).
2. Chỉ thấy / thêm **Google Gemini**.
3. Kiểm tra model **Mặc định** và **Gán model theo tính năng** (chat, mô tả SP).
4. Nút **Test** trên model Gemini.

---

## 9. Kết luận nghiệm thu

| Tiêu chí | Trạng thái |
|----------|------------|
| Chỉ Gemini trên Manager | ✅ |
| Gemini default + bindings | ✅ |
| Chat & mô tả SP dùng Gemini | ✅ |
| Không xóa adapter OpenAI trong code | ✅ |
| Không mất key Gemini | ✅ |
| Không migration live | ✅ |
| PHPUnit | ✅ |
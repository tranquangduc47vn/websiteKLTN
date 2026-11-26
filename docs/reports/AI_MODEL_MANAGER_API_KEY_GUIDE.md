# AI Model Manager — API Key Setup Guide (Admin UI)

**Phase:** Hướng dẫn lấy / nhập API Key trong Admin  
**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  

## Mục tiêu

Bổ sung hướng dẫn cấu hình API Key trực tiếp trên trang **Quản lý AI Model** (`/admin/ai-models`), không làm trang dài, không đổi backend lưu key hoặc Test Connection.

## File đã thêm / sửa

| File | Thay đổi |
|------|-----------|
| `laravel/app/Support/Ai/AiProviderSetupGuide.php` | Nội dung hướng dẫn theo Provider (chỉ `gemini`, `openai` — khớp `AiProviderType::allowed()`). |
| `laravel/resources/views/admin/ai/models/partials/api-key-setup-guide.blade.php` | Offcanvas Bootstrap: cảnh báo bảo mật, card từng Provider, link chính thức. |
| `laravel/resources/views/admin/ai/models/index.blade.php` | Nút «Hướng dẫn cấu hình», include partial, CSS `?v=1`. |
| `assets/admin/css/ai-model-guide.css` | Style offcanvas + card, dark mode, responsive. |
| `laravel/public/assets/admin/css/ai-model-guide.css` | Bản public (đồng bộ với `assets/admin/`). |
| `laravel/tests/Unit/Ai/AiProviderSetupGuideTest.php` | Unit: provider set, link HTTPS, security notice. |
| `laravel/tests/Feature/Admin/AiModelManagerTest.php` | Feature: HTML guide trên index, không lộ key. |

**Không đổi:** migration, DB, mã hóa key, `AiModelController` logic CRUD/test, bindings, provider clients.

## Giao diện

- Nút **Hướng dẫn cấu hình** cạnh **Thêm model**.
- Offcanvas bên phải (`#admAiModelSetupGuide`).
- Card **Google Gemini** và **OpenAI** (icon Font Awesome).
- Các bước đánh số; nút **Mở trang lấy API Key** và **Xem tài liệu chính thức** (tab mới, `rel="noopener noreferrer"`).
- Khối cảnh báo **Bảo mật** (nội dung theo spec phase).
- Ghi chú billing khi có thể phát sinh chi phí.

## Nội dung & link tài liệu

### Google Gemini

1. Google AI Studio  
2. Đăng nhập Google  
3. Tạo / chọn API Key  
4. Nhập vào form model  
5. **Test** trên danh sách  

- Model ID ví dụ: `gemini-3.1-flash-lite` (tùy quyền tài khoản).  
- Lấy key: https://aistudio.google.com/apikey  
- Tài liệu: https://ai.google.dev/gemini-api/docs/get-started  

### OpenAI

1. OpenAI Platform  
2. Đăng nhập  
3. Tạo API Key trong project  
4. Nhập vào form model  
5. **Test** trên danh sách  

- Model ID ví dụ: `gpt-4o-mini` (tùy quyền tài khoản).  
- Lấy key: https://platform.openai.com/api-keys  
- Tài liệu: https://developers.openai.com/api/docs/quickstart  

## Bảo mật (UI)

Hiển thị đúng câu:

> API Key là thông tin bí mật. Không chia sẻ API Key qua tin nhắn, ảnh chụp màn hình hoặc mã nguồn công khai. Chỉ nhập key trong trang quản trị của hệ thống.

Không thêm JS mới cho guide; không đưa key vào frontend, URL, log hay thông báo lỗi trong phase này.

## Mở rộng

Thêm Provider sau: bổ sung `match` trong `AiProviderSetupGuide::card()` và đảm bảo `AiProviderType::allowed()` — card chỉ render cho provider được phép.

## Kiểm tra

```bash
cd laravel
php artisan test --filter=AiProviderSetupGuideTest
php artisan test --filter=AiModelManagerTest
```

**Kết quả (staging dev):**

- `AiProviderSetupGuideTest` — pass  
- `AiModelManagerTest` (gồm `test_index_shows_api_key_setup_guide_offcanvas`) — pass  

## QA thủ công (gợi ý)

1. Đăng nhập admin → `/admin/ai-models`.  
2. Bấm **Hướng dẫn cấu hình** → offcanvas mở, đóng được.  
3. Link API Key / tài liệu mở đúng trang.  
4. Mobile: offcanvas full width, nút action wrap.  
5. Dark mode: đọc được cảnh báo và card.

---

Phase dừng tại đây; không gọi API thật trong phần guide.
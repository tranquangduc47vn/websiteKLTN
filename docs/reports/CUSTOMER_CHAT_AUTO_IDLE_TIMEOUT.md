# Customer Chat — Auto Idle Timeout & Conversation Closure

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Idle 4 phút + grace 60 giây; đóng server-side qua poll — **không** chạy migration live (chưa xác nhận).

---

## Kiến trúc hiện tại (trước + sau)

| Thành phần | Vai trò |
|------------|---------|
| `assets/site/js/ai-chat.js` | Widget, poll, gửi tin, **banner idle** |
| `AiAssistantController` | `/ai-assistant/send`, `history`, `poll`, **`idle-continue`**, **`idle-end`** |
| `ChatService` | Tin khách/AI/staff, `last_activity_at` qua `ChatIdleTimeout` |
| `ChatIdleTimeout` | Logic idle, đóng idempotent, transaction + `lockForUpdate` |
| `ai_conversations` / `ai_messages` | Lưu trạng thái & lịch sử |
| Admin `SupportChatController` | Poll staff, kết thúc (ghi `close_reason` staff) |

Polling khách: `GET /ai-assistant/poll` — **không** làm mới activity. Mỗi poll chạy `evaluateForCustomer()` (có thể bật cảnh báo hoặc auto-close).

---

## Cách xác định idle

**Activity (server):** `last_activity_at` cập nhật khi có tin **`customer` / `ai` / `staff`** (trong `ChatService::log`), không khi poll/history/heartbeat.

**Không tính:** polling, tải history, tin `system` idle (trừ khi user chọn đóng).

**Ngưỡng (config):**

- `ai.idle_warn_seconds` = **240** (4 phút)
- `ai.idle_grace_seconds` = **60** (1 phút)

---

## Backend timeout

1. Sau **4 phút** không activity → gán `idle_prompt_at`, có thể thêm tin system cảnh báo (một lần / 2 phút).
2. Poll trả `idle.state = prompt` + `deadline_at` / `seconds_remaining`.
3. **Tiếp tục** → `POST idle-continue`: xóa `idle_prompt_at`, bump `last_activity_at`.
4. **Kết thúc** → `POST idle-end`: `status = closed`, `close_reason = customer_end`.
5. Hết **60s** sau prompt → poll trong transaction đóng, `close_reason = idle_timeout`, tin system tạm biệt.

**Idempotent:** `closeConversation()` no-op nếu đã `closed`.

**Race:** `lockForUpdate` trên poll/continue/end; tin mới bump activity & xóa prompt; gửi tin sau khi đóng → `ownConversation` tạo **hội thoại mới** (không mở lại cũ).

---

## Giao diện cảnh báo

- Banner trong panel (`.support-chat-idle`), không dùng `alert()` trình duyệt.
- Đếm ngược lấy **`deadline_at` từ server** (đồng bộ lại mỗi poll).
- Nút **Tiếp tục trò chuyện** / **Kết thúc ngay**.
- CSS `ai-chat.css` v6 — qD Design tối giản.
- JS `ai-chat.js` v12.

---

## Đóng hội thoại & hội thoại mới

| Lý do | `close_reason` |
|-------|----------------|
| Không phản hồi sau cảnh báo | `idle_timeout` |
| Khách bấm kết thúc | `customer_end` |
| Nhân viên kết thúc | `staff_end` |

- Không xóa `ai_messages`.
- Trạng thái `closed` → input khách disabled; gửi tin tiếp reset local id → **cuộc trò chuyện mới**.

Admin inbox: hiển thị nhãn lý do đóng khi có `close_reason`.

---

## Thay đổi database (chưa chạy live)

Migration: `database/migrations/2026_11_26_200000_add_idle_fields_to_ai_conversations.php`

| Cột | Mục đích |
|-----|----------|
| `last_activity_at` | Hoạt động thật (không poll) |
| `idle_prompt_at` | Bắt đầu cảnh báo 60s |
| `closed_at` | Thời điểm đóng |
| `close_reason` | idle_timeout / customer_end / staff_end |

**Live `webshop`:** chạy migration **chỉ sau xác nhận**. Nếu chưa có cột → `ChatIdleTimeout::enabled()` = false (chat hoạt động như cũ, không idle).

**PHPUnit:** test DB chạy migration path trong `setUp`.

---

## PHPUnit (fake clock)

`tests/Feature/AI/ChatIdleTimeoutTest.php` — **8 tests** (dùng `Carbon::setTestNow`, không chờ 5 phút).

- Chưa đủ 4 phút → không prompt  
- Sau 4 phút → prompt  
- Continue / end / auto-close  
- Staff message reset prompt  
- Gửi sau closed → conversation id mới  
- Lịch sử giữ sau đóng  

`tests/Feature/AI/AiChatTest.php` — **6 tests** vẫn PASS.

---

## Race condition (đã xử lý)

| Tình huống | Xử lý |
|------------|--------|
| Tin khách đúng lúc timeout | Lock + kiểm tra `last_activity_at` trước đóng |
| Continue + poll đồng thời | Transaction continue |
| Staff/AI trả lời lúc cảnh báo | `log` → `bumpActivity` → xóa `idle_prompt_at` |
| Hai tab | Server truth qua poll |
| Poll sau close | `status: closed`, UI khóa form |

---

## File đã sửa / thêm

- `app/Services/Ai/ChatIdleTimeout.php` (mới)
- `app/Services/Ai/ChatService.php`
- `app/Http/Controllers/Storefront/AiAssistantController.php`
- `routes/web.php`
- `config/ai.php`
- `app/Models/AiConversation.php`
- `app/Support/Admin/SupportChatPresenter.php`
- `resources/views/admin/support/index.blade.php`
- `resources/views/layouts/storefront/partials/ai-widget.blade.php`
- `assets/site/js/ai-chat.js`, `assets/site/css/ai-chat.css`
- `database/migrations/2026_11_26_200000_add_idle_fields_to_ai_conversations.php`
- `tests/Feature/AI/ChatIdleTimeoutTest.php`

**Không** đổi Gemini model/API key, giỏ hàng, logic tư vấn SP.

---

## Chưa kiểm tra / triển khai live

- Migration trên **production** `webshop`
- QA thủ công widget sau migrate (4 phút + countdown)
- Laravel Scheduler batch (không bắt buộc — poll đủ cho khách đang mở tab; tab đóng chỉ đóng khi poll/scheduler — **scheduler chưa thêm**)
- Guest chưa đăng nhập (widget yêu cầu login)

---

## Bước operator sau khi xác nhận

1. Backup DB.
2. Chạy migration idle trên môi trường mục tiêu.
3. Hard refresh storefront (`ai-chat.js?v=12`, `ai-chat.css?v=6`).
4. Thử một hội thoại: để idle 4 phút → cảnh báo → continue / end / auto-close.

**Dừng phase** — chờ xác nhận migrate live và QA.
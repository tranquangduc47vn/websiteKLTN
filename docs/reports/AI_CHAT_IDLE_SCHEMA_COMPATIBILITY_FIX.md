# AI CHAT IDLE FIELDS — SCHEMA COMPATIBILITY HOTFIX

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Sự cố:** Admin kết thúc hội thoại #131 → `Unknown column 'idle_prompt_at' in 'field list'`.

## Nguyên nhân

Migration `2026_11_26_200000_add_idle_fields_to_ai_conversations.php` **chưa chạy** trên database live `webshop`. Code idle timeout đã được gộp vào luồng đóng hội thoại.

**Lỗi trực tiếp:** `ChatIdleTimeout::closeConversation()` gán `$conversation->idle_prompt_at = null` **trước khi** kiểm tra `enabled()`, nên Eloquent luôn đưa `idle_prompt_at` vào câu `UPDATE` dù schema chưa có cột.

SQL lỗi (rút gọn):

```sql
UPDATE ai_conversations
SET status = 'closed', last_message_at = ?, idle_prompt_at = ?
WHERE id = 131
```

`ChatIdleTimeout::enabled()` đã trả `false` khi thiếu cột, nhưng `closeConversation()` vẫn ghi `idle_prompt_at`.

## Toàn bộ vị trí dùng cột idle

| Vị trí | Ghi khi nào | Bảo vệ trước fix | Sau fix |
|--------|-------------|------------------|---------|
| `ChatIdleTimeout::bumpActivity` | Tin customer/AI/staff | `enabled()` đầu hàm | Giữ nguyên |
| `ChatIdleTimeout::evaluateForCustomer` | Poll storefront | `enabled()` đầu hàm | Giữ nguyên |
| `ChatIdleTimeout::customerContinue` | POST idle-continue | `enabled()` đầu hàm | Giữ nguyên |
| `ChatIdleTimeout::customerEnd` | POST idle-end | `enabled()` đầu hàm | Giữ nguyên |
| **`ChatIdleTimeout::closeConversation`** | Admin/staff/customer/idle auto | **Không** — luôn set `idle_prompt_at` | Chỉ ghi cột idle khi `enabled()` |
| `ChatService::ownConversation` | Tạo hội thoại mới | `if ($this->idle->enabled())` | Giữ nguyên |
| `ChatService::log` / `touch` | Sau tin nhắn | `bumpActivity` → `enabled()` | Giữ nguyên |
| `ChatService::closeByStaff` / `end()` | Admin kết thúc | Gọi `closeConversation` | Được sửa ở service idle |
| `AiConversation` casts | Load model | Không gây INSERT/UPDATE một mình | Thêm hook `saving` |
| View inbox/chat `close_reason` | Chỉ đọc | An toàn nếu cột không có | Giữ nguyên |

**Luồng gây lỗi trên live:** Admin → **Kết thúc** → `SupportChatController` → `ChatService::end()` → `closeByStaff()` → `closeConversation(REASON_STAFF)`.

## Thay đổi code

### 1. `app/Services/Ai/ChatIdleTimeout.php`

- `closeConversation()`: chỉ gán `idle_prompt_at`, `closed_at`, `close_reason` khi `enabled()` là true; tách kiểm tra `Schema::hasColumn` cho `closed_at` và `close_reason`.
- Vẫn cập nhật `status`, `staff_*`, `last_message_at` và system message (meta JSON `close_reason`) trong mọi môi trường.

### 2. `app/Models/AiConversation.php`

- Hook `saving`: bỏ khỏi attributes mọi cột idle **không tồn tại** trên bảng (`last_activity_at`, `idle_prompt_at`, `closed_at`, `close_reason`) — lớp phòng thủ cuối cho mọi `save()`/`create()`.

### 3. Tests

- `tests/Feature/AI/ChatIdleSchemaCompatibilityTest.php` — đóng hội thoại & gửi tin khi `enabled()` = false, không SQL idle.
- `tests/Feature/Admin/ChatIdleSchemaCompatibilityAdminTest.php` — Nhận chat / Trả AI / Kết thúc admin khi idle tắt.

## Hành vi khi thiếu cột idle (live hiện tại)

- Idle timeout **tắt** (`enabled()` = false).
- Poll trả `idle.supported = false`.
- `idle-continue` / `idle-end` trả lỗi “chưa sẵn sàng” (đúng vì tính năng chưa deploy schema).
- Admin **Nhận chat**, **Kết thúc**, **Trả về AI** hoạt động; chỉ cập nhật cột cốt lõi.
- Customer gửi/nhận tin, AI, handoff không đổi.
- Lý do đóng vẫn có trong **tin system** (`meta.close_reason`), không cần cột DB.

## Hành vi khi đã có cột idle (sau migration)

- Không đổi logic đã triển khai: prompt 4 phút, grace 60s, continue/end, `close_reason` trên row.

## Kiểm thử

```text
php artisan test --filter=ChatIdleSchemaCompatibility   → 3 passed
php artisan test --filter=ChatIdleTimeout                 → 8 passed
php artisan test tests/Feature/AI/AiChatTest.php          → 6 passed
```

## Dữ liệu & ops

- **Không** chạy migration trên live trong phase này.
- **Không** sửa/xóa hội thoại #131 hay tin nhắn.
- **Không** đổi `.env`, API key, model Gemini.

## Triển khai

Deploy code PHP ở trên lên live là đủ để Admin **Kết thúc** không còn SQL 1054. Khi sẵn sàng bật idle timeout, chạy migration idle **theo quy trình riêng** (không tự động trong hotfix này).
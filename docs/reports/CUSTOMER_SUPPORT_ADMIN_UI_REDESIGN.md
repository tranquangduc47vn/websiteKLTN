# CUSTOMER SUPPORT ADMIN UI REDESIGN (qD Design)

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Chỉ giao diện chi tiết hội thoại Admin — không đổi route, controller logic, service, polling API, migration.

## Mục tiêu đã làm

- Header hội thoại: breadcrumb, avatar chữ cái, tên khách, badge trạng thái (dùng `SupportChatPresenter`), hoạt động gần nhất, lý do đóng (nếu cột `close_reason` có giá trị).
- Khung chat card: tin customer (trái), staff/AI (phải), system (giữa), avatar + tên + thời gian.
- Thẻ sản phẩm / action link từ `meta` JSON (blade + poll JS).
- Composer cố định dưới card; ẩn khi `status === closed`.
- Nút Nhận chat / Kết thúc / Trả về AI: Font Awesome, loading, confirm (kết thúc / trả AI), chống gửi trùng (`actionInFlight`).
- Sidebar phải: thông tin liên hệ có sẵn, mã khách, NV phụ trách, link tìm hội thoại trong hộp thư, danh sách SP từ meta tin nhắn.
- Responsive: grid desktop, drawer sidebar mobile, thu gọn sidebar desktop.

## File đã thay đổi

| File | Thay đổi |
|------|----------|
| `laravel/resources/views/admin/support/chat.blade.php` | Bố cục qD Design, header, layout 2 cột, composer, sidebar |
| `laravel/resources/views/admin/support/partials/message.blade.php` | Render tin nhắn theo vai (customer/staff/ai/system) |
| `laravel/resources/views/admin/support/partials/product-cards.blade.php` | Thẻ SP trong bubble |
| `laravel/resources/views/admin/support/partials/message-actions.blade.php` | Action links từ meta |
| `laravel/app/Support/Admin/SupportChatPresenter.php` | `normalizeMessageSender`, `messageSenderDisplayName`, `initials` |
| `assets/admin/css/support-chat.css` | Theme SaaS nhạt, bubble, sidebar, product cards — **v2** |
| `assets/admin/js/support-chat.js` | Poll status đúng `data.status`, append msg đầy đủ, products, UI đóng — **v4** |
| `laravel/tests/Feature\Admin/SupportChatInboxTest.php` | Test render trang chi tiết hội thoại |

**Không sửa:** `SupportChatController`, `ChatService`, routes, inbox list view (ngoài dùng chung class badge trong CSS).

**Asset version trong blade:** `support-chat.css?v=2`, `support-chat.js?v=4`.

**Đồng bộ public:** `laravel/public/assets/admin/...` — nên copy từ `assets/admin/` khi không bị lock file (lần copy tự động bị lock; nguồn chuẩn repo: `assets/admin/`).

## Bố cục mới

```
[Breadcrumb]
[Header: avatar | Hội thoại #ID | badge | hoạt động] [Nhận | Kết thúc | Trả AI]
┌──────────────────────────────┬─────────────────┐
│ Chat card (thread scroll)    │ Sidebar khách   │
│ Composer (nếu chưa đóng)     │ SP trao đổi     │
└──────────────────────────────┴─────────────────┘
```

Mobile: sidebar `position: fixed` + backdrop; nút "Thông tin khách".

## CSS / JS

- Class prefix: `qd-sc-*`, giữ hook `#support-admin-messages`, `#support-admin-form`, các id nút cũ cho JS.
- Badge: tái sử dụng `adm-sc-badge--*` (inbox + detail).
- Sửa poll: cập nhật badge khi `data.status` (trước đây đọc nhầm `data.conversation.status`).

## Kiểm thử

### PHPUnit

```text
php artisan test --filter=SupportChat
```

- `SupportChatInboxTest::test_inbox_shows_customer_name_vietnamese_status_and_last_message` — PASS  
- `SupportChatInboxTest::test_conversation_detail_renders_support_chat_layout` — PASS  

### QA thủ công (khuyến nghị trên staging)

| Kịch bản | Ghi chú |
|----------|---------|
| Danh sách hội thoại | Không đổi UI inbox |
| Chi tiết hội thoại | Header, sidebar, thread |
| Polling | Tin mới, badge status |
| Gửi tin NV | Composer + auto take nếu cần |
| Nhận chat | Disabled sau khi nhận |
| Kết thúc | Confirm + composer ẩn |
| Trả về AI | Confirm + enable Nhận chat |
| Hội thoại đóng | Không có form gửi |
| Tin AI / system | Layout riêng |
| Thẻ sản phẩm | Từ meta cũ |
| Idle timeout | Logic storefront/poll không đổi — chỉ hiển thị lý do đóng nếu DB có `close_reason` |
| Desktop / mobile | Sidebar collapse / drawer |

## Chưa hoàn thành / hạn chế

- Không có avatar ảnh khách/NV — chỉ initials từ tên có sẵn.
- Lịch sử hội thoại: link tìm theo tên trong hộp thư, không liệt kê đa phiên trong sidebar (tránh query mới ở controller).
- `close_reason` / `closed_at`: chỉ hiển thị nếu migration idle đã chạy trên DB.
- Đồng bộ `laravel/public/assets/admin/` cần thử lại khi không còn process lock.
- QA browser đầy đủ (polling, idle 4p+60s) chưa chạy tự động trong CI cho UI này.

## Dừng phase

Không mở rộng sang module khác trong phase này.
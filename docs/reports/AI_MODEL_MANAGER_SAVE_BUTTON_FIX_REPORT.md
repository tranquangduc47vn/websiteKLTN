# AI Model Manager — Sửa nút Lưu (Save)

**Ngày:** 2026-11-28  
**Kết luận:** **PASS** (đã xác minh luồng discover → lưu qua HTTP feature test + sửa nguyên nhân gốc UI/JS)

---

## 1. Triệu chứng

- Admin bấm **Lưu** trên form Thêm/Chỉnh AI Model: không thấy form gửi, hoặc không có phản hồi rõ.
- Cảm giác nút “không click được” hoặc nội dung dưới danh sách model khó thao tác.

---

## 2. Nguyên nhân gốc (đã xác minh trong code)

| # | Nguyên nhân | Hệ quả |
|---|-------------|--------|
| A | `input#model_id` dạng **hidden** có `required` (HTML5) | Trình duyệt **chặn submit im lặng** khi `model_id` trống (thêm mới trước discover). Không chạy JS submit handler; người dùng tưởng nút Lưu hỏng. |
| B | JS dùng cờ `proofReady` (chỉ bật khi đổi radio), tách khỏi `discovery_proof` trong DOM | Sau discover thành công, dù đã có `proof_token` trong hidden, submit vẫn bị `preventDefault` nếu chưa bấm radio (kể cả khi model đã được gán logic khác). |
| C | Form mang class `admin-card` → CSS `.admin-card { overflow: hidden }` | Danh sách model cuộn dài có thể gây cảm giác vùng cuối form (nút Lưu) bị “kẹt” trong khung card. |
| D | Không tách vùng hành động Lưu/Hủy | Nút Lưu nằm sát list cuộn, `z-index` không rõ, dễ nhầm với lớp list. |

**Không** đổi logic bảo mật backend: `discovery_proof`, `AiModelDiscoveryProofService`, `discoveryAllows()` giữ nguyên.

---

## 3. Thay đổi đã áp dụng

### Blade — `resources/views/admin/ai/models/form.blade.php`

- Bỏ `required` trên `#model_id` (giữ `aria-required="true")`; validation do JS + server.
- Bọc nút **Lưu** / **Hủy** trong `.adm-ai-form-actions`, id `admAiSaveBtn`.
- Bump asset `?v=2`.

### JavaScript — `assets/admin/js/ai-models-form.js` (đồng bộ `laravel/public/...`)

- Submit: chỉ chặn khi `configNeedsDiscovery()` và thiếu **cả** `discovery_proof` + `model_id` (đọc từ DOM).
- Bỏ phụ thuộc cờ `proofReady` / `proofToken` tách rời DOM.
- Sau discover: **tự chọn** model nếu chỉ 1 model, hoặc (edit) khớp `editModelId` còn trong danh sách → đủ điều kiện lưu khi đổi key/model.
- Cảnh báo validation: `scrollIntoView` tới `#admAiDiscoverStatus`.

### CSS — `assets/admin/css/ai-model-form.css`

- `.adm-ai-model-form.admin-card { overflow: visible; }`
- List: `max-height`, `z-index: 1`
- `.adm-ai-form-actions { z-index: 2; border-top; background }`

---

## 4. Luồng kiểm thử (lưu thật qua HTTP, không API key thật)

```powershell
cd D:\webshop\laravel
php artisan test --filter=AiModel
php artisan test tests/Feature/Admin/AiProviderDiscoveryTest.php
```

Các case chứng minh **lưu thành công**:

| Test | Ý nghĩa |
|------|---------|
| `AiModelManagerTest::test_admin_can_create_model_without_exposing_key_in_response` | discover (fake) → POST store → redirect + record DB |
| `AiProviderDiscoveryTest::test_store_succeeds_after_discover_session` | proof + model trong danh sách → lưu OK |
| `AiModelManagerTest::test_edit_can_rename_without_rediscover_when_config_unchanged` | Chỉnh sửa chỉ đổi tên, **không** discovery lại → lưu OK |
| `AiModelManagerTest::test_create_form_has_save_control_and_model_id_not_html_required` | Form không còn HTML5 `required` trên hidden `model_id` |

**Kết quả:** 17 + 8 tests **passed** (sau sửa).

---

## 5. Bảo mật (không regress)

- API Key không trả về HTML/JSON response test.
- `discovery_proof` vẫn bắt buộc khi thêm mới / đổi provider, model, hoặc key.
- Không migration, không đổi default model / bindings tự động.

---

## 6. Hướng dẫn QA thủ công (staging/dev)

1. **Thêm mới:** Nhập key → Kiểm tra kết nối → chọn model (hoặc để hệ thống tự chọn nếu 1 model) → Lưu → redirect danh sách + flash thành công.
2. **Chỉnh sửa (chỉ tên/ghi chú):** Lưu ngay, không bắt discover lại.
3. **Đổi key/model:** Discover lại → chọn model → Lưu.

Hard refresh (Ctrl+F5) để tải `ai-models-form.js?v=2`.

---

## 7. Hạn chế

- Nhiều model: admin vẫn phải chọn một dòng (trừ auto-select 1 model / giữ model cũ trên edit sau discover).
- Chưa chạy QA trên trình duyệt production trong session này; PASS dựa trên reproduction logic + feature HTTP full stack.

---

## 8. Kết luận nghiệm thu

| Tiêu chí | Trạng thái |
|----------|------------|
| Xác định nguyên nhân gốc (HTML5 + JS + CSS) | ✅ |
| Nút Lưu submit được khi đủ discovery | ✅ (test + logic) |
| Thêm mới + chỉnh sửa metadata | ✅ |
| Giữ discovery_proof / không lộ key | ✅ |
| PHPUnit liên quan | ✅ |
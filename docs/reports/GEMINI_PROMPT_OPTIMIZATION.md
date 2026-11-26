# Tối ưu Prompt Gemini — mô tả sản phẩm (admin)

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Prompt, gói dữ liệu gửi Gemini, chuẩn hóa HTML đầu ra — **không** đổi model, UI, DB, checkout/chat AI.

---

## 1. File đã kiểm tra

| File | Vai trò |
|------|---------|
| `app/Http/Controllers/Admin/ProductController.php` | `generateDescription()` → JSON `html` |
| `app/Http/Requests/Admin/GenerateProductDescriptionRequest.php` | Validate input (tên, giá, màu, size, ảnh) |
| `app/Services/Ai/ProductDescriptionService.php` | Rate limit, facts, ảnh, gọi Gemini, sanitize |
| `app/Services/Ai/GeminiClient.php` | `generateFromUserParts()`, API `generateContent` |
| `config/ai.php` | `product_description.*`, `gemini_*` (model/endpoint không đổi) |
| `app/Support/HtmlSanitizer.php` | XSS / thẻ cho phép |
| `resources/views/admin/products/form.blade.php` | Panel AI + CKEditor (không sửa) |
| `assets/admin/js/product-ai-description.js` | Gọi POST, chèn CKEditor (không sửa) |
| `routes/web.php` | `POST admin/products/ai-description` |
| `tests/Feature/Admin/ProductAiDescriptionTest.php` | Feature + Http::fake |

---

## 2. Luồng trước khi chỉnh sửa

1. Admin form gửi JSON/multipart: tên, `catalog_id`, giá, % giảm, màu[], size[], ảnh (tối đa 2 theo config).
2. `ProductDescriptionService::generate()` rate limit session admin.
3. Gom facts (tên, danh mục, màu, size, giá) + tối đa 2 ảnh (upload hoặc file đã lưu).
4. **System prompt cũ:** copywriter + SEO nhẹ + HTML cố định; user = bullet facts + một dòng ảnh.
5. `GeminiClient::generateFromUserParts()` — model/endpoint từ `config/ai.php`.
6. Cắt markdown fence → `HtmlSanitizer::clean()` → JSON `{ ok, html }`.
7. JS chèn vào preview / CKEditor.

---

## 3. Nguyên nhân nội dung chưa tốt (phân tích)

| Vấn đề | Gốc |
|--------|-----|
| Quảng cáo / SEO nhẹ | Prompt cũ khuyến khích «tối ưu SEO nhẹ» và tone «hấp dẫn» chung |
| Lặp cấu trúc | Một khung HTML cố định, ít hướng dẫn đa dạng hóa |
| Suy diễn chất liệu / thương hiệu | Không nêu rõ hệ thống **không có** trường brand/material |
| Ảnh vs dữ liệu | Không tách「DỮ LIỆU HỆ THỐNG」và quy tắc nhìn ảnh |
| Lời dẫn / markdown | Chỉ strip fence đơn giản; không bỏ preamble tiếng Việt |
| Thiếu «Gợi ý phối đồ» | Cấu trúc cũ kết thúc bằng câu CTA chung |

**Ngoài phạm vi (ghi nhận):** Schema `products` không có cột thương hiệu/chất liệu — không thêm migration trong phase này.

---

## 4. Prompt mới (tích hợp code)

- **Lớp:** `App\Support\Ai\ProductDescriptionPrompt`
  - `systemInstruction()` — vai trò, 8 nguyên tắc dữ liệu, phân tách nguồn, cấu trúc HTML (h2 → giới thiệu → đặc điểm → thông tin → phối đồ), cấm markdown/lời dẫn/SEO stuffing.
  - `userMessage($facts, $hasImages)` — block「DỮ LIỆU HỆ THỐNG」chỉ field có thật; luôn ghi rõ không có thương hiệu/chất liệu trong DB; block「HÌNH ẢNH」theo `image_count`.

- **Chuẩn hóa đầu ra:** `App\Support\Ai\ProductDescriptionOutput::normalizeModelHtml()` — fence, preamble «Dưới đây…», cắt đến thẻ HTML đầu.

- **Service:** `ProductDescriptionService` gọi hai lớp trên; thêm mã SP (`products.code`) khi có; không đổi `GeminiClient`, temperature `product_description`, model env.

---

## 5. File đã thay đổi

| File | Thay đổi |
|------|----------|
| `app/Support/Ai/ProductDescriptionPrompt.php` | **Mới** — prompt system + user |
| `app/Support/Ai/ProductDescriptionOutput.php` | **Mới** — normalize HTML |
| `app/Services/Ai/ProductDescriptionService.php` | Dùng prompt/output; facts có mã SP |
| `tests/Unit/Ai/ProductDescriptionPromptTest.php` | **Mới** |
| `tests/Unit/Ai/ProductDescriptionOutputTest.php` | **Mới** |
| `tests/Feature/Admin/ProductAiDescriptionTest.php` | Assert prompt gửi Gemini; fence; empty response |

**Không đổi:** `config/ai.php` (model `GEMINI_MODEL`, endpoint, key), controller, blade, JS, DB.

---

## 6. Kết quả kiểm thử

```text
php artisan test tests/Unit/Ai tests/Feature/Admin/ProductAiDescriptionTest.php
Tests: 12 passed (38 assertions)
```

| Kịch bản | Cách kiểm tra | Kết quả |
|----------|----------------|---------|
| Đủ thông tin + ảnh (DB product) | Feature `staff_can_generate_with_sanitized_html` | Pass; prompt chứa DỮ LIỆU HỆ THỐNG + tên SP |
| Không ảnh | Unit `user_message_without_images` | Pass |
| 2 ảnh / 1 ảnh | Unit facts `image_count` + logic cũ `collectImageParts` | Logic ảnh **không đổi** — chưa E2E ảnh thật lên Gemini trong CI |
| Thiếu chất liệu / thương hiệu | Prompt ghi rõ không có trong hệ thống | Pass (unit) |
| HTML fence / preamble | Output test + feature fence | Pass |
| Response rỗng | Feature `empty_model_html` | `empty_response` |
| Timeout / lỗi Gemini | Fallback không ảnh (code cũ) | **Chưa** chạy integration timeout trong CI |
| XSS | `HtmlSanitizer` trên `<script>` | Pass (feature cũ) |

**Chưa xác minh thủ công:** Chất lượng văn bản trước/sau trên cùng sản phẩm với `GEMINI_API_KEY` thật (tránh chi phí API — không gọi trong phase).

---

## 7. So sánh trước / sau

| Tiêu chí | Trước | Sau |
|----------|-------|-----|
| Vai trò AI | Copywriter + SEO nhẹ | Chuyên gia TMĐT thời trang, cấm slogan/SEO stuffing |
| Cấu trúc | 4 block + CTA chung | 5 block + **Gợi ý phối đồ** |
| Dữ liệu | Bullet đơn | **DỮ LIỆU HỆ THỐNG** vs **HÌNH ẢNH** |
| Brand/material | «Không bịa» chung | Ghi rõ **không có trong hệ thống** |
| Đầu ra | Strip ``` | + preamble tiếng Việt |

So sánh nội dung thực tế từ Gemini live: **chưa thực hiện**.

---

## 8. Lỗi / hạn chế còn lại

- Không có trường **thương hiệu / chất liệu** trong form — prompt chỉ cấm bịa; admin vẫn phải tự bổ sung trong CKEditor nếu cần.
- **Chưa** test đa ảnh với payload multipart trong PHPUnit.
- Chất lượng copy phụ thuộc model `gemini-3.1-flash-lite` và nhiệt độ 0.45 — không đánh giá A/B trên production.
- Fallback timeout vẫn gọi Gemini lần 2 (không đổi).

---

## 9. Xác nhận model & API

| Hạng mục | Trạng thái |
|----------|------------|
| `AI_PROVIDER` / `GEMINI_MODEL` | **Không đổi** (vẫn `gemini` + env default) |
| `GEMINI_ENDPOINT` / header `x-goog-api-key` | **Không đổi** |
| `GeminiClient::postGenerateContent` | **Không đổi** |
| `.env` / API key | **Không chỉnh** |

---

## 10. Điều kiện hoàn thành phase

- [x] Prompt mới trong code  
- [x] Gemini client/model/config giữ nguyên  
- [x] HTML fence/preamble + HtmlSanitizer  
- [x] Test unit + feature chạy pass  
- [x] Báo cáo này  
- [ ] Chất lượng mô tả thật trên sandbox Gemini — **chưa xác minh** (cần admin thử trên form + API key)

**Phase hoàn thành về mặt kỹ thuật prompt/code.** Đánh giá chất lượng copy trên sản phẩm thật là bước QA thủ công tiếp theo.
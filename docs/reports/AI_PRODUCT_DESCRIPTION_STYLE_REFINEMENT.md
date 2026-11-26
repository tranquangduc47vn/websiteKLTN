# UI Content Refinement — AI Product Description

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Prompt, chuẩn hóa HTML đầu ra, CSS khu vực mô tả chi tiết SP — **không** migration, **không** `.env`, **không** gọi Gemini thật.

---

## Mục tiêu đã làm

Chuyển phong cách mô tả AI từ danh sách `<ul><li>` sang bố cục tối giản qD Design: `h2` / `h3` + các đoạn `<p>`, nhãn `<strong>` trong mục thông tin; giữ cấm giá trong nội dung mô tả.

---

## File đã sửa

| File | Thay đổi |
|------|----------|
| `app/Support/Ai/ProductDescriptionPrompt.php` | Cấu trúc HTML mới; cấm `ul/ol/li`; quy tắc không giá; ví dụ mẫu; user message nhắc giá chỉ tham khảo |
| `app/Support/Ai/ProductDescriptionOutput.php` | `flattenListsToParagraphs()` — fallback khi model vẫn trả list |
| `app/Services/Ai/ProductDescriptionService.php` | Gọi flatten sau `normalizeModelHtml`, trước `HtmlSanitizer` |
| `assets/site/css/style-detail.css` | Typography/spacing cho `h2`, `h3` trong `.style2-product-desc`; list style reset (nội dung cũ) |
| `public/site/css/style-detail.css` | Đồng bộ rule tương tự (bản mirror) |
| `tests/Unit/Ai/ProductDescriptionPromptTest.php` | Assert cấm list + giá + price reference |
| `tests/Unit/Ai/ProductDescriptionOutputTest.php` | Test flatten list |
| `tests/Feature/Admin/ProductAiDescriptionTest.php` | Test flatten qua HTTP fake; assert system prompt gửi Gemini |

**Không đổi:** `HtmlSanitizer` (vẫn cho phép `ul/li` cho mô tả cũ/admin chỉnh tay), giá trên trang chi tiết (`.style2-price-*`), giỏ hàng, variant UI.

---

## Cấu trúc HTML mới (model)

1. `<h2>` — tiêu đề ngắn  
2. `<p>` — giới thiệu 2–3 câu  
3. `<h3>Đặc điểm nổi bật</h3>` + 3–5× `<p>` (mỗi đặc điểm một đoạn)  
4. `<h3>Thông tin sản phẩm</h3>` + `<p><strong>Nhãn:</strong> giá trị</p>` (không mục Giá)  
5. `<h3>Gợi ý phối đồ</h3>` + `<p>`

**Thẻ cho phép trong prompt:** `h2`, `h3`, `p`, `strong`  
**Cấm trong prompt:** emoji, bullet, bảng không cần thiết, mọi dạng giá/khuyến mãi trong HTML.

---

## Storefront CSS

Khu vực render: `resources/views/site/product/view.blade.php` → `.style2-product-desc` + `style-detail.css`.

- Đã có sẵn line-height và margin cho `<p>`.
- Bổ sung quy mô nhỏ cho `h2`/`h3` để tiêu đề không dính đoạn văn (desktop/mobile).
- Không thêm thư viện CSS mới.

---

## Pipeline sau khi Gemini trả lời

```
normalizeModelHtml → flattenListsToParagraphs → HtmlSanitizer::clean → JSON preview admin
```

---

## Kết quả test (PHPUnit, không API thật)

```
ProductDescriptionPromptTest   — 4 tests OK
ProductDescriptionOutputTest   — 4 tests OK  
ProductAiDescriptionTest     — 8 tests OK
──────────────────────────────
Tổng phase                   — 16 tests, 57 assertions — OK
```

Kiểm tra logic:

- System instruction gửi Gemini có `cấm <ul>` và cấm giá trong HTML.
- Response fake có `<ul><li>` → output không còn `<ul>`/`<li>`, nội dung giữ trong `<p>`.

---

## Vấn đề còn tồn tại / giới hạn

| Mục | Ghi chú |
|-----|---------|
| Model vẫn có thể viết giá trong `<p>` tự do | Chỉ ép bằng prompt; **không** có bước strip giá tự động (tránh cắt nhầm copy hợp lệ) |
| Mô tả SP cũ (đã lưu DB) | Vẫn có thể là `ul/li`; CSS chỉ bỏ bullet, không đổi HTML DB |
| Chất lượng copy live | Chưa QA Gemini thật sau prompt mới — cần 1–3 SP trên Admin (phase QA trước) |
| `HtmlSanitizer` vẫn whitelist `ul/li` | Cố ý — admin/CKEditor và nội dung legacy |

---

## Điều kiện kết thúc phase

- [x] Cập nhật prompt + ví dụ  
- [x] Regression tests  
- [x] Không migration / `.env` / API key  
- [x] Không thay đổi giá hiển thị storefront  

**Dừng tại đây** — chờ xác nhận trước khi lưu mô tả hàng loạt hoặc chỉnh prompt thêm.
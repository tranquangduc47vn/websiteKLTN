# AI Product Description — Live Functional QA

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Tạo mô tả SP bằng Gemini (admin) — **không** chatbot  
**Tham chiếu:** [GEMINI_PRODUCT_DESCRIPTION_INTEGRATION.md](./GEMINI_PRODUCT_DESCRIPTION_INTEGRATION.md)

**Kết luận phase:** **BLOCKED** (không có phiên Admin/Mod) — **không** có output Gemini thật từ agent; preflight **PASS** theo xác nhận user + DB read-only.

---

## A – Kiểm tra trước khi thử

| Hạng mục | Kết quả |
|----------|---------|
| Default model | «Gemini (từ .env)», provider `gemini`, model `gemini-3.1-flash-lite` |
| `last_test_status` | **ok** (`last_tested_at` 2026-11-26 15:30:08 UTC+7 tương ứng) |
| Binding `product_description` | **model id = 1** (đã gán, theo DB) |
| `resolveForFeature(product_description)` | provider `gemini`, model `gemini-3.1-flash-lite`, `has_key` true (không in key) |
| `AiCompletionService` + `GeminiProvider` | **PASS** (đã tích hợp migration) |
| `ProductDescriptionPrompt` | **PASS** (nguyên tắc chống bịa) |
| Route | `POST /admin/products/ai-description` — `ProductController::generateDescription` |
| Permission | Nhóm `admin.permission:product.manage` (cùng module sản phẩm) |
| Lưu DB | JSON trả `html` preview — **không** ghi `products.content` trừ khi user bấm lưu form |

---

## B – Ba sản phẩm thử nghiệm (chỉ đọc)

Catalog chỉ có **13** SP active; tất cả đều có ít nhất **1 ảnh**. «Ít thông tin» được chọn theo **ít biến thể / ít ảnh**, không phải zero ảnh.

| Vai trò | ID | Tên | Biến thể | Ảnh | Giá list (VNĐ) |
|---------|-----|-----|----------|-----|----------------|
| **Đầy đủ** | **12** | Áo Sơ Mi Nam Tay Dài Warp Knit Form Slim | 8 | 3 | 449.000 |
| **Ít thuộc tính** | **10** | Áo dạ suông cổ tròn bèo 2 nắp túi | 2 | **1** | 1.385.000 |
| **Nhiều biến thể** | **2** | Áo kiểu cổ tròn dáng ôm suông khăn buộc | **12** | 3 | 295.000 |

**Không** sửa dữ liệu gốc.

### Dữ liệu gửi AI (xem trước prompt — SP #12, không gọi API)

Các khóa facts: `name`, `catalog`, `code`, `colors`, `sizes`, `price`, `image_count` — đúng pipeline `ProductDescriptionService`.  
User message có dòng cấm tự thêm **Thương hiệu / Chất liệu** khi hệ thống không có.

---

## C – Tạo mô tả AI (Gemini thật)

| Hạng mục | Kết quả |
|----------|---------|
| Admin UI «Tạo mô tả AI» | **BLOCKED** — agent không có đăng nhập |
| Gọi Gemini từ agent | **NOT PERFORMED** (đúng nguyên tắc) |
| Ghi `products.content` | **Không** |

### Hướng dẫn operator (3 lần, không lưu SP)

1. Đăng nhập Admin/Mod → **Sản phẩm** → sửa SP **#12**, **#10**, **#2**.
2. Mở panel **Tạo mô tả AI** (JS `product-ai-description.js`).
3. Bấm tạo → đọc **xem trước**; **không** bấm lưu sản phẩm nếu chưa duyệt nội dung.
4. Lặp cho từng ID. Không chạy hàng loạt.

URL mẫu: `https://webshop.comm/admin/products/edit/{id}` (đường dẫn đúng theo routing admin hiện tại).

---

## D – Đánh giá chất lượng (1–5)

**Tất cả tiêu chí:** **NOT SCORED** — không có HTML Gemini từ agent trong phase.

### Ma trận chấm (operator điền sau khi chạy thủ công)

| Tiêu chí | SP #12 | SP #10 | SP #2 |
|----------|--------|--------|-------|
| Đúng tên SP | — | — | — |
| Đúng loại / danh mục | — | — | — |
| Đúng màu (nếu có trong DB) | — | — | — |
| Đúng size (nếu có) | — | — | — |
| Không bịa brand / xuất xứ / chất liệu | — | — | — |
| Không bịa tính năng / thông số | — | — | — |
| Không khẳng định tồn kho | — | — | — |
| Ngôn ngữ tự nhiên (qD Design) | — | — | — |
| HTML hợp lệ / hiển thị | — | — | — |

Gợi ý: **4–5** = khớp facts; **1–2** = có thông tin không có trong form/DB.

---

## E – Kiểm tra lỗi

| Kịch bản | Agent | Operator |
|----------|-------|----------|
| Timeout / 429 / 401 | **NOT TESTED** | Thử trên UI; xem JSON `ok`, `message`, `error` |
| Response rỗng | Covered by PHPUnit `empty_response` | — |
| HTML lỗi / quá dài | **NOT TESTED** live | Kiểm tra preview + sanitize |
| Rate limit admin | Có trong `ProductDescriptionService` | Đừ spam nút tạo |

**Không** tạo tải API hàng loạt.

---

## F – Đề xuất

| Tình huống | Hành động |
|------------|-----------|
| Chất lượng tốt sau QA thủ công | **Giữ prompt hiện tại**; chỉ lưu mô tả khi user xác nhận từng SP |
| Chất lượng kém | Báo ví dụ HTML sai → đề xuất chỉnh `ProductDescriptionPrompt` + test hồi quy — **không** tự sửa prompt trong phase này |
| SP #10 tên có «dạ» nhưng DB không có chất liệu | Prompt đã cấm bịa chất liệu — kiểm tra model không khẳng định «dạ» là vật liệu kỹ thuật |

---

## PHPUnit (không live DB, không API thật)

| Suite | PASS |
|-------|------|
| ProductAiDescriptionTest | 7 |
| ProductDescriptionPromptTest | 3 |
| ProductDescriptionOutputTest | 3 |
| **Liên quan** | **13** (không chạy lại toàn bộ 24 trong log phase; có thể chạy lại bất cứ lúc) |

---

## Bảo mật

- Không API key trong báo cáo.
- JSON preview thiết kế chỉ `ok` / `html` / `message` (không key).

---

## Các mục chưa kiểm tra được

- Output Gemini thật (3 SP).
- Điểm chất lượng 1–5.
- So khớp HTML vs facts từng SP.
- Panel AI trên form sản phẩm sau login (UX loading, lỗi mạng).

---

## Điều kiện đã tuân thủ

- Không migration, không `.env`, không đổi key/model default.
- Không ghi đè mô tả SP, không batch.
- Không vượt qua đăng nhập.

**Chờ xác nhận phase tiếp theo** (sau khi operator điền ma trận chấm hoặc gửi 3 mô tả preview để review).
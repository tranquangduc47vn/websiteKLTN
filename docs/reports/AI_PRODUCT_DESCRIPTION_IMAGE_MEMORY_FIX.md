# AI Product Description — Image Memory Fix

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Tham chiếu:** [AI_PRODUCT_DESCRIPTION_MULTI_PRODUCT_FAILURE.md](./AI_PRODUCT_DESCRIPTION_MULTI_PRODUCT_FAILURE.md)

---

## Nguyên nhân đã xử lý

- Ảnh JPEG catalog **5K×7K** được decode + resize trong một request PHP **`memory_limit` 128M** → OOM / 500 HTML → UI báo chung **«Lỗi kết nối»**.
- Thứ tự cũ: **primary trước**, thường là file biến thể lớn nhất; luôn lấy **2** ảnh lớn.
- Không ưu tiên bản **`compact` / `1024x1024` / WebP** đã có trên SP thành công (#12, #13).

---

## Cách chọn ảnh mới

1. **Upload mới** trên form (nếu có) — vẫn ưu tiên đầu, qua cùng bộ lọc an toàn.
2. Gom **mọi** path: `product_image_main`, gallery JSON, `imageList()`, toàn bộ `product_images` (không biến thể).
3. **`ProductDescriptionImageRanker`** xếp hạng:
   - `compact` → `1024` → `.webp` → kích thước/dung lượng nhỏ hơn.
   - Phạt mạnh file vượt `max_decode_pixels`.
4. Lấy tối đa **`max_images` (2)** và tổng dung lượng inline ≤ **`max_total_inline_bytes`**.

---

## Giới hạn bộ nhớ & dung lượng (config `ai.product_description`)

| Khóa | Giá trị | Ý nghĩa |
|------|---------|---------|
| `max_decode_pixels` | 12_000_000 | Không `imagecreatefromstring` nếu w×h vượt ngưỡng (chỉ `getimagesize` trước) |
| `max_total_inline_bytes` | 900_000 | Tổng bytes sau tối ưu cho mọi ảnh gửi Gemini |
| `safe_max_edge_without_resize` | 1600 | File nhỏ + cạnh ≤ ngưỡng → gửi as-is, không GD |
| `max_images` | 2 (env) | Không đổi hành vi cấu hình |
| `max_image_bytes` | 5MB | Giữ nguyên |
| `optimize_target_bytes` / `max_image_edge` | 450KB / 1280 | Resize JPEG khi cần và trong ngân sách pixel |

**Không** tăng `memory_limit` toàn cục.

---

## Cơ chế fallback

- Ảnh thiếu / hỏng / vượt pixel / GD lỗi → **bỏ qua**, thử ảnh khác trong danh sách đã xếp hạng.
- **0 ảnh hợp lệ** → prompt «Không có ảnh», vẫn gọi Gemini **text-only** (facts đủ).
- Fallback timeout có ảnh (logic cũ trong `ProductDescriptionService`) — **giữ nguyên**.

---

## File đã thay đổi

| File | Thay đổi |
|------|----------|
| `app/Support/Ai/ProductDescriptionImageRanker.php` | **Mới** — xếp hạng path |
| `app/Support/Ai/ProductDescriptionImageProcessor.php` | **Mới** — getimagesize → đọc/resize an toàn |
| `app/Support/Ai/ProductDescriptionImageCollector.php` | **Mới** — gom + giới hạn |
| `app/Services/Ai/ProductDescriptionService.php` | Dùng collector; bỏ `optimizeImageBytes` nội bộ |
| `config/ai.php` | Thêm 3 khóa giới hạn |
| `assets/admin/js/product-ai-description.js` | Parse `res.text()`, thông báo theo HTTP |
| `laravel/public/assets/admin/js/product-ai-description.js` | Đồng bộ |
| `resources/views/admin/products/form.blade.php` | `?v=3` JS |
| `tests/Unit/Ai/ProductDescriptionImageTest.php` | **Mới** |
| `tests/Feature/Admin/ProductDescriptionImageMemoryTest.php` | **Mới** |

Không migration, không `.env`, không đổi model/API key, không sửa file ảnh gốc trên disk.

---

## Kết quả test (PHPUnit, không Gemini thật)

```
ProductDescriptionImageTest (unit)        9 tests
ProductDescriptionImageMemoryTest       1 test  
ProductAiDescriptionTest + Prompt       12 tests (regression)
────────────────────────────────────────
OK (22 tests)
```

Đã kiểm tra: rank compact/1024, bỏ megapixel, 1 ảnh safe + 1 lỗi, toàn bộ unsafe → [], upload hỏng, max 2 ảnh, HTTP text-only khi chỉ huge image.

---

## Rủi ro còn lại

| Rủi ro | Ghi chú |
|--------|---------|
| SP chỉ có JPEG 5K, **không** có WebP/compact | Chỉ **text-only** — chất lượng mô tả phụ thuộc tên/danh mục |
| Resize ảnh ~12M pixel vẫn tốn RAM | Vẫn decode trong ngân sách 12M pixel; SP jean **không** có ảnh nhỏ → không gửi ảnh |
| Gateway timeout >120s | Hiếm; UI giờ phân biệt 502/503/504 |
| JEAN #8 trên live | Cần QA thủ công — kỳ vọng **text-only**, không OOM |

---

## Hướng dẫn thử lại (manual)

1. Admin → sửa SP **#8** Quần jean ống loe 2 túi.
2. **Tạo mô tả tự động** — đợi tới 2 phút; **không** lưu SP nếu chưa duyệt.
3. Kỳ vọng: thành công hoặc JSON lỗi có `message` rõ; **không** «Lỗi kết nối» do OOM.
4. Hard refresh (JS `v=3`) nếu trình duyệt cache script cũ.
5. Lặp **#11** (có thể gửi 1 ảnh 2000×3000 nếu được chọn trước ảnh 5K).

**Không** chạy hàng loạt. **Không** lưu mô tả vào DB trong phase QA.

---

Dừng phase — chờ xác nhận (vd. tạo compact cho catalog cũ, hoặc tăng ngưỡng pixel có kiểm soát).
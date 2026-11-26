# AI Product Description — Multi-Product Failure Investigation

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-26  
**Phạm vi:** Điều tra read-only — **không** sửa production, **không** gọi Gemini hàng loạt, **không** ghi mô tả SP.

---

## Kết luận ngắn

| Hạng mục | Đánh giá |
|----------|----------|
| Nguyên nhân khả dĩ nhất | **Giai đoạn xử lý ảnh (GD resize)** trên file JPEG cực lớn (~5K×7K px) trong khi **`memory_limit = 128M`** — gây **fatal PHP (OOM)** hoặc request quá chậm → phản hồi **không phải JSON** |
| Thông báo UI | **`Lỗi kết nối. Vui lòng thử lại.`** đến từ **frontend** (`.catch` khi `fetch`/`res.json()` thất bại) — **không** phản ánh mã lỗi backend/Gemini |
| Test Connection OK | Hợp lý: chỉ gửi text `ping`, **không** ảnh, payload nhỏ |
| Áo sơ mi nam OK | Ảnh chính dạng **WebP ~1024px, &lt;50KB** — payload Gemini ~**0,05–0,07 MB**, resize ~**50 ms** |
| SP lỗi (jean, áo ngắn, đầm…) | Ảnh **JPEG 0,7–2,8 MB**, thường **5123×7680 – 5293×7940 px** — payload ước tính ~**1,15 MB**; resize một ảnh lớn cần **~208 MB** peak (đo local) |

**Chưa xác minh trên live** bằng một request Gemini thật có log HTTP đầy đủ (theo giới hạn phase). Bằng chứng mạnh nhất hiện có: **benchmark GD + cấu hình PHP + so sánh ảnh success vs fail**.

---

## 1. Hiện tượng & thông báo lỗi

- User: một số **áo sơ mi nam** tạo mô tả OK; **quần jean**, **áo dáng ngắn**, **đầm (đỏ)** báo **`Lỗi kết nối. Vui lòng thử lại.`**
- Gemini **Test Connection** trước đó: OK.

### Nguồn chuỗi «Lỗi kết nối»

`assets/admin/js/product-ai-description.js` — nhánh **`catch`** sau `fetch` + `res.json()`:

```196:198:assets/admin/js/product-ai-description.js
			.catch(function () {
				showAlert('Lỗi kết nối. Vui lòng thử lại.', false);
			})
```

Xảy ra khi:

- Mạng/`fetch` lỗi, **hoặc**
- Body **không parse được JSON** (502/504 HTML, **PHP fatal 500**, body rỗng, gateway cắt giữa chừng).

Khi backend trả JSON `ok: false` (timeout Gemini, rate limit, v.v.), UI hiển thị **`json.message`** (ví dụ «AI phản hồi quá lâu…») — **không** dùng «Lỗi kết nối».

→ Các lần user thấy «Lỗi kết nối» **nghiêng về lỗi trước/trong lúc trả JSON**, không phải message `humanError()` chuẩn.

---

## 2. Sản phẩm xác định trong DB `webshop`

| Vai trò | ID | Tên (DB) | Ghi chú |
|---------|-----|----------|---------|
| **Lỗi (user)** | **8** | Quần jean ống loe 2 túi | Khớp tên |
| **Lỗi (user)** | **11** | Áo dáng ngắn cổ đức rời tay dài | Khớp tên (danh mục **Áo Khoác**, có màu **Đỏ** — dễ nhầm với «đầm đỏ») |
| **Lỗi / đầm** | **5** hoặc **6** | Đầm Xuân Hè… / Đầm Party… | Không có SP tên «đầm đỏ»; nếu user ý **đầm** nói chung → cùng họ ảnh JPEG lớn (**#5** phân tích chi tiết) |
| **OK (đối chiếu)** | **12** | Áo Sơ Mi Nam Tay Dài Warp Knit Form Slim | User báo OK |
| **OK (đối chiếu)** | **13** | Áo Sơ Mi Nam Tay Ngắn Linen Cuban Sandrift Form Relaxed | User báo OK |

Script read-only: `laravel/storage/framework/investigate_multi_product_ai.php` (không ghi DB).

---

## 3. Bảng so sánh dữ liệu & ảnh

### 3.1 Dữ liệu prompt (facts)

| Field | #8 fail | #11 fail | #5 fail | #12 OK | #13 OK |
|-------|---------|----------|---------|--------|--------|
| Tên / Unicode VN | Bình thường | Bình thường | Bình thường | Latin dài hơn | Latin dài hơn |
| Ký tự đặc biệt / entity | Không | Không | Không | Không | Không |
| Mô tả `content` (text) | 0 | 0 | 0 | 845 | 1056 |
| Màu / size | Đủ | 3 màu, 4 size, 12 BV | Đủ | Đủ | Đủ |
| BV thiếu màu/size | 0 | 0 | 0 | 0 | 0 |
| Giá list | 585k | 1.125M | 875k | 449k | 379k |

**Không có dấu hiệu** lỗi do tên Unicode, null facts, hay biến thể thiếu — khác biệt nổi bật là **ảnh**, không phải text facts.

### 3.2 Ảnh (file trên disk `upload/product`)

| ID | Ảnh gửi AI (tối đa 2) | Dung lượng | Kích thước px | MIME | Decode |
|----|------------------------|------------|---------------|------|--------|
| **8** | Primary: `…Trang-M.jpg` + `…2-tui.jpg` | **1,51 MB** + **1,86 MB** | **5158×7733**, **5291×7933** | jpeg | OK |
| **11** | `…tay-dai.jpg` + `…Do-M.jpg` | **2,81 MB** + **1,49 MB** | **2000×3000**, **5293×7940** | jpeg | OK |
| **5** | `Dam-Xuan-He-chan-do-tay-chom.jpg` + gallery | **~0,9 MB** + **~0,73 MB** | **5123×7680** | jpeg | OK |
| **12** | WebP 1024 + compact | **47 KB** + **1 KB** | **768×1024**, **120×160** | webp | OK |
| **13** | WebP 1024 + compact | **35 KB** + **1 KB** | tương tự | webp | OK |

**Primary đang trỏ ảnh biến thể / file lớn** (vd #8 primary = `Quan-jean-…-Trang-M.jpg` 5K px, không phải bản catalog nhỏ).

### 3.3 Payload Gemini (ước tính, không gọi API)

| ID | Ảnh gửi | Payload text+base64 ~ |
|----|---------|------------------------|
| 8, 11, 5 | 2 | **~1,15 MB** (sau nén mục tiêu 450KB/ảnh) |
| 12, 13 | 2 | **~0,05–0,07 MB** |

Config: `max_images=2`, `GEMINI_PRODUCT_DESC_TIMEOUT=120`, `optimize_target_bytes=450000`, `max_image_edge=1280`.

### 3.4 Benchmark xử lý ảnh (local, `bench_product_image_resize.php`)

PHP **`memory_limit=128M`** (giống `investigate`):

- Script **exit 255** / không output → **OOM** khi resize ảnh lớp catalog fail.

PHP **`memory_limit=512M`**:

| File (SP) | ms resize | peak RAM |
|-----------|-----------|----------|
| Jean Trang-M (#8) | ~1037 | **~208 MB** |
| Jean #2 (#8) | ~1092 | **~396 MB** (2 ảnh trong một process) |
| Áo ngắn Do-M (#11) | ~1042 | **~396 MB** |
| WebP #12 | ~61 | nhỏ |

→ Một request admin xử lý **2 JPEG 5K+** có thể vượt **128M** → **fatal** trước khi gọi Gemini hoặc sau ảnh thứ nhất.

---

## 4. Luồng backend & giai đoạn lỗi

```
POST admin/products/ai-description
  → GenerateProductDescriptionRequest (validate)
  → ProductController::generateDescription
  → ProductDescriptionService::generate
       1) rate limit session
       2) facts + ProductDescriptionPrompt
       3) collectImageParts → đọc disk / upload
       4) buildImagePart → optimizeImageBytes (GD)  ← **FAIL khả dĩ (OOM/chậm)**
       5) AiCompletionService → GeminiProvider::post
       6) ProductDescriptionOutput → HtmlSanitizer
  → JSON { ok, html, message, error }
```

| Giai đoạn | Khả năng với SP lỗi |
|-----------|---------------------|
| 1–3 Đọc SP / prompt | **Thấp** — dữ liệu hợp lệ |
| **4 Xử lý ảnh** | **Cao** — RAM & thời gian |
| 5 Gửi Gemini | **Trung bình** — log `ai.gemini.transport` (timeout) có thể là lần đã qua được ảnh hoặc request chậm |
| 6–7 Gemini parse | **Thấp** nếu chưa tới bước 5 |
| 8–9 Sanitize / JSON | **Thấp** |
| **Frontend** | **Cao** — che mọi non-JSON bằng «Lỗi kết nối» |

### Log liên quan (read-only)

`storage/logs/laravel.log`:

- `[2026-11-26 15:29:36]` và `15:40:44` — `ai.gemini.transport` (GeminiProvider bắt exception HTTP client → mã `timeout`).
- **Không** có stack trace gắn `products/ai-description` (fatal OOM thường không ghi Laravel).

Test Connection không đi qua `ProductDescriptionService::optimizeImageBytes`.

---

## 5. Phân loại lỗi (theo yêu cầu)

| Loại | Bằng chứng phase này |
|------|----------------------|
| **Ảnh lỗi / xử lý ảnh (OOM, GD)** | Benchmark 128M crash; peak 208–396 MB với JPEG 5K |
| **Timeout (Gemini hoặc gateway)** | Log `ai.gemini.transport`; UI có thể là gateway cắt sau ~60s (chưa đo live Apache/nginx) |
| HTTP 401/429/5xx từ Gemini | Backend map → JSON + `message` — user **thường không** thấy «Lỗi kết nối» nếu JSON parse OK |
| HTTP 413 | Chưa thấy log; payload ~1,15 MB thường dưới ngưỡng Google |
| Dữ liệu đầu vào / prompt | Không khác biệt có hệ thống giữa fail/OK |
| Response parsing | Không áp dụng nếu fatal trước response |
| **JavaScript / «Lỗi kết nối»** | **Xác nhận** — mask lỗi thật |

---

## 6. Phương án sửa (đề xuất — chưa triển khai)

Ưu tiên gợi ý:

1. **Chọn ảnh cho AI:** ưu tiên file nhỏ / `*_compact.webp` / `*1024*` thay vì primary biến thể 5K; hoặc sort theo `filesize` trong `collectImageParts`.
2. **Resize an toàn bộ nhớ:** giảm `max_image_edge` trước decode, dùng Imagick nếu có, hoặc `ini_set('memory_limit', '512M')` **chỉ** trong `generateDescription` (có trade-off server).
3. **Fallback:** nếu `optimizeImageBytes` / `partFromStoredFile` null hoặc OOM → gọi Gemini **chỉ text** (đã có fallback khi timeout với ảnh — mở rộng cho lỗi ảnh).
4. **Frontend:** `res.text()` khi `json` fail; hiển thị HTTP status / «Lỗi máy chủ (500)» thay vì luôn «Lỗi kết nối».
5. **Backend:** bọc pipeline ảnh, log `product_id` + kích thước file (không key); trả JSON `error: image_processing_failed`.
6. **Dài hạn:** chuẩn hóa ảnh catalog lúc upload (web compact như SP #12/#13).

---

## 7. Chưa xác minh được

- HTTP status / body Gemini thật cho từng SP (cần 1 request có xác nhận user + log server).
- Timeout chính xác Apache/nginx/php-fpm trên `webshop.comm`.
- SP «đầm đỏ» chính xác là **#5**, **#6**, hay user nhớ **#11** (áo, ảnh đỏ `Do-M`).
- OOM trên **production** PHP-FPM (benchmark chạy CLI cùng `memory_limit` 128M).
- Liệu một số lần fail có phải **chỉ** Gemini timeout sau khi ảnh đã qua (log transport).

---

## 8. Giới hạn đã tuân thủ

- Chỉ đọc DB / file / log.
- Không migration, `.env`, API key, model.
- Không gọi Gemini hàng loạt.
- **Không sửa code production** trong phase điều tra.

---

## 9. Script hỗ trợ (read-only)

| Script | Mục đích |
|--------|----------|
| `storage/framework/investigate_multi_product_ai.php` | Facts + ảnh + ước tính payload |
| `storage/framework/bench_product_image_resize.php` | Thời gian / peak RAM GD resize |

---

**Dừng tại đây.** Chờ user xác nhận phương án sửa (ưu tiên chọn ảnh nhỏ + fallback text-only + cải thiện thông báo lỗi).
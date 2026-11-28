# Gemini AI Usage Dashboard — Báo cáo nghiệm thu

**Ngày:** 2026-11-28  
**Kết luận:** **PASS** (dev/staging; migration `ai_usage_logs` chưa chạy trên live)

---

## 1. Kiến trúc trước triển khai

- Mọi gọi AI production đi qua **`AiCompletionService`** (`complete` = chat, `generateFromUserParts` = mô tả SP).
- **`GeminiClient`** chỉ ủy quyền cho `AiCompletionService` (không gọi HTTP riêng).
- **`GeminiProvider::post()`** trả `ok/content/error` — **chưa** đọc `usageMetadata`.
- Admin: AI Model Manager, không có trang usage.

---

## 2. Thay đổi chính

| Thành phần | Mô tả |
|------------|--------|
| `ai_usage_logs` | Bảng log token + trạng thái (không prompt/chat) |
| `GeminiUsageMetadata` | Parse `usageMetadata` chính thức từ JSON Gemini |
| `GeminiProvider` | Gắn `usage` + `http_status` vào mỗi response |
| `AiUsageRecorder` | Ghi DB trong `try/catch`, lỗi ghi log `ai.usage.record_failed` |
| `AiCompletionService` | Một điểm ghi nhận mỗi lần gọi |
| `AiUsageDashboardService` | Aggregate + filter + phân trang |
| `AiUsageController` + view | `/admin/ai-usage` (quyền `ai.manage`) |
| Sidebar | Mục **AI Usage** |

---

## 3. Database

**Migration:** `database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php`

- Chỉ chạy trên **dev/staging** đã được phê duyệt.
- **Không** chạy trên production live trong phase này.
- Nếu bảng chưa có: trang admin hiển thị hướng dẫn setup.

Cột token nullable khi API không trả metadata.

---

## 4. Ghi nhận token

Từ `usageMetadata`:

- `promptTokenCount` → input  
- `candidatesTokenCount` → output  
- `thoughtsTokenCount` → thinking  
- `cachedContentTokenCount` → cached  
- `totalTokenCount` → total  

Feature map:

- `product_description` ← `AiFeature::PRODUCT_DESCRIPTION`
- `customer_chat` ← `AiFeature::CHAT`
- `other` ← test model, v.v.

---

## 5. Dashboard

- Thẻ: tổng request, OK, lỗi, input/output/total tokens.
- Biểu đồ Chart.js: request theo ngày (server aggregate).
- Thanh % theo chức năng.
- Bảng lịch sử **25 dòng/trang** (paginate).
- Bộ lọc: hôm nay, 7/30 ngày, tháng này, tùy chọn, model, chức năng, trạng thái.
- Khối **Google Gemini**: tên cấu hình, model, test gần nhất, link [AI Studio](https://aistudio.google.com/).

**Webshop Usage** = log trong DB. **Google Project Usage** = xem trên AI Studio; Webshop **không** đọc quota billing đầy đủ chỉ bằng API key.

---

## 6. Chi phí ước tính

- Cấu hình `config/ai.php` → `usage_pricing.{model_id}` (USD / 1M token).
- Mặc định **trống** → UI: **「Chưa có dữ liệu giá」**.
- Không khẳng định là hóa đơn Google.

---

## 7. PHPUnit

```powershell
cd D:\webshop\laravel
php artisan test tests/Unit/Ai/GeminiUsageMetadataTest.php
php artisan test tests/Feature/Admin/AiUsageTrackingTest.php
php artisan test --filter=AiModel
```

| Suite | Kết quả |
|-------|---------|
| GeminiUsageMetadataTest | PASS |
| AiUsageTrackingTest (5) | PASS |
| AiModel* regression | PASS |

HTTP fake — không gọi API thật.

---

## 8. Hướng dẫn Admin

1. Dev/staging: `php artisan migrate --path=database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php`
2. Admin → **AI Usage** (sidebar Cấu hình).
3. Dùng bộ lọc thời gian / chức năng.
4. So sánh với Google AI Studio khi cần billing toàn project.

---

## 9. Hạn chế

- Chỉ log khi đi qua `AiCompletionService` (đủ cho chat + mô tả SP).
- Không streaming Gemini hiện tại → một log / một HTTP round-trip.
- Cloud Monitoring / billing API: **chưa** tích hợp.
- Live DB: dashboard setup cho đến khi migration được phê duyệt.

---

## 10. Kết luận

| Tiêu chí | Trạng thái |
|----------|------------|
| Ghi usage thật từ Gemini metadata | ✅ |
| Phân tách mô tả SP / chat | ✅ |
| Dashboard + filter + pagination | ✅ |
| Không lộ key, không lưu nội dung chat | ✅ |
| Không ảnh hưởng luồng AI | ✅ |
| PHPUnit | ✅ |
| Migration live | ❌ không chạy (theo yêu cầu) |
# Gemini AI Usage Dashboard — Staging QA & Production Readiness

**Ngày:** 2026-11-28  
**Kết luận tổng thể:** **PARTIAL** (đủ bằng chứng code + PHPUnit + migration/schema staging; **chưa** có smoke API thật trên staging; **không** migrate DB live `webshop`)

Báo cáo triển khai gốc: [GEMINI_AI_USAGE_DASHBOARD_REPORT.md](./GEMINI_AI_USAGE_DASHBOARD_REPORT.md)

---

## 1. Môi trường đã kiểm tra

| Môi trường | `DB_DATABASE` | Ghi chú |
|------------|---------------|---------|
| Local `.env` (mặc định) | `webshop` | Coi là **live/production-named** — **không** chạy migrate |
| Staging copy AI | `webshop_ai_model_staging` | Được phép migrate path `ai_usage_logs` |

**Host DB:** `127.0.0.1:3306` (MySQL local).

**Artifacts QA (đọc-only / staging-only):**

- `laravel/storage/framework/ai_usage_staging_readonly_audit.php` → `laravel/storage/framework/ai_usage_staging_audit.json`
- `laravel/storage/framework/run_ai_usage_staging_qa.php` → `laravel/storage/framework/ai_usage_staging_qa_output.json`

---

## 2. Giai đoạn A — Khảo sát hiện trạng

| Hạng mục | Trạng thái |
|----------|------------|
| Migration `2026_11_28_120000_create_ai_usage_logs_table.php` | Có trong repo; pending trên `webshop`; **đã chạy** trên `webshop_ai_model_staging` |
| Bảng `ai_usage_logs` trên `webshop` | **Không tồn tại** (readonly audit 2026-11-28) |
| `AiCompletionService` + `GeminiProvider` + `AiUsageRecorder` | Một bản ghi / lần gọi; không lưu prompt/chat |
| Luồng Chat / mô tả SP | Qua `AiCompletionService::complete` / `generateFromUserParts` |
| `AiUsageController` + `AiUsageDashboardService` | Route `GET /admin/ai-usage`, middleware `admin.permission:ai.manage` |
| `config/ai.php` | `usage_pricing` **trống** → UI 「Chưa có dữ liệu giá」 |
| PHPUnit usage | `AiUsageTrackingTest`, `GeminiUsageMetadataTest` |

**Khác biệt so với báo cáo triển khai:** Không có — implementation khớp báo cáo gốc.

---

## 3. Giai đoạn B — Migration

### `webshop` (live-named)

- `php artisan migrate:status`: `2026_11_28_120000_create_ai_usage_logs_table` = **Pending**
- **Không thực hiện** `migrate` (theo yêu cầu phase).

### `webshop_ai_model_staging`

- Chạy: `migrate --path=database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php --force`
- Bảng tạo thành công; batch migrations ghi nhận `create_ai_usage_logs_table`.

**Cấu trúc & index (staging):**

- Cột token: `input_tokens`, `output_tokens`, `thinking_tokens`, `cached_tokens`, `total_tokens` — `int unsigned`, **nullable**
- Index: `created_at`, `(feature, created_at)`, `(model_id, created_at)`, `(success, created_at)`
- Không có cột nội dung chat / API key

---

## 4. Giai đoạn C — Ghi nhận usage thực tế

| Kiểm thử | Kết quả |
|----------|---------|
| AI Chat — request API thật trên staging | **Không thực hiện** — staging **không có** `ai_models.is_active = 1` (harness báo skip) |
| AI mô tả SP — request API thật | **Không thực hiện** (cùng lý do) |
| Mô phỏng HTTP (PHPUnit `Http::fake`) | **PASS** — đúng 1 log/request; feature `customer_chat` / `product_description`; token từ `usageMetadata` |

**Đối chiếu token (PHPUnit):**

- `promptTokenCount` → `input_tokens`
- `candidatesTokenCount` → `output_tokens`
- `thoughtsTokenCount`, `cachedContentTokenCount`, `totalTokenCount` — map đầy đủ trong test `test_full_usage_metadata_maps_all_token_fields`
- Thiếu metadata → `null` (không ước lượng)

---

## 5. Giai đoạn D — Xử lý lỗi (PHPUnit)

| Trường hợp | Coverage |
|------------|----------|
| 401 unauthorized | `test_failed_request_records_without_fabricated_tokens` |
| 429 rate limit | `test_rate_limit_records_failure_without_tokens` |
| Response 200 thiếu candidates | `test_response_without_candidates_records_failure` |
| Thiếu `usageMetadata` | `GeminiUsageMetadataTest` + product desc test |
| Ghi DB thất bại | `AiUsageRecorder` bọc `try/catch` + `ai.usage.record_failed` (không ném lên caller) — chưa test mock DB; chấp nhận qua code review |
| Timeout / quota body | Gemini map 429 → `rate_limited`; timeout string trong provider (cùng pattern lỗi đã có trên chat SP) |

**Bảo đảm:** Không lưu API key; không lưu nội dung chat trong `ai_usage_logs`.

---

## 6. Giai đoạn E — Dashboard Admin

| Hạng mục | Bằng chứng |
|----------|------------|
| Thẻ thống kê + bảng lịch sử | `test_dashboard_summary_reflects_logged_requests` |
| Phân trang 25 | `AiUsageDashboardService::paginateLogs(..., 25)` + view |
| Bộ lọc preset / model / feature / status | `parseFilters` + `baseQuery` (Eloquent binding) |
| Đối chiếu DB ↔ summary | PHPUnit insert 2 rows + assert HTML chứa tổng request |
| Staging DB có 0 usage rows | Dashboard staging chưa có số liệu thực để đối chiếu trực tiếp trên browser |

**Lưu ý:** Chưa chạy kiểm tra UI thủ công trên browser trong phase này; regression UI dựa trên feature test admin.

---

## 7. Giai đoạn F — Bảo mật & hiệu năng

| Kiểm tra | Kết quả |
|----------|---------|
| Chỉ `ai.manage` | `test_dashboard_requires_ai_manage_permission` |
| SQL injection qua filter `feature` | `test_dashboard_filter_feature_values_are_whitelisted` — giá trị lạ không match whitelist |
| Filter `model_id` | Giới hạn 128 ký tự + `where('model_id', $value)` parameterized |
| Không load full history | Paginate server-side |
| Ghi usage sau HTTP | Không chặn response AI khi ghi log lỗi |

---

## 8. Giai đoạn G — Chi phí ước tính

- `config/ai.php` → `usage_pricing` **rỗng** (chỉ comment mẫu).
- `AiUsageCostEstimator`: thiếu bảng giá → `estimated_cost_label` = **「Chưa có dữ liệu giá」**.
- **Không** tự đặt giá trong QA.

---

## 9. Giai đoạn H — Regression PHPUnit

```text
php artisan test tests/Feature/Admin/AiUsageTrackingTest.php   → 9 passed
php artisan test tests/Unit/Ai/GeminiUsageMetadataTest.php     → 2 passed
php artisan test --filter=AiModel                               → 17 passed
```

**Tests mới bổ sung trong QA:** rate limit, empty candidates, full metadata map, filter whitelist.

---

## 10. Giai đoạn I — Kế hoạch Production (chưa thực hiện)

1. **Backup** full DB `webshop` (mysqldump) trước maintenance window.
2. **Migrate một file:**  
   `php artisan migrate --path=database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php --force`
3. **Smoke sau deploy:**
   - Một tin nhắn Chat storefront (thành công) → 1 dòng `feature=customer_chat`.
   - Một lần tạo mô tả SP admin → 1 dòng `feature=product_description`.
   - Admin mở `/admin/ai-usage` → thẻ + bảng khớp `SELECT COUNT(*) FROM ai_usage_logs`.
4. **Rollback (nếu cần):** Bảng mới, chưa gắn FK — có thể `Schema::dropIfExists('ai_usage_logs')` + xóa dòng migration tương ứng (chỉ khi chưa phụ thuộc báo cáo kinh doanh).
5. **Ảnh hưởng dữ liệu hiện tại:** Không đổi bảng cũ; chỉ thêm bảng log.
6. **Cấu hình giá (tùy chọn sau):** Điền `usage_pricing.{model_id}` từ tài liệu Google — không bắt buộc cho go-live logging.

---

## 11. Lỗi đã sửa trong phase QA

- Harness staging: sửa điều kiện `ai_models` (`is_active` thay vì cột `status` không tồn tại).
- Thêm 4 feature test cho lỗi HTTP / metadata / filter bảo mật.

---

## 12. Hạn chế còn tại

1. **DB live `webshop`:** migration chưa chạy → storefront vẫn gọi AI nhưng **không ghi log** (`tableReady()` false).
2. **Staging `webshop_ai_model_staging`:** không có model active → không smoke API thật trên staging DB.
3. **Browser QA** đầy đủ (biểu đồ Chart.js, mọi preset) chưa quay video/screenshot trong báo cáo này.
4. Test **timeout** và **ghi DB fail** chưa có case riêng trong PHPUnit.

---

## 13. Điều kiện PASS — đánh giá

| Tiêu chí | Đạt? |
|----------|------|
| Migration staging | ✓ |
| Migration live | ✗ (cố ý không chạy) |
| Chat / mô tả ghi usage đúng | ✓ (PHPUnit); ✗ API thật staging |
| Token từ metadata | ✓ |
| Dashboard vs DB | ✓ (PHPUnit); ○ staging DB trống |
| Bộ lọc / phân trang | ✓ (code + partial test) |
| Không lộ key / chat | ✓ |
| PHPUnit | ✓ |
| Báo cáo nghiệm thu | ✓ (tài liệu này) |

**Kết luận:** **PARTIAL** — Sẵn sàng triển khai production về **migration + code + test**; cần **migrate live trong window được duyệt** và **smoke API thật** (2 request) trước khi đổi nhãn **PASS** đầy đủ.

---

## 14. Bước tiếp theo đề xuất

1. Duyệt chạy migration trên `webshop` (hoặc trỏ staging `.env` có model Gemini active và lặp smoke API thật).
2. Sau migrate live: 1 chat + 1 mô tả → xác nhận dashboard.
3. (Tùy chọn) Điền `usage_pricing` cho model production đang dùng.
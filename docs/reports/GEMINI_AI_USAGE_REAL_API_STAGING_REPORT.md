# Gemini AI Usage — Real API Staging Smoke

**Ngày:** 2026-11-28  
**Kết luận:** **PASS** (hai request Gemini thật trên `webshop_ai_model_staging`; dashboard khớp SQL; live `webshop` không bị sửa)

**Liên quan:** [GEMINI_AI_USAGE_STAGING_QA_REPORT.md](./GEMINI_AI_USAGE_STAGING_QA_REPORT.md), [GEMINI_AI_USAGE_DASHBOARD_REPORT.md](./GEMINI_AI_USAGE_DASHBOARD_REPORT.md)

---

## 1. Khảo sát (A)

### Live `webshop` (read-only)

| Hạng mục | Kết quả |
|----------|---------|
| `ai_models` | 1 Gemini active, default `gemini-3.1-flash-lite`, `last_test_status=ok` |
| `ai_feature_bindings` | `chat`, `product_description`, `content_writer` → model id 1 |
| `ai_usage_logs` | **Chưa có** (migration pending — không migrate live) |
| Mã hóa key | `Crypt::encryptString` (`AiModel::api_key_encrypted`); decrypt OK trên live (chỉ báo `key_len_hint`, **không** in key) |
| `.env` | Có `GEMINI_API_KEY` + model trùng manager (fallback khi cần) |

### Staging `webshop_ai_model_staging` (trước sync)

| Hạng mục | Kết quả |
|----------|---------|
| `ai_models` | Trống |
| `ai_usage_logs` | Đã migrate, **0 rows** |

**Artifact:** `laravel/storage/ai_gemini_config_survey.json`

---

## 2. Đồng bộ cấu hình staging (B)

**Script:** `laravel/storage/framework/sync_gemini_config_live_to_staging.php`

- Đọc **chỉ** từ `webshop`; ghi **chỉ** `webshop_ai_model_staging`.
- Sao chép **nguyên văn** cột `api_key_encrypted` (cùng `APP_KEY` → decrypt hợp lệ trên staging).
- Không ghi đè nếu đã có cùng `provider` + `model_id` (lần này staging trống → insert 1 row).
- Bindings: `chat`, `product_description`, `content_writer` → staging model id 1.
- **Không** copy orders/users/products.

**Kết quả sync:**

- Model staging id **1**, `gemini-3.1-flash-lite`, active + default.
- `key_decrypt_ok: true`, `key_len_hint: 53` (không lộ key).

**Artifact:** `laravel/storage/sync_gemini_staging_report.json`

**Xác nhận live sau sync:** survey lại — live `gemini_models` id 1 không đổi; vẫn không có `ai_usage_logs`.

---

## 3. Smoke API thật (C)

**Script:** `laravel/storage/framework/run_ai_usage_real_api_staging_smoke.php`

- DB: chỉ `webshop_ai_model_staging`.
- `config ai.timeout` / `product_description.timeout` tăng trong script CLI (tránh timeout 10s).
- **Đúng 2** lần gọi production stack:
  1. `AiCompletionService::complete` — feature **chat** (prompt QA ngắn, không PII).
  2. `AiCompletionService::generateFromUserParts` — **product_description** (tên ghế demo staging).

**Kết quả (chạy PASS cuối: 2026-11-28 ~09:59 UTC):**

| Request | HTTP | AI OK | Log id | Feature |
|---------|------|-------|--------|---------|
| Chat | 200 | ✓ | 6 | `customer_chat` |
| Mô tả SP | 200 | ✓ | 7 | `product_description` |

**Số dòng thêm:** 0 → 2 (không trùng).

---

## 4. Đối chiếu usage (D)

### SQL (`ai_usage_logs`)

| id | feature | model_id | input | output | total | success |
|----|---------|----------|-------|--------|-------|---------|
| 6 | customer_chat | gemini-3.1-flash-lite | 13 | 1 | 14 | 1 |
| 7 | product_description | gemini-3.1-flash-lite | 43 | 66 | 109 | 1 |

`thinking_tokens`, `cached_tokens`: **null** (API không trả trong lần gọi này — không ước lượng).

### usageMetadata

Token trong DB được parse bởi `GeminiUsageMetadata::fromResponse` trong `GeminiProvider::post` ngay trước khi `AiUsageRecorder` ghi — cùng pipeline với response thật.

Không snapshot raw JSON trong smoke (tránh lưu response đầy đủ trên đĩa); số liệu trên là từ DB sau response 200.

### Dashboard (`AiUsageDashboardService`, preset `today`)

| Metric | Service | SQL today | Khớp |
|--------|---------|-----------|------|
| total_requests | 2 | 2 | ✓ |
| success_requests | 2 | — | ✓ |
| input_tokens | 56 | 56 | ✓ |
| output_tokens | 67 | 67 | ✓ |
| total_tokens | 123 | 123 | ✓ |

**Artifact:** `laravel/storage/ai_usage_real_api_staging_smoke.json`

---

## 5. Regression (E)

```text
AiUsageTrackingTest        → 9 passed
GeminiUsageMetadataTest    → 2 passed
--filter=AiModel           → 17 passed
```

AI Chat / mô tả (stack `AiCompletionService`) vẫn hoạt động sau smoke (bằng chứng: hai request staging thành công + PHPUnit).

---

## 6. Lỗi / sự cố trong quá trình QA

| Sự cố | Nguyên nhân | Xử lý |
|-------|-------------|--------|
| Lần smoke đầu `timeout`, `http_status=0` | `Http::globalResponseMiddleware` trong CLI gây lỗi transport | Gỡ middleware; tăng timeout config trong script |
| Hai dòng failure id 1–4 | Cùng nguyên nhân | Xóa **chỉ** trên staging (`delete_staging_failed_usage_qa.php`) trước chạy PASS |
| Connectivity probe (1 request đơn) | Chẩn đoán mạng | API 200 ~1s — **ngoài** hai request nghiệm thu chính |

---

## 7. Bảo mật & phạm vi

- **Không** migrate / sửa `webshop` live.
- **Không** đổi row `ai_models` trên live.
- **Không** in API key trong log CLI, JSON report, hoặc tài liệu này.
- Staging chỉ thêm cấu hình AI + 2 dòng usage thật.

---

## 8. Điều kiện hoàn thành

| Tiêu chí | Đạt |
|----------|-----|
| Cấu hình Gemini staging active + bindings | ✓ |
| 2 request API thật thành công | ✓ |
| 2 bản ghi usage đúng feature | ✓ |
| Token từ metadata (nullable fields OK) | ✓ |
| Dashboard khớp SQL | ✓ |
| PHPUnit | ✓ |
| Live không đụng | ✓ |

**PASS** cho phase Real API Staging Smoke.

**Chưa thuộc PASS này:** migrate `ai_usage_logs` trên **live** và smoke trên production DB — xem kế hoạch trong `GEMINI_AI_USAGE_STAGING_QA_REPORT.md` §10.
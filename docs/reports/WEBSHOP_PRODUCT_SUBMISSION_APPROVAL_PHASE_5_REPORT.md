# Phase 5 — Security Hardening, Concurrency & End-to-End Regression

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** Phase 1–4 reports  
**Ngày:** 2026-11-28  
**Phạm vi:** QA + hardening code tối thiểu; **không** migrate/backfill/ghi `webshop`; **không** commit.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| HTTP security Mod/Admin; gate OFF/ON; pricing đối chiếu `UnifiedProductPricingService`; concurrency tuần tự trên SQLite; toàn bộ Cart/Order/FIFO/pricing regression đã chạy **PASS** | Concurrency **đồng thời thật** (2 request song song) **chưa** chạy — giới hạn SQLite `:memory:`; storefront **HTTP** chi tiết SP khi gate ON **NOT RUN** (chỉ test `ProductSubmissionGate` + listing query); DB test = **SQLite**, không phải MySQL `webshop_variant_checkout_e2e_test` |

---

## 1. Audit tổng quan (đối chiếu Phase 1–4)

| Thành phần | Khớp báo cáo | Ghi chú |
|------------|--------------|---------|
| `ProductSubmissionService` | Có | draft/submit/approve/reject/publish; optimistic `WHERE submission_status` |
| `ProductSubmissionStatus` / Gate | Có | Gate độc lập `sale_price_status`; `isSellable()` không đổi |
| `ProductSalePriceService` | Có | Không tự approve; reject trước approve giữ `pending_setup` |
| `applyPricingOnly` | Có | Transaction cost + đề xuất giá |
| `publish()` | Có (chỉnh nhẹ) | Kiểm tra `published` **trước** `publishBlockers` — idempotent, không lịch sử trùng |
| Mod catalog | Có | `product.catalog_write` + FormRequest 403 |
| Pricing routes | Có | `product.price` / `product.publish` |
| `SubmissionProductRequest` | Có | Strip giá + status |
| `PricingSubmissionProductRequest` | Có | Admin-only + strip metadata |

**Sửa hardening Phase 5:**

- `approveContent` / `rejectContent`: `try/catch RuntimeException` → trả `ok: false` thay vì HTTP 500 khi tranh chấp trạng thái.
- `publish()`: đảo thứ tự kiểm tra `PUBLISHED` trước blockers (lần gọi lặp không ghi history).

---

## 2. HTTP security tests

**File:** `tests/Feature/Catalog/ProductSubmissionPhase5Test.php` (+ Phase 3/4).

| # | Kịch bản Mod | Kết quả |
|---|----------------|---------|
| 1–3 | Tạo nháp, gửi duyệt HTTP | **PASS** |
| 4–7 | POST giá/status (create + update) | **PASS** — strip / 0 list_price |
| 8–11 | Review / pricing / publish | **PASS** — redirect `admin.home` |
| 12 | Sửa SP người khác | **PASS** |
| 13 | Catalog add POST | **PASS** — **403** |
| 14 | `_method` PUT catalog | **PASS** — route chỉ POST; update submission POST **PASS** |

| # | Kịch bản Admin | Kết quả |
|---|----------------|---------|
| 1–3 | Duyệt / từ chối (thiếu & có lý do) HTTP | **PASS** |
| 4 | Định giá approved | **PASS** (flow HTTP đầy đủ) |
| 5–7 | Publish thiếu vốn / thiếu duyệt giá / reject giá | **PASS** |
| 8 | Publish đủ điều kiện | **PASS** |
| 9 | Pricing pending | **PASS** (Phase 4) |
| 10 | Đổi giá sau published | **PASS** → `pending_approval`, list_price cũ giữ |

Middleware admin: không đủ quyền → redirect (không 403), trừ FormRequest catalog → **403**.

---

## 3. Concurrency tests

| Case | Môi trường | Kết quả |
|------|------------|---------|
| A. Hai Admin duyệt nội dung (tuần tự) | SQLite | **PASS** — 1 history `approved` |
| B. Hai Admin định giá (tuần tự) | SQLite | **PASS** — 2 dòng cost history đúng thứ tự |
| C. Hai Admin publish (tuần tự HTTP) | SQLite | **PASS** — 1 history `published` |
| A/B/C song song (2 request đồng thời) | — | **BLOCKED** — cần MySQL staging + test riêng |

---

## 4. Pricing regression

| Suite | Kết quả |
|-------|---------|
| `UnifiedProductPricingTest` (unit) | **PASS** 9 tests |
| `UnifiedProductPricingCartTest` | **PASS** |
| `VariantOverrideCheckoutRegressionTest` | **PASS** 8 tests |
| `ProductVariantCostPriceHistoryTest` | **PASS** 9 tests |
| `ProductSalePriceApprovalTest` | **PASS** 5 tests |
| Phase 5 `test_unified_pricing_matches_service_on_db_models` | **PASS** |

Công thức giá **không** đổi trong Phase 5.

---

## 5. ProductSubmissionGate

| Chế độ | Kiểm tra | Kết quả |
|--------|----------|---------|
| OFF | Listing gồm draft/pending/approved/published sellable | **PASS** (Phase 5 + Phase 3) |
| ON | Chỉ `published` trong `listingQuery`; `passes()` false cho draft | **PASS** |
| ON HTTP `ProductController::view` | — | **NOT RUN** (fixture storefront nặng) |

---

## 6–8. Cart / Order / FIFO / Inventory

Đã chạy (SQLite theo `phpunit.xml`):

| Suite | Tests | Kết quả |
|-------|-------|---------|
| `CartTest` | 36 | **PASS** |
| `OrderTest` | 17 | **PASS** |
| `InventoryTest` | 5 | **PASS** |
| `FifoInventoryTest` | 17 | **PASS** |
| `StockReceiptPhase3Test` | 12 | **PASS** |

Không có test thất bại; không sửa logic FIFO/checkout.

---

## 9. Database dùng khi test

| Kiểm tra | Giá trị |
|----------|---------|
| `phpunit.xml` `DB_CONNECTION` | `sqlite` |
| `DB_DATABASE` | `:memory:` |
| `WEBSHOP_TEST_DATABASE` | `webshop_variant_checkout_e2e_test` (biến tham chiếu; **không** dùng trong run này) |
| Production `webshop` | **Không** đọc/ghi/migrate |

Submission phase tests tự `bootstrapSchema` + chạy migration file in-memory.

---

## 10. Lỗi tìm thấy

| Lỗi | Mức |
|-----|-----|
| `publish()` chặn lần 2 bằng blockers thay vì idempotent | Thấp — đã sửa |
| `approveContent` ném exception khi tranh chấp | Thấp — đã sửa |
| Reject giá **sau** approve vẫn `APPROVED` (thiết kế `ProductSalePriceService`) | N/A — test dùng reject **trước** approve |

---

## 11. Lỗi đã sửa

- `ProductSubmissionService::approveContent` / `rejectContent` — catch contention.
- `ProductSubmissionService::publish` — kiểm tra `PUBLISHED` trước blockers.

---

## 12. Chưa xử lý

- Concurrency song song trên MySQL.
- E2E storefront URL khi gate ON.
- Chạy toàn bộ suite trên MySQL test DB đã xác minh schema Phase 2–4.

---

## 13. File thay đổi Phase 5

- `app/Services/Catalog/ProductSubmissionService.php`
- `tests/Feature/Catalog/ProductSubmissionPhase5Test.php` (mới)
- `docs/reports/WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_5_REPORT.md` (mới)

---

## 14. Rủi ro

| Rủi ro | Ghi chú |
|--------|---------|
| Production chưa migrate | Workflow admin vẫn guard `workflowReady()` |
| Gate bật nhầm production | Vẫn default **false** |
| Race publish/approve trên MySQL tải cao | Cần test staging; logic optimistic update đã có |

---

## 15. Checklist trước production migration

- [ ] Migrate staging: `2026_11_28_180000`, sale price, cost history, variant `sale_price`
- [ ] `products:backfill-submission-status --dry-run` trên staging (không phải `webshop` prod cho đến khi có cửa sổ)
- [ ] Chạy Phase 2–5 + Cart/Order/FIFO trên MySQL test DB
- [ ] QA tay: Mod → Admin duyệt → định giá → duyệt giá → publish → gate ON staging
- [ ] Xác nhận sản phẩm cũ vẫn sellable với gate OFF
- [ ] Chỉ bật `PRODUCT_SUBMISSION_GATE_ENABLED` sau khi toàn bộ SP mới đã `published` theo kế hoạch

---

## Bảng tổng hợp test Product Submission

| Suite | Kết quả |
|-------|---------|
| `ProductSubmissionPhase2Test` | **PASS** (10) |
| `ProductSubmissionPhase3Test` | **PASS** (8) |
| `ProductSubmissionPhase4Test` | **PASS** (7) |
| `ProductSubmissionPhase5Test` | **PASS** (12) |

**Tổng:** 37 tests submission workflow — **PASS**.
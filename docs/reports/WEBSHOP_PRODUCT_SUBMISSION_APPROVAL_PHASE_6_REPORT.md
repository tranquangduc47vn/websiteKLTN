# Phase 6 — Staging Integration & Production Readiness

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_5_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_5_REPORT.md)  
**Ngày:** 2026-11-28  
**Phạm vi:** Audit read-only, test SQLite + MySQL test DB; **không** migrate/backfill/ghi `webshop`; **không** commit/deploy.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Chưa đủ / BLOCKED |
|-----|-------------------|
| HTTP gate OFF/ON (storefront chi tiết, cart, sanitize, listing); regression 165 tests PASS | Migration/backfill rehearsal **BLOCKED** (không có DB staging clone với schema submission); concurrency 2-process **NOT RUN**; `webshop` & test DB **chưa** có cột Phase 2 |

**Kết luận production migration:** **Chưa đủ điều kiện** — cần database staging độc lập (restore được), chạy migration + dry-run/backfill + concurrency song song trước khi lập cutover production.

---

## 1. Môi trường & audit (6A)

| Nguồn | Giá trị |
|-------|---------|
| `phpunit.xml` | `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` |
| `WEBSHOP_TEST_DATABASE` (phpunit) | `webshop_variant_checkout_e2e_test` |
| `.env` (runtime / tinker read-only) | `DB_DATABASE=webshop`, `DB_CONNECTION=mysql`, `APP_ENV=local` |
| `PRODUCT_SUBMISSION_GATE_ENABLED` | Không set trong `.env` → default **false** (`config/product_submission.php`) |

**Read-only audit `webshop` (Laravel tinker, chỉ SELECT/metadata):**

| Kiểm tra | Kết quả |
|----------|---------|
| `products.submission_status` | **Không có** |
| `products.sale_price_status` | **Không có** |
| Số sản phẩm | **13** |
| `product_submission_history` | **Không** (suy ra từ `Schema::hasTable` khi thiếu cột) |

**MySQL test (`webshop_variant_checkout_e2e_test`) — `ProductSubmissionStagingAuditTest`:**

| Test | Kết quả |
|------|---------|
| Database cô lập ≠ `webshop` | **PASS** |
| Schema submission/pricing/history | **SKIP** — thiếu `products.submission_status` |
| Phân bố `submission_status` | **SKIP** |

**Staging độc lập:** Không có database tên/connection riêng ngoài `webshop` + `webshop_variant_checkout_e2e_test`. **Không** xác minh được môi trường “gần production” có thể migrate/restore — **6D BLOCKED**.

**Rollback/restore:** Không thực hiện (không có staging snapshot trong phạm vi phiên).

---

## 2. HTTP gate OFF/ON (6B)

**File mới:** `tests/Feature/Storefront/ProductSubmissionGateHttpTest.php`

| Kịch bản | Gate | Kết quả |
|----------|------|---------|
| Chi tiết SP draft sellable | OFF | **PASS** — `passes()` true, HTTP 200 |
| Listing + chi tiết draft/pending/rejected/approved | ON | **PASS** — chỉ `published` trong listing; draft redirect `/` |
| Chi tiết `published` sellable | ON | **PASS** — HTTP 200 |
| Cart add unpublished | ON | **PASS** — `not_sellable` |
| Cart add published | ON | **PASS** |
| `published` nhưng chưa duyệt giá | ON | **PASS** — cart từ chối (sellable gate giá, độc lập submission) |
| `sanitizeForCheckout` bỏ dòng unpublished | ON | **PASS** |
| URL SEO `-p{id}` draft | ON | **PASS** — redirect (không 404; đúng convention hiện tại) |

Storefront **không** render nội dung SP bị chặn (redirect trước view đầy đủ).

---

## 3. MySQL concurrency (6C)

| # | Tình huống | Kết quả |
|---|------------|---------|
| 1–5 | Hai connection/process song song | **NOT RUN** — thiếu schema submission trên test DB; không có script 2 process |
| Logic tranh chấp tuần tự (service) | SQLite + Phase 5 | **PASS** |
| `ProductSubmissionMysqlConcurrencyTest` trên MySQL | **SKIP** — không có `submission_status` |

**Ghi chú:** PASS concurrency yêu cầu MySQL staging đã migrate + test 2 PID; không kết luận từ SQLite.

---

## 4. Migration & backfill rehearsal (6D)

| Bước | Kết quả |
|------|---------|
| Backup staging | **NOT RUN** — không có staging |
| `migrate` Phase 2 trên test DB | **BLOCKED** — user yêu cầu chỉ khi DB độc lập đã phê duyệt; hiện test DB chưa rehearsal |
| `products:backfill-submission-status --dry-run` | **BLOCKED** — `webshop` bị `ProductSubmissionBackfillService::PROTECTED_DATABASES`; test DB thiếu cột |
| Backfill thật / rollback | **NOT RUN** |

**Mapping legacy (theo code, chưa xác minh trên dữ liệu thật):** order/sellable → `published`; còn lại → `draft`; không `pending`; không history backfill.

---

## 5. Regression (6E)

**Lần chạy gộp Phase 6:** **165 PASS**, **3 SKIP**, **0 FAIL** (853 assertions, ~14s).

| Suite | Kết quả |
|-------|---------|
| `ProductSubmissionPhase2Test` | **PASS** (10) |
| `ProductSubmissionPhase3Test` | **PASS** (8) |
| `ProductSubmissionPhase4Test` | **PASS** (7) |
| `ProductSubmissionPhase5Test` | **PASS** (12) |
| `ProductSubmissionGateHttpTest` | **PASS** (7) |
| `ProductSubmissionStagingAuditTest` | **PASS** 1, **SKIP** 2 |
| `ProductSubmissionMysqlConcurrencyTest` | **SKIP** 1 |
| `CartTest` | **PASS** (36) |
| `OrderTest` | **PASS** (17) |
| `InventoryTest` | **PASS** (5) |
| `FifoInventoryTest` | **PASS** (17) |
| `StockReceiptPhase3Test` | **PASS** (12) |
| `UnifiedProductPricingCartTest` | **PASS** (2) |
| `VariantOverrideCheckoutRegressionTest` | **PASS** (8) |
| `ProductVariantCostPriceHistoryTest` | **PASS** (9) |
| `ProductSalePriceApprovalTest` | **PASS** (5) |
| `UnifiedProductPricingTest` (unit) | **PASS** (9) |

---

## 6. Lỗi đã sửa (Phase 6)

Không sửa business logic production. Chỉ **test/fixture**:

- `ProductSubmissionGateHttpTest` — schema stub (`order_items`, `ai_settings`, `product_reviews.stars`, timestamps).
- `ProductSubmissionStagingAuditTest` — SKIP thay vì incomplete khi thiếu schema.

---

## 7. File thay đổi

- `tests/Feature/Storefront/ProductSubmissionGateHttpTest.php` (mới)
- `tests/Feature/Catalog/ProductSubmissionStagingAuditTest.php` (mới)
- `tests/Feature/Catalog/ProductSubmissionMysqlConcurrencyTest.php` (mới, placeholder SKIP)
- `docs/reports/WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_6_REPORT.md` (mới)

---

## 8. Rủi ro còn lại

| Rủi ro | Mức |
|--------|-----|
| Production `webshop` 13 SP, không có submission columns | Cao cho cutover — cần migration có kế hoạch |
| Không rehearsal migrate/backfill trên data clone | Cao |
| Concurrency 2-process chưa chứng minh MySQL | Trung bình |
| `.env` default DB = `webshop` — dễ nhầm khi chạy artisan tay | Trung bình |

---

## 9. Checklist trước production (cập nhật)

1. [ ] Tạo **staging DB** (bản sao `webshop`, có thể restore), **không** dùng tên `webshop` cho thử migrate.
2. [ ] Migrate: `2026_11_28_180000`, sale price, cost history, variant `sale_price`.
3. [ ] `products:backfill-submission-status --dry-run` → review counts → backfill staging.
4. [ ] Chạy Phase 2–6 + Cart/Order/FIFO trên staging MySQL.
5. [ ] Script concurrency 2 process trên staging.
6. [ ] QA gate ON trên staging only.
7. [ ] Cutover production — **sau** báo cáo riêng và approval.

---

## 10. Điều kiện kết thúc Phase 6

- **Không** migrate `webshop`. **Không** backfill production. **Không** bật gate production. **Không** deploy/commit/push.

**Đề xuất bước tiếp:** Thiết lập staging DB + chạy 6D/6C thực tế, rồi review lại verdict trước production migration.
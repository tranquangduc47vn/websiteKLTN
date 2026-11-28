# Phase 11B — Policy B: Sell Using Last Approved Price

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** [Phase 10B](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_10B_REPORT.md), [Phase 11A plan](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_11A_PRODUCTION_PLAN.md)  
**Ngày:** 2026-11-28  
**Production `webshop`:** read-only — không migrate/backfill/gate/deploy/commit  
**Staging ghi:** chỉ `webshop_submission_staging` (đã xác minh `SELECT DATABASE()`)

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Policy B trong code + SQLite regression (161 tests) | Staging HTTP login/cart vẫn 302 `dang-nhap` (giống 10B) |
| Staging `section_a`: `is_sellable=true`, cart 450k, PDP 200 | Checkout HTTP không tạo đơn (giỏ / login) |
| Concurrency 2 process + `CONNECTION_ID` khác nhau | Staging thiếu `order_items.cost_method` → checkout CLI fail (log), không chứng minh order snapshot E2E trên staging |
| Approve/reject + Unified + cart SQL tests | Production chưa áp dụng |

---

## 1. Audit trước khi sửa (root cause)

### Giá hiệu lực (đã đúng trước 11B)

- `UnifiedProductPricingService` — dùng `list_price` / discount / variant override; **không** đọc `pending_list_price`.
- `ProductSalePriceService::applyAdminPriceInput` — giữ `list_price` khi tạo pending.
- Approve/reject — cập nhật `list_price` trong transaction (đã có test Phase 4/5).

### Chặn bán (gap Policy B — Phase 10B)

| Điểm | Trước 11B | Hành vi |
|------|-----------|---------|
| `Product::isSellable()` | `hasValidApprovedSalePrice()` → chỉ `approved` | Published + `pending_approval` + list 450k → **false** |
| `Product::scopeSellable()` | `sale_price_status = approved` | Loại khỏi listing/search/gate |
| `CartSessionService` | `isSellable()` | `not_sellable` |
| `ProductSubmissionGate::listingQuery()` | `sellable()` | Không list SP đã publish nhưng đổi giá chờ duyệt |

**Root cause:** Sellability gắn **trạng thái duyệt giá** thay vì **giá hiệu lực** (`list_price - discount > 0`).

### Không đổi (publish lần đầu)

- `ProductSubmissionService::publishBlockers()` vẫn yêu cầu `sale_price_status === approved` trước publish.
- `hasValidApprovedSalePrice()` giữ cho admin / validate publish.

---

## 2. Baseline test (trước sửa)

`tests/Feature/Catalog/ProductSubmissionPolicyBTest.php` — `test_policy_b_pending_approval_with_effective_list_is_sellable`:

- **FAIL** (mong đợi): `isSellable()` = false với list 450k, pending 500k, published.

---

## 3. Thay đổi code

### File

| File | Thay đổi |
|------|----------|
| `app/Models/Product.php` | `hasEffectiveStorefrontSalePrice()`; `isSellable()` / `scopeSellable()` cho phép `approved` **hoặc** `pending_approval` khi `finalPrice() > 0` |
| `tests/Feature/Catalog/ProductSubmissionPolicyBTest.php` | Fixture Phase 10B + cart/gate/approve/reject |
| `tests/Unit/Catalog/ProductSalePriceStatusTest.php` | `sellable()` count 2 (approved + pending có list) |

### Logic sau

```text
Giá bán storefront = list_price - discount (và variant matrix qua Unified) — never pending_*.

Sellable (storefront):
  status active
  AND (no sale_price_status column OR sale_price_status IN (approved, pending_approval))
  AND (list_price - discount_amount) > 0

Publish (admin) vẫn:
  submission approved + ảnh + variant cost + sale_price_status approved
```

### Variant / discount

Không đổi: override variant `sale_price > 0`; discount % một lần; cost độc lập — regression `VariantOverrideCheckoutRegressionTest` **PASS**.

---

## 4. Kiểm tra luồng bán (PHPUnit)

`ProductSubmissionPolicyBTest` (7 tests) — **PASS**

- Unified 450k khi pending 500k.
- `isSellable` + `scopeSellable` + cart line `price` 450k.
- Gate listing chứa SP published + pending price change.
- Sau approve → 500k; sau reject → 450k + vẫn sellable.

---

## 5. Approve / reject

Covered trong `ProductSubmissionPolicyBTest`, `ProductSalePriceApprovalTest`, Phase 4–5 — regression **PASS**.

---

## 6. Concurrency (MySQL staging, 2 process)

**Script:** `storage/phase11b/run_checkout_approve_race.php` + `concurrency_worker.php`  
**DB:** `webshop_submission_staging`  
**Barrier:** file `storage/phase11b/barrier_*.go`

| Scenario | CONN A | CONN B | Ghi chú |
|----------|--------|--------|---------|
| `checkout_first` | **1362** checkout | **1363** approve | Approve thắng race; list → 500k |
| `approve_first` | **1366** approve | **1367** checkout | Approve trước; checkout dùng 500k trong SQL insert |

**Log `checkout.place` (staging):**

- Race 1 (approve thắng): attempted `unit_price` **500000** (đúng sau approve).
- Probe đơn (chỉ pending): attempted `unit_price` **450000** (Policy B — không pending).

**Không tạo order thành công:** `Unknown column 'cost_method' in 'field list'` trên `order_items` (staging schema lệch code).  
→ **Không PASS đầy đủ** “order snapshot concurrency”; **không** vi phạm Policy B trong SQL đã ghi log.

**Verdict concurrency:** **PASS WITH WARNINGS** (2 connection thật; E2E order **BLOCKED** do schema staging).

---

## 7. HTTP staging

### `section_a_pending_price.php` (product disposable, cleanup sau chạy)

| Kiểm tra | Kết quả (id 629) |
|----------|------------------|
| `database` | `webshop_submission_staging` |
| `is_sellable` | **true** (trước 10B: false) |
| `unified_final_unit` | **450000** |
| `cart_add_ok` | **true** |
| `detail_status` | **200** |
| `detail_shows_effective_price` | true |

### `section_bc_http.php gate_on`

- Listing: published fixture 625 không trong slice IDs (giống 10B).
- **Login:** POST `/dang-nhap` → 302 `http://localhost/dang-nhap` (session/host) — cart POST 302 login.
- Checkout POST → `gio-hang`, orders 29→29.

**HTTP đăng nhập + checkout E2E:** **NOT RUN / partial** (cùng warning 10B).

---

## 8. Regression (shell `DB_*` cleared → SQLite phpunit.xml)

**161 tests, 865 assertions — OK**

Gồm: ProductSubmission Phase 2–5, PolicyB, GateHttp, UnifiedProductPricingCart, VariantOverrideCheckout, ProductSalePrice*, Cart, Order, Inventory, Fifo, StockReceiptPhase3, ProductSellableGate (pending **không** list vẫn reject).

| Suite | Result |
|-------|--------|
| ProductSubmissionPhase2Test | PASS |
| ProductSubmissionPhase3Test | PASS |
| ProductSubmissionPhase4Test | PASS |
| ProductSubmissionPhase5Test | PASS |
| ProductSubmissionPolicyBTest | PASS |
| ProductSubmissionGateHttpTest | PASS |
| UnifiedProductPricingCartTest | PASS |
| VariantOverrideCheckoutRegressionTest | PASS |
| ProductSalePriceStatusTest | PASS |
| ProductSalePriceApprovalMigrationTest | PASS |
| ProductSalePriceApprovalTest | PASS |
| CartTest | PASS |
| OrderTest | PASS |
| InventoryTest | PASS |
| FifoInventoryTest | PASS |
| StockReceiptPhase3Test | PASS |
| ProductSellableGateTest | PASS |

`ProductSubmissionMysqlConcurrencyTest` — không nằm trong lô trên (Legacy MySQL; optional).

---

## 9. Fixture cleanup

- `section_a_pending_price.php` — xóa product sau JSON.
- `run_checkout_approve_race.php` — xóa race product, history, variant (orders race fail không persist).
- Staging PH10B fixtures 621–625 **giữ nguyên** (không đụng production).

---

## 10. Production safety

| Kiểm tra | Trạng thái |
|----------|------------|
| Kết nối/ghi `webshop` production | **Không** |
| Migration/backfill production | **Không** |
| Bật gate production | **Không** |
| Sửa production `.env` | **Không** |
| Deploy / commit / push | **Không** |

---

## 11. BLOCKED / NOT RUN

| Mục | Lý do |
|-----|--------|
| Staging checkout order + concurrency snapshot | `order_items.cost_method` thiếu trên staging |
| HTTP cart/checkout đăng nhập đầy đủ | Login redirect host (10B) |
| Production cutover | Chờ review 11B + migrate kế hoạch 11A |

---

## 12. So sánh Phase 10B → 11B (cùng fixture logic)

| | Phase 10B | Phase 11B |
|--|-----------|-----------|
| `is_sellable` | false | **true** |
| Cart add | `not_sellable` | **ok**, price **450000** |
| PDP gate ON | 302 | **200** |
| Unified | 450k | 450k (unchanged) |

---

**Dừng Phase 11B — chờ review.** Không migrate production, không commit, không bật gate production.
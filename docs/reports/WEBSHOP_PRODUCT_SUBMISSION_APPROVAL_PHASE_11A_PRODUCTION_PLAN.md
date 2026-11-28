# Phase 11A — Production Migration Planning & Readiness Audit

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-28  
**Phạm vi:** PLANNING ONLY — **không** migrate/backfill/gate/deploy/commit production  
**Production DB:** `webshop` (read-only audit)  
**Staging DB:** `webshop_submission_staging` (tham chiếu đã migrate)

---

## 1. Executive summary

Phase 1–10B đã hoàn thành code, test SQLite, migrate rehearsal trên staging, concurrency, HTTP gate listing/cart (một phần). **Production `webshop` chưa có** cột submission / sale-price workflow và **thiếu 3 bảng** so với staging.

**Policy B** (bán tiếp bằng **giá cũ đã duyệt** khi có `pending_approval`) **chưa được triển khai trong code**. Phase 10B fixture 627: `UnifiedProductPricingService` đúng (450k), nhưng `Product::isSellable()` = false → cart `not_sellable`. Đây là **gap bắt buộc** trước cutover (Phase 11B code + test), không phải migration.

**Rủi ro cutover lớn thứ hai:** migration `100000` backfill gán **6/13** SP `pending_approval` (có giá nhưng chưa từng có đơn/`sold_count`) → ngay sau migrate, `scopeSellable()` **loại** các SP đó khỏi listing/cart cho tới khi admin duyệt giá — **hành vi khác production hiện tại**.

| Verdict Phase 11A |
|-------------------|
| **READY FOR PRODUCTION PLANNING REVIEW** |
| Cutover thực tế: **NOT READY** (Policy B + batch duyệt giá legacy + backup/runbook phê duyệt) |

---

## 2. Production schema audit (read-only)

**Bằng chứng:** `USE webshop;` — MySQL **8.0.46**, InnoDB, `utf8mb4_unicode_ci` trên `products`.

| Chỉ số | Production `webshop` |
|--------|----------------------|
| Bảng (BASE TABLE) | **35** |
| Migrations ghi nhận | **3** (baseline, AI tables, AI usage logs) |
| `products` | **13** (all `active`) |
| `product_variants` | **86** (30 active có `cost_price <= 0`) |
| `orders` / `order_items` / `payments` | **29** / **36** / **29** |
| `stock_movements` | **110** |
| Σ `list_price` | **10.619.000** |
| SP có `order_items` | **7** |
| Σ `sold_count` | **34** |

**`products` — cột hiện có (production):** `id`, `category_id`, `name`, `code`, `content`, `list_price`, `discount_amount`, `status`, counters, timestamps. **Không có:** `submission_*`, `sale_price_*`, `pending_*`.

**Bảng thiếu so với staging (38 bảng):**

| Bảng | Migration |
|------|-----------|
| `product_variant_cost_price_history` | `2026_11_28_140000_create_product_variant_cost_price_history.php` |
| `product_submission_history` | `2026_11_28_180000_add_product_submission_workflow.php` |
| `product_sale_price_history` | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` |

**Cột thiếu:** từ `100000` (`sale_price_status`, `pending_list_price`, …, snapshot `stock_receipt_items`), `160000` (`product_variants.sale_price`), `180000` (submission columns + FKs).

**Không chạy migration trong Phase 11A.**

---

## 3. Staging comparison

| | Production | Staging (post Phase 9–10) |
|--|------------|---------------------------|
| Bảng | 35 | **38** |
| Migrations | 3 | **7** (thêm 140000, 180000, 100000, 160000) |
| Submission column | Không | Có |
| Sale price workflow | Không | Có |
| Backfill rehearsal | — | 13→published (180000 embed); 7 approved + 6 pending_approval sale (100000) |

Staging **đã** chứng minh DDL + backfill + concurrency pricing/publish; **chưa** chứng minh Policy B.

---

## 4. Backfill impact analysis (production, không chạy)

### 4.1 `2026_11_27_100000` — `backfillProductSalePriceStatuses()`

Logic (đọc source):

- **APPROVED** + history `backfill`: SP có `(list-discount)>0` **và** (`sold_count>0` **hoặc** có `order_items`) → **dự kiến 7 SP**.
- **PENDING_APPROVAL**: có giá > 0, không thuộc nhóm trên → **dự kiến 6 SP** (vẫn giữ `list_price` hiện tại, không đổi giá).
- **PENDING_SETUP**: giá ≤ 0 → **0** trên production hiện tại.

**Cảnh báo:** Sau migrate, code `Product::scopeSellable()` yêu cầu `sale_price_status = approved` → **6 SP biến mất khỏi storefront** (dù `list_price` vẫn có) cho đến admin duyệt giá. Production hôm nay bán được nhờ `finalPrice()>0` không cần status.

**Khuyến nghị cutover:** (a) một lần admin “duyệt giá” hàng loạt 6 SP sau migrate, hoặc (b) điều chỉnh backfill runbook (chỉ sau phê duyệt chủ dự án), hoặc (c) Policy B + sellable mở rộng **không** thay thế được bước “lần đầu duyệt giá” cho legacy chưa từng `approved`.

### 4.2 `2026_11_28_180000` — embedded backfill

`ProductSubmissionBackfillService::run()` trong `up()`:

- **Không** ghi `product_submission_history`.
- Legacy → **`published`** nếu có đơn/`sold_count` hoặc active + giá > 0; còn lại **`draft`**.
- **Dự kiến 13× `published`** (tất cả active có giá).

**Lưu ý:** `enforceProtectedDatabase: false` trong migration — trên production cần `MigrationSafetyGuard` unlock + backup; service **chặn** CLI backfill trực tiếp lên `webshop` khi `enforceProtectedDatabase: true`.

### 4.3 Publish readiness (sau backfill giả định)

| Nhóm | Số | Ghi chú |
|------|-----|---------|
| `submission_status = published` | 13 | |
| `sale_price_status = approved` | 7 | Bán ngay theo code hiện tại |
| `sale_price_status = pending_approval` | 6 | **Không sellable** (code hiện tại) |
| Variant `cost_price <= 0` | 30 | Ảnh hưởng **publish mới** / pricing admin, không rollback đơn cũ |

---

## 5. Policy B — technical impact (audit code, không sửa)

### 5.1 Nguyên nhân Phase 10B (`isSellable() = false`)

```110:131:laravel/app/Models/Product.php
    public function salePriceApproved(): bool
    {
        return (string) ($this->attributes['sale_price_status'] ?? '') === ProductSalePriceStatus::APPROVED;
    }

    public function hasValidApprovedSalePrice(): bool
    {
        return $this->salePriceApproved() && $this->finalPrice() > 0;
    }

    public function isSellable(): bool
    {
        // ...
        return $this->hasValidApprovedSalePrice();
    }
```

Khi admin đổi giá sau publish, `ProductSalePriceService::applyAdminPriceInput()` set **`sale_price_status = pending_approval`**, **giữ** `list_price` cũ → Policy B muốn vẫn bán; code coi **chưa approved** → **not sellable**.

### 5.2 Điểm phụ thuộc `sale_price_status` (không đầy đủ)

| Vùng | Hành vi `pending_approval` |
|------|----------------------------|
| `Product::isSellable()` / `scopeSellable()` | **Không bán** |
| `ProductController::view` | `isSellable()` trước gate → **302** |
| `CartSessionService::add` / `sanitizeForCheckout` | **NOT_SELLABLE** |
| `ProductSubmissionGate::listingQuery()` | `->sellable()` → **ẩn listing** |
| `ProductSubmissionService::publishBlockers` | Cần **APPROVED** (đúng cho publish lần đầu) |
| `UnifiedProductPricingService` | Dùng **`list_price`**, không `pending_list_price` → **đã đúng Policy B** |
| `Product::adminDisplayListPrice()` | Đọc **pending** → chỉ admin UI, không storefront |
| Tests | `ProductSellableGateTest::test_pending_approval_product_rejected_on_cart_add` củng cố hành vi cũ |

**Kết luận:** Giá storefront **đã** tách pending; **cổng sellable** chưa theo Policy B.

### 5.3 Câu hỏi audit (trả lời ngắn)

1. Coi `pending_approval` là không sellable? **Có** — toàn bộ sellable path.  
2. Đọc `list_price` storefront? **Unified/cart/checkout** — có.  
3. Đọc `pending_list_price` storefront? **Không** (trừ admin display).  
4. Giá mới chưa duyệt lên web? **Không** qua Unified.  
5. Lệch listing vs cart vs checkout? **Cùng** `unitPrice()` → Unified; **cùng** fail sellable.  
6. Double discount? Không thấy trong Unified (một lần % trên base).  
7. Race approve vs checkout? **Chưa có** test production MySQL; cần lock + re-quote tại order create (Phase 11B).  
8. Cart session giữ giá cũ? Cart **recalculate** qua `unitPrice()` khi sanitize — giữ đúng **nếu** sellable; nếu Policy B mở sellable, giá session cập nhật từ server.  
9. Order snapshot? `order_items.unit_price` — **snapshot**; đơn cũ **không** đổi khi migrate.

---

## 6. Proposed pricing design (Policy B — đề xuất, chưa code)

### 6.1 Nguồn giá hiệu lực duy nhất (storefront)

**Đề xuất:** `EffectiveStorefrontPricing` (concept) trong `UnifiedProductPricingService` hoặc helper trên `Product`:

| Trường | Storefront | Admin form |
|--------|------------|------------|
| Base list | `products.list_price` | `adminDisplayListPrice()` có thể hiện pending |
| Discount | `products.discount_amount` | pending discount chỉ admin |
| Variant override | `variant.sale_price` nếu > 0 | giữ nguyên |

**Công thức:** giữ `UnifiedProductPricingService::finalUnitPrice` (base × (1 − discount%)).

### 6.2 Sellable (Policy B)

**Đề xuất** `hasEffectiveSalePriceForStorefront()`:

- `list_price - discount_amount > 0` **và**
- `sale_price_status` ∈ `{ approved, pending_approval }` **và** `list_price` đã mang giá đã từng duyệt (không dùng `pending_list_price` cho bán) **và**
- `status = active`, tồn kho, submission/gate (published khi gate ON).

**Từ chối bán** khi: `pending_setup`, `rejected` (nếu có), content không published (gate), hết hàng.

**Publish lần đầu:** giữ `publishBlockers()` yêu cầu **APPROVED** — không đổi rule Phase 4.

### 6.3 Approve / reject giá

- **Approve:** transaction ghi `list_price` ← pending, clear pending, `approved`, history — **giữ** code `ProductSalePriceService::approve`.  
- **Reject:** clear pending, status reject, **list_price không đổi** — đã đúng.  
- **Checkout:** luôn `unitPrice()` server-side; từ chối client `total`/`subtotal` — đã có pattern regression.

### 6.4 Concurrent approve + checkout

- Checkout transaction: `SELECT product … FOR UPDATE` hoặc version check; ghi `order_items.unit_price` từ quote **tại commit**.  
- Approve giữa chừng: đơn mới lấy giá sau approve; đơn đã tạo **không** sửa.

---

## 7. Migration execution plan (không thực thi)

**Preconditions:** backup full `webshop` + SHA-256 + restore rehearsal; `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified`; **không** `migrate` mù; code Policy B **deploy trước hoặc cùng** cutover (quyết định chủ dự án).

| Bước | Migration | DDL chính | Lock / thời gian | PASS |
|------|-----------|-----------|------------------|------|
| 1 | `2026_11_28_140000` | Bảng cost history | Thấp | Bảng tồn tại, append-only |
| 2 | `2026_11_27_100000` | Cột sale + `product_sale_price_history` + receipt cols | **Cao** (ALTER `products`, backfill rows) | Cột + 7 backfill history; Σ list_price không đổi |
| 3 | `2026_11_28_160000` | `variants.sale_price` default 0 | Thấp | Cột tồn tại |
| 4 | `2026_11_28_180000` | Submission cols + history + **embedded backfill** | Cao | 13 published; history submission = 0 từ backfill |

**Thứ tự phụ thuộc:** 140000 độc lập; 100000 trước 180000 (publish blockers cần sale columns); 160000 sau 100000 (variant pricing).

**Failure:** dừng; không `rollback` tùy tiện; restore từ backup (§8).

**Post-migrate (manual):** duyệt giá **6** SP `pending_approval`; dry-run `products:backfill-submission-status` **không** cần (đã embed); verify counts.

---

## 8. Backup and rollback plan (thiết kế)

1. **Trước migrate:** `mysqldump --single-transaction` → file riêng, SHA-256, kích thước; restore vào DB **tên khác** + đối chiếu counts (products 13, orders 29, …).  
2. **Migrate fail giữa chừng:** không DROP; restore full hoặc forward-fix có runbook.  
3. **Backfill sai:** restore hoặc SQL sửa có script đã review (không ad-hoc production).  
4. **Code lỗi sau deploy:** rollback deploy; DB có thể **không** rollback cột (giữ schema, tắt gate).  
5. **Gate ON lỗi:** `PRODUCT_SUBMISSION_GATE_ENABLED=0` trong env (chỉ sau phê duyệt vận hành).  
6. **Checkout in-flight:** đơn đã tạo giữ snapshot; không migration mid-checkout — maintenance window khuyến nghị.  
7. **Bảo vệ:** `orders`, `order_items`, `payments`, `stock_movements`, FIFO allocations — **không** truncate migration backfill.

**Phase 11A:** không backup production (chưa được lệnh riêng); runbook **cần phê duyệt**.

---

## 9. Feature gate & cutover plan

| # | Bước |
|---|------|
| 1 | Backup + verify |
| 2 | Deploy code **có Policy B** (Phase 11B) |
| 3 | Migrate `--path` từng file, `DB_DATABASE` xác minh **không** nhầm |
| 4 | Schema + migration table |
| 5 | Kiểm tra Σ list_price, orders 29, stock 110 |
| 6 | Admin: duyệt giá 6 legacy + smoke submission |
| 7 | **Policy B tests** staging MySQL |
| 8 | Storefront listing/PDP/cart/checkout (gate **OFF**) |
| 9 | Gate **ON** smoke |
| 10 | Monitor logs |

**Gate production:** chỉ sau checklist READY; mặc định **OFF** sau migrate.

---

## 10. Risk assessment & test matrix (Policy B)

| Trạng thái | Giá hiệu lực (Policy B) | Bán? (mục tiêu) | Code hiện tại |
|------------|-------------------------|-----------------|---------------|
| Published + approved | list đã duyệt | Có | Có |
| Published + pending new price | list cũ | **Có** | **Không** |
| Published + rejected new price | list cũ | Có | Phụ thuộc status sau reject |
| Draft / rejected content | — | Không (gate) | Gate OFF: legacy sellable |
| Hết hàng | — | Không | Có |

**Tests đề xuất Phase 11B:** sửa/bổ sung `ProductSellableGateTest`, Phase 5 published+pending cart/checkout, HTTP staging, concurrent approve+checkout.

**Regression:** 172 PASS (Phase 10B) — sẽ **đổi** khi Policy B (cố ý).

**Modules:** cart/checkout/order/FIFO/stock receipt/voucher/admin permissions — đánh dấu **retest** sau Policy B.

---

## 11. Production readiness checklist

| Hạng mục | Trạng thái | Bằng chứng |
|----------|------------|------------|
| Schema production | **NOT READY** | 35 bảng, thiếu 3 bảng + cột |
| Migration runbook | **NEEDS APPROVAL** | Staging 9–10 PASS; guard webshop |
| Backfill impact | **NEEDS APPROVAL** | 7 approved / 6 pending_approval; 13 published |
| Backup/restore prod | **BLOCKED** | Chưa backup trong phase này |
| Policy B code | **NOT READY** | Phase 10B gap documented |
| Admin workflow | **READY** (code) | Phase 4–5 tests |
| Storefront gate | **READY** (code, gate off) | Phase 6/10 |
| Cart/checkout Policy B | **NOT READY** | isSellable |
| Staging parity | **READY WITH WARNINGS** | 38 bảng, serve gate quirk 10A |
| Monitoring | **NEEDS APPROVAL** | Chưa định nghĩa alert |

---

## 12. Cần chủ dự án phê duyệt

1. **Policy B** — chấp thuận thiết kế sellable (`approved` **hoặc** `pending_approval` + giá hiệu lực từ `list_price`).  
2. **Legacy 6 SP** — duyệt giá hàng loạt sau migrate vs đổi backfill migration.  
3. **Embedded backfill trong `180000`** — giữ hay tách CLI sau migrate.  
4. **Maintenance window** + backup production bắt buộc trước Phase 11B/12.  
5. **Thời điểm bật gate** — chỉ sau Policy B + duyệt giá legacy.  
6. **Deploy order:** code Policy B trước hay cùng migrate.

---

## 13. Verdict

| | |
|--|--|
| **Phase 11A (planning)** | **READY FOR PRODUCTION PLANNING REVIEW** |
| **Production cutover** | **NOT READY** |

**Không thực hiện** trong Phase 11A: migrate, backfill production, gate, `.env`, deploy, commit/push, sửa code.

**Bước tiếp theo (sau review):** Phase **11B** — implement Policy B + tests; staging rehearsal; optional production backup approval; Phase **12** — execute migrate theo runbook.
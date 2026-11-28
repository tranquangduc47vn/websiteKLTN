# Phase 12.1 — Final Cutover Preparation & Business Decision Verification

**Dự án:** Laravel Webshop (`D:\webshop\laravel`)  
**Ngày:** 2026-11-28  
**Tiền đề:** [Phase 12 Production Readiness Audit](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_12_PRODUCTION_READINESS_AUDIT_REPORT.md)  
**Phạm vi:** Audit + chuẩn bị — **không** thao tác ghi production, không gate, không deploy, không commit.

---

## Final verdict

# **READY FOR PHASE 13 PLANNING**

Các quyết định nghiệp vụ (legacy backfill, Policy B, cost price, SP 2) **đã được người dùng xác nhận** và **khớp** với code + dữ liệu production (read-only). Cutover production **chưa được phê duyệt**; Phase 13 chỉ nên lập **kế hoạch thực thi** có checkpoint.

Còn **WARN** (không BLOCKED): variant cost = 0 trên SP 2/5/6/7; FIFO bật ngầm sau migrate `200000`; backup production chưa thực hiện trong phase này.

---

## 1. Business decisions confirmed

| Quyết định | Trạng thái audit |
|------------|------------------|
| `resolveLegacyStatus()`: active + price > 0 → **published**; không đổi mapping | **Confirmed** — code `ProductSubmissionBackfillService` L105–121; prod sim **13/13 published** |
| Không submission history giả trong backfill | **Confirmed** — `run()` chỉ `UPDATE submission_status`; migration comment + service doc |
| **Policy B** bắt buộc | **Confirmed** — `Product::hasEffectiveStorefrontSalePrice()`; tests `ProductSubmissionPolicyBTest` |
| Không tự đặt cost price; `publishBlockers()` giữ cost > 0 cho **publish admin mới** | **Confirmed** — `ProductSubmissionService::publishBlockers()` L519–528 |
| SP 2: published OK, listing cần stock; không sửa tồn | **Confirmed** — prod total stock **0**; `listingQuery()` + PDP `totalStock()` |

**Không** thay đổi các quyết định trên trong Phase 12.1.

---

## 2. Production DB identity (read-only evidence)

**Script:** `storage/phase12/phase12_1_extended_audit.php` (2026-11-28)

| Check | Value |
|-------|--------|
| `SELECT DATABASE()` | `webshop` |
| `@@hostname` / `@@port` | `DucTran` / **3306** |
| Laravel connection | `mysql` |
| Read/write intent | **SELECT / SHOW only** |

Artifact: `storage/phase12/phase12_1_audit.json`

---

## 3. Thirteen-product backfill matrix (12.1A)

**Nguồn mapping:** `resolveLegacyStatus($row, $hasOrderItems)` — không ghi DB.

| Product ID | Active | Price (final) | Sold count | Orders (lines) | Current status | Backfill status |
|------------|--------|---------------|------------|----------------|----------------|-----------------|
| 1 | yes | 355,000 | 0 | 0 | active | **published** |
| 2 | yes | 295,000 | 0 | 0 | active | **published** |
| 3 | yes | 595,000 | 0 | 0 | active | **published** |
| 4 | yes | 655,000 | 3 | 4 | active | **published** |
| 5 | yes | 875,000 | 0 | 0 | active | **published** |
| 6 | yes | 985,000 | 0 | 0 | active | **published** |
| 7 | yes | 655,000 | 0 | 0 | active | **published** |
| 8 | yes | 585,000 | 8 | 10 | active | **published** |
| 9 | yes | 2,285,000 | 0 | 2 | active | **published** |
| 10 | yes | 1,385,000 | 0 | 1 | active | **published** |
| 11 | yes | 765,000 | 2 | 9 | active | **published** |
| 12 | yes | 449,000 | 2 | 3 | active | **published** |
| 13 | yes | 300,000 | 19 | 7 | active | **published** |

**Kết luận 12.1A**

- **13/13 → published** — khớp kỳ vọng sau quyết định nghiệp vụ.
- **Không** có SP active với final price ≤ 0 (không có published “sai” theo rule giá).
- Backfill **không** tạo `product_submission_history` (chỉ cập nhật cột khi migrate `180000` chạy — **chưa** trên prod).
- **Không** đổi list_price, discount, stock, status trong phase này.

**Sale price sau `100000` (simulation, Phase 12):** 7 × `approved`, 6 × `pending_approval` — không ảnh hưởng mapping submission ở trên.

---

## 4. Policy B final verification (12.1B)

### Code paths (đã đọc, không sửa)

| Layer | Hành vi Policy B |
|-------|------------------|
| `hasEffectiveStorefrontSalePrice()` | `finalPrice() > 0` và (`approved` **hoặc** `pending_approval`) |
| `isSellable()` / `scopeSellable()` | Active + hiệu lực giá như trên (khi có cột `sale_price_status`) |
| `UnifiedProductPricingService` | `baseListPrice` / `finalUnitPrice` từ **list_price + discount**, variant `sale_price` nếu > 0; **không** `pending_list_price` |
| `CartSessionService` | `unitPrice()` → Unified; refresh cart ghi đè `price` server-side |
| PDP `ProductController::view` | `isSellable()` + `ProductSubmissionGate::passes()`; giá view qua Unified |
| `CheckoutService` | `unit_price` từ dòng giỏ (`$line['items']['price']`), không từ request client |
| `CheckoutRequest` | Doc: không nhận price/total từ client |

### Automated tests (repo)

`tests/Feature/Catalog/ProductSubmissionPolicyBTest.php`:

- Pending 500k / list 450k → quote **450k**
- `isSellable()` + listing gate với pending
- Cart add giữ **450k**
- Sau `approve` → **500k**
- Sau `reject` → giữ **450k**, vẫn sellable

`tests/Feature/Admin/StockReceiptPhase3Test::test_pending_approval_sale_price_not_used_in_snapshot`

**Staging (11C):** E2E Policy B + concurrency — tham chiếu Phase 11C (không chạy lại HTTP prod).

**Chưa kiểm chứng:** Production runtime sau migrate (chưa có cột giá).

---

## 5. Cost price exception review (12.1C) — SP 2, 5, 6, 7

Production **chưa** có `inventory_cost_layers` → FIFO balance **N/A**.

### Tóm tắt

| Product ID | Order lines | Backfill submission | Variant count (active) | All cost = 0? | Total stock | Orders cũ |
|------------|-------------|---------------------|------------------------|---------------|-------------|-----------|
| 2 | 0 | published | 12 | **yes** | **0** | không |
| 5 | 0 | published | 6 | **yes** | **0** | không |
| 6 | 0 | published | 6 | **yes** | **0** | không |
| 7 | 0 | published | 6 | **yes** | **0** | không |

Chi tiết từng variant (id, SKU, cost, stock): `storage/phase12/phase12_1_audit.json` → `cost_exception_review`.

### Phân tách legacy backfill vs Admin publish

| Câu hỏi | Kết luận |
|---------|----------|
| Legacy backfill bị chặn bởi cost price? | **Không** — `ProductSubmissionBackfillService::run()` chỉ set `submission_status`; **không** gọi `publishBlockers()` |
| `publishBlockers()` với SP mới / republish admin? | **Có** — mọi active variant `cost_price <= 0` → “Thiếu giá nhập biến thể.” + cần `sale_price_status = approved` + `submission_status = approved` |
| Backfill có đổi trạng thái legacy ngoài submission? | **Không** — chỉ một cột `submission_status`; không đụng cost/stock/giá |

**Ảnh hưởng storefront legacy:** SP 2/5/6/7 vẫn **published** sau backfill; **sellable** nếu Policy B + có stock (hiện **0** → không listing, không PDP mua, cart fail stock).

**Ảnh hưởng sản phẩm mới:** Quy trình submit → review → duyệt giá → **publish** vẫn yêu cầu cost > 0 — **không** nới lỏng trong code.

**Không** sửa cost trong phase này (theo chỉ thị).

---

## 6. SP 2 out-of-stock behavior (12.1D)

| Khái niệm | Sau gate + migrate (code hiện tại) | SP 2 prod hiện tại |
|-----------|-----------------------------------|-------------------|
| **Published** (submission) | `published` sau backfill | N/A (chưa có cột) |
| **Sellable** (`isSellable`) | Có nếu active + Policy B + giá > 0 | Có (chưa có sale_price_status → `finalPrice > 0`) |
| **In stock** (`scopeInStock`) | Cần ≥1 active variant `stock > 0` | **Không** (12 variant, stock 0) |
| **Listing** (`ProductSubmissionGate::listingQuery`) | active ∧ inStock ∧ sellable ∧ published | **Không** xuất hiện |
| **PDP** (`ProductController::view`) | Sau sellable+gate: `totalStock() <= 0` → flash, redirect | **Không** mở PDP mua được |
| **Cart / Checkout** | `validateCartQuantity` / stock check | Add cart **fail** (hết hàng) |

**Phân biệt:** SP 2 có thể **published** + **sellable** (logic giá) nhưng **không visible** trên listing và **không** checkout vì **stock = 0** — đúng quyết định nghiệp vụ (không tạo stock).

**FIFO:** Chưa có layer; sau migrate FIFO không thay đổi hành vi “hết hàng” trên prod cho SP 2.

---

## 7. Eight migration classification (12.1E)

Production: **3/11** migrations. **Thiếu 8** (giữ nguyên Phase 12).

| Migration | Required for submission workflow? | Policy B? | Checkout/FIFO? | VNPay? | AI idle? | Production impact | Recommended order |
|-----------|-----------------------------------|-----------|----------------|--------|----------|-------------------|-------------------|
| `2026_11_26_120000` vnpay enum | No | No | No | **Yes** | No | ALTER `payments.method` | **Optional** (cùng window deploy nếu dùng VNPay) |
| `2026_11_26_200000` AI idle | No | No | No | No | **Yes** | Cột `ai_conversations` | **Optional** |
| `2026_11_27_100000` sale price approval | **Yes** | **Yes** | No | No | No | Cột giá + history; **backfill** 7/6 approved/pending | **1 (core)** |
| `2026_11_28_140000` variant cost history | Không bắt buộc gate/listing | No | No (audit trail) | No | No | Bảng mới | **2 (core adjacency)** |
| `2026_11_28_160000` variant `sale_price` | No (prod đã có cột) | No | Variant pricing | No | No | **No-op** trên prod | **3 (noop)** |
| `2026_11_28_180000` submission workflow | **Yes** | No (gate tách env) | No | No | No | Cột + history table; **backfill 13 published in `up()`** | **4 (core)** |
| `2026_11_27_200000` FIFO layers | No (submission UI) | No | **Yes** — `FifoInventoryService::isEnabled()` = có bảng | No | No | Tạo layers từ stock; checkout allocate | **5 (core với code hiện tại)** |
| `2026_11_27_210000` FIFO hardening | No | No | **Yes** (schema parity staging) | No | No | Cột bổ sung FIFO | **6 (core)** |

**Không bắt buộc** gom VNPay + AI idle vào cùng cutover submission; khuyến nghị **một lần migrate** nếu binary deploy đã chứa enum VNPay / idle UI.

**Đặc biệt (đã đọc migration):**

- `180000`: `ProductSubmissionBackfillService::run(..., enforceProtectedDatabase: false)` trong `up()`.
- `100000`: backfill `sale_price_status` + optional history rows; **không** đổi `list_price`.
- `160000`: `if (hasColumn sale_price) return` → prod skip.
- FIFO `200000`: backfill `legacy_opening` layers; `CheckoutService` bật FIFO khi bảng tồn tại.

---

## 8. Proposed migration sequence

### Bundle A — **Minimum for submission + Policy B + checkout code**

Theo timestamp Laravel (chỉ các migration **chưa** trên prod):

1. `2026_11_27_100000_add_sale_price_approval_and_import_snapshots`
2. `2026_11_28_140000_create_product_variant_cost_price_history`
3. `2026_11_28_160000_add_sale_price_to_product_variants` (expected no-op)
4. `2026_11_28_180000_add_product_submission_workflow`
5. `2026_11_27_200000_add_fifo_inventory_cost_layers`
6. `2026_11_27_210000_fifo_hardening_phase_5_1`

### Bundle B — **Optional same maintenance window**

7. `2026_11_26_120000_add_vnpay_to_payments_method_enum`
8. `2026_11_26_200000_add_idle_fields_to_ai_conversations`

**Expected sau Bundle A (prod data hiện tại):**

- 13 products `submission_status = published` (0 draft)
- 7 `sale_price_status = approved`, 6 `pending_approval`
- FIFO layers ≈ variants có stock > 0 (đo sau migrate)
- Gate **OFF** → storefront giữ hành vi cũ cho đến bật env

---

## 9. Final deployment checklist (12.1F) — **plan only**

### Pre-cutover

- [ ] `mysqldump` production → file riêng + **SHA-256**
- [ ] Restore vào DB rehearsal; đối chiếu products=13, orders=29
- [ ] `SELECT DATABASE()` = `webshop` trên host cutover
- [ ] Deploy artifact chứa Policy B + submission admin
- [ ] Disk space + maintenance window
- [ ] `WEBSHOP_MIGRATIONS_UNLOCK` quy trình (không ghi `.env` vĩnh viễn nếu không cần)
- [ ] Rollback artifact + backup path documented

### Migration

- [ ] Chạy Bundle A (và B nếu chọn)
- [ ] Sau `100000`: đếm approved/pending = 7/6
- [ ] Sau `180000`: đếm published = 13; **0** rows bắt buộc trong `product_submission_history` từ backfill
- [ ] Sau FIFO: layer sanity vs variant stock
- [ ] Dừng nếu migrate error / FK fail / count lệch

### Verification (gate OFF rồi ON)

- [ ] Listing count hợp lý (loại SP 2,5,6,7 nếu stock 0)
- [ ] PDP giá = Unified; SP pending_approval vẫn giá cũ
- [ ] Cart refresh price server-side
- [ ] Checkout 1 đơn test (staging hoặc prod off-hours)
- [ ] Admin: Mod không duyệt giá; Admin duyệt được
- [ ] `publishBlockers` trên SP mới với cost 0 → chặn

### Gate activation

- [ ] Chỉ sau smoke **gate OFF**
- [ ] `PRODUCT_SUBMISSION_GATE_ENABLED=1` + config cache clear
- [ ] Re-test listing / PDP / cart
- [ ] Dừng nếu listing rỗng bất thường hoặc giá sai

### Rollback strategy (không mất đơn mới)

| Tình huống | Hành động |
|-----------|-----------|
| Gate ON gây lỗi listing/cart | Tắt gate env → redeploy không đổi DB |
| Schema OK, code lỗi | Rollback **code**; DB giữ nguyên |
| Migrate fail giữa chừng | Không patch tay; restore **backup pre-migrate** vào DB mới hoặc rollback có review; **đơn phát sinh sau cutover không restore đè** |
| FIFO / checkout fail | Tắt traffic checkout; restore hoặc hotfix có phê duyệt |

Tách: **code rollback** ≠ **schema restore** ≠ **gate toggle**.

---

## 10. Rollback strategy (tóm tắt)

- **Điều kiện:** sai giá snapshot, allocate FIFO hàng loạt, checkout 5xx.
- **Ưu tiên 1:** Gate OFF (nhanh).
- **Ưu tiên 2:** Revert application binary.
- **Ưu tiên 3:** DB restore từ backup — chỉ khi không sửa được forward; merge đơn mới thủ công nếu cần.
- **Không** `migrate:fresh` / wipe production.

---

## 11. Remaining warnings

| WARN | Ghi chú |
|------|---------|
| 6 SP `pending_approval` sau `100000` | OK với Policy B; admin UI có thể batch duyệt tùy chọn |
| SP 2,5,6,7 cost = 0 | Legacy published OK; admin publish **mới** vẫn chặn; nhập kho cần cost thật |
| SP 2,5,6,7 stock = 0 | Không listing; không tạo stock trong audit |
| FIFO auto-enable sau `200000` | Bắt buộc layer backfill đúng trước checkout prod |
| Migration `180000` backfill trong migrate | Backup + unlock bắt buộc |
| Production backup | **NOT RUN** trong 12.1 |
| Staging orders 1309/1315 | Giữ nguyên (Phase 12) |

**BLOCKED:** không có hạng mục chặn Phase 13 **planning**.

---

## 12. Evidence classification

| Nội dung | Nguồn |
|----------|--------|
| 13-product matrix, cost variants | **Đã kiểm chứng** — `phase12_1_audit.json` trên `webshop` |
| Policy B behavior | **Đã kiểm chứng** — PHPUnit + đọc code |
| Cutover runtime prod | **Chưa kiểm chứng** |
| FIFO prod post-migrate | **Suy luận từ code** + staging 11D |
| VNPay/AI idle cần thiết? | **Quyết định deploy** — optional cho submission |

---

## 13. Kết thúc

Phase 12.1 hoàn thành: quyết định nghiệp vụ **đồng bộ** với code và read-only prod. Bước tiếp theo do người dùng mở **Phase 13** (kế hoạch thực thi cutover) — **không** tự động bắt đầu.

**Không** migrate / backfill / gate / deploy / commit / push trên production trong phase này.
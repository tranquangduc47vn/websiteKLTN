# Phase 12 — Production Readiness Audit (Product Submission & Policy B)

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-28  
**Phạm vi:** READ-ONLY audit (production) + đối chiếu code/staging (11A–11D)  
**Production DB:** `webshop` — **chỉ SELECT / SHOW**  
**Không** migrate, backfill, gate, deploy, commit, push.

---

## Final verdict

# **READY WITH WARNINGS**

Đủ điều kiện **lập kế hoạch cutover** và review có quyền phê duyệt. **Chưa** tự động cutover production.

| Lý do PASS | Cảnh báo chính |
|------------|----------------|
| Policy B đã code + staging E2E (11C/11D) | Production thiếu **8/11** migration workflow |
| Backfill simulation trên 13 SP (read-only) | `180000` backfill **published** mọi SP active có giá > 0 (khác mapping “chỉ đơn hàng → published”) |
| Migration safety guard + restore rehearsal (11D) | **6** SP → `pending_approval` sau `100000` — cần Policy B hoặc batch duyệt giá |
| Permission routing khớp spec | SP **2,5,6,7**: variant **cost = 0** → blocker publish admin; **2** toàn stock 0 → không listing |
| 147 regression SQLite (11D) | Migration `180000` **gọi backfill trong `up()`** khi prod migrate (cần unlock + backup) |

---

## 1. Executive summary

Phase 12 xác nhận production `webshop` vẫn ở schema V2 cơ bản (**35 bảng**, **3 migration**), trong khi repo có **11 migration** bổ sung submission, sale-price approval, FIFO, cost history, v.v. Code trên nhánh hiện tại đã implement **Policy B** (bán bằng giá hiệu lực khi có `pending_approval`). Staging (11C) đã migrate đầy đủ, E2E và restore backup (11D).

Cutover production đòi hỏi: **deploy code Policy B** → backup + `WEBSHOP_MIGRATIONS_UNLOCK` → migrate tuần tự → xác minh counts → **không bật gate** cho đến smoke test → batch duyệt giá (6 SP) nếu muốn trạng thái admin “sạch”.

---

## 2. Production database identity (evidence)

**Script:** `storage/phase12/production_readiness_audit.php`  
**Intent:** read-only

| Thuộc tính | Giá trị |
|------------|---------|
| `SELECT DATABASE()` | **`webshop`** |
| `@@hostname` | `DucTran` |
| `@@port` | `3306` |
| Connection (Laravel) | `mysql` |
| Bảng (BASE) | **35** |
| Migration đã chạy | **3** |
| Products / variants | **13** / **86** |
| Orders / items / payments | **29** / **36** / **29** |
| Stock movements | **110** |
| FIFO tables | **không** |
| Submission columns | **không** (`submission_status`, `sale_price_status`, …) |
| `product_variants.sale_price` | **có** (baseline V2 — migration `160000` noop) |

**Migrations trên production:**

1. `2026_10_21_210000_establish_v2_schema_baseline`
2. `2026_11_26_140000_create_ai_model_manager_tables`
3. `2026_11_28_120000_create_ai_usage_logs_table`

**Thiếu so với repo (8):** xem mục 3.

---

## 3. Migration matrix

| Migration | Phụ thuộc | Tác động chính | Backfill trong `up()` | Risk |
|-----------|-----------|----------------|----------------------|------|
| `2026_11_26_120000_add_vnpay_to_payments_method_enum` | `payments` | ALTER enum | Không | Thấp |
| `2026_11_26_200000_add_idle_fields_to_ai_conversations` | AI tables | Cột idle | Không | Thấp |
| `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` | `products`, `stock_receipt_items` | Cột giá + bảng `product_sale_price_history`; backfill **7 approved / 6 pending_approval** (prod sim) | **Có** (`backfillProductSalePriceStatuses`) | **Cao** (trạng thái giá) |
| `2026_11_28_140000_create_product_variant_cost_price_history` | variants | Bảng mới | Không | Thấp |
| `2026_11_28_160000_add_sale_price_to_product_variants` | variants | `sale_price` | Không (prod đã có cột → **skip**) | Thấp |
| `2026_11_28_180000_add_product_submission_workflow` | `products` | Cột submission + `product_submission_history`; **gọi `ProductSubmissionBackfillService` trong migrate** | **Có** (published/draft) | **Cao** |
| `2026_11_27_200000_add_fifo_inventory_cost_layers` | variants, orders | Bảng FIFO + `order_items.cost_method`; backfill legacy layers | **Có** (layers từ stock) | **Cao** (checkout) |
| `2026_11_27_210000_fifo_hardening_phase_5_1` | FIFO tables | Cột bổ sung | Không | Thấp |

**Migration safety (đã kiểm chứng từ code, chưa chạy trên prod):**

- `MigrationSafetyGuard` chặn migrate nguy hiểm trên `webshop` trừ khi `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified` (và quy trình CLI).
- `ProductSubmissionBackfillService` **chặn CLI backfill** trên `webshop`, nhưng migration `180000` gọi `run(..., enforceProtectedDatabase: false)` → backfill **sẽ chạy trong migrate**.

**Rollback thực tế:** `down()` của từng migration có; dữ liệu backfill/history **không** tự hoàn tác — rollback production = **restore backup**, không rely `migrate:rollback` cho workflow.

---

## 4. Legacy product impact (13 products, read-only simulation)

Quy tắc **thực tế trong code** (`ProductSubmissionBackfillService::resolveLegacyStatus`):

1. Có `order_items` hoặc `sold_count > 0` → **`published`**
2. Else nếu `active` và `(list_price - discount) > 0` → **`published`**
3. Else → **`draft`**

**Khác spec Phase 12 (“còn lại → draft”):** mọi SP **active + giá > 0** đều **`published`** (13/13 trên prod).

**Sale price backfill (`100000` logic, simulation):**

- **7 approved** (có đơn / sold): ids **4, 8, 9, 10, 11, 12, 13**
- **6 pending_approval** (giá > 0, không đủ điều kiện approved): **1, 2, 3, 5, 6, 7**

**Policy B (code hiện tại, sau migrate + deploy):** `sellable_if_gate_on_policy_b` = **true** cho cả 13 nếu `published` + `final_price > 0` + (`approved` hoặc `pending_approval`).

**Lưu ý listing:** `ProductSubmissionGate::listingQuery()` = `active` + **`inStock()`** + `sellable()`. SP **2** — mọi variant **stock = 0** → **không** lên listing dù published.

### Bảng tóm tắt 13 sản phẩm

| ID | Final price | OI lines | sold | Var cost OK | Sim submission | Sim sale_price | Policy B sellable* | Ghi chú |
|----|-------------|----------|------|-------------|----------------|----------------|-------------------|---------|
| 1 | 355k | 0 | 0 | 9/9 | published | pending_approval | yes | |
| 2 | 295k | 0 | 0 | **0/12** | published | pending_approval | yes | **Out of stock listing** |
| 3 | 595k | 0 | 0 | 6/6 | published | pending_approval | yes | |
| 4 | 655k | 4 | 3 | 3/3 | published | approved | yes | |
| 5 | 875k | 0 | 0 | **0/6** | published | pending_approval | yes | Thiếu cost variant |
| 6 | 985k | 0 | 0 | **0/6** | published | pending_approval | yes | Thiếu cost variant |
| 7 | 655k | 0 | 0 | **0/6** | published | pending_approval | yes | Thiếu cost variant |
| 8 | 585k | 10 | 8 | 6/6 | published | approved | yes | |
| 9 | 2 285k | 2 | 0 | 2/2 | published | approved | yes | |
| 10 | 1 385k | 1 | 0 | 2/2 | published | approved | yes | |
| 11 | **765k** (disc 360k) | 9 | 2 | 12/12 | published | approved | yes | |
| 12 | 449k | 3 | 2 | 8/8 | published | approved | yes | |
| 13 | **300k** (disc 75k) | 7 | 19 | 8/8 | published | approved | yes | Variant **346** `sale_price=385k` |

\*Giả định: code Policy B deployed, gate bật, submission = published.

**Nếu deploy code cũ (chỉ `approved` mới sellable, không Policy B):** **6** SP (ids 1–3, 5–7) có `hidden_if_gate_pending_only_not_policy_b=true` sau migrate `100000` — **sẽ biến mất khỏi storefront** khi bật gate. Cutover **bắt buộc** kèm Policy B (đã có trên nhánh hiện tại).

**Tên đầy đủ 13 SP:** xem `storage/phase12/production_audit_utf8.json` (`legacy_products[].name`, UTF-8).

**Variant override (prod):** chỉ SP **13** có `sale_price > 0` trên variant **346** (385k); còn lại `0.00` → kế thừa giá SP (Unified matrix — đã test 11C).

---

## 5. Policy B audit (code, không sửa)

| Thành phần | Hành vi |
|------------|---------|
| `hasEffectiveStorefrontSalePrice()` | `approved` hoặc `pending_approval` + `finalPrice() > 0` |
| `isSellable()` / `scopeSellable()` | Policy B |
| `hasValidApprovedSalePrice()` | Chỉ **approved** — dùng publish admin |
| `UnifiedProductPricingService` | `list_price` / variant; **không** `pending_*` |
| `ProductSubmissionGate` | Gate ON → chỉ `submission_status = published` + `sellable()` |
| `CartSessionService` | `isSellable()` + quote server |
| `CheckoutService` | Giá từ DB; snapshot `order_items.unit_price` |
| PDP `ProductController` | `isSellable()` redirect nếu không bán |

| Scenario | Kết quả (code) |
|----------|----------------|
| Pending 450k / list 450k | Bán **450k** |
| Sau approve | Bán giá mới |
| Draft / pending content / rejected | Gate + storefrontVisible → **không** list / không bán |
| Chỉ approved mới publish admin | `publishBlockers` vẫn strict |
| Discount | Một lần trên `list - discount` |
| Checkout client tamper | `CheckoutRequest` không nhận price/total |

**Staging evidence (11C):** HTTP login 302 → giỏ; cart **450k**; concurrency **450k vs 500k** với CONNECTION_ID.

---

## 6. Permission & security (code review)

| Permission | Admin | Mod |
|------------|-------|-----|
| `product.submit` | ✓ | ✓ |
| `product.review` | ✓ | ✗ |
| `product.price` / `publish` / `catalog_write` | ✓ | ✗ |

- Routes: `admin.permission` middleware trên nhóm submission/pricing/review (`routes/web.php`).
- `SubmissionProductRequest` / `PricingSubmissionProductRequest`: **strip** `submission_status`, `sale_price_status` khỏi mass input.
- `RejectSubmissionRequest`: **`rejection_reason` required** (3–2000 chars).
- CSRF: middleware `web` (không đổi trong phase này).

**HTTP test production:** **NOT RUN** (theo chỉ thị an toàn).

---

## 7. Staging rehearsal integrity (read-only)

**Orders chênh 29→31:** **`1309`**, **`1315`** (không sửa).

| ID | Nguồn | Tổng | Items | Payments | Stock mv | FIFO alloc |
|----|--------|------|-------|----------|----------|------------|
| 1309 | Phase 11C `policy_b_e2e` (lỗi cleanup sớm) | 450k | **0** | **0** | 1× out, variant_id null | 0 |
| 1315 | Phase 11C HTTP checkout | 450k | **0** | **0** | 1× out, variant_id null | 0 |

**Phân loại:** test fixture orphan headers; **NEEDS INVESTIGATION** (movement không khớp item — chỉ staging).

**FIFO staging (11D):** 51 layers, không mismatch; **không** ảnh hưởng production.

---

## 8. Backup / restore (tham chiếu 11D)

| Backup | SHA-256 (đầy đủ) |
|--------|-------------------|
| Pre-migrate staging `…143334.sql` | `012c3ff3ebddfdf080d6287e4504dba87962741773984ccc8853ce0a4e07f4e3` |
| Post-E2E staging `…143803.sql` | `ca1ad5a4b153f73dc197d1a1d702328b78f1d7b3ff805707d50c63585bf4699d` |

Restore vào `webshop_11d_restore_verify` / `webshop_11d_restore_post_e2e`: **PASS** (11D).  
**Production backup:** **NOT RUN** trong Phase 12 (bắt buộc trước cutover thực).

---

## 9. Regression

**Đã kiểm chứng (11D, SQLite `:memory:`):** **147 tests, 806 assertions — PASS**.

Không chạy lại PHPUnit trong Phase 12 (trùng 11D; không thay code).

---

## 10. Cutover plan (chỉ kế hoạch — không thực hiện)

### A. Pre-deployment

1. Tag release artifact (code đã có Policy B).
2. `mysqldump --single-transaction` production → file riêng + SHA-256.
3. Restore rehearsal vào DB tên mới; đối chiếu counts (products 13, orders 29).
4. Disk space + maintenance window.
5. `php artisan webshop:migration-status` trên prod (read-only).
6. Chuẩn bị `WEBSHOP_MIGRATIONS_UNLOCK=baseline-verified` **chỉ trên shell cutover**, không ghi `.env` permanent.

### B. Migration order (theo timestamp Laravel, chỉ **8** bước còn thiếu trên prod)

1. `2026_11_26_120000_add_vnpay_to_payments_method_enum`  
2. `2026_11_26_200000_add_idle_fields_to_ai_conversations`  
3. `2026_11_27_100000_add_sale_price_approval_and_import_snapshots`  
4. `2026_11_27_200000_add_fifo_inventory_cost_layers`  
5. `2026_11_27_210000_fifo_hardening_phase_5_1`  
6. `2026_11_28_140000_create_product_variant_cost_price_history`  
7. `2026_11_28_160000_add_sale_price_to_product_variants` (noop nếu cột `sale_price` đã có)  
8. `2026_11_28_180000_add_product_submission_workflow`  

(Đã có trên prod: `210000` baseline, `140000` AI manager, `120000` AI usage logs.)

Sau mỗi bước: `SHOW COLUMNS`, counts history/FIFO, smoke `webshop:migration-status`.

**Dừng nếu:** migrate fail, FK error, counts lệch > 0 mong đợi.

### C. Backfill verification (production)

- `100000`: 7 approved + 6 pending (simulation khớp).
- `180000`: expect **13 published**, 0 draft (với data hiện tại).
- FIFO: layers ≈ số variant có stock > 0 (86 variants scan).

Dry-run CLI backfill submission: **blocked trên webshop** by design — chỉ verify qua migrate hoặc staging.

### D. Gate activation

1. Deploy code  
2. Backup  
3. Migrate all  
4. Verify storefront **gate OFF** (hành vi cũ)  
5. Smoke: listing, PDP, cart, checkout, 1 đơn test  
6. **Sau đó** `PRODUCT_SUBMISSION_GATE_ENABLED=1` trên prod (chỉ khi user phê duyệt)  
7. Re-smoke published-only listing

**Không bật gate trong Phase 12.**

### E. Rollback

- **Điều kiện:** checkout fail, giá sai snapshot, FIFO allocate fail hàng loạt.
- **Hành động:** tắt gate → restore backup pre-migrate → redeploy binary cũ.
- **Không** xóa đơn phát sinh sau cutover bằng rollback DB (giữ đơn + sửa thủ công nếu cần).

### F. Post-cutover monitoring

- Listing count vs expected (~10–12 SP có stock; loại SP 2).
- PDP giá = Unified quote.
- Cart/checkout snapshot = giá hiệu lực.
- `product_sale_price_history` / `product_submission_history` events.
- `inventory_cost_layers` / order allocations.
- Laravel `storage/logs` errors checkout.
- AI chat / payments VNPay (regression smoke).

---

## 11. Criteria scorecard

| Tiêu chí | Đánh giá |
|----------|----------|
| Schema compatibility | **WARN** — prod thiếu 8 migration |
| Migration safety | **WARN** — unlock + backup bắt buộc |
| Legacy mapping | **WARN** — published rộng hơn spec tài liệu |
| Policy B | **PASS** (code + staging) |
| Permission/security | **PASS** (code review) |
| Checkout/FIFO | **PASS** staging; prod **chưa** có FIFO |
| Backup/restore | **PASS** staging rehearsal |
| Rollback | **PASS** (kế hoạch) |
| Monitoring | **PASS** (checklist) |

---

## 12. BLOCKED / NOT RUN / cần quyết định user

| Mục | Trạng thái |
|-----|------------|
| Production migrate/backfill | **NOT RUN** |
| Production backup Phase 12 | **NOT RUN** |
| HTTP test production | **NOT RUN** |
| Bật gate production | **NOT RUN** |
| Sửa orphan orders staging 1309/1315 | **FORBIDDEN** Phase 12 |
| Chấp nhận backfill **13 published** vs thu hẹp rule? | **Cần quyết định user** |
| Batch admin duyệt 6 giá `pending_approval` sau migrate? | **Khuyến nghị** (không bắt buộc nếu Policy B + gate) |

---

## 13. Artifacts

| File | Mục đích |
|------|----------|
| `storage/phase12/production_readiness_audit.php` | Prod read-only audit |
| `storage/phase12/staging_rehearsal_audit.php` | Orders 1309/1315 |
| `storage/phase12/production_audit.json` | Full JSON evidence |

**Báo cáo tham chiếu:** Phase 11A–11D trong `docs/reports/`.

---

**Kết thúc Phase 12 — chờ review. Không Phase 13 tự động. Không thao tác production.**
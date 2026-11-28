# Phase 10B — Final Warning Closure

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** Phase 9, [`WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_10A_REPORT.md`](WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_10A_REPORT.md)  
**Ngày:** 2026-11-28  
**Staging:** `webshop_submission_staging` | **Production:** `webshop` (read-only)  
**Không** sửa production `.env`, **không** commit/deploy, **không** migration production.

---

## Verdict tổng thể

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Giá pending sau publish: `list_price` hiệu lực giữ, Unified **450k** (không 500k); cart **NOT_SELLABLE**; orders giữ nguyên | Sau đổi giá chờ duyệt, `isSellable()` = **false** → SP không bán được tới khi duyệt lại (đúng test SQLite, có thể ẩn SP published khỏi storefront) |
| Listing HTTP staging (front controller, DB staging): gate ON chỉ **625**; gate OFF legacy hiện draft/pending/rejected trong ID listing | `artisan serve` không dùng làm bằng chứng chính (10A); dùng `section_bc_http.php` + `putenv` |
| Cart HTTP đăng nhập: gate ON từ chối draft/pending/rejected (302 `/`) | Gate OFF vẫn redirect cart; chưa parse body giỏ để phân biệt từng dòng |
| 38 bảng: 3 bảng workflow rõ nguồn migration | — |

**Không có thay đổi** file production application code trong Phase 10B.

---

## A — Giá chưa duyệt sau publish (race publish → propose)

**Script:** `laravel/storage/phase10b/section_a_pending_price.php`  
**DB:** `SELECT DATABASE()` = `webshop_submission_staging`  
**Fixture:** `PH10B PriceRace` (id **627**), cleanup sau chạy.

| # | Kiểm tra | Kết quả |
|---|----------|---------|
| 1 | `sale_price_status` | **`pending_approval`** |
| 2 | Giá hiệu lực | **`list_price` = 450.000**; **`pending_list_price` = 500.000** |
| 3 | Giá pending không dùng bán | **`UnifiedProductPricingService` final = 450.000**; `pending_not_used_in_quote` = true |
| 4 | `submission_status` | **`published`** |
| 5 | `isSellable()` | **false** (status pending approval) |
| 6 | Cart (session service) | **`not_sellable`** — không thêm giỏ |
| 7 | Product detail HTTP (gate ON) | **302** (không sellable) |
| 8 | Body không lộ 500k | `detail_shows_pending_price` = false |
| 9 | `orders` / `order_items` | **29 / 36** trước = sau |
| 10 | `product_sale_price_history` proposed | **1** (không trùng) |

**Kết luận A:** Giá bán tính toán vẫn theo **`list_price` đã duyệt**; giá đề xuất **không** vào Unified/cart. Trạng thái pending làm **chặn bán** (cart/checkout) cho tới khi duyệt lại — khớp `ProductSubmissionPhase5Test` / `ProductSellableGateTest`.

---

## B — Storefront listing HTTP (staging)

**Process:** `section_bc_http.php` — bootstrap Laravel, `DB_DATABASE=webshop_submission_staging`, `config product_submission.gate_enabled`, dispatch HTTP tới `/` và `/ban-chay` (tương đương staging app, không đổi `.env` production).

**Fixtures:** `PH10B Gate *` (ids **621–625**), `sold_count=1` để vào block bán chạy khi gate OFF.

### Gate OFF (`config_gate: false`)

| Fixture | ID trong HTML listing (`-p{id}`) | Tên trong body home/bán-chay |
|---------|-----------------------------------|------------------------------|
| Draft | **621** — có | Không |
| Pending | **622** — có | Không |
| Rejected | **623** — có | Không |
| Approved only | 624 — không | Không |
| Published | 625 — không* | Không |

\*625 có thể không nằm slice bán chạy trên trang chủ; không leak tên.

→ **Hành vi cũ:** cổng submission tắt, listing theo sellable/stock (draft có giá approved vẫn có thể lên listing).

### Gate ON (`config_gate: true`)

| Fixture | Trong listing IDs |
|---------|-------------------|
| Draft / Pending / Rejected / Approved | **Không** |
| **Published 625** | **Có** |

→ Chỉ SP **published** + đủ sellable trong listing.

---

## C — Cart & checkout HTTP (đã đăng nhập)

**User staging:** `ph10b-staging@test.local` (tạo bằng `setup.php ensure_customer`, đã cleanup user khi `cleanup`).

| Bước | Gate | Method / path | Kết quả |
|------|------|---------------|---------|
| Login | — | POST `/dang-nhap` | **302** → `/gio-hang` |
| Add published | ON | POST `/gio-hang/add/625` | **302** → cart |
| Add draft | ON | POST `/gio-hang/add/621` | **302** → **`/`** |
| Add pending | ON | POST `/gio-hang/add/622` | **302** → **`/`** |
| Add rejected | ON | POST `/gio-hang/add/623` | **302** → **`/`** |
| Checkout POST (form giả) | ON | POST `/thanh-toan` | **302**; **orders 29→29** |

**Gate OFF:** add draft/pending/rejected đều **302** → `/gio-hang` (cần kiểm tra nội dung giỏ trong bước sau nếu cần sign-off chi tiết).

**NOT RUN:** checkout POST với cart hỗn hợp (published + draft) qua HTTP đầy đủ; sanitize khi SP chuyển trạng thái sau khi đã trong giỏ.

---

## D — Đối chiếu 38 bảng staging

**Mốc 35 bảng (Phase 7 clone):** schema V2 clone từ `webshop`, **chưa** có bảng workflow submission/pricing.

**Hiện tại:** **38 bảng** (sau cleanup PH10B).

| Bảng thêm (+3) | Migration |
|----------------|-----------|
| `product_variant_cost_price_history` | `2026_11_28_140000_create_product_variant_cost_price_history` |
| `product_submission_history` | `2026_11_28_180000_add_product_submission_workflow` |
| `product_sale_price_history` | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots` |

**Workflow submission/pricing:** `product_submission_history`, `product_sale_price_history`, `product_variant_cost_price_history` + cột trên `products` / `product_variants.sale_price` / `stock_receipt_items` (migration 100000).

**Migration history (7):** baseline → AI (2) → 140000 → 180000 → 100000 → 160000 — nhất quán với Phase 9.

**Đối chiếu dữ liệu nghiệp vụ (sau cleanup fixture):**

| Chỉ số | Giá trị (khớp Phase 9) |
|--------|------------------------|
| products | **13** |
| variants | **86** |
| orders / order_items | **29** / **36** |
| payments | **29** |
| stock_movements | **110** |
| Σ list_price | **10.619.000** |

**Danh sách 38 bảng:** xem output `storage/phase10b/table_inventory.php` (admins … vouchers).

**Production `webshop`:** **13** products; **0** cột `submission_status` / `sale_price_status`.

---

## E — Regression

Shell: **đã xóa `DB_*`** trước PHPUnit; `phpunit.xml` → SQLite `:memory:`.

| Kết quả |
|---------|
| **172 PASS** (890 assertions) — gồm `ProductSellableGateTest`, Phase 2–5, cart/order/FIFO/sale-price |

**SKIP/BLOCKED:** không.

---

## Fixture cleanup

`php storage/phase10b/setup.php cleanup` → xóa **6** SP `PH10B%` + user test; staging counts về mốc clone.

---

## Production code đã sửa

**Không.**

---

## Artifacts (local, không commit)

`laravel/storage/phase10b/` — `setup.php`, `section_a_pending_price.php`, `section_bc_http.php`, `table_inventory.php`.

---

## Điều kiện dừng

- Không migrate/backfill/gate production.
- Không commit/push/deploy.
- Chờ review → lập **production migration plan**.
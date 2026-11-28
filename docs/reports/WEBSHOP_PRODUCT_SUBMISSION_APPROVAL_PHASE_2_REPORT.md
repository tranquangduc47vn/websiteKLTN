# Phase 2 — Database schema & backfill chuẩn bị submission workflow

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** `docs/reports/WEBSHOP_PRODUCT_SUBMISSION_APPROVAL_PHASE_1_AUDIT_REPORT.md`  
**Ngày:** 2026-11-28  
**Phạm vi:** Migration + model/support + command backfill + test (SQLite in-memory). **Không** chạy migrate/backfill trên `webshop`.

---

## Verdict

**PASS WITH WARNINGS**

| | |
|---|---|
| **Đạt** | Schema submission tách khỏi `sale_price_status`; backfill idempotent; không ghi lịch sử giả; cổng submission **tắt** mặc định; `isSellable()` **không đổi**; 10/10 test Phase 2 pass. |
| **Cảnh báo** | Production `webshop` vẫn thiếu cả `sale_price_status` lẫn `submission_*` (chưa chạy migration); nhiều migration khác trong repo cũng chưa lên production; triển khai production cần checklist riêng và **không** bật `PRODUCT_SUBMISSION_GATE_ENABLED` cho đến Phase 3+. |

---

## 1. Schema đề xuất (đã mã hóa)

### 1.1 `products` — cột mới (workflow nội dung)

| Cột | Kiểu | Ghi chú |
|-----|------|---------|
| `submission_status` | `varchar(32)` nullable, indexed | `draft` \| `pending` \| `rejected` \| `approved` \| `published` |
| `created_by` | `bigint unsigned` nullable → `admins.id` | Nhân viên tạo (admins) |
| `submitted_by` | nullable FK admins | Người gửi duyệt |
| `submitted_at` | datetime nullable | |
| `reviewed_by` | nullable FK admins | Admin duyệt/từ chối nội dung |
| `reviewed_at` | datetime nullable | |
| `rejection_reason` | text nullable | Lý do từ chối (hiển thị submitter) |
| `published_at` | datetime nullable | Chỉ set khi publish thật (Phase 3); **backfill không ghi** |

**Không dùng `submission_status=inactive`:** “Ngừng kinh doanh” giữ `products.status = inactive` (enum hiện có).

### 1.2 `product_submission_history` (append-only)

| Cột | Ghi chú |
|-----|---------|
| `id` | PK |
| `product_id` | FK → products, cascade delete |
| `event_type` | `draft_saved`, `submitted`, `resubmitted`, `approved`, `rejected`, `published` |
| `status_from`, `status_to` | nullable — giữ lịch sử khi gửi duyệt lại |
| `admin_id` | nullable FK admins |
| `note` | text nullable |
| `created_at` | datetime |

**Backfill:** **không** INSERT vào bảng này.

### 1.3 Tái sử dụng (đã có trong repo, chưa chạy trên `webshop`)

| Thành phần | Migration | Ghi chú |
|------------|-----------|---------|
| Duyệt **giá bán** | `2026_11_27_100000_add_sale_price_approval_and_import_snapshots.php` | `sale_price_status`, `pending_*`, `product_sale_price_history` |
| Giá riêng biến thể | `2026_11_28_160000_add_sale_price_to_product_variants.php` | Cột `sale_price` **đã có** trên production |
| Lịch sử **giá vốn** | `2026_11_28_140000_create_product_variant_cost_price_history.php` | Đúng spec: `old/new_cost_price`, `changed_by`, `created_at`, append-only |

**Không trùng tên:** migration Phase 2 mới `2026_11_28_180000_add_product_submission_workflow.php` (chỉ submission).

---

## 2. Migration đã tạo

| File | Hành vi |
|------|---------|
| `database/migrations/2026_11_28_180000_add_product_submission_workflow.php` | Thêm cột + bảng history; gọi `ProductSubmissionBackfillService::run(enforceProtectedDatabase: false)` một lần trong `up()` |
| | `down()` drop FK/index/cột + bảng history |

**Support / model:**

- `app/Support/Catalog/ProductSubmissionStatus.php`
- `app/Support/Catalog/ProductSubmissionGate.php` (cổng, **chưa** gắn storefront)
- `app/Models/ProductSubmissionHistory.php`
- `app/Models/Product.php` — fillable/casts/quan hệ `submissionHistories()`
- `config/product_submission.php` — `gate_enabled` default **false**

**Command:** `php artisan products:backfill-submission-status {--dry-run}`  
— Chặn DB trong `PROTECTED_DATABASES` (gồm `webshop`).

---

## 3. Backfill strategy

**Service:** `App\Services\Catalog\ProductSubmissionBackfillService`

| Quy tắc | `submission_status` |
|---------|---------------------|
| `sold_count > 0` hoặc có `order_items` | `published` |
| `status=active` và `(list_price - discount_amount) > 0` | `published` |
| Còn lại | `draft` |

**Không:** `pending`, `rejected`, sửa giá, sửa `cost_price`, stock, `published_at`, không insert `product_submission_history`.

**Idempotent:** lần 2 chỉ `skipped` (đã đúng status).

**Dry-run:** `--dry-run` trên command.

---

## 4. Mapping dữ liệu cũ (production 13 SP)

Đọc read-only Phase 1: 13 SP `active`; cổng bán legacy = giá > 0 (+ tồn trên listing).

Sau khi migrate + backfill (khi được phê duyệt chạy trên staging/production):

- SP đang có giá bán hiển thị → **`published`** → khi Phase 3 bật gate vẫn hiện (nếu bật cùng lúc với backfill).
- SP `active` giá 0 (vd. quick product) → **`draft`** — vẫn không sellable (giá 0).
- SP từng có đơn → **`published`** dù `inactive` hoặc giá 0.

**Ngoại lệ:** SP `inactive`, không đơn, giá 0 → `draft` (không bao giờ đưa về `pending`).

---

## 5. Kết quả test

```text
php artisan test --filter ProductSubmissionPhase2Test
Tests: 10 passed
```

| Test | Ý nghĩa |
|------|---------|
| `migration creates submission schema` | Cột + bảng history |
| `backfill published for legacy sellable without history` | `published`, history count 0, `isSellable()` true |
| `backfill draft for zero price active` | |
| `backfill published when has order items` | |
| `backfill second run is idempotent` | `updated = 0` |
| `backfill dry run does not update` | |
| `submission gate off` … | `isSellable()` không đổi khi `draft` |
| `submission gate on blocks non published` | Hành vi tương lai (config bật) |
| `migration rollback drops submission schema` | |
| `variant cost history migration still append only` | Migration `140000` vẫn hợp lệ |

**Môi trường test:** PHPUnit `DB_CONNECTION=sqlite` `:memory:` (theo `phpunit.xml`) — **không** ghi `webshop`.

---

## 6. Tương thích storefront

| Điểm | Phase 2 |
|------|---------|
| `Product::isSellable()` / `scopeSellable()` | **Không sửa** — không đọc `submission_status` |
| `PRODUCT_SUBMISSION_GATE_ENABLED` | **false** — `ProductSubmissionGate::passes()` luôn true |
| `sale_price_status` cổng | Vẫn theo `Schema::hasColumn`; trên production **không có cột** → nhánh legacy |
| Home / category / search / cart / checkout | Không đổi code Phase 2 |

Gắn `ProductSubmissionGate` vào `isSellable()` / listing → **Phase 3**.

---

## 7. Rủi ro còn tồn tại

1. **Lệch code vs production:** nhiều migration (sale price approval, FIFO, cost history) chưa chạy — cần thứ tự migrate có kế hoạch.
2. **Backfill trong `up()`:** chạy migrate một lần cập nhật toàn bộ SP; production cần backup + dry-run command trên staging trước.
3. **`created_by` NULL** trên toàn bộ SP cũ — Phase 3 phải xử lý ownership (admin sửa SP không có chủ).
4. **Mod vẫn có `product.manage`** và có thể nhập giá (Phase 1) — chưa tách quyền (Phase 4).
5. **Trạng thái `approved` (nội dung)** vs **`published`:** business rule publish sau định giá — chưa implement chuyển trạng thái.

---

## 8. Chưa triển khai (Phase 3+)

- UI submit / duyệt / từ chối / publish admin
- Request validation tách giá theo role
- Gắn cổng submission (+ có thể cổng sale price) lên storefront
- Ghi `product_submission_history` khi submit/duyệt thật
- Migrate + backfill **trên `webshop`** (bị cấm trong Phase 2)
- Chạy migration `2026_11_27_100000` (sale price) trên production — **không bật trong Phase 2** theo chỉ đạo

---

## 9. Checklist triển khai production (cần phê duyệt riêng)

- [ ] Full backup `webshop` (file + logical)
- [ ] Staging: chạy lần lượt migration thiếu (FIFO/sale price/cost history/submission) trên bản sao
- [ ] `php artisan products:backfill-submission-status --dry-run` trên staging; đối chiếu đếm published/draft
- [ ] Smoke storefront: 13 SP listing, chi tiết, cart, checkout — **trước/ sau**
- [ ] **Không** set `PRODUCT_SUBMISSION_GATE_ENABLED=true` cho đến khi Phase 3 hoàn tất UI + QA
- [ ] Kế hoạch riêng cho `sale_price_status` backfill (migration 2026_11_27) — không bật cổng giá trước UAT
- [ ] Rollback plan: `migrate:rollback` bước submission chỉ khi chưa bật gate và chưa có history nghiệp vụ mới

---

## Phụ lục — Audit trước migration (tóm tắt)

| Hạng mục | Kết quả |
|----------|---------|
| `ProductSalePriceService` | Giữ nguyên; không đổi công thức giá |
| `approve-price` / `reject-price` | `Admin\ProductController`, chỉ staff |
| `product_variant_cost_price_history` | Migration `140000` + `VariantCostPriceHistoryService` |
| Permission | `AdminPermission::product.manage` = Admin + Mod |
| Trùng cột | Migration submission kiểm `Schema::hasColumn` / `hasTable` |

---

*Phase 2 kết thúc — không triển khai Phase 3 trong phạm vi này.*
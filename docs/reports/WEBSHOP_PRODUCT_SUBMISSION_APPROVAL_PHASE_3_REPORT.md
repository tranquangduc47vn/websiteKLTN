# Phase 3 — Đề xuất SP (nhân viên), duyệt nội dung (Admin), storefront gate

**Dự án:** `D:\webshop\laravel`  
**Tham chiếu:** Phase 1–2 reports; migration `2026_11_28_180000_add_product_submission_workflow.php`  
**Ngày:** 2026-11-28  
**Phạm vi:** Code + test SQLite; **không** migrate/backfill `webshop`, **không** bật `PRODUCT_SUBMISSION_GATE_ENABLED` production, **không** commit.

---

## Verdict

**PASS WITH WARNINGS**

| Đạt | Cảnh báo |
|-----|----------|
| Workflow submission độc lập `sale_price_status`; UI Mod + hàng đợi Admin; gate tích hợp (flag OFF mặc định); `isSellable()` không đổi | Production **chưa** có cột submission → menu redirect báo DB chưa sẵn sàng; Mod vẫn có `product.manage` + form giá cũ (Phase 4); **chưa** publish sang `published`; pricing Phase 4 |

---

## 1. Permission

| Permission | Ai được | Ghi chú |
|------------|---------|---------|
| `product.submit` | Admin + Mod (`isStaff`) | `AdminPermission::can()` |
| `product.review` | **Chỉ** `ROLE_ADMIN` | Mod **không** vào duyệt |
| `product.manage` | Giữ nguyên (Admin+Mod) | CRUD + giá tại `/admin/products` |

Sidebar: **Đề xuất sản phẩm** (`product.submit`), **Duyệt đề xuất SP** (`product.review`).

---

## 2. Route & Controller

**Prefix:** `/admin/product-submissions*`

| Route name (sau `admin.`) | Middleware | Controller |
|---------------------------|------------|------------|
| `product-submissions.*` | `product.submit` | `ProductSubmissionController` |
| `product-submissions/review/*` | `product.review` | `ProductSubmissionReviewController` |

Hành động: create/update draft, submit, show (owner), review index/show, approve, reject, admin chỉnh nội dung khi `pending`.

---

## 3. UI nhân viên (Mod)

- `resources/views/admin/product-submissions/{index,form,show}.blade.php`
- **Không** trường giá; nút **Lưu nháp** / **Gửi duyệt**
- Hiển thị `rejection_reason` khi `rejected`
- Phong cách `admin-card` / breadcrumb đồng bộ admin hiện tại

---

## 4. UI Admin duyệt

- `review-index.blade.php` — tabs: all + các `ProductSubmissionStatus`
- `review-show.blade.php` — ảnh, mô tả, SKU, lịch sử, duyệt / từ chối (modal lý do bắt buộc)
- Partial `review-edit-form` — sửa nội dung khi `pending`

---

## 5. Workflow & trạng thái

**Service:** `App\Services\Catalog\ProductSubmissionService`

| Hành động | Chuyển trạng thái |
|-----------|-------------------|
| createDraft | `draft` + `created_by` |
| submit / resubmit | `draft`/`rejected` → `pending` |
| approveContent | `pending` → **`approved`** (không `published`) |
| rejectContent | `pending` → `rejected` + `rejection_reason` |

- Transaction + `UPDATE … WHERE submission_status = …` (chống duyệt đồng thời)
- Ghi `product_submission_history` (không backfill giả)
- Giá: `list_price`/`discount` = 0; **không** gọi `ProductSalePriceService`

**Validation:** `SubmissionProductRequest` — strip `price`, `variant[*][cost_price|sale_price]`, `submission_status`, `sale_price_status`.

---

## 6. ProductSubmissionGate

**Config:** `config/product_submission.php` — `PRODUCT_SUBMISSION_GATE_ENABLED` default **false**

| Khi | Hành vi |
|-----|---------|
| `enabled() === false` | `passes()` luôn true; listing không lọc thêm |
| `enabled() === true` | Chỉ `submission_status = published` trên listing; chi tiết + cart kiểm tra `passes()` |

**Tích hợp (không đổi `isSellable` / `scopeSellable`):**

- `ProductSubmissionGate::listingQuery()` — Home, Product listing/search, SEO, AiProductCards
- `ProductController::view()` — redirect nếu không pass
- `CartSessionService::add` + `sanitizeForCheckout`

**Không** đưa `sale_price_status` vào gate.

---

## 7. Kết quả test

```text
ProductSubmissionPhase2Test   10/10 pass
ProductSubmissionPhase3Test  8/8 pass
UnifiedProductPricingCartTest 2/2 pass (smoke)
```

Phase 3 coverage: Mod submit không giá; Mod không review; approve → `approved` not `published`; reject bắt buộc lý do; owner edit; gate OFF/ON; concurrent approve.

**Chưa chạy** full suite Cart/Order/FIFO trên MySQL test DB (không xác minh schema test đầy đủ migration trong session này).

---

## 8. Security (backend)

| # | Kịch bản | Biện pháp |
|---|----------|-----------|
| 1–3 | Giá / sale_price_status trong POST | `prepareForValidation` strip; service không đọc giá |
| 4 | `submission_status=published` | Không nhận từ form; chỉ service chuyển (Phase 4 publish) |
| 5 | Mod gọi duyệt | `product.review` chỉ Admin |
| 6 | Sửa SP người khác | `assertSubmitterCanEdit` + `created_by` |
| 7 | Tự công khai | Không có action publish Phase 3 |
| 8 | Sửa `pending` (submitter) | Chỉ `draft`/`rejected` editable |
| 9 | Resubmit `published` | `submit()` từ chối |
| 10 | Reject không lý do | `RejectSubmissionRequest` required |
| 11 | Hai admin duyệt | Conditional update + test |
| 12 | URL chi tiết SP chưa công khai | Gate ON → redirect; OFF → như cũ (nếu sellable) |

---

## 9. File đã sửa / thêm (chính)

- `app/Services/Catalog/ProductSubmissionService.php`
- `app/Http/Controllers/Admin/ProductSubmissionController.php`
- `app/Http/Controllers/Admin/ProductSubmissionReviewController.php`
- `app/Http/Requests/Admin/SubmissionProductRequest.php`, `RejectSubmissionRequest.php`
- `app/Support/Admin/AdminPermission.php`
- `app/Support/Catalog/ProductSubmissionGate.php`
- `app/Services/CartSessionService.php`
- `app/Http/Controllers/Storefront/{HomeController,ProductController}.php`
- `app/Http/Controllers/Storefront/SeoController.php`
- `app/Support/Storefront/AiProductCards.php`
- `resources/views/admin/product-submissions/**`
- `resources/views/layouts/admin/sidebar.blade.php`
- `routes/web.php`
- `tests/Feature/Catalog/ProductSubmissionPhase3Test.php`
- `app/Services/ProductAdminService.php` (`normalizeListPublic`)

---

## 10. Chưa triển khai (Phase 4+)

- Định giá, duyệt giá, publish (`published`), ẩn giá trên `/admin/products` với Mod
- Chạy migration + backfill trên `webshop`
- Bật `PRODUCT_SUBMISSION_GATE_ENABLED` trên production (sau backfill `published` cho SP cũ)
- E2E HTTP upload ảnh (cần môi trường filesystem test)
- Publish sau đủ: `approved` + giá đã duyệt

---

## 11. Rủi ro

1. **Hai luồng tạo SP:** Mod vẫn có thể thêm SP kèm giá ở `/admin/products/add` cho đến Phase 4.
2. **Gate ON mà chưa backfill:** SP không `published` biến mất listing — **bắt buộc** chạy Phase 2 backfill trước bật flag.
3. **DB production thiếu migration:** UI đề xuất redirect home + thông báo.
4. **Race Mod vs Admin** trên cùng product id giữa hai luồng — hiếm; chỉ admin sửa `pending` qua review.

---

## 12. Checklist production (không thực hiện trong Phase 3)

- [ ] Migrate Phase 2 submission schema + backfill `--dry-run` → apply
- [ ] UAT Mod submit → Admin approve → vẫn **không** hiện web (đúng: chưa `published`/giá)
- [ ] Chỉ bật gate sau khi toàn bộ SP live = `published`
- [ ] Không đặt `PRODUCT_SUBMISSION_GATE_ENABLED=true` trong `.env` production cho đến sign-off

---

*Phase 3 kết thúc — không triển khai Phase 4 trong phạm vi này.*
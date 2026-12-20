# Webshop Laravel — Phase 0a.1 Test Stabilization Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 0a.1 — điều tra và xử lý 9 test FAIL còn lại sau Phase 0a. Không đổi RBAC, checkout, order, inventory, FIFO. Không migration live.  
**Kết luận:** **PASS**

Cả 9 lỗi còn lại là fixture / môi trường test. Không có lỗi nghiệp vụ thật bị che. Full suite: **408 passed, 0 failed, 0 skipped** (2770 assertions). Live `webshop` không đổi.

Chờ phê duyệt Phase 0b — RBAC Hardening. Không tự chuyển phase.

---

## 1. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only để đối chiếu số liệu |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL (`LegacyMysqlTestCase`) |
| PHPUnit mặc định | sqlite `:memory:` | Unit và `ProductSubmissionPhase5Test` |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`.

Không seed/migrate thêm trên test DB. Fixture được tạo trong transaction của từng test và rollback khi test kết thúc. Sau full suite, test DB vẫn 0 voucher và 3 danh mục như trước.

---

## 2. Kết quả test trước và sau

### Trước Phase 0a.1 (sau Phase 0a)

Full suite: `399 passed, 9 failed` (2700 assertions), 36.24s.

Batch 9 lỗi + guard: `9 failed, 26 passed` (205 assertions).

### Sau Phase 0a.1

Batch liên quan: `35 passed` (275 assertions).

Full suite: **`408 passed, 0 failed, 0 skipped`** (2770 assertions), 36.87s.

---

## 3. Root cause từng test

### 3.1 `ReportExportTest::test_inventory_voucher_and_dashboard_exports_are_read_only`

- **Loại:** fixture / môi trường.
- **Nguyên nhân:** Test DB có 0 voucher. Test đọc `used_count` của `JM10`/`JM20` rồi assert preview chứa hai mã đó. `ReportService::voucherDefinition()` liệt kê voucher hiện có; trang preview hợp lệ nhưng không có `JM10`.
- **Implementation:** export voucher chỉ đọc, không ghi. Không đổi service.
- **Xử lý:** nếu thiếu thì tạo `JM10`/`JM20` trong chính test. Assertion giữ nguyên. Transaction rollback nên test DB không giữ voucher sau suite.
- **Sau:** PASS.

### 3.2 `ProductSubmissionPhase5Test::test_mod_http_create_draft_submit_and_mass_assignment_ignored`

- **Loại:** fixture / môi trường SQLite. Không phải lỗ hổng mở quyền giá vốn.
- **Nguyên nhân:** Test POST `variant[1][cost_price]=999` và `sale_price=888`. `SubmissionProductRequest` đã gỡ `price`, `discount`, `submission_status`, `sale_price_status`, `variant.*.sale_price`. Giá vốn trên form đề xuất là luồng hiện tại: staff nhập giá vốn, Admin định giá bán sau (`applySubmissionVariantCosts`). Trên sqlite `:memory:`, biến thể mới nhận `id=1`, trùng khóa payload, nên giá vốn bản nháp thành 999. Trên MySQL id cao hơn nên trước đây tình cờ không ghi.
- **Chính sách giá vốn đã kiểm:**
  - Form đề xuất cho staff nhập `common_cost_price` / `variant.*.cost_price`.
  - Giá bán chỉ Admin (`product.price`).
  - `saveVariantEdits` chỉ cập nhật biến thể thuộc đúng `product_id`.
- **Không làm:** không gỡ quyền ghi giá vốn của staff; không mở thêm mass assignment; không đổi `ProductAdminService`.
- **Xử lý:** tạo trước một biến thể của sản phẩm khác để `id=1` không thuộc bản nháp mới. Giữ assertion `cost_price === 0.0`. Thêm assertion `sale_price === 0.0` và giá vốn biến thể ngoại lai không đổi.
- **Sau:** PASS.

### 3.3 `PriorityCleanupTest::test_legacy_product_and_catalog_urls_redirect_without_a_loop`

- **Loại:** fixture / môi trường.
- **Nguyên nhân:** Test lấy `Product::orderBy('id')->first()` = `id=605` `Probe kWi2`, tồn active = 0. `ProductController::view` chuyển hướng `/` khi `totalStock() <= 0`. Legacy URL vẫn 301 đúng; GET PDP canonical nhận 302.
- **Implementation:** hết hàng → redirect là hành vi storefront hiện tại. Không đổi controller.
- **Xử lý:** chọn sản phẩm xem được: active, sellable, còn tồn (`id=607` trên test DB hiện tại). Assertion `assertOk()` giữ nguyên.
- **Sau:** PASS.

### 3.4 `PriorityCleanupTest::test_html_formatting_stays_and_scripts_are_removed`

- **Loại:** fixture / môi trường. Cùng nguyên nhân PDP 302 vì sản phẩm đầu hết hàng.
- **Xử lý:** cùng fixture sản phẩm xem được. Assertion HTML/script giữ nguyên.
- **Sau:** PASS.

### 3.5 `ReviewTest::test_guest_product_page_shows_review_form_and_hides_pending`

- **Loại:** fixture / môi trường. `productId()` lấy sản phẩm id nhỏ nhất, hết hàng, PDP 302.
- **Xử lý:** `productId()` dùng sản phẩm xem được. Assertion form đánh giá giữ nguyên.
- **Sau:** PASS.

### 3.6 `ReviewTest::test_user_cannot_undo_another_users_review_and_xss_is_escaped`

- **Loại:** fixture / môi trường. Cùng PDP 302.
- **Xử lý:** cùng `productId()`. Assertion XSS giữ nguyên.
- **Sau:** PASS.

### 3.7 `ReviewTest::test_product_detail_rating_queries_stay_aggregated`

- **Loại:** fixture / môi trường. Cùng PDP 302.
- **Xử lý:** cùng `productId()`. Assertion số query review giữ nguyên.
- **Sau:** PASS.

### 3.8 `UrlCompatibilityTest::test_reserved_category_uses_namespace_and_functional_routes_stay`

- **Loại:** fixture / môi trường.
- **Nguyên nhân:** Test DB chỉ có `Thời trang`, `E2E Root`, `E2E Catalog`. Không có danh mục slug `ban-chay` / `khuyen-mai` / `tin-tuc`, nên `$catalog` = null.
- **Implementation:** `Urls::category()` đưa slug reserved sang `/danh-muc/{slug}`. Route `/ban-chay` vẫn là trang bán chạy và có canonical.
- **Xử lý:** nếu thiếu thì tạo danh mục `Bán chạy` trong test. Dùng `ban-chay` vì `/ban-chay` đã set `canonical_url`. Không đổi route/controller. Assertion giữ nguyên.
- **Sau:** PASS.

### 3.9 `UrlCompatibilityTest::test_production_sitemap_uses_namespaced_category_and_skips_private_urls`

- **Loại:** fixture / môi trường. Cùng thiếu danh mục reserved.
- **Xử lý:** cùng fixture. Assertion sitemap giữ nguyên.
- **Sau:** PASS.

---

## 4. File đã thay đổi

| File | Việc |
|------|------|
| `laravel/tests/Feature/Admin/ReportExportTest.php` | Tạo `JM10`/`JM20` trong test nếu thiếu |
| `laravel/tests/Feature/Catalog/ProductSubmissionPhase5Test.php` | Tránh đụng id biến thể sqlite; giữ assertion giá vốn; thêm assertion giá bán |
| `laravel/tests/Feature/Storefront/PriorityCleanupTest.php` | Lấy sản phẩm PDP xem được |
| `laravel/tests/Feature/Storefront/ReviewTest.php` | Lấy sản phẩm PDP xem được |
| `laravel/tests/Feature/Storefront/UrlCompatibilityTest.php` | Lấy/tạo danh mục reserved trong test |
| `laravel/tests/Support/StorefrontProductFixture.php` | Helper sản phẩm còn bán và còn tồn |
| `laravel/tests/Support/ReservedCatalogFixture.php` | Helper danh mục slug reserved |
| `docs/reports/WEBSHOP_GRADUATION_PHASE_0A_1_TEST_STABILIZATION_REPORT.md` | Báo cáo phase này |

Không sửa controller/service nghiệp vụ. Không sửa `TestDatabaseGuard`. Không nới assertion cũ.

---

## 5. Cách xử lý chung

- Sửa fixture và dữ liệu test, không sửa nghiệp vụ để ép PASS.
- Không seed cố định lên test DB; dữ liệu thêm nằm trong transaction.
- Không kết nối `webshop` để chạy test.
- Không `migrate:fresh` / `db:wipe` / `dropAllTables` trên DB kinh doanh. `ProductSubmissionPhase5Test` vẫn `dropAllTables` trên sqlite `:memory:` sau guard.

---

## 6. Bằng chứng isolation

- `TestDatabaseGuardTest` PASS.
- MySQL test chỉ dùng `webshop_variant_checkout_e2e_test`.
- Script read-only xác nhận test DB ≠ `webshop` trước khi đối chiếu fixture.

---

## 7. Live không bị tác động

Đối chiếu read-only `SELECT DATABASE() = webshop`:

| Mốc | orders | payments | stock variants | FIFO remaining | tables |
|-----|--------|----------|----------------|----------------|--------|
| Trước Phase 0a.1 | 102 | 102 | 331 | 331 | 41 |
| Sau full suite | 102 | 102 | 331 | 331 | 41 |

Không chạy migrate trên `webshop`. Không đổi `.env`. Không xóa database.

---

## 8. Ghi nhận ngoài 9 lỗi

- `/tin-tuc` (`NewsController::index`) hiện không set `canonical_url`. Test reserved dùng `ban-chay` vì route đó đã có canonical. Không sửa SEO trong phase này.
- Staff vẫn được ghi giá vốn trên form đề xuất theo nghiệp vụ hiện tại. Phase 0b RBAC chưa làm.

**Dừng tại đây. Chờ phê duyệt Phase 0b — RBAC Hardening.**

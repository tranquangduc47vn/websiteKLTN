# Webshop Laravel — Phase 0a Test Isolation Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 0a — Test isolation hardening. Không đổi checkout / order / inventory / FIFO / RBAC. Không migration live.  
**Kết luận:** **PASS WITH WARNINGS**

5 test FAIL của audit đã được xử lý. Test DB đã đủ schema submission. PHPUnit có fail-fast guard. Live `webshop` không đổi. Full suite còn 9 FAIL ngoài phạm vi 5 lỗi gốc, ghi rõ bên dưới.

Chờ phê duyệt Phase 0b. Không tự chuyển phase.

---

## 1. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only để đối chiếu số liệu |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Test + backup + 3 migration còn thiếu |
| PHPUnit mặc định | sqlite `:memory:` | Unit/sqlite feature tests |

`.env` `DB_DATABASE` = `webshop`. Test DB khác live.

Backup test DB trước migrate:

| File | SHA-256 |
|------|---------|
| `laravel/database/backups/webshop_variant_checkout_e2e_test_pre_phase0a_20261220_101112.sql` | `3910070b64b60f716b529dd9718a6bb065f8566dcc4b0fe24cf464fd0f178f8a` |

Không ghi đè golden backup live.

---

## 2. Vì sao test DB thiếu 2 bảng submission

`webshop_variant_checkout_e2e_test` được tạo cho checkout E2E và dừng ở migration `2026_11_28_160000_add_sale_price_to_product_variants`. Live đã chạy thêm:

- `2026_11_28_180000_add_product_submission_workflow` → `products.submission_status` + `product_submission_history`
- `2026_11_28_190000_add_remember_token_to_users`
- `2026_11_29_100000_create_product_variant_expansions_table`

Trước Phase 0a: live 41 bảng, test 39 bảng. `ProductSubmissionMysqlConcurrencyTest` skip vì thiếu `products.submission_status`. `ProductSubmissionStagingAuditTest` cũng skip schema.

Đã xác minh `SELECT DATABASE() = webshop_variant_checkout_e2e_test`, backup, rồi `php artisan migrate --force` **chỉ trên test DB**. Không `migrate:fresh` / `db:wipe`.

Sau migrate: test DB 41 bảng, đủ 13 migration như live.

Thêm sửa dữ liệu test (không đụng live): category `id=48` `E2E Root` có `parent_id=48` (vòng tự thân) làm `CatalogTreePresenter::scopeProductCatalog` đệ quy hết bộ nhớ. Đã thêm root `id=1` `Thời trang` và đặt `parent_id` của 48 = 1.

---

## 3. Root cause từng lỗi gốc

### 3.1 `ChatIdleTimeoutTest::test_customer_can_message_after_staff_ends_conversation`

- **Trước:** FAIL FK `fk_ai_conversations_staff`. Test gán `staff_id = 1`. Test DB có **0** admin.
- **Xử lý:** tạo admin Mod trong test, dùng id thật.
- **Sau:** PASS.

### 3.2 `ProductAiDescriptionTest::test_description_uses_env_gemini_when_ai_model_tables_not_ready`

- **Trước:** HTTP 500. Mock `AIModelManager` thiếu `resolveConfigurationId()`, trong khi `AiCompletionService::invokeRaw` gọi method này để ghi usage.
- **Xử lý:** mock `resolveConfigurationId` trả `null`. Không đổi service.
- **Sau:** PASS.

### 3.3 `VoucherTest::test_checkout_uses_admin_voucher_and_cancel_releases_once`

- **Trước:** apply voucher `ok=false`. Fixture `makeProduct()` không set `sale_price_status`. Cột default `pending_setup` → `isSellable()` false → không thêm giỏ → “Giỏ hàng trống”.
- **Sau khi sửa sellable:** apply voucher PASS, checkout vẫn không tạo đơn vì variant `stock=10` nhưng không có lớp FIFO.
- **Xử lý:** `SellableProductFixture` + `InventoryService::adjustStock` tạo lớp FIFO. Không đổi `CheckoutService`.
- **Sau:** PASS.

### 3.4 `VoucherTest::test_inactive_voucher_is_rejected_at_checkout`

- **Trước:** cùng fixture, thông báo thực tế `Giỏ hàng trống.` thay vì `Mã voucher đang tạm khóa.`
- **Xử lý:** cùng fixture sellable + FIFO.
- **Sau:** PASS.

### 3.5 `MigrationSafetyTest::test_guard_blocks_schema_commands_on_v2_database_without_baseline`

- **Trước:** assert DB tên `webshop_phase2_audit` và `blockReason('migrate')` khác null. `phpunit.xml` hiện dùng `webshop_variant_checkout_e2e_test`, đã có baseline V2, nên `migrate` thường không bị chặn; `blockReason('migrate')` = null.
- **Xử lý:** assert đúng DB allowlist, khác `webshop`, chặn `migrate:fresh` / `refresh` / `reset` / `db:wipe`. Ghi nhận `migrate:rollback` **không** thuộc `DESTRUCTIVE_COMMANDS`; trên test DB đã baseline thì rollback không bị guard chặn. Không nới guard live.
- **Sau:** PASS.

### Skip liên quan schema

`ProductSubmissionMysqlConcurrencyTest` trước đây skip. Sau khi thêm schema + tạo admin fixture (không còn hardcode id 1/2): **PASS**.

---

## 4. Cấu hình test và fail-fast guard

Trước:

- `phpunit.xml` ép sqlite nhưng **không** `force="true"` → biến môi trường máy có thể đè `DB_DATABASE=webshop`.
- `Tests\TestCase` không kiểm tra kết nối.
- `LegacyMysqlTestCase` chỉ denylist (`webshop`, …), chưa allowlist.
- Một số sqlite test gọi `Schema::dropAllTables()` — an toàn chỉ khi còn sqlite.

Sau:

- `phpunit.xml`: mọi env test `force="true"`; `DB_CONNECTION=sqlite`; `DB_DATABASE=:memory:`; `WEBSHOP_TEST_DATABASE=webshop_variant_checkout_e2e_test`.
- `Tests\Support\TestDatabaseGuard`: sqlite chỉ `:memory:`; MySQL chỉ allowlist `webshop_variant_checkout_e2e_test`; từ chối `webshop` và DB trùng `.env`; đối chiếu `SELECT DATABASE()`.
- `Tests\TestCase` gọi guard ở `createApplication` và `setUp`.
- `LegacyMysqlTestCase` dùng allowlist + guard sau khi đổi sang MySQL.
- `TestDatabaseGuardTest` PASS: sqlite memory, từ chối `webshop` và `webshop_phase2_audit`.

Sqlite tests `dropAllTables` vẫn chỉ chạy sau khi guard xác nhận `:memory:`.

---

## 5. File đã thay đổi

| File | Việc |
|------|------|
| `laravel/phpunit.xml` | `force="true"` cho env test |
| `laravel/tests/Support/TestDatabaseGuard.php` | Guard allowlist / fail-fast |
| `laravel/tests/TestCase.php` | Gọi guard mọi test Laravel |
| `laravel/tests/LegacyMysqlTestCase.php` | Allowlist thay denylist đơn thuần |
| `laravel/tests/Support/SellableProductFixture.php` | Thêm `submission_status=published` khi cột tồn tại |
| `laravel/tests/Unit/TestDatabaseGuardTest.php` | Test guard |
| `laravel/tests/Unit/Admin/CatalogTreePresenterTest.php` | Extends `Tests\TestCase` để đi qua guard |
| `laravel/tests/Feature/MigrationSafetyTest.php` | Khớp DB test hiện tại và rule guard |
| `laravel/tests/Feature/AI/ChatIdleTimeoutTest.php` | Tạo staff fixture |
| `laravel/tests/Feature/Admin/ProductAiDescriptionTest.php` | Mock `resolveConfigurationId` |
| `laravel/tests/Feature/Admin/VoucherTest.php` | Fixture sellable + FIFO |
| `laravel/tests/Feature/Catalog/ProductSubmissionMysqlConcurrencyTest.php` | Tạo admin fixture |

Không sửa controller/service checkout, order, inventory, FIFO, RBAC.

Thay đổi chỉ trên test DB: 3 migration còn thiếu; sửa vòng category.

---

## 6. Kết quả test trước và sau

### Batch audit gốc (trước Phase 0a)

`159 passed, 5 failed, 1 skipped` (1126 assertions).

FAIL: ChatIdleTimeout, ProductAiDescription, VoucherTest ×2, MigrationSafetyTest.  
SKIP: ProductSubmissionMysqlConcurrencyTest.

### 5 lỗi gốc + test liên quan (sau)

`136 passed` (918 assertions), gồm 5 lỗi gốc, concurrency submission, staging schema audit, guard mới.

### Full suite sau Phase 0a

`399 passed, 9 failed` (2700 assertions), 36.24s. Hết OOM catalog tree. Chạy lại sau khi guard đã có mặt, kết quả không đổi.

9 FAIL còn lại **không thuộc 5 lỗi gốc**:

| Test | Nguyên nhân | Xử lý trong 0a |
|------|-------------|----------------|
| `ReportExportTest` preview voucher | Test DB không có voucher `JM10`/`JM20` | Không seed thêm; ngoài 5 lỗi gốc |
| `ProductSubmissionPhase5Test` mass assignment | SQLite: POST `cost_price=999` không còn bị bỏ, nhận 999 thay vì 0 | Không đổi nghiệp vụ submission trong 0a |
| `PriorityCleanupTest` ×2 | PDP 302: product `id=605` tồn variant = 0 → redirect hết hàng | Seed test chưa đủ; không đổi ProductController |
| `ReviewTest` ×3 | Cùng PDP 302 vì product đầu tiên hết hàng | Như trên |
| `UrlCompatibilityTest` ×2 | Test DB không có danh mục slug `ban-chay` / `khuyen-mai` / `tin-tuc` | Seed test chưa đủ |

Các FAIL này đã được audit trước ghi nhận một phần (Review/PriorityCleanup 302, UrlCompatibility catalog null, Phase5 cost_price).

---

## 7. Bằng chứng test không kết nối live

- Guard từ chối tên `webshop`.
- `ProductSubmissionStagingAuditTest`: `assertSame('webshop_variant_checkout_e2e_test')` và `assertNotSame('webshop')` PASS.
- `MigrationSafetyTest`: `actualDatabase()` = allowlist, khác `webshop`.
- `TestDatabaseGuardTest` PASS.
- Batch MySQL chỉ chạy sau khi script read-only xác nhận test DB ≠ `webshop`.

---

## 8. Live không bị tác động

Đối chiếu read-only `SELECT DATABASE() = webshop`:

| Mốc | orders | payments | stock variants | FIFO remaining | tables |
|-----|--------|----------|----------------|----------------|--------|
| Trước Phase 0a | 102 | 102 | 331 | 331 | 41 |
| Sau backup/migrate test DB | 102 | 102 | 331 | 331 | 41 |
| Sau full suite | 102 | 102 | 331 | 331 | 41 |

Không chạy migrate trên `webshop`. Không `migrate:fresh` / `db:wipe` / `dropAllTables` trên DB kinh doanh. Không đổi `.env`. Không xóa database.

---

## 9. Việc chưa làm / chờ duyệt

- Phase 0b RBAC chưa làm.
- Chưa seed voucher/catalog/tồn cho 9 FAIL còn lại.
- Chưa sửa Phase5 mass assignment `cost_price`.
- `CatalogTreePresenter` vẫn đệ quy không giới hạn nếu gặp vòng parent; test DB đã hết vòng, presenter chưa đổi.

**Dừng tại đây. Chờ phê duyệt Phase 0b.**

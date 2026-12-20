# Webshop Laravel — Graduation Readiness Audit

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 1 — Baseline audit. Không sửa code nghiệp vụ, không migration, không đổi `.env`, không ghi dữ liệu live.  
**Kết luận tổng:** **PARTIAL** — lõi bán hàng COD, kho FIFO, duyệt sản phẩm/giá và phân quyền một phần đã chạy được; còn thiếu workflow đơn hàng/đổi trả, audit log, báo cáo lợi nhuận đầy đủ, tài liệu bảo vệ đồ án, và còn lỗ hổng RBAC backend cùng test DB lệch schema.

Phase 2–6 **chưa triển khai**. Chờ phê duyệt từng phase.

---

## 0. Phương pháp xác minh

Không kết luận “đã xong” chỉ vì có file, migration hoặc báo cáo cũ. Mỗi hạng mục được đối chiếu:

| Lớp | Cách kiểm |
|-----|-----------|
| Route | `laravel/routes/web.php` |
| Implementation | Controller / Service / View liên quan |
| Database live | `SELECT DATABASE()` = `webshop`, đọc schema + số liệu, không ghi |
| Test | `phpunit.xml` + `LegacyMysqlTestCase`; chạy batch cô lập sau khi xác nhận test DB ≠ `webshop` |
| UI | Storefront `https://webshop.comm` (guest): trang chủ, catalog, PDP, giỏ, checkout COD, login admin. Không đặt đơn live. Không đăng nhập admin bằng credential production. |

**An toàn DB trong audit này**

- Live: `webshop` (`.env` `DB_DATABASE` = `webshop`).
- Test MySQL: `webshop_variant_checkout_e2e_test` (tồn tại, 39 bảng, khác live).
- PHPUnit mặc định: sqlite `:memory:`.
- `LegacyMysqlTestCase` từ chối DB trong danh sách bảo vệ (`webshop`, …) và từ chối nếu test DB trùng `.env`.
- Không chạy `migrate`, `migrate:fresh`, `db:wipe`.
- Sau batch test: live vẫn **102 đơn / 102 payment / tồn biến thể 331 / FIFO remaining 331**.

---

## 1. Snapshot live (read-only)

| Hạng mục | Giá trị |
|----------|---------|
| Bảng | 41 |
| Migration đã ghi | 13 (baseline V2 + VNPay enum + AI + sale price + FIFO + usage + submission + expansions + remember_token) |
| Đơn | 102: pending 5, confirmed 8, packed 8, completed 72, cancelled 9 |
| Payment | COD 60; bank_transfer paid 36; bank_transfer pending 6; không còn VNPay runtime |
| `payments.method` | `enum('cod','bank_transfer','vnpay')` — schema lịch sử giữ nguyên |
| Sản phẩm / biến thể | 14 / 95 |
| Users | 29 |
| Voucher live | **0** |
| Phiếu nhập / biến động kho | 10 / 254 |
| FIFO | 126 layers, 155 allocations; `SUM(product_variants.stock)` = `SUM(qty_remaining)` = **331** |
| Biến thể `stock <= min_stock` | 70 |
| Thiếu bảng | `order_status_history`, `return_requests` / `order_returns`, `audit_logs` |

Golden backup và backup trước khi gỡ thanh toán real-time vẫn nằm ngoài phạm vi sửa của audit này.

---

## 2. Existing functionality

Ký hiệu: **PASS** = route + code + DB (khi cần) + bằng chứng test hoặc UI. **PARTIAL** = có chạy được nhưng thiếu một phần nghiệp vụ / quyền / kiểm thử / UI. **FAIL** = chưa có hoặc không dùng được cho mục tiêu đồ án.

### 2.1 Storefront, catalog, PDP, cart, checkout COD

| Hạng mục | Kết quả | Bằng chứng |
|----------|---------|------------|
| Trang chủ / catalog / PDP | **PASS** | UI: `/`, `/thoi-trang-nam`, `/ao-kieu-co-polo-coc-tay-p1`. PDP hiện màu + size, giá, tồn size. |
| Giỏ `custom_cart` | **PASS** | `CartSessionService::SESSION_KEY = custom_cart`. Guest `/gio-hang` → `/dang-nhap`. `CartTest` + `CartCsrfTest` PASS. |
| Checkout COD | **PASS** | UI `/thanh-toan`: chỉ radio COD. `CheckoutRequest` `in:COD,cod`. `CheckoutService::place` từ chối method khác, bắt login, `lockForUpdate` tồn, tạo `payments.method=cod`. `OrderTest`: COD tạo đơn, overstock không tạo đơn, online payment bị từ chối. |
| Đặt hàng yêu cầu login | **PASS** | `CheckoutService::MSG_LOGIN_REQUIRED`. Guest POST có giỏ → login. Guest vẫn **xem** form checkout (cố ý, có test). |
| Gỡ VNPay/SePay runtime | **PASS** | Không còn route `checkout_qr`, `payment-status`, `payment/webhook/sepay` trong `web.php`. Live HTTP: `/thanh-toan/checkout_qr/1` 404, `/thanh-toan/payment-status/1` 404, `/payment/webhook/sepay` 404. Footer: “Chúng tôi nhận thanh toán khi nhận hàng (COD).” Chi tiết: `WEBSHOP_REALTIME_PAYMENT_REMOVAL_REPORT.md`. |

**PARTIAL còn lại của checkout:** chống double-submit dựa vào xóa giỏ sau khi đặt + `OrderTest::test_double_submit_does_not_create_second_order`. Không có idempotency key. Hai tab song song chưa có test concurrency MySQL riêng cho checkout.

### 2.2 Product variants (color, size)

**PASS.** Bảng `colors`, `sizes`, `product_variants`. PDP UI chọn Đen/Xanh dương/Hồng và S/M/L. Giỏ tách dòng theo option (`CartTest`). Giá biến thể: `UnifiedProductPricingCartTest` PASS.

### 2.3 Product submission and approval

**PASS trên live schema + sqlite tests; PARTIAL trên MySQL test DB.**

- Route: `admin.permission:product.submit` / `product.review` / `product.price` / `product.publish` — `routes/web.php`.
- Bảng live: `product_submission_history`, `product_variant_expansions`.
- Gate bán: `ProductSubmissionGate` yêu cầu `submission_status = published` khi cột tồn tại.
- `ProductSubmissionPhase2Test` PASS (sqlite, tự dựng schema).
- `ProductSubmissionMysqlConcurrencyTest` **SKIP**: “Schema submission chưa có trên test DB.”
- Test DB thiếu `product_submission_history` và `product_variant_expansions`.

Staff (`ROLE_MOD`) gửi đề xuất; Admin duyệt nội dung / giá / publish. `ROLE_USER` không vào submission (`product.submit` = staff).

### 2.4 Sale price approval and price history

**PASS.**

- Bảng live: `product_sale_price_history`, `product_variant_cost_price_history`; cột sale price trên variant (migration `2026_11_28_160000`).
- Route duyệt giá submission: `admin.permission:product.price`.
- `ProductSalePriceApprovalTest` PASS: giá mới pending, approve ghi history, reject giữ giá cũ, pending không đổi `list_price`.

### 2.5 Inventory, stock movements, stock receipts

**PASS** với cảnh báo tồn thấp đã có nhưng **hai ngưỡng khác nhau**.

- Route `/admin/inventory`, `/admin/inventory/low-stock`, `/admin/stock-receipts`, `/admin/stock-movements`, `/admin/suppliers` — chỉ `admin.auth`; quyền nằm trong controller.
- `InventoryController::denyView` + `inventory.view`; adjust = `inventory.adjust` (Admin); receipt ghi = `stock.receipt` (Admin/Mod).
- `InventoryService::deductForOrder` / `restoreForOrder` dùng `lockForUpdate`, ghi `stock_movements`.
- `InventoryTest` PASS: User xem kho, không kiểm kê; receipt đổi tồn một lần; checkout trừ một lần; hủy hoàn một lần; CSRF.
- Low stock kho: `stock <= min_stock` (`/admin/inventory/low-stock`).
- Dashboard: tổng tồn **sản phẩm** `<= 10` (`AdminDashboardService::LOW_STOCK`), không dùng `min_stock`.

Chưa có báo cáo nhập/xuất/tồn theo kỳ và màn đối soát chính thức (Phase 3).

### 2.6 FIFO cost layers and allocations

**PASS** cho phân bổ / hoàn lớp; **PARTIAL** cho đối soát vận hành.

- Bảng live: `inventory_cost_layers`, `order_item_cost_allocations`.
- `FifoInventoryService::isEnabled()` khi hai bảng tồn tại. Checkout gọi `allocateForOrderItem`. Hủy đơn gọi `restoreForOrderItem`.
- Live: tồn vật lý = remaining layers = 331.
- `FifoInventoryTest` PASS (sqlite): multi-layer, cancel restore, không allocate quá lớp, receipt tạo layer, adjust FIFO, partial restore.

Chưa có báo cáo FIFO reconciliation trên admin; hủy/trả hàng sau `packed`/`completed` chưa có workflow trả.

### 2.7 Orders, payments, order status

**PARTIAL.**

Có:

- Status enum: `pending → confirmed → packed → completed`, hoặc `cancelled`.
- Admin: `OrderAdminService::accept/ship/complete/cancel` + `lockForUpdate`. Complete ghi loyalty. Cancel pending/confirmed hoàn kho + FIFO.
- Khách: lọc đơn, chi tiết, hủy khi `pending`/`confirmed` (`site/user/index.blade.php`, `CheckoutService::cancel`).
- `AccountTest` PASS: lịch sử đơn, IDOR, hủy idempotent.
- Payment mới: COD. Lịch sử bank_transfer giữ để đọc.

Thiếu:

- Không có timeline lịch sử trạng thái.
- Không có yêu cầu đổi/trả.
- `UserController` admin (`/admin/users/accept`, `/admin/users/deldetail`) đổi/xóa dòng đơn **ngoài** middleware `order.manage`.
- `OrderAdminService::removeLine` xóa dòng và trừ tổng; hoàn kho chỉ khi đơn `pending`. Đây là sửa đơn cũ, cần siết trước demo.

### 2.8 Voucher and loyalty

**PARTIAL.**

- Voucher admin: `admin.permission:voucher.manage` (Admin). Mod/User bị chặn (`VoucherTest`, `AdminDashboardTest`).
- Checkout: `VoucherService` + khóa khi place; `OrderTest` PASS voucher hợp lệ / hết hạn / min / usage / bỏ discount client.
- Loyalty: `LoyaltyService::creditOrderCompleted` khi complete; `onOrderCancelled` khi hủy. Trang `/tich-diem` HTTP 200. Hồ sơ điểm trên `/user`.
- Live **0 voucher** — demo đồ án cần seed voucher trên môi trường demo, không đụng live nếu chưa duyệt.
- `VoucherTest` checkout **FAIL** trên test DB hiện tại: apply voucher trả giỏ trống sau `gio-hang/add`. `OrderTest` voucher vẫn PASS. Fixture `VoucherTest::makeProduct()` không set `submission_status=published`.

### 2.9 Gemini AI and AI Usage Dashboard

**PARTIAL.**

- Chat storefront + hỗ trợ admin: route AI `admin.permission:ai.manage` gồm `/admin/ai-usage`. Guest `/admin/ai-usage` → login.
- Ghi usage: `AiUsageRecorder` → `ai_usage_logs` (bảng live có). `AiUsageTrackingTest` PASS.
- Mô tả SP: `POST /admin/products/ai-description` trong `product.manage`. Service trả HTML; admin còn phải lưu form. **Không có hàng đợi duyệt nội dung AI riêng.**
- `ProductAiDescriptionTest`: 7/8 PASS; case fallback env Gemini FAIL do mock `AIModelManager::resolveConfigurationId()`.
- Báo cáo usage cũ (`GEMINI_AI_USAGE_DASHBOARD_REPORT.md`) ghi migration từng chưa chạy live; **hiện live đã có `ai_usage_logs`**.

### 2.10 Admin, Mod, User permissions

**PARTIAL.**

Ma trận `AdminPermission`:

| Permission | Admin | Mod | User |
|------------|-------|-----|------|
| Panel + dashboard | yes | yes | yes |
| inventory.view / stock.view | yes | yes | yes |
| stock.receipt | yes | yes | no |
| inventory.adjust | yes | no | no |
| order.manage / report | yes | yes | no |
| product.submit | yes | yes | no |
| product.review / price / publish / catalog_write | yes | no | no |
| voucher.manage / staff.manage | yes | no | no |
| content.manage / banner / catalog | yes | yes | no |
| ai.manage | yes | yes | no |

Chỗ đã gắn middleware hoặc controller check: orders, report, voucher, staff, catalog, banner, branding, products, submissions, AI, inventory/receipt/supplier (controller).

Chỗ **chỉ `admin.auth`**, controller không gọi `AdminPermission`:

- `/admin/users` — `UserController` comment: “Chỉ cần đăng nhập admin”. `OrderCustomerTest` **assert User mở được** `/admin/users`. User còn gọi được `accept` đơn và `deldetail` xóa `order_items`.
- `/admin/posts`, `/admin/slider`, `/admin/pages`, `/admin/page`, `/admin/store`, `/admin/tuyendung`, `/admin/hoptac`, `/admin/vanchuyen`.
- Sidebar ẩn các mục này với User, nhưng URL trực tiếp vẫn vào được nếu đã login panel.

Export Excel/PDF: controller chỉ `ROLE_ADMIN`.

`StaffTest`, `AdminDashboardTest` PASS cho staff/voucher/report. RBAC User vs content/customer **FAIL so với sidebar**.

### 2.11 PHPUnit and staging reports

**PARTIAL.**

- 76 file `*Test.php`.
- Batch audit (sau khi xác nhận test DB): **159 passed, 5 failed, 1 skipped**, 1126 assertions, 18.10s.
- PASS gồm: Example, Account, Dashboard, AI usage, Inventory, Report, Staff, Cart, Sale price, Submission phase 2 (sqlite), FIFO (sqlite), Order/CSRF/Regression.
- FAIL: `ChatIdleTimeoutTest` (test DB không có `admins.id=1`), `ProductAiDescriptionTest` (mock), `VoucherTest` ×2 (giỏ trống), `MigrationSafetyTest` (test còn kỳ vọng DB tên `webshop_phase2_audit`).
- SKIP: submission MySQL concurrency vì thiếu schema test.
- Staging reports có nhiều (submission, FIFO, AI usage, recovery). `docs/PROJECT-STATUS.md` **không tồn tại**. `docs/SESSION-HANDOFF.md` cũ (2026-03-19, chat UI).
- Full suite **không chạy** trong audit này (lần trước `CatalogTreeUiTest` OOM / `CatalogTreePresenter` memory).

---

## 3. Missing functionality

Các mục Phase 2–6 **chưa có** hoặc chỉ có nền:

| Thiếu | Hiện trạng |
|-------|------------|
| Timeline trạng thái đơn | Chỉ status hiện tại + lý do hủy |
| Bảng lịch sử trạng thái | Không có `order_status_history` |
| Idempotency đặt hàng | Chỉ xóa giỏ + empty-cart lần 2 |
| Return request | PDP ghi “Đổi hàng trong 24h”; footer “Chính sách đổi trả hàng” = `#`. Không route/bảng/admin duyệt trả |
| Báo cáo nhập/xuất/tồn theo kỳ | Có list movement/receipt, chưa report kho |
| Đối soát tồn vs FIFO vs movement | Live tổng khớp 331; chưa màn hình/job đối soát |
| Audit log thao tác nhạy cảm | Không bảng, không service |
| Báo cáo lợi nhuận gộp trên module Report | Dashboard có COGS/gross profit; `ReportService` doanh thu = `SUM(orders.total)` đơn `completed` |
| Điều kiện doanh thu thống nhất trên UI báo cáo | Report dùng completed + snapshot `total`; chưa ghi chú COD chưa thu / đơn hủy / voucher trên cùng một trang bảo vệ |
| Product performance đủ tin | `ReportService::productSql` lấy `unit_price` `LIMIT 1`, fallback `products.list_price` hiện tại |
| Duyệt nội dung AI trước khi public | Generate → admin tự lưu; không queue approve |
| ERD, Use Case, architecture, workflow | Không thấy file trong `docs/` |
| Test report + security report đồ án | Chưa có bộ tài liệu bảo vệ |
| Demo scenarios + hướng dẫn cài đặt đồ án | `README.md` / `laravel/README.md` có cài đặt ngắn; còn nhắc CI3 config; chưa kịch bản demo |
| Test DB đồng bộ live | Thiếu 2 bảng submission/expansion; 0 admin |

---

## 4. Technical debt

1. **Hai kiểu RBAC:** route middleware vs check trong controller vs “chỉ cần login” port CI3 (`UserController`, `NewsController`, `SliderController`, `PagesController`).
2. **`UserController::removeLine`** xóa `order_items` trực tiếp, không qua `OrderAdminService`, không hoàn kho/FIFO.
3. **`BaseModel::$guarded = []`** — nhiều model kho/CMS/AI vẫn mở mass assignment. Một số model đã `$fillable` + `$guarded = ['*']` (`User`, `Product`, `Transaction`, `OrderItem`, `Payment`).
4. **Sửa dòng đơn pending** (`OrderAdminService::removeLine`) đổi tổng đơn đã tạo.
5. **Ngưỡng tồn thấp kép:** variant `min_stock` vs dashboard tổng SP `<= 10`.
6. **Report vs Dashboard:** lợi nhuận chỉ trên dashboard.
7. **Test haiエンジン:** sqlite tự `Schema::dropAllTables()` (12 file) vs MySQL `LegacyMysqlTestCase`. An toàn **chỉ khi** `phpunit.xml` giữ sqlite và test MySQL không trỏ `webshop`.
8. **`MigrationSafetyTest` / ChatIdle / Voucher fixture** lệch môi trường test hiện tại.
9. **Schema payment còn `bank_transfer`/`vnpay`** dù checkout chỉ COD — đúng quyết định giữ lịch sử, cần giải thích khi bảo vệ.
10. **6 đơn bank_transfer pending** còn trên live — không xử lý trong audit.
11. Tài liệu handoff/status lỗi thời; README còn bước copy config CI3.
12. Timezone app UTC — báo cáo theo ngày cần nói rõ khi demo.
13. Policy đổi trả marketing không khớp hệ thống.

---

## 5. Database risks

| Rủi ro | Mức | Ghi chú |
|--------|-----|---------|
| Test/migrate nhầm `webshop` | Cao nếu bỏ guard | Đã có `MigrationSafetyGuard` + `LegacyMysqlTestCase`. Vẫn cấm `migrate:fresh` / `db:wipe` trên live. |
| Sqlite test `dropAllTables` | Cao nếu mất env phpunit | 12 file gọi `Schema::dropAllTables()`. Chỉ an toàn trên sqlite `:memory:`. |
| Test DB lệch schema | Trung bình | 39 vs 41 bảng; submission MySQL test skip; voucher fixture gãy. |
| Test DB thiếu `admins.id=1` | Trung bình | ChatIdle FK fail. Không được “sửa” bằng cách trỏ live. |
| MigrationSafetyTest stale | Thấp–TB | Kỳ vọng DB `webshop_phase2_audit`; hiện test DB khác tên nên `blockReason('migrate')` = null (test DB đã có baseline). Guard live `webshop` vẫn chặn nếu không unlock. |
| Thêm bảng Phase 2–4 | Cao nếu làm trên live | Cần backup + SHA256 + rehearsal staging + không ghi đè backup cũ. |
| Sửa đơn/payment lịch sử | Cao | 102 đơn, 6 bank pending. Phase 2 không được UPDATE hàng loạt đơn cũ. |
| Đổi giá vốn lịch sử | Cao | FIFO layers/allocations đã có; Phase 3 không rewrite `unit_cost` cũ. |
| `ai_settings` tự tạo khi vào storefront | Thấp | Từng xảy ra khi browse; không đổi đơn/kho. |

**Không** đề xuất chạy migration trên `webshop` trong Phase 1.

---

## 6. Security risks

| Rủi ro | Kết quả | Chi tiết |
|--------|---------|----------|
| CSRF storefront/admin | **PASS** phần đã test | Cart/Order/Staff/Inventory/Voucher CSRF tests. |
| Guest vào admin | **PASS** | `/admin`, `/admin/inventory`, `/admin/ai-usage` → login. |
| Session `login` giả | **PASS** | Dashboard/Staff/Report tests. |
| RBAC User → khách hàng / CMS / xóa dòng đơn | **FAIL** | Chỉ cần login panel. User xem PII khách, có thể xóa user, accept đơn, xóa order item. |
| RBAC Mod → voucher/staff/duyệt giá | **PASS** | Middleware + tests. |
| Export | **PASS** | Chỉ Admin. |
| Mass assignment | **PARTIAL** | `ModelFillableTest` tồn tại; `BaseModel` vẫn mở. |
| Upload ảnh SP | **PASS** cơ bản | `ProductImageStore`: ext + MIME + 5MB, tên server, `sanitize` basename. |
| Header | **PARTIAL** | nosniff, SAMEORIGIN, no-store admin. Không CSP/HSTS (`SecurityHeaders`). |
| Checkout giá/tồn từ client | **PASS** | Giá lấy DB; `CartTest` bỏ giá client. |
| IDOR đơn khách | **PASS** | `AccountTest`, `OrderTest`. |
| Payment webhook giả | **PASS** | Route đã gỡ, 404. |
| Secret | Không audit `.env` | Không in credential. |

Ưu tiên bảo mật trước tính năng mới: siết RBAC `/admin/users` và CMS, khóa `deldetail`.

---

## 7. Test coverage gaps

1. Full suite chưa xanh / chưa chạy lại toàn bộ trong audit này.
2. Test DB thiếu submission schema → concurrency MySQL skip; fixture voucher có thể không bán được.
3. Không có test: status history, return, audit log, report lợi nhuận, đối soát kho, RBAC User bị chặn `/admin/users` `/admin/posts` `/admin/slider`.
4. Không có test concurrency checkout hai connection trên MySQL.
5. `MigrationSafetyTest` không còn khớp tên test DB.
6. ChatIdle phụ thuộc seed `admins.id=1`.
7. AI description fallback mock lệch `AiCompletionService`.
8. Catalog tree UI từng OOM — chưa đưa vào batch này.
9. UI admin sau login (dashboard, kho, FIFO, submission, AI usage) **chưa** xác minh browser trong audit này.
10. UI tài khoản/đơn hàng khách **chưa** login storefront; chỉ guest + PHPUnit `AccountTest`.

---

## 8. Recommended implementation order

Làm **tuần tự**, mỗi phase chờ duyệt. Không migrate live khi chưa backup SHA256 + rehearsal staging.

| Thứ tự | Việc | Lý do | Complexity |
|--------|------|-------|------------|
| 0a | Sửa test isolation: đồng bộ schema test DB (không đụng live), seed admin test, sửa fixture voucher/`submission_status`, cập nhật `MigrationSafetyTest` | Không có test tin cậy thì phase sau dễ phá dữ liệu | M |
| 0b | Siết RBAC backend: users, posts, slider, pages, store, tuyển dụng, hợp tác, vận chuyển; cấm User `accept`/`deldetail` | Lỗ hổng đang mở, ít đụng schema | M |
| 2a | Lịch sử trạng thái đơn (bảng mới, ghi từ nay; không sửa 102 đơn cũ trừ backfill tùy chọn chỉ đọc) | Nền tracking + demo | M |
| 2b | Customer tracking timeline + chống duplicate (idempotency token) + test concurrency tồn | Đúng Phase 2 | M |
| 2c | Return request: khách gửi, admin nhận/từ chối/hoàn kho FIFO; packed/completed không hủy kiểu cũ | Khớp lời hứa PDP 24h | L |
| 3a | Cảnh báo tồn thấp thống nhất `min_stock` | Đã có nền | S |
| 3b | Báo cáo nhập/xuất/tồn + đối soát stock vs layers vs movements | Phase 3, không đổi giá vốn cũ | M |
| 3c | Test hủy/trả gắn FIFO restore | Đã có unit FIFO; cần HTTP + return | M |
| 4 | Audit log thao tác nhạy cảm + rà soát validation/upload/mass assignment | Sau RBAC | M |
| 5a | Chốt rule doanh thu; đưa COGS/lợi nhuận vào Report; sửa product performance dùng snapshot dòng đơn | Số liệu bảo vệ | M |
| 5b | Duyệt nội dung AI (optional publish) + giữ usage log | Có logging; thiếu approval | M |
| 6 | Chuẩn hóa suite, ERD, Use Case, architecture, workflow, test/security report, demo, install guide | Bảo vệ đồ án | L |

**Không làm trong các phase trên nếu chưa được yêu cầu:** bật lại VNPay/SePay, xóa enum lịch sử, migrate live tùy tiện, đổi `custom_cart`.

---

## 9. Acceptance criteria

### Phase 0 — Test + RBAC (làm trước Phase 2 nếu được duyệt)

- `SELECT DATABASE()` test ≠ `webshop` trước mọi PHPUnit MySQL.
- Test DB có đủ bảng live cần cho submission; concurrency test không skip vì thiếu schema.
- Batch hiện FAIL/SKIP của audit này chuyển PASS, hoặc được ghi nhận skip có lý do môi trường.
- User login panel: `/admin/users`, `/admin/posts`, `/admin/slider`, `/admin/users/deldetail/*` bị từ chối.
- Mod/Admin giữ quyền hiện tại đúng ma trận.
- Live order/payment/stock không đổi vì test.

### Phase 2 — Order workflow

- Mỗi lần đổi status ghi 1 dòng history (actor, from, to, time). Đơn cũ không bị rewrite số liệu.
- Khách xem timeline đơn của mình; không xem đơn người khác.
- Double submit và hai request song song cùng giỏ: tối đa 1 đơn; tồn không âm.
- Return: tạo yêu cầu, không tự cộng kho; admin duyệt mới hoàn kho + FIFO; từ chối không đổi tồn.
- Hủy pending/confirmed vẫn hoàn kho như hiện tại.

### Phase 3 — Inventory and FIFO

- Low stock admin dùng cùng rule (đề xuất `min_stock`).
- Báo cáo nhập/xuất/tồn theo khoảng ngày, số khớp `stock_movements` / receipts.
- Đối soát: với mỗi variant, `stock` = tổng `qty_remaining` (khi FIFO bật); lệch thì báo, không tự sửa giá vốn cũ.
- Cancel/return không đổi `unit_cost` layer đã bán; restore đúng allocation.

### Phase 4 — Admin and security

- Audit log: login fail, đổi quyền, duyệt giá, publish, adjust kho, hủy đơn, xóa khách, đổi voucher.
- Mọi route admin nhạy cảm có middleware **hoặc** controller check tương đương; User không vượt sidebar.
- Upload vẫn reject sai MIME/ext/size.
- Model ghi DB quan trọng dùng fillable whitelist.

### Phase 5 — Analytics and AI

- Doanh thu = tổng `orders.total` đơn `completed` trong kỳ (ghi rõ trên UI). Đơn hủy/pending không tính.
- Lợi nhuận gộp = doanh thu − COGS completed (FIFO `fifo_cost_total`, legacy `qty * cost_price`).
- Top SP dùng `order_items.unit_price` / qty snapshot, không `list_price` hiện tại.
- Mô tả AI không public nếu chưa admin lưu/duyệt (chốt rule khi làm).
- Mỗi lần gọi Gemini có `ai_usage_logs` success/fail; dashboard chỉ `ai.manage`.

### Phase 6 — Graduation readiness

- `php artisan test` (cấu hình cô lập) xanh, hoặc danh sách fail còn lại = 0 với giải thích.
- Có ERD, Use Case, architecture, workflow đặt hàng / duyệt SP / FIFO / đổi trả.
- Có test report, security report, 5–8 kịch bản demo, hướng dẫn cài đặt Laravel-only, không bảo người mới `migrate:fresh` trên `webshop`.

---

## 10. Estimated complexity

| Task | Size | Ghi chú |
|------|------|---------|
| Đồng bộ test DB + sửa 5 fail hiện tại | M | Không đụng live; backup test DB trước |
| RBAC users/CMS/deldetail | M | Chủ yếu middleware + test |
| Order status history | M | Migration staging trước |
| Idempotency + concurrency checkout | M | Cần test MySQL |
| Return workflow | L | Schema + kho + FIFO + UI |
| Low stock thống nhất | S | |
| Báo cáo NXT + đối soát | M | Read-only queries |
| Audit log | M | |
| Report lợi nhuận + product performance | M | |
| AI content approval | M | Có thể để optional nếu demo không cần |
| Tài liệu đồ án | L | Không đổi nghiệp vụ |
| Full suite ổn định + hết OOM catalog tree | M | |

S ≈ 0.5–1 ngày; M ≈ 2–4 ngày; L ≈ 5–8 ngày. Ước lượng một người đã quen codebase.

---

## 11. Mapping yêu cầu kiểm tra ban đầu

| Yêu cầu | Kết quả |
|---------|---------|
| Storefront, catalog, PDP, cart, checkout COD | PASS |
| Variants color/size | PASS |
| Submission / approval | PASS live; PARTIAL test MySQL |
| Sale price approval / history | PASS |
| Inventory / movements / receipts | PASS |
| FIFO layers / allocations | PASS (đối soát UI chưa có) |
| Orders / payments / status | PARTIAL |
| Voucher / loyalty | PARTIAL |
| Gemini + AI Usage | PARTIAL |
| Admin / Mod / User | PARTIAL (RBAC User FAIL) |
| PHPUnit + staging reports | PARTIAL |

---

## 12. Việc không làm trong Phase 1

- Không sửa controller, route, view, migration.
- Không tạo đơn, không hủy đơn, không đổi tồn live.
- Không đăng nhập admin production.
- Không commit / push.

**Chờ phê duyệt** trước Phase 0 (khuyến nghị) hoặc Phase 2. Không tự triển khai các phase còn lại.

# Webshop Laravel — Phase 4 Security Hardening & Audit Log Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 4 — audit bảo mật quản trị, nhật ký thao tác append-only, trang tra cứu Admin, làm sạch secret, CSRF cho thao tác ghi trạng thái đơn. Giữ nguyên Phase 0a / 0a.1 / 0b / 2 / 3. Không đổi COD, FIFO, tồn kho, AI provider, cổng thanh toán.  
**Kết luận:** **PASS**

Nhật ký thao tác ghi đúng actor và action cho các nhóm bắt buộc. Secret không được lưu. Admin xem được trang tra cứu; Guest / User / Mod bị từ chối. Không có route sửa/xóa log. Full suite trên cây cô lập: **494 passed, 0 failed, 0 skipped** (3346 assertions). Live `webshop` không được migrate. Chờ phê duyệt bước tiếp theo. Không tự chuyển Phase 5.

---

## 1. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL (`LegacyMysqlTestCase`) |
| PHPUnit mặc định | sqlite `:memory:` | Unit, gồm sanitizer và permission |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`. Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`.

Live lúc bắt đầu và kết thúc Phase 4 (read-only, 2026-12-20):

| Chỉ số | Giá trị |
|--------|---------|
| Bảng | 41 |
| Orders | 102 |
| Payments | 102 |
| Tồn (`SUM(product_variants.stock)`) | 332 |
| FIFO remaining | 332 |
| `admin_audit_logs` | không có |
| `order_status_histories` | không có |
| Bảng đối soát Phase 3 | không có |

Không tạo dữ liệu audit giả cho hoạt động quá khứ. Không sửa dữ liệu nghiệp vụ live.

Backup DB test trước migrate Phase 4: `laravel/storage/golden_backup_20261220/webshop_variant_checkout_e2e_test_before_phase4.sql`.

---

## 2. Security audit findings

Audit chỉ đọc trước khi sửa code. Phase 0b đã khóa nhiều route nhạy cảm ở backend. Các điểm còn lại:

| Hạng mục | Phát hiện | Rủi ro trước | Xử lý Phase 4 | Rủi ro sau |
|----------|-----------|--------------|---------------|------------|
| Guest vào `/admin/*` | `admin.auth` chuyển login | Thấp | Giữ nguyên | Thấp |
| User mở users/CMS/đơn | Middleware + RBAC 0b | Thấp | Giữ nguyên, thêm test audit | Thấp |
| Inventory / receipt / supplier | Route chỉ `admin.auth`; controller kiểm `inventory.view` / `stock.view` / `stock.receipt` | Trung bình | Không đổi nghiệp vụ; controller vẫn chặn | Thấp |
| Điều chỉnh tồn | `AdjustStockRequest::authorize()` yêu cầu `inventory.adjust` | Thấp | Giữ nguyên | Thấp |
| Export | Controller chỉ Admin | Thấp | Giữ nguyên | Thấp |
| CSRF POST | Nhóm `web` có CSRF | Thấp | Giữ nguyên | Thấp |
| CSRF GET đổi trạng thái đơn | Nút xác nhận / giao / hoàn thành là liên kết GET | **Cao** | Chỉ POST + form CSRF; GET trả 404 | Thấp |
| CSRF GET `/admin/users/accept/{id}` | Endpoint GET đổi trạng thái | **Cao** | Chỉ POST; GET trả 404 | Thấp |
| CSRF GET voucher toggle | Route `match get/post`; UI đã POST | Trung bình | Controller chỉ nhận POST | Thấp |
| Mass assignment | Form Request / field whitelist trên sản phẩm, nhân viên, voucher | Thấp | Không đổi | Thấp |
| Upload ảnh | `ProductImageStore` kiểm extension, MIME, 5MB, tên server | Thấp | Giữ nguyên | Thấp |
| API key AI | Lưu mã hóa; form không đưa key vào audit | Trung bình nếu log tùy tiện | Chỉ ghi `api_key_changed` | Thấp |
| IDOR đơn / user | Staff có `order.manage` / `users.manage` xem theo ID nội bộ | Thấp trong phạm vi staff | Không đổi nghiệp vụ | Thấp |
| Audit log | Chưa có bảng / UI | Trung bình (không truy vết) | Thêm log + UI Admin | Thấp |
| Khóa tài khoản | Không có chức năng khóa/mở riêng; có đổi role và xóa staff | Thấp | Ghi log đổi role / xóa; không thêm nghiệp vụ khóa | Thấp |
| Cấp permission lẻ | Quyền theo `admins.level`, không có bảng permission | Thấp | Ghi log đổi role | Thấp |

Không phát hiện lỗ hổng nghiêm trọng còn mở trong phạm vi audit sau khi khóa CSRF GET và thêm kiểm soát audit.

Các route kho không gắn `admin.permission` ở `web.php` vẫn bị controller từ chối khi thiếu quyền. Đây là lớp bảo vệ backend hiện có, không phải route công khai.

---

## 3. Route đã kiểm tra

Nhóm `prefix('admin')`:

- Login / logout
- Dashboard, home
- Branding, pricing, publish, review, expand, submissions, products, product-reviews
- Inventory, low-stock, reconciliation, adjust
- Receipts / stock-receipts, stock-movements, suppliers
- Users, orders, report
- CMS: posts, news, page, store, tuyển dụng, slider, hợp tác, vận chuyển
- AI assistant, AI models, AI usage, support chat
- Export excel/pdf/preview
- Staff `/admin/admin`
- Catalog, banner, voucher
- **Mới:** `GET /admin/audit-logs`, `GET /admin/audit-logs/{id}`

Guest bị chuyển `/admin/login`. User/Mod vào audit bị chuyển `/admin` kèm flash quyền. POST/PUT/DELETE `/admin/audit-logs/{id}` trả 405.

---

## 4. Permission matrix

| Chức năng | Permission | Admin | Mod | User | Guest |
|-----------|------------|:-----:|:---:|:----:|:-----:|
| Dashboard | `admin.auth` | Có | Có | Có | Login |
| Xem tồn / phiếu / biến động | `inventory.view` / `stock.view` | Có | Có | Có | Login |
| Kiểm kê / đối soát | `inventory.count` | Có | Có | Không | Login |
| Điều chỉnh tồn / duyệt đối soát | `inventory.adjust` | Có | Không | Không | Login |
| Phiếu nhập ghi | `stock.receipt` | Có | Có | Không | Login |
| Đơn hàng | `order.manage` | Có | Có | Không | Login |
| Khách hàng | `users.manage` | Có | Có | Không | Login |
| Duyệt / giá / catalog write | `product.review` / `product.price` / `product.catalog_write` | Có | Không | Không | Login |
| Nhân viên | `staff.manage` | Có | Không | Không | Login |
| AI | `ai.manage` | Có | Có | Không | Login |
| **Nhật ký thao tác** | **`audit.view`** | **Có** | **Không** | **Không** | **Login** |

Không cấp thêm quyền cho Mod. `audit.view` chỉ Admin, khớp default Admin-only của permission chưa khai báo trước đó.

---

## 5. Audit log schema

Bảng mới `admin_audit_logs` (chỉ tạo trên DB test đã xác minh):

| Cột | Ý nghĩa |
|-----|---------|
| `id` | Khóa |
| `actor_id` | ID người thực hiện, không FK |
| `actor_type` | `admin` / `customer` / `system` |
| `actor_role` | Admin / Mod / User / Customer |
| `actor_name` | Tên snapshot |
| `action` | Mã hành động |
| `target_type` / `target_id` | Đối tượng |
| `description` | Mô tả ngắn |
| `before_json` / `after_json` | Giá trị trước/sau đã làm sạch |
| `ip_address` / `user_agent` | Ngữ cảnh request, cắt độ dài |
| `event_key` | Khóa chống ghi trùng, unique nullable |
| `created_at` | Thời điểm |

Không FK tới `admins` để lịch sử còn khi tài khoản bị xóa. Model chặn `updating` / `deleting`. Không có UI sửa/xóa.

**Lý do migration:** chưa có kho lưu vết thao tác quản trị.  
**Ảnh hưởng dữ liệu hiện tại:** không backfill, không đổi bảng cũ.  
**Rollback:** `down()` xóa `admin_audit_logs`. Chỉ rollback trên DB test nếu được yêu cầu. Không chạy trên live.

Nếu bảng chưa có (live hiện tại), `AuditLogService::record()` bỏ qua, không làm gãy thao tác quản trị.

---

## 6. Action đã ghi nhận

| Nhóm | Action | Nguồn lịch sử tái sử dụng |
|------|--------|---------------------------|
| Nhân viên | `staff.create`, `staff.update`, `staff.role_change`, `staff.delete` | — |
| Sản phẩm | `product.create`, `product.update`, `product.review_approve`, `product.review_reject`, `product.price_approve`, `product.price_reject`, `product.cost_change` | `product_submission_history`, `product_sale_price_history`, `product_variant_cost_price_history` vẫn là lịch sử chuyên biệt |
| Đơn hàng | `order.status`, `order.cancel` | `order_status_histories` vẫn là timeline đơn; audit là chỉ mục quản trị cùng from/to, không thay thế |
| Kho | `inventory.adjust`, `stock.receipt.confirm`, `inventory.reconciliation.create`, `inventory.reconciliation.approve` | `stock_movements` giữ biến động số lượng; duyệt đối soát không ghi thêm `inventory.adjust` trùng |
| AI | `ai.model.create`, `ai.model.update`, `ai.model.default`, `ai.model.delete`, `ai.bindings.update`, `ai.settings.update`, `ai.api_key.change` | Không lưu giá trị key |

Ghi log nằm trong transaction nghiệp vụ khi service đã dùng transaction (đơn, nhập kho, đối soát, tạo/sửa sản phẩm, duyệt nội dung/giá, điều chỉnh tồn). Nếu nghiệp vụ rollback, log không còn. Staff / AI ghi sau khi lưu thành công; thao tác thất bại không ghi log thành công.

Retry xác nhận đơn / xác nhận phiếu / duyệt đối soát bị nghiệp vụ chặn lần hai; `event_key` unique chặn bản ghi trùng nếu request lặp lại cùng sự kiện.

Hành động AI controller ghi sau `save()` thành công, ngoài transaction riêng. Nếu ghi log lỗi, request lỗi sau khi cấu hình đã lưu — đây là điểm không dùng chung transaction; lần lưu sau vẫn ghi được sự kiện mới. Không dùng hash-chain.

---

## 7. Làm sạch dữ liệu nhạy cảm

`AuditLogSanitizer`:

- Bỏ key chứa `password`, `api_key`, `token`, `secret`, cùng danh sách `password_hash`, `api_key_encrypted`, `proof_token`, `csrf`, `_token`, `session`, `cookie`.
- Giữ cờ `api_key_changed` / `password_changed`.
- Không dump toàn bộ request.
- Cắt chuỗi 255 ký tự, tối đa 40 field, độ sâu 4.

Đổi API key chỉ ghi sự kiện và `api_key_changed=true`. Đổi mật khẩu staff chỉ ghi `password_changed=true`.

---

## 8. CSRF hardening có bằng chứng

Trước Phase 4, trang chi tiết đơn dùng GET để xác nhận / giao / hoàn thành. GET không gửi CSRF token. Phase 4:

- `TransactionController` chỉ nhận POST cho accept/ship/complete.
- View dùng form POST + `@csrf`.
- `/admin/users/accept/{id}` chỉ POST.
- Voucher toggle chỉ POST.

Quy trình trạng thái đơn không đổi. Test Phase 2 / RBAC / OrderCustomer chuyển sang POST cho thao tác ghi.

---

## 9. File đã sửa / thêm

**Thêm**

- `laravel/database/migrations/2026_12_20_200000_create_admin_audit_logs_table.php`
- `laravel/app/Models/AdminAuditLog.php`
- `laravel/app/Services/AuditLogService.php`
- `laravel/app/Support/Admin/AuditLogSanitizer.php`
- `laravel/app/Http/Controllers/Admin/AuditLogController.php`
- `laravel/resources/views/admin/audit/index.blade.php`
- `laravel/resources/views/admin/audit/show.blade.php`
- `laravel/tests/Feature/Admin/SecurityAuditLogPhase4Test.php`
- `laravel/tests/Unit/Admin/AuditLogSanitizerTest.php`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_4_SECURITY_AUDIT_LOG_REPORT.md`

**Sửa**

- `laravel/app/Support/Admin/AdminPermission.php`
- `laravel/routes/web.php`
- `laravel/resources/views/layouts/admin/sidebar.blade.php`
- `laravel/resources/views/admin/orders/detail.blade.php`
- `laravel/app/Http/Controllers/Admin/AdminController.php`
- `laravel/app/Http/Controllers/Admin/TransactionController.php`
- `laravel/app/Http/Controllers/Admin/UserController.php`
- `laravel/app/Http/Controllers/Admin/VoucherController.php`
- `laravel/app/Http/Controllers/Admin/AiModelController.php`
- `laravel/app/Http/Controllers/Admin/AiAssistantController.php`
- `laravel/app/Services/OrderAdminService.php`
- `laravel/app/Services/ProductAdminService.php`
- `laravel/app/Services/Catalog/ProductSubmissionService.php`
- `laravel/app/Services/Catalog/ProductSalePriceService.php`
- `laravel/app/Services/InventoryService.php`
- `laravel/app/Services/StockReceiptService.php`
- `laravel/app/Services/Inventory/InventoryReconciliationService.php`
- `laravel/tests/Unit/Admin/AdminPermissionTest.php`
- `laravel/tests/Feature/Admin/RbacHardeningTest.php`
- `laravel/tests/Feature/Admin/OrderCustomerTest.php`
- `laravel/tests/Feature/Order/OrderWorkflowPhase2Test.php`

---

## 10. Kết quả test

| Bộ | Kết quả |
|----|---------|
| `AuditLogSanitizerTest` | 1 passed |
| `SecurityAuditLogPhase4Test` | 12 passed |
| `AdminPermissionTest` | 1 passed |
| `RbacHardeningTest` (Phase 0b) | 5 passed |
| `OrderWorkflowPhase2Test` | 14 passed |
| `InventoryFifoPhase3Test` | 12 passed |
| `InventoryPhase3AdminTest` | 5 passed |
| `OrderCustomerTest` | 4 passed |
| `StaffTest` | 3 passed |
| **Full PHPUnit** | **494 passed, 0 failed, 0 skipped, 3346 assertions** |

Phase 4 tests bao phủ: Guest/User/Mod bị từ chối audit; Admin xem được; không sửa/xóa qua request; staff create ghi đúng actor; thất bại không ghi log thành công; retry đơn không trùng; API key/password/token không nằm trong log; User đổi ID vẫn bị chặn; GET không đổi trạng thái đơn.

Full suite chạy trên cây đã cô lập file dirty không thuộc Phase 4 (payment-removal / UI storefront). DB test: sqlite `:memory:` và MySQL `webshop_variant_checkout_e2e_test`. Guard không bị tắt.

Không có browser automation trong phiên này. UI audit được kiểm bằng feature test HTTP (danh sách, quyền, CSRF GET đơn).

---

## 11. Migration và live

| Việc | Trạng thái |
|------|------------|
| Tạo migration `admin_audit_logs` | Có |
| Chạy trên `webshop_variant_checkout_e2e_test` sau khi `SELECT DATABASE()` = tên allowlist | Có, bảng tồn tại |
| Chạy trên live `webshop` | **Không** |
| Live còn 41 bảng, 102/102/332/332 | Xác nhận read-only sau suite |

Khi được phê duyệt migrate live, chạy đúng file migration này. Rollback: `migrate:rollback` trên đúng DB đã xác minh, không dùng `migrate:fresh`.

---

## 12. Điều kiện kết thúc

- Endpoint nhạy cảm vẫn kiểm ở backend; CSRF GET đổi trạng thái đơn đã khóa.
- Audit ghi đúng actor/action; secret không lộ; không sửa/xóa log trái phép.
- Test mới PASS; full suite không regression.
- COD checkout, order workflow, inventory/FIFO vẫn PASS.
- Live database không bị thay đổi.

**PASS.** Dừng tại đây, chờ phê duyệt. Không tự chuyển Phase 5.

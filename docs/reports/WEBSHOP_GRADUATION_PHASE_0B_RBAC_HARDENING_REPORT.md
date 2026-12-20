# Webshop Laravel — Phase 0b RBAC Hardening Report

**Ngày:** 2026-12-20  
**Phạm vi:** Phase 0b — kiểm tra và siết phân quyền Admin / Mod / User trên backend. Không đổi nghiệp vụ checkout, COD, order, inventory, FIFO. Không migration.  
**Kết luận:** **PASS**

Các lỗ hổng ưu tiên từ Graduation Readiness Audit đã được khóa ở backend: User không còn mở `/admin/users` hay CMS, không còn `accept` đơn hoặc xóa `order_items` bằng request trực tiếp. Full suite trên cây commit Phase 0b: **450 passed, 0 failed, 0 skipped** (3092 assertions). Live `webshop` không đổi.

Chờ phê duyệt Phase 2. Không tự chuyển phase.

---

## 1. Database sử dụng

| Vai trò | Tên | Kết nối trong phase này |
|---------|-----|-------------------------|
| Live / kinh doanh | `webshop` | Chỉ `SELECT` read-only để đối chiếu số liệu |
| PHPUnit MySQL | `webshop_variant_checkout_e2e_test` | Feature MySQL (`LegacyMysqlTestCase`) |
| PHPUnit mặc định | sqlite `:memory:` | Unit, gồm `AdminPermissionTest` |

`TestDatabaseGuard` giữ nguyên. PHPUnit không chạy trên `webshop`. Không `migrate:fresh`, không `db:wipe`, không sửa schema.

---

## 2. Audit trước khi sửa

Đã kiểm tra:

- Route group `prefix('admin')` trong `laravel/routes/web.php`.
- Middleware `admin.auth` và `admin.permission:{permission}`.
- `AdminPermission::can()` / sidebar / section / KPI.
- Controller authorization: users, orders, CMS, inventory, receipt, supplier, product, staff, voucher, export.
- Form Request `authorize()` (`AdjustStockRequest`, `StoreReceiptRequest`, voucher, catalog, submission).
- Không có Laravel Policy/Gate riêng cho admin; quyền lấy từ `admins.level` trên guard `admin`, không từ request.
- Sidebar ẩn users/CMS với User; backend trước đó chỉ yêu cầu đăng nhập panel.
- AJAX/JSON: `orders/pending_count`, `orders/chat`, `support-chat/*`, `inventory/{path}`, export.
- Request HTTP trực tiếp: GET `/admin/users/accept/{id}`, POST `/admin/users/deldetail/{id}`, POST CMS add.

Căn cứ nghiệp vụ hiện có, không tạo role mới:

- `ROLE_ADMIN = 0`, `ROLE_MOD = 1`, `ROLE_USER = 2`.
- Sidebar đã coi `users`, `posts`, `slider`, `page`, `store`, `tuyendung`, `hoptac`, `vanchuyen` là staff.
- `content.manage`, `catalog.manage`, `banner.manage`, `order.manage` đã là staff.
- `users.manage` được thêm vào nhóm staff để khớp sidebar và comment cũ “chỉ cần đăng nhập admin” — không đổi ý nghĩa Admin/Mod/User.

Deny chuẩn của panel: redirect `admin.home` + flash `Bạn không có quyền truy cập khu vực này!`. Guest: redirect `admin.login`. Export Admin-only trả 403 trong controller.

---

## 3. Permission matrix

| Chức năng | Permission | Admin | Mod | User | Guest |
|-----------|------------|:-----:|:---:|:----:|:-----:|
| Dashboard `/admin` | `admin.auth` / `panel.home` | Có | Có | Có | Login |
| Support chat | `order.chat` | Có | Có | Có | Login |
| Xem tồn kho / phiếu / biến động | `inventory.view` / `stock.view` | Có | Có | Có | Login |
| Kiểm kê tồn | `inventory.count` | Có | Có | Không | Login |
| Điều chỉnh tồn | `inventory.adjust` | Có | Không | Không | Login |
| Phiếu nhập (ghi) | `stock.receipt` | Có | Có | Không | Login |
| Nhà cung cấp (ghi) | `stock.manage` | Có | Có | Không | Login |
| Đơn hàng `/admin/orders/*`, báo cáo | `order.manage` | Có | Có | Không | Login |
| Khách hàng `/admin/users/*` | `users.manage` | Có | Có | Không | Login |
| Accept / xóa dòng đơn qua `/admin/users` | `users.manage` + `order.manage` | Có | Có | Không | Login |
| CMS: posts, news, pages, slider, store, tuyển dụng, hợp tác, vận chuyển, branding | `content.manage` | Có | Có | Không | Login |
| Banner | `banner.manage` | Có | Có | Không | Login |
| Catalog / products / reviews | `catalog.manage` / `product.manage` | Có | Có | Không | Login |
| Đề xuất sản phẩm | `product.submit` | Có | Có | Không | Login |
| Duyệt / giá / công khai / ghi catalog | `product.review` / `product.price` / `product.publish` / `product.catalog_write` | Có | Không | Không | Login |
| Xóa sản phẩm / xóa catalog | `product.delete*` / `catalog.delete` | Có | Không | Không | Login |
| Voucher | `voucher.manage` | Có | Không | Không | Login |
| Nhân viên `/admin/admin` | `staff.manage` | Có | Không | Không | Login |
| AI settings / models / usage | `ai.manage` | Có | Có | Không | Login |
| Export Excel/PDF | Admin level trong `ExportController` | Có | Không | Không | Login |

User vẫn vào được dashboard, xem tồn kho, và support chat đúng phạm vi hiện tại.

---

## 4. Route đã kiểm tra

### Nhạy cảm, đã siết trong phase này

| Route | Trước | Sau |
|-------|-------|-----|
| `GET /admin/users` | `admin.auth` | `users.manage` |
| `GET/POST /admin/users/{path}` gồm view, order, detail, accept, del, deldetail | `admin.auth` | `users.manage`; accept/deldetail thêm `order.manage` trong controller |
| `GET/POST /admin/posts`, `/admin/news` | `admin.auth` | `content.manage` |
| `GET/POST /admin/page`, `/admin/pages` | `admin.auth` | `content.manage` |
| `GET/POST /admin/slider` | `admin.auth` | `content.manage` |
| `GET/POST /admin/store`, `/admin/tuyendung` | `admin.auth` | `content.manage` |
| `GET/POST /admin/hoptac`, `/admin/vanchuyen` | `admin.auth` | `content.manage` |

### Đã có backend gate, xác nhận lại

| Route | Gate |
|-------|------|
| `/admin/orders/*`, `/admin/report` | `order.manage` |
| `/admin/branding` | `content.manage` |
| `/admin/banner` | `banner.manage` |
| `/admin/catalog` | `catalog.manage` |
| `/admin/products`, `/admin/product-reviews` | `product.manage` + controller write/delete |
| `/admin/product-submissions*` | `product.submit` / `product.review` / `product.price` / `product.publish` |
| `/admin/voucher*` | `voucher.manage` |
| `/admin/admin*` | `staff.manage` |
| `/admin/ai-assistant*`, `/admin/ai-models*`, `/admin/ai-usage` | `ai.manage` |
| `/admin/support-chat*` | `order.chat` |
| `/admin/inventory/adjust/{id}` | `AdjustStockRequest` → `inventory.adjust` |
| `/admin/receipts*`, `/admin/stock-receipts*` | controller `stock.view` / `stock.receipt` |
| `/admin/suppliers*` | controller `stock.view` / `stock.manage` |
| `/admin/export/*` | controller Admin-only, 403 |

Guest chưa đăng nhập và session giả `login` vẫn bị `admin.auth` chuyển về `/admin/login`.

---

## 5. Lỗ hổng đã phát hiện

1. **User mở `/admin/users` và xem PII khách hàng.** Route chỉ `admin.auth`. `OrderCustomerTest` trước đây assert User mở được trang này.
2. **User mở CMS:** `/admin/posts`, `/admin/slider`, `/admin/pages`, `/admin/store`, `/admin/tuyendung`, `/admin/hoptac`, `/admin/vanchuyen`. Sidebar đã ẩn, backend chưa chặn. User còn POST thêm slider/tin tức.
3. **User gọi `GET /admin/users/accept/{id}`.** `/admin/orders/accept` đã có `order.manage`, alias `/admin/users/accept` thì chưa.
4. **User gọi `POST /admin/users/deldetail/{id}`.** Xóa thẳng `order_items`, không qua `OrderAdminService::removeLine`, không hoàn tồn khi đơn còn mới.
5. **Query `?level=0` không nâng quyền** — middleware đọc level từ guard. Lỗ hổng là thiếu permission trên route, không phải mass-assign level.

Không phát hiện Policy/Gate bị bỏ qua vì hệ thống không dùng Policy cho admin. IDOR khách hàng/đơn với User bị chặn vì User không còn vào được các route đó. Staff vẫn xem mọi khách/đơn theo nghiệp vụ quản trị hiện tại.

---

## 6. File đã sửa

| File | Thay đổi |
|------|----------|
| `laravel/app/Support/Admin/AdminPermission.php` | Thêm `users.manage` vào nhóm staff |
| `laravel/routes/web.php` | Bọc `/admin/users*` bằng `users.manage`; bọc CMS bằng `content.manage`; bỏ route slider/hoptac/vanchuyen không gate |
| `laravel/app/Http/Controllers/Admin/UserController.php` | `accept`/`deldetail` kiểm tra `order.manage`; `deldetail` gọi `OrderAdminService::removeLine` |
| `laravel/tests/Feature/Admin/OrderCustomerTest.php` | User `/admin/users` và `/admin/users/view/{id}` bị từ chối; dữ liệu khách còn nguyên |
| `laravel/tests/Feature/Admin/ContentModulesTest.php` | User bị chặn slider/pages và POST slider; Mod vẫn mở được |
| `laravel/tests/Feature/Admin/NewsAdminTest.php` | User `/admin/posts?level=0` và POST add bị từ chối; không tạo tin |
| `laravel/tests/Unit/Admin/AdminPermissionTest.php` | Matrix Admin/Mod/User |
| `laravel/tests/Feature/Admin/RbacHardeningTest.php` | Guest/User/Mod/Admin, request trực tiếp, dữ liệu không đổi khi bị từ chối |
| `docs/reports/WEBSHOP_GRADUATION_PHASE_0B_RBAC_HARDENING_REPORT.md` | Báo cáo phase này |

Không đổi checkout, COD, inventory service, FIFO allocator, hay schema.

`deldetail` chuyển sang `OrderAdminService::removeLine` để alias `/admin/users` dùng cùng đường xóa dòng với `/admin/orders`: hoàn tồn khi đơn còn `pending`, cập nhật tổng đơn. Đây là khóa đường vòng authorization/toàn vẹn, không đổi rule checkout.

---

## 7. Test cases và kết quả

### Batch RBAC + hồi quy liên quan

Trên cây commit Phase 0b (HEAD Phase 0a.1 + thay đổi RBAC): **`76 passed`** (908 assertions):

- `AdminPermissionTest`
- `RbacHardeningTest`
- `OrderCustomerTest`
- `ContentModulesTest`
- `NewsAdminTest`
- `AdminDashboardTest`
- `StaffTest`
- `InventoryTest`
- `VoucherTest`
- `TestDatabaseGuardTest`
- `OrderTest`

### Full suite

**`450 passed, 0 failed, 0 skipped`** (3092 assertions), 37.29s.

Phase 0a.1 ghi 408 vì lúc đó working tree còn thay đổi gỡ payment chưa commit. Cây git Phase 0a.1 vẫn giữ test payment; cộng 6 test RBAC mới thành 450. Assertion cũ không bị xóa hay nới lỏng; các assert từng mã hóa lỗ hổng User được đổi sang hành vi từ chối đã phê duyệt.

### Ma trận kiểm thử bắt buộc

| Case | Kết quả |
|------|---------|
| Admin có quyền users/CMS/orders/voucher/staff | Cho phép (`RbacHardeningTest`, `OrderCustomerTest`, `StaffTest`, `VoucherTest`) |
| Mod có quyền users/CMS/orders | Cho phép; Mod accept đơn pending → `confirmed` |
| Mod không có voucher/staff/pricing/inventory.adjust | Từ chối |
| User không có users/CMS/orders/accept/deldetail | Redirect `admin.home`; khách, đơn, dòng đơn, tồn, slider, tin không đổi |
| User vẫn dashboard / inventory / support-chat | Cho phép |
| Guest | Redirect `admin.login` |
| `?level=0` | Không vượt quyền |
| Request trực tiếp POST/GET alias | Không vượt middleware/controller |

Checkout COD, từ chối online payment, tồn kho khi hủy đơn, FIFO: `OrderTest` và `FifoInventoryTest` vẫn PASS.

---

## 8. Kiểm tra truy cập trực tiếp

`RbacHardeningTest` gọi thẳng URL, không qua menu:

- Guest: GET users/CMS/orders/voucher/staff; POST `users/del`, `users/deldetail`; GET `users/accept`; POST `posts/add` → login.
- User: cùng các URL trên cộng `users/view`, `users/order`, `users/detail`, `orders/accept`, `orders/deldetail`, POST slider/pages/posts → `admin.home`.
- Sau request User bị từ chối: buyer còn tồn tại, status đơn giữ `pending`, `order_items` còn, stock không đổi, không thêm slider/tin.

Mod POST `/admin/inventory/adjust/1` bị `AdjustStockRequest` chuyển về `/admin/inventory`.

---

## 9. Xác minh database

Read-only trên live `webshop` trước batch RBAC, sau full suite:

| Chỉ số | Trước | Sau |
|--------|------:|----:|
| orders | 102 | 102 |
| payments | 102 | 102 |
| stock | 331 | 331 |
| FIFO `qty_remaining` | 331 | 331 |
| tables | 41 | 41 |

PHPUnit dùng sqlite `:memory:` và MySQL `webshop_variant_checkout_e2e_test`. `TestDatabaseGuardTest` PASS.

---

## 10. Hạn chế còn tồn tại

- Deny panel vẫn redirect + flash, chưa chuyển 403, để giữ hành vi CI3 hiện tại.
- Một số route kho (`inventory`, `receipts`, `suppliers`) vẫn chỉ `admin.auth` ở route; quyền ghi nằm trong controller/Form Request. User xem được tồn theo matrix; User không adjust.
- `ExportController` kiểm tra Admin trong controller, route chưa gắn `admin.permission`.
- `GET /admin/users/accept/{id}` và `GET /admin/orders/accept/{id}` vẫn là GET theo CI3; CSRF không áp dụng cho GET. Phase này không đổi HTTP method.
- View `/admin/users/detail/{id}` chỉ xem đối chiếu; nút accept/xóa dòng nằm ở `/admin/orders`. Alias `/admin/users/accept` và `/admin/users/deldetail` vẫn tồn tại và đã bị gate.
- `BaseModel::$guarded = []` vẫn là hạng mục audit sau, ngoài phạm vi RBAC route.
- Staff vẫn có thể nhập `cost_price` trên form đề xuất — đã ghi từ Phase 0a.1, không đổi trong 0b.
- `/tin-tuc` vẫn thiếu canonical.
- `CatalogTreePresenter` chưa có cycle guard.

Không tự triển khai Phase 2.

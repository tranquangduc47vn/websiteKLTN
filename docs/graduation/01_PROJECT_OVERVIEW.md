# 01 — Tổng quan đề tài

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
**Nguồn:** code, route, migration, schema MySQL read-only, báo cáo Phase 0a–5  
**Commit nền Phase 5:** `97dd10e` trên `cursor/phase-5-reports-ai-517f`  
**Phạm vi Phase 6:** chỉ tài liệu. Không sửa code nghiệp vụ, không migrate, không đổi dữ liệu live.

## 1. Giới thiệu đề tài

Đề tài xây dựng website bán hàng thời trang **qD Design**. Ứng dụng đang chạy nằm trong thư mục `laravel/`, dùng Laravel 12. Source CodeIgniter 3 đã được gỡ khỏi runtime; bản rollback nằm trong archive được README gốc mô tả.

Hệ thống gồm storefront cho khách và panel quản trị cho nhân viên. Các nghiệp vụ chính đã có trong code: catalog theo biến thể màu/size, giỏ hàng session `custom_cart`, đặt hàng, vòng đời đơn, nhập kho, FIFO, duyệt sản phẩm/giá, RBAC, báo cáo và hỗ trợ AI Gemini.

## 2. Lý do chọn đề tài

Cửa hàng thời trang cần quản lý sản phẩm theo biến thể, tồn kho, giá vốn và đơn hàng trên cùng một hệ thống. Bản CodeIgniter 3 đã có storefront và admin, nhưng các phase sau chuyển runtime sang Laravel 12 để có middleware, service layer, migration có kiểm soát và bộ test tự động.

Lý do kỹ thuật được xác minh từ repository:

- Laravel cung cấp route group, middleware `admin.auth` / `admin.permission` / `customer.auth`, CSRF của framework và PHPUnit.
- Nghiệp vụ kho, đơn hàng, duyệt giá và AI được tách vào service, không nằm hết trong controller.
- Có `TestDatabaseGuard` và `MigrationSafetyGuard` để bảo vệ database `webshop`.

## 3. Mục tiêu

Mục tiêu đã thể hiện trong code và báo cáo phase:

1. Duy trì storefront bán hàng: xem sản phẩm, giỏ sau khi đăng nhập, đặt hàng, tài khoản, voucher, tích điểm.
2. Quản trị catalog, nội dung, đơn hàng, kho và nhân viên theo role Admin / Mod / User.
3. Tính giá vốn theo FIFO từ lớp nhập, không lấy giá bán làm giá vốn.
4. Ghi nhận duyệt sản phẩm và duyệt giá trước khi công khai bán, theo workflow hiện tại.
5. Cung cấp báo cáo doanh thu đơn hoàn thành, COGS và lợi nhuận gộp.
6. Hỗ trợ AI Gemini cho chat và bản nháp mô tả sản phẩm, có người quản trị kiểm tra.
7. Có bộ kiểm thử tự động chạy trên database test, không chạy trên live `webshop`.

## 4. Phạm vi

### Trong phạm vi đã có code

- Storefront: trang chủ, danh mục, tìm kiếm, chi tiết sản phẩm, giỏ và checkout sau đăng nhập, tài khoản, tin tức, trang nội dung, tích điểm, chat AI sau đăng nhập.
- Admin: dashboard, sản phẩm, đề xuất sản phẩm, duyệt giá, đơn hàng, kho, phiếu nhập, đối soát tồn (khi bảng đã có), voucher, báo cáo, export Admin, AI Model Manager, usage dashboard, audit log (khi bảng đã có).
- Database MySQL schema V2 và các migration bổ sung trong `laravel/database/migrations`.

### Ngoài phạm vi hoặc chưa xác minh là đang vận hành

- Lợi nhuận ròng: chưa có dữ liệu chi phí vận hành, vận chuyển, marketing.
- Chi phí AI theo tiền: `config/ai.php` để `usage_pricing` trống.
- GitHub Actions CI: repository không có `.github/workflows`.
- Browser automation trong phiên xác minh Phase 6: không chạy. UI được các phase trước kiểm bằng HTTP Feature Test.
- Live `webshop` chưa có 4 bảng của Phase 2/3/4 vì chưa được phê duyệt migrate.

## 5. Đối tượng sử dụng

| Actor | Cách nhận diện trong hệ thống |
|-------|-------------------------------|
| Guest | Chưa đăng nhập storefront |
| Customer | `users`, guard khách, middleware `customer.auth` cho `/user*` |
| User (nhân viên kho) | `admins.level = 2` |
| Mod | `admins.level = 1` |
| Admin | `admins.level = 0` |

Ý nghĩa role lấy từ `Admin::ROLE_ADMIN = 0`, `ROLE_MOD = 1`, `ROLE_USER = 2`. Không đổi tên hay quyền trong tài liệu này.

## 6. Công nghệ sử dụng

Môi trường đã xác minh trên máy phát triển ngày 2026-12-20:

| Thành phần | Giá trị xác minh |
|------------|------------------|
| OS | Windows |
| Web stack local | ServBay |
| PHP | 8.2.30 |
| Composer | 2.9.5 |
| Laravel | 12.70.0 (`laravel/framework` ^12.0) |
| MySQL | 8.0.46 |
| Node | v24.24.0 |
| npm | 10.9.2 |
| Vite | ^7.0.7 trong `laravel/package.json` |
| PHPUnit | 11.5.57 |
| PDF / Excel | `mpdf/mpdf` 8.2.6, `phpoffice/phpspreadsheet` 5.10.0 |
| AI | Gemini, cấu hình `AI_PROVIDER=gemini` |

README gốc ghi asset storefront/admin nằm ở `assets/` và `public/`, không phụ thuộc bản build Vite. `package.json` vẫn có script `vite build` / `vite`.

## 7. Kiến trúc tổng quan

Trình duyệt gửi HTTP tới Laravel. `routes/web.php` khai báo storefront và admin. Middleware kiểm tra đăng nhập và quyền. Controller gọi service. Service đọc/ghi model Eloquent trên MySQL. Ảnh sản phẩm lưu file, đường dẫn nằm ở `product_images.path`. AI gọi Gemini qua service, key không đưa ra view.

Chi tiết: [04_SYSTEM_ARCHITECTURE.md](04_SYSTEM_ARCHITECTURE.md).

## 8. Những vấn đề của hệ thống cũ

Các điểm dưới đây lấy từ README, route comment và báo cáo phase, không suy diễn thêm:

- Runtime cũ là CodeIgniter 3; URL cũ được giữ để tương thích.
- Route CI3 dùng chung GET/POST; Laravel còn nhiều `Route::match(['get','post'])` để giữ hành vi cũ.
- Một số route admin vẫn đi qua `handlePath` mô phỏng default routing CI3.
- Phân quyền từng bị kiểm chưa đủ ở backend; Phase 0b siết RBAC trên request trực tiếp.
- Test từng có nguy cơ chạm database thật; Phase 0a thêm `TestDatabaseGuard`.
- Báo cáo trước Phase 5 còn nhãn tiền thu, lọc ngày UTC, và chưa lấy COGS từ allocation trên trang report.

Không có số liệu hiệu năng của bản CI3 trong repository để so sánh định lượng.

## 9. Những cải tiến trong hệ thống Laravel

Đã xác minh trên code/báo cáo:

- Laravel 12, Blade, middleware, CSRF web.
- RBAC backend theo `AdminPermission`.
- Vòng đời đơn `pending → confirmed → packed → completed`, hủy khi đủ điều kiện.
- FIFO: lớp `inventory_cost_layers`, phân bổ `order_item_cost_allocations`.
- Duyệt nội dung sản phẩm và duyệt giá bán tách bước.
- Đối soát tồn: kiểm đếm không đổi tồn; Admin duyệt mới điều chỉnh. Bảng này **chưa có trên live**.
- Audit log append-only. Bảng này **chưa có trên live**; service bỏ qua ghi nếu bảng chưa tồn tại.
- Báo cáo Phase 5: doanh thu đơn `completed`, lọc ngày Asia/Saigon, COGS từ allocation, lợi nhuận gộp tách khỏi tiền đã thu.
- AI Model Manager, usage log, bản nháp mô tả sản phẩm.
- PHPUnit mặc định sqlite `:memory:`; MySQL test chỉ `webshop_variant_checkout_e2e_test`.

## 10. Kết quả xác minh khác với giả định thuận tiện

| Hạng mục | Kết quả xác minh 2026-12-20 |
|----------|-----------------------------|
| Checkout trên working tree | `CheckoutService` chỉ nhận COD; view checkout chỉ còn radio COD |
| Checkout trên commit Phase 5 `97dd10e` | Vẫn còn chuyển khoản/QR và route SePay/VNPay |
| Live `payments.method` | Enum vẫn gồm `cod`, `bank_transfer`, `vnpay`; dữ liệu live có `cod` và `bank_transfer` |
| Live schema | 41 bảng; thiếu `order_status_histories`, `inventory_reconciliations`, `inventory_reconciliation_lines`, `admin_audit_logs` |
| Test DB | 45 bảng, có 4 bảng trên |
| Model Gemini mặc định live | `ai_models.model_id = gemini-3.5-flash`, `is_default = 1` |
| `.env.example` | `GEMINI_MODEL=gemini-3.1-flash-lite` |
| `config/ai.php` fallback | `gemini-3.5-flash-lite` |
| README `laravel/README.md` | Còn ghi một lần migrate áp dụng 8 migration; repository hiện có nhiều migration hơn |
| Full PHPUnit gần nhất | Báo cáo Phase 5: 512 passed, 0 failed, 0 skipped, 3436 assertions. Phase 6 không chạy lại full suite |

Tài liệu chức năng mô tả checkout theo **runtime working tree hiện tại là COD**. Phần lệch với commit HEAD được ghi ở [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md) và [12_FINAL_DOCUMENTATION_AUDIT.md](12_FINAL_DOCUMENTATION_AUDIT.md). Cổng SePay/VNPay/QR không được mô tả là chức năng đang phục vụ đặt hàng mới trên runtime hiện tại.

## 11. Tài liệu liên quan

- [02_REQUIREMENT_ANALYSIS.md](02_REQUIREMENT_ANALYSIS.md)
- [03_USE_CASES.md](03_USE_CASES.md)
- [04_SYSTEM_ARCHITECTURE.md](04_SYSTEM_ARCHITECTURE.md)
- [05_DATABASE_DESIGN.md](05_DATABASE_DESIGN.md)
- [06_BUSINESS_PROCESSES.md](06_BUSINESS_PROCESSES.md)
- [07_FEATURE_DOCUMENTATION.md](07_FEATURE_DOCUMENTATION.md)
- [08_TESTING_DOCUMENTATION.md](08_TESTING_DOCUMENTATION.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)
- [10_INSTALLATION_GUIDE.md](10_INSTALLATION_GUIDE.md)
- [11_DEFENSE_QA.md](11_DEFENSE_QA.md)
- [12_FINAL_DOCUMENTATION_AUDIT.md](12_FINAL_DOCUMENTATION_AUDIT.md)
- [WEBSHOP_GRADUATION_DEFENSE_SLIDES.md](WEBSHOP_GRADUATION_DEFENSE_SLIDES.md)

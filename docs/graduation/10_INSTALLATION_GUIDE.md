# 10 — Hướng dẫn cài đặt và sử dụng

**Ngày xác minh môi trường:** 2026-12-20 (Asia/Saigon)  
Tài liệu này không chứa mật khẩu, API key, token hay `.env` thật.

## 1. Môi trường đã xác minh

| Thành phần | Giá trị |
|------------|---------|
| Hệ điều hành | Windows |
| Local stack | ServBay |
| PHP | 8.2.30 |
| Composer | 2.9.5 |
| Laravel | 12.70.0 |
| MySQL | 8.0.46 |
| Node | v24.24.0 |
| npm | 10.9.2 |
| Vite | ^7.0.7 |

## 2. Cài đặt môi trường mới

Làm trên database development riêng. Không dùng `webshop` live.

### 2.1 Clone

```bash
git clone <URL_REPOSITORY> webshop
cd webshop/laravel
```

Không ghi URL nội bộ kèm credential.

### 2.2 Dependencies

```bash
composer install
npm install
```

### 2.3 `.env` mẫu

```bash
copy .env.example .env
php artisan key:generate
```

Sửa các khóa sau bằng giá trị máy local, không commit `.env`:

```
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=webshop_local
DB_USERNAME=root
DB_PASSWORD=
AI_PROVIDER=gemini
GEMINI_API_KEY=
GEMINI_MODEL=gemini-3.5-flash-lite
```

`.env.example` đang để `DB_DATABASE=webshop` và `GEMINI_MODEL=gemini-3.1-flash-lite`. Khi cài mới, đổi tên DB sang database development riêng. Model production live hiện là `gemini-3.5-flash`; không copy cấu hình live vào tài liệu.

Để trống `GEMINI_API_KEY` nếu chưa có key. Không dán key vào chat hay tài liệu.

### 2.4 Tạo database development

Tạo MySQL database trống, ví dụ `webshop_local`. Không import dump production vào hướng dẫn này.

### 2.5 Migration trên môi trường mới đã xác minh

Chỉ chạy khi `.env` **không** trỏ `webshop`:

```bash
php artisan webshop:migration-status
php artisan migrate
```

`MigrationSafetyGuard` chặn migrate trên `webshop` nếu thiếu cờ hiểu rủi ro. Không đặt các cờ đó trong `.env`. Không chạy `migrate:fresh` trên live.

README cũ ghi 8 migration. Repo hiện có thêm migration FIFO, submission, order history, reconciliation, audit. Database trống cần chạy đủ migration hiện có.

Phase 6 không chạy migration.

### 2.6 Build frontend

```bash
npm run build
```

README ghi storefront/admin dùng asset tĩnh trong `assets/` và `public/`. Vẫn có thể build Vite theo `package.json`.

### 2.7 Chạy Laravel

```bash
php artisan serve
```

Hoặc cấu hình virtual host ServBay trỏ `laravel/public`.

### 2.8 Tài khoản quản trị trên môi trường demo

`DatabaseSeeder` hiện chỉ tạo user mẫu `test@example.com`, không tạo admin.

Trên database demo trống:

1. Tự tạo một dòng `admins` bằng công cụ local.
2. `password_hash` phải là hash Laravel/bcrypt, không lưu mật khẩu thô.
3. `level = 0` cho Admin demo.
4. Không dùng tài khoản live, không ghi mật khẩu vào tài liệu.

Không tạo dữ liệu mẫu trên live `webshop`.

### 2.9 Chạy test an toàn

```bash
php vendor/bin/phpunit
```

Mặc định sqlite `:memory:`. Test MySQL chỉ được dùng `webshop_variant_checkout_e2e_test`. Nếu guard thấy `webshop`, test phải dừng.

Không chạy PHPUnit khi `.env` bị PHPUnit đọc nhầm thành DB test. Không đổi `TestDatabaseGuard`.

## 3. Hướng dẫn sử dụng

### 3.1 Guest

1. Mở trang chủ.
2. Vào danh mục, `/ban-chay`, `/moi`, `/khuyen-mai` hoặc `/tim-kiem`.
3. Lọc size/màu nếu listing hỗ trợ.
4. Mở chi tiết `{slug}-p{id}`, chọn màu/size.
5. Đăng ký `/dang-ky` hoặc đăng nhập `/dang-nhap`.
6. Sau khi đăng nhập mới thêm được giỏ `/gio-hang` và đặt hàng.

### 3.2 Customer

1. Đăng nhập.
2. Quản lý tài khoản tại `/user`.
3. Kiểm giỏ, vào `/thanh-toan`.
4. Runtime hiện tại chỉ COD. Nhập địa chỉ, áp voucher nếu có.
5. Theo dõi đơn trong tài khoản.
6. Hủy khi đơn còn `pending` hoặc `confirmed`.
7. Xem tích điểm `/tich-diem`.
8. Lịch sử trạng thái chỉ có khi database đã có `order_status_histories`. Live hiện chưa có bảng này.

### 3.3 Nhân viên kho — User

1. Đăng nhập `/admin/login`.
2. Xem tồn kho, tồn thấp, phiếu nhập, biến động kho.
3. Không nhập hàng, không kiểm đếm, không duyệt điều chỉnh, không xử lý đơn, không vào CMS.

### 3.4 Mod

1. Đăng nhập panel.
2. Đề xuất sản phẩm, quản lý nội dung/sản phẩm theo quyền staff.
3. Xử lý đơn: xác nhận, giao, hoàn thành, hủy khi chưa packed/completed.
4. Nhập hàng, lập phiếu kiểm đếm.
5. Xem báo cáo, quản lý AI.
6. Không duyệt nội dung/giá, không publish, không duyệt điều chỉnh kho, không export, không xem audit log, không quản lý voucher/nhân viên.

### 3.5 Admin

1. Quản lý nhân viên.
2. Duyệt nội dung đề xuất, duyệt giá, publish khi đủ điều kiện.
3. Duyệt phiếu đối soát khi bảng đã có trên database đang dùng.
4. Xem audit log khi bảng đã có.
5. Xem báo cáo và export.
6. Quản lý voucher.
7. Cấu hình AI, xem usage, tạo bản nháp mô tả rồi tự kiểm tra trước khi lưu.

## 4. Việc không làm theo hướng dẫn này

- Không trỏ `.env` demo vào live rồi migrate.
- Không chạy lệnh xóa database.
- Không đưa secret vào slide hoặc báo cáo.

## Liên kết

- [01_PROJECT_OVERVIEW.md](01_PROJECT_OVERVIEW.md)
- [08_TESTING_DOCUMENTATION.md](08_TESTING_DOCUMENTATION.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)

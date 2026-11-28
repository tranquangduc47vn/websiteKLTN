# WebShop

Ứng dụng Laravel của cửa hàng. Hướng dẫn đầy đủ nằm ở [README gốc](../README.md).

## Cài đặt

```bash
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Điền `DB_PASSWORD` và `GEMINI_API_KEY` trong `.env`. Không commit `.env`.

Database `webshop` đã có schema V2. `php artisan migrate` bị `MigrationSafetyGuard` chặn trên database này. Xem trạng thái bằng `php artisan webshop:migration-status`. Không chạy `migrate:fresh` trên `webshop`.

**Database trống (developer mới):** tạo MySQL database mới (ví dụ `webshop_local`), đặt `DB_DATABASE` trong `.env`, rồi chạy `php artisan migrate`. Một lần chạy sẽ áp dụng 8 migration (baseline V2 từ `database/schema/v2-baseline.sql` + VNPay, AI Model Manager, idle chat, duyệt giá bán, FIFO, `ai_usage_logs`). Không import dump production.

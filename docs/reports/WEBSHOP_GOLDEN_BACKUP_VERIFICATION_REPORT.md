# Webshop — Golden Backup Verification

**Ngày:** 2026-12-20  
**Phạm vi:** tạo và xác minh full dump từ MySQL live `webshop`  
**Kết luận:** **PASS WITH WARNINGS**

Không thực hiện: DROP/TRUNCATE/DELETE trên live, migration, seed, PHPUnit, đổi `.env`, xóa backup cũ, xóa database thử nghiệm, cleanup.

Credentials không ghi trong báo cáo này.

---

## 1. Thời điểm backup

| Mục | Giá trị |
|-----|---------|
| Preflight | 2026-12-20 12:00:01 +07 |
| Bắt đầu dump | 2026-12-20 12:00:30 +07 |
| Dump completed (footer file) | **2026-12-20 12:00:31** |
| Restore rehearsal | 2026-12-20 12:01:25–12:01:27 +07 |
| Kiểm tra cuối | 2026-12-20 12:02 +07 |

Live không đổi giữa preflight, dump và restore: schema hash và counts hash giữ nguyên.

---

## 2. Database nguồn

| Mục | Giá trị |
|-----|---------|
| Host | `127.0.0.1:3306` |
| `DB_DATABASE` | `webshop` |
| `SELECT DATABASE()` | `webshop` |
| Server | MySQL **8.0.46** |
| Client dump/restore | MySQL **8.0.46** (`C:\ServBay\packages\mysql\8.0\bin\`) |
| Charset / collation server | `utf8mb4` / `utf8mb4_0900_ai_ci` |
| GTID | `OFF` |
| Engine | 41/41 bảng **InnoDB** |
| Dung lượng live | **2,048,000** bytes |

Phương pháp dump: `mysqldump --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --no-tablespaces --set-gtid-purged=OFF`.

`--single-transaction` giữ snapshot nhất quán trên InnoDB, không khóa ghi kéo dài và không sửa database nguồn.

File dump:

`D:\webshop\laravel\database\backups\webshop_golden_20261220.sql`

Đường dẫn tương đối Laravel: `database/backups/webshop_golden_20261220.sql`.

---

## 3. Tổng số bảng

**41** bảng trên live, trong dump, và sau restore.

Có `product_variant_expansions`.

Không có view, trigger, routine, event, hay CHECK constraint.

Indexes: **143** dòng `information_schema.STATISTICS`.  
Foreign keys: **44** constraint.

Danh sách bảng:

`admins`, `ai_conversations`, `ai_faqs`, `ai_feature_bindings`, `ai_messages`, `ai_models`, `ai_settings`, `ai_usage_logs`, `banners`, `categories`, `colors`, `content_pages`, `inventory_cost_layers`, `migrations`, `order_item_cost_allocations`, `order_items`, `orders`, `password_resets`, `payments`, `point_logs`, `product_images`, `product_reviews`, `product_sale_price_history`, `product_submission_history`, `product_variant_cost_price_history`, `product_variant_expansions`, `product_variants`, `products`, `sizes`, `sliders`, `stock_movements`, `stock_receipt_items`, `stock_receipts`, `stores`, `suppliers`, `user_addresses`, `user_phones`, `user_saved_carts`, `users`, `voucher_uses`, `vouchers`.

---

## 4. Tổng số bản ghi

**346** bản ghi trên live trước dump, sau dump, và sau restore.

Xác nhận cổng: `products=14`, `orders=0`.

| Bảng | Live | Restore |
|------|-----:|--------:|
| admins | 3 | 3 |
| ai_conversations | 1 | 1 |
| ai_faqs | 0 | 0 |
| ai_feature_bindings | 3 | 3 |
| ai_messages | 3 | 3 |
| ai_models | 1 | 1 |
| ai_settings | 2 | 2 |
| ai_usage_logs | 15 | 15 |
| banners | 6 | 6 |
| categories | 23 | 23 |
| colors | 12 | 12 |
| content_pages | 11 | 11 |
| inventory_cost_layers | 51 | 51 |
| migrations | 13 | 13 |
| order_item_cost_allocations | 0 | 0 |
| order_items | 0 | 0 |
| orders | 0 | 0 |
| password_resets | 0 | 0 |
| payments | 0 | 0 |
| point_logs | 0 | 0 |
| product_images | 41 | 41 |
| product_reviews | 0 | 0 |
| product_sale_price_history | 9 | 9 |
| product_submission_history | 10 | 10 |
| product_variant_cost_price_history | 15 | 15 |
| product_variant_expansions | 0 | 0 |
| product_variants | 95 | 95 |
| products | 14 | 14 |
| sizes | 5 | 5 |
| sliders | 3 | 3 |
| stock_movements | 0 | 0 |
| stock_receipt_items | 0 | 0 |
| stock_receipts | 0 | 0 |
| stores | 4 | 4 |
| suppliers | 2 | 2 |
| user_addresses | 1 | 1 |
| user_phones | 1 | 1 |
| user_saved_carts | 1 | 1 |
| users | 1 | 1 |
| voucher_uses | 0 | 0 |
| vouchers | 0 | 0 |
| **Tổng** | **346** | **346** |

Counts SHA-256 live và restore: `fa203264c4dfecb92e934cf666b48fc8ae5440b94d91b40282614ba2a8c48c1d`.

---

## 5. Dung lượng file

**124,513 bytes**.

Dump đọc được, có header `-- MySQL dump 10.13 Distrib 8.0.46`, `-- Host: 127.0.0.1 Database: webshop`, và footer `-- Dump completed on 2026-12-20 12:00:31`.

Dump **không** chứa `CREATE DATABASE`, `DROP DATABASE`, hay `USE webshop`. Restore chỉ định database đích trên client: `webshop_golden_restore_test`.

---

## 6. SHA-256

`64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2`

Checksum giữ nguyên sau integrity check, sau restore, và ở lần kiểm tra cuối. Windows `Get-FileHash` khớp cùng giá trị.

Backup lịch sử `laravel/storage/backup_verification/webshop_full_20261128-101000.sql` vẫn còn, SHA-256 không đổi:

`5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b`

---

## 7. Kết quả integrity verification

**PASS**

| Kiểm tra | Kết quả |
|----------|---------|
| File đọc được, không rỗng | PASS |
| 41 `CREATE TABLE`, khớp danh sách live | PASS |
| Có `product_variant_expansions` | PASS |
| 27 bảng có dữ liệu đều có `INSERT` | PASS |
| 44 foreign key trong dump | PASS |
| Trigger / routine / event = 0, khớp live | PASS |
| Cấu trúc Laravel: `migrations`, `users`, `password_resets`, `admins` | PASS |
| `products` PRIMARY KEY, `product_variants_sku_unique` | PASS |
| `fk_payments_order` | PASS |
| Index `product_variant_expansions_product_id_status_index` | PASS |
| Không `USE webshop` / không `CREATE DATABASE` | PASS |
| mysqldump exit code 0, stderr rỗng | PASS |

14 bảng rỗng không có `INSERT`, đúng với `COUNT(*)=0` trên live.

---

## 8. Kết quả isolated restore

**PASS**

| Mục | Giá trị |
|-----|---------|
| Database phụ | `webshop_golden_restore_test` |
| Tạo mới | Có. Trước đó database này chưa tồn tại |
| Bảng trước restore | **0** |
| Restore vào `webshop` | **Không** |
| `SELECT DATABASE()` sau restore | `webshop_golden_restore_test` |
| Import exit code | **0** |
| Bảng sau restore | **41** |
| Database thử nghiệm | **Giữ lại**, chờ phê duyệt dọn dẹp |

Live sau restore vẫn `webshop`, 41 bảng, 346 bản ghi, `products=14`, `orders=0`. Schema hash live không đổi: `dc1e104670dca482df16fadac21efde592f36ee09f3fb6b11bcca7ab05229835`.

---

## 9. So sánh trước và sau restore

| Hạng mục | Live | Restore | Khớp |
|----------|------|---------|------|
| Database | `webshop` | `webshop_golden_restore_test` | tách biệt |
| Số bảng | 41 | 41 | Có |
| Tổng bản ghi | 346 | 346 | Có |
| `products` | 14 | 14 | Có |
| `product_variants` | 95 | 95 | Có |
| `orders` | 0 | 0 | Có |
| `payments` | 0 | 0 | Có |
| `inventory_cost_layers` | 51 | 51 | Có |
| `product_variant_expansions` | 0 | 0 | Có |
| Indexes (`STATISTICS`) | 143 | 143 | Có, hash khớp |
| Foreign keys | 44 | 44 | Có, hash khớp |
| Cột `information_schema.COLUMNS` | 397 | 397 | Có |
| AUTO_INCREMENT | khớp | khớp | Có |
| Trigger | 0 | 0 | Có |
| CHECK constraint | 0 | 0 | Có |

Columns SHA-256 live và restore:

`f27fec8347bd18b65f57a1b6d4f6178609a554ca80aac4f181619d1203cdbf68`

`SHOW CREATE TABLE` khác văn bản trên 14 bảng. Khác biệt duy nhất là MySQL ghi thêm `CHARACTER SET utf8mb4` trên một số cột sau restore. Sau khi bỏ cụm đó, SQL khớp. `information_schema.COLUMNS` xác nhận charset/collation từng cột giống live.

---

## 10. Kết luận

# **PASS WITH WARNINGS**

Full dump live `webshop` ngày 2026-12-20 và restore rehearsal trên database phụ đều thành công. Đủ điều kiện **đề xuất** file sau làm Golden Backup chính thức:

`D:\webshop\laravel\database\backups\webshop_golden_20261220.sql`

SHA-256: `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2`

### Cảnh báo còn lại

1. Snapshot này phản ánh live hiện tại: `orders=0`, `payments=0`, `order_items=0`, `users=1`. Đây không phải dữ liệu đơn hàng lịch sử trong backup 2026-11-28.
2. `SHOW CREATE TABLE` không byte-identical trên 14 bảng vì cách MySQL hiển thị `CHARACTER SET`. Cấu trúc cột, index, FK và AUTO_INCREMENT khớp.
3. Dump chứa `DROP TABLE IF EXISTS` theo mặc định mysqldump. Chỉ restore vào database phụ trống. Không import file này vào live `webshop`.
4. Backup cũ chưa xóa. Database `webshop_golden_restore_test` vẫn giữ.
5. Chưa có bản sao off-site.
6. File dump chứa hash mật khẩu và dữ liệu khách. Không đưa nội dung dump vào kênh công khai.

### Việc chưa làm, đúng yêu cầu dừng sau Phase 5

- Không xóa backup cũ.
- Không xóa `webshop_golden_restore_test`.
- Không cleanup.

Chờ phê duyệt riêng trước khi dọn backup cũ hoặc database thử nghiệm.

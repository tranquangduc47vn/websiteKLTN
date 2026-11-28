# Webshop Production — Backup & Restore Verification (EXECUTE)

**Ngày thực hiện:** 2026-11-28  
**Kết luận:** **PASS**

**Artifact JSON:** `laravel/storage/webshop_production_backup_verification.json`  
**Orchestration:** `laravel/storage/framework/webshop_production_backup_verification.php`

---

## 1. Preflight

| Kiểm tra | Kết quả |
|----------|---------|
| MySQL version (server) | **8.0.46** |
| Laravel `DB_DATABASE` | `webshop` |
| `SELECT DATABASE()` | `webshop` |
| Host | `127.0.0.1` |
| Xác nhận tên production | **PASS** (cùng tên DB được cấu hình cho production trong repo) |
| Số bảng | **34** |
| Dung lượng DB | **~1.5 MB** |
| Thư mục backup | `laravel/storage/backup_verification` (writable) |
| Dung lượng ổ đĩa trống | **~87.1 GB** |
| `mysqldump` | **MySQL 8.4.8** — `C:\ServBay\packages\mysql\current\bin\mysqldump.exe` |
| `mysql` client | **MySQL 8.4.8** — cùng ServBay package |
| Quyền backup/restore | Đủ trên instance local (tạo DB phụ + dump) |

**Ghi chú môi trường:** Lần chạy này xác minh trên **instance MySQL mà `.env` đang trỏ tới** (127.0.0.1). Nếu production vận hành trên **máy chủ remote khác**, cần **lặp lại** quy trình tương tự trên host đó sau phê duyệt ops (không thay thế bằng kết quả local).

**Credentials:** Không ghi trong báo cáo; dump dùng `MYSQL_PWD` qua process (không lưu trong script/report).

---

## 2. Backup production

| Mục | Giá trị |
|-----|---------|
| Phương pháp | **`mysqldump --single-transaction`** (+ routines, triggers) |
| Exit code | **0** |
| File (mới, không ghi đè backup cũ) | `laravel/storage/backup_verification/webshop_full_20261128-101000.sql` |
| Kích thước | **148,636** bytes |
| SHA-256 | `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b` |
| Timestamp | `20261128-101000` |
| MySQL tại thời điểm backup | 8.0.46 |
| File rỗng? | **Không** — readable, có DDL + dữ liệu |

**Lần chạy trước (10:07):** file `…100722.sql` (PDO / SHA khác) — **được giữ nguyên**, không xóa.

**Không thực hiện:** migration, purge, DML trên `webshop`.

---

## 3. Restore rehearsal

| Mục | Giá trị |
|-----|---------|
| DB đích | `webshop_backup_verify_20261128-101000` |
| Bảng trước restore trên đích | **0** (DB mới / trống) |
| Restore vào `webshop`? | **Không** |
| Nguồn restore | **Đúng file** `webshop_full_20261128-101000.sql` |
| Phương pháp | `mysql` CLI import |
| Exit code | **0** |
| Số bảng sau restore | **34** (= live) |
| Index mẫu (`orders`) | **4** index statistics |

### Row counts đối chiếu (live vs restore)

| Bảng | Live | Restore |
|------|------|---------|
| users | 2 | 2 |
| products | 13 | 13 |
| product_variants | 86 | 86 |
| orders | 29 | 29 |
| order_items | 36 | 36 |
| payments | 29 | 29 |
| migrations | 2 | 2 |
| ai_models | 2 | 2 |
| ai_feature_bindings | 3 | 3 |

**SHA-256 payload counts:** `368080b9f11851e390e99557af9ba6db5bd8f132bb6ccb900afd473d61e901e5` — **khớp** live ↔ restore.

**Sau kiểm tra:** `webshop` vẫn `orders=29`, `products=13`.

---

## 4. Kết quả từng bước

| Bước | Trạng thái |
|------|------------|
| 1 Preflight | ✓ |
| 2 Backup | ✓ (mysqldump MySQL 8.4) |
| 3 Restore rehearsal | ✓ (từ file SQL) |
| 4 Báo cáo | ✓ |

### Chưa thực hiện (cần phê duyệt)

- Backup **trên máy chủ production remote** (nếu khác 127.0.0.1).
- Lưu file backup vào kho off-site doanh nghiệp (chỉ mới lưu local `backup_verification`).

---

## 5. Ràng buộc đã tuân thủ

- Không migration / purge / DML live.
- Không ghi đè `webshop`.
- Không xóa backup cũ.
- Không thay đổi Gemini / API key.
- Không triển khai AI Usage Dashboard.

---

## 6. Tiêu chí kết luận

**PASS** — Backup đầy đủ bằng `mysqldump --single-transaction`, checksum hợp lệ, restore độc lập từ **cùng file backup** thành công, counts khớp.

**Điều kiện tiếp theo (ngoài scope):** Phê duyệt ops + (nếu cần) lặp backup/restore trên host production thật trước migrate `ai_usage_logs`.
# Webshop — Kiểm kê backup database (Giai đoạn 1–3)

**Ngày:** 2026-12-20  
**Phạm vi:** `D:\webshop`  
**Trạng thái:** Chỉ kiểm kê và đề xuất. **Chưa xóa file nào.**  
**Chờ phê duyệt** trước Giai đoạn 4.

Không thực hiện: xóa file, DROP/TRUNCATE/DELETE, migration, seed, PHPUnit, đổi `.env`, đổi schema, ghi đè backup.

Đối chiếu live chỉ đọc: `SELECT DATABASE()`, `SHOW TABLES`, `COUNT(*)` trên `webshop`.

---

## 1. Tổng số file backup trước khi dọn

| Nhóm | Số file | Dung lượng |
|------|---------|------------|
| File dump `.sql` ứng viên backup | **29** | **3,205,453 bytes** (~3.06 MB) |
| File sidecar `.sql.err` rỗng | 3 | 0 bytes |
| File rỗng rehearsal | đã tính trong 29 | 0 bytes |

Không có file `.sql.gz`, `.dump`.

### File đã kiểm tra nhưng không xếp vào backup database

| Đường dẫn | Lý do giữ ngoài phạm vi xóa backup |
|-----------|-------------------------------------|
| `D:\webshop\laravel\database\schema\v2-baseline.sql` | Schema-only baseline của source, không có `INSERT` |
| `D:\webshop\databaseaddphpmyadmin\local_for_hosting.sql` | Script dữ liệu một phần, không phải full dump |
| `D:\webshop\databaseaddphpmyadmin\fix_hosting_urls.sql` | Script `UPDATE` URL hosting |
| `D:\webshop\laravel\resources\views\layouts\admin\message.blade.php.bak` | Backup view Blade, không phải database |
| `D:\webshop\laravel\vendor\laravel\sail\database\pgsql\create-testing-database.sql` | File vendor |

Các báo cáo SHA-256 hiện có được giữ, gồm `docs/reports/WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md` và `docs/reports/WEBSHOP_EMERGENCY_RECOVERY_R2B_GATE_6D_1_BACKUP_REPORT.md`.

---

## 2. Tổng dung lượng trước khi dọn

**3,205,453 bytes** cho 29 file dump `.sql`.

Sidecar `.err` không làm tăng dung lượng.

---

## 3. Kiểm kê chi tiết

Cột **Bảng** = số `CREATE TABLE` đọc được trong file.  
**Tình trạng:** hợp lệ = dump đọc được, có header và hoàn tất hoặc cấu trúc rõ; chưa xác minh = đọc được nhưng chưa restore trong lần này; lỗi = dump thất bại / rỗng / không có bảng.

| Đường dẫn | Bytes | Sửa lần cuối | SHA-256 | DB nguồn | Bảng | INSERT tables | Tình trạng |
|-----------|------:|--------------|---------|----------|------:|--------------:|-----------|
| `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql` | 148636 | 2026-11-28 17:10:00 | `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b` | `webshop` | 34 | 34 | Hợp lệ, full dump lịch sử, SHA khớp báo cáo 2026-11-28 |
| `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql` | 148636 | 2026-11-28 17:14:51 | `0f4aae3477ad218047259fc2f17abe56a637791a490bccf7b33305518d1ea4bf` | `webshop` | 34 | 34 | Hợp lệ; nội dung trùng bản 101000, chỉ khác dòng `Dump completed` |
| `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql` | 148636 | 2026-11-28 17:15:09 | `d7949b178d3a92275b9707fa67031dcc93174c787ebf10300ea3d249627948a7` | `webshop` | 34 | 34 | Hợp lệ; nội dung trùng bản 101000, chỉ khác dòng `Dump completed` |
| `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-100722.sql` | 74 | 2026-11-28 17:07:22 | `08e2035a4002801598053a78b1cb7c6b8e88a0ebebeb751eebbedbd8bc20377b` | — | 0 | 0 | Lỗi: mysqldump không chạy được |
| `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql.err` | 0 | 2026-11-28 17:10:00 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | 0 | Sidecar rỗng |
| `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql.err` | 0 | 2026-11-28 17:14:51 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | 0 | Sidecar rỗng |
| `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql.err` | 0 | 2026-11-28 17:15:08 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | 0 | Sidecar rỗng |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase8.sql` | 158281 | 2026-11-28 20:20:35 | `4f07d8a307c7f8cf3d419451dfd124394a5452c2892f3a4821c9b74855b21df6` | `webshop_submission_staging` | 35 | 35 | Hợp lệ, staging |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase9.sql` | 164210 | 2026-11-28 20:31:28 | `ed3fc59342c387a6c892472bdc275dac062dcdffc5702bc00c621eb28d389d2d` | `webshop_submission_staging` | 37 | 35 | Hợp lệ, staging |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_post_phase9.sql` | 170392 | 2026-11-28 20:36:47 | `d067e41efae9eda6a1dfae45ba32389d5c2e13e256442f925f94f78076edeaba` | `webshop_submission_staging` | 38 | 36 | Hợp lệ, staging |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143237.sql` | 100 | 2026-11-28 21:32:37 | `a521d73ab2f41e6520a0a1e2f22ca6458d4e43622aa59cc6a9b002bfea8ca274` | — | 0 | 0 | Lỗi: mysqldump không có trong PATH |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143320.sql` | 116 | 2026-11-28 21:33:20 | `ece060a07a63899bf832fe5e1c94a5868a4bfd0cbf3c934503e58b725a22e262` | — | 0 | 0 | Lỗi: access denied |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143334.sql` | 172579 | 2026-11-28 21:33:35 | `012c3ff3ebddfdf080d6287e4504dba87962741773984ccc8853ce0a4e07f4e3` | `webshop_submission_staging` | 38 | 37 | Hợp lệ, staging |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143803.sql` | 180398 | 2026-11-28 21:38:04 | `ca1ad5a4b153f73dc197d1a1d702328b78f1d7b3ff805707d50c63585bf4699d` | `webshop_submission_staging` | 40 | 37 | Hợp lệ, staging; có warning password trên command line |
| `D:\webshop\laravel\storage\backup_rehearsal\staging_rehearsal_20261128-100535.sql` | 0 | 2026-11-28 17:05:35 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | 0 | Lỗi: file rỗng |
| `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T154205Z.sql` | 61651 | 2026-11-28 22:42:05 | `d187bb0a91d3a5a5b9cb4cc925dfe32f223de1e57c94a409c0e01895ccd0e635` | `webshop` | 40 | 5 | Hợp lệ về cấu trúc; catalog lúc dump đang trống; SHA khớp Gate 6D.1 |
| `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T161142Z.sql` | 98624 | 2026-11-28 23:11:43 | `202328de17d85a51fb811c9855e1dceeaa1c33e9603fa79f2587b2c4464eaa48` | `webshop` | 40 | 18 | Đọc được, recovery sau import một phần; chưa restore trong lần này |
| `D:\webshop\databaseaddphpmyadmin\webshop.sql` | 99646 | 2026-08-09 14:58:57 | `f61592daf4da41a1577646494e06051772f29ebc141560953f7fe749275935bd` | phpMyAdmin, không ghi tên DB ở header | 29 | 28 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\webshop_backup_20261020-165552.sql` | 104790 | 2026-10-20 23:55:52 | `982dc61cb03bb42b6a55ada479a1a1cc264dfc6e0812f1f1e727792aaf6b59bd` | `webshop` | 30 | 30 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\webshop_live_pre_v2_cutover_20261021-064901.sql` | 105050 | 2026-10-21 06:49:01 | `08a64e2d8f4e45a93545791abee13297f947750b9ea1047687335ce8e7f9e164` | `webshop` | 30 | 30 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\webshop_v2.sql` | 187311 | 2026-10-20 23:49:54 | `bed758c69245320cd45ef091ff14559f4efb81fbbb1d85d97713b65927d49350` | `webshop_v2` | 32 | nhiều INSERT | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_v2_post_cutover_20261021-121200.sql` | 122823 | 2026-10-21 12:12:00 | `d0854cbca27f483c21decc11baa7ef0371b05406fab6f49d57b3f516c5b3abc1` | `webshop` | 32 | 31 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_legacy_pre_v2_20261021-060713.sql` | 105134 | 2026-10-21 13:07:13 | `6d75b98d71e39c4072666c54ac8b40e65cc9eb9bc249f4cc4f78c84db0a738b3` | `webshop_legacy_pre_v2` | 30 | 30 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_phase2_audit_20261021-060713.sql` | 135599 | 2026-10-21 13:07:14 | `5332b40a96e7c7881619e74d8f3abf5146ca6641a82862ca228b688580e1fe9a` | `webshop_phase2_audit` | 32 | 31 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_restore_phase8a_20261021_121200_20261021-060713.sql` | 123226 | 2026-10-21 13:07:14 | `9b0df18b86580b5682ee4c2fc36c7ed8872bc6dca5849cc5daf6b84c0c7ffdec` | `webshop_restore_phase8a_20261021_121200` | 32 | 31 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_v2_migration_20261021-060713.sql` | 122595 | 2026-10-21 13:07:14 | `b79468e031c2d8cc54731935df7e650c98d81fb65b4dad3b21d7f1cca160037f` | `webshop_v2_migration` | 32 | 31 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\phase9c_webshop_v2_cutover_20261021-140646.sql` | 1626 | 2026-10-21 21:06:52 | `152babdcf9531466d9829ce8843e067c346b86f6ca8e5cd8a4ac56e5ee219594` | `webshop_v2_cutover` | 0 | 0 | Dump hoàn tất nhưng không có bảng |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261126-151831.sql` | 120737 | 2026-11-26 22:18:32 | `b220d60f485216937f25aa2194c6148f24814f3045c868c14abd4521b5232f29` | `webshop` (PDO logical backup) | 32 | 32 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_live_ai_model_20261126-152419.sql` | 120721 | 2026-11-26 22:24:19 | `e4a17478c0e59327fa79ab7acb018720a862ca91ad37e4978c4f8a75a643ad6f` | `webshop` (PDO logical backup) | 32 | 32 | Chưa xác minh restore |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql` | 133704 | 2026-11-27 22:52:44 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `webshop` (PDO logical backup) | 34 | 35 | Chưa xác minh restore; trùng SHA với file FIFO cùng ngày |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql` | 133704 | 2026-11-27 22:52:45 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `webshop` (PDO logical backup) | 34 | 35 | Trùng SHA-256 chính xác với file ngay trên |
| `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261128-100722.sql` | 136454 | 2026-11-28 17:07:22 | `8a4a354f1fd81c1dcf8d50258debc60584ebc900643679de87676ba852935919` | `webshop` (PDO logical backup) | 34 | 35 | Chưa xác minh restore; khác file lỗi 74-byte cùng timestamp |

Ngày tạo trên NTFS trùng hoặc sát ngày sửa với các dump; báo cáo dùng LastWriteTime.

---

## 4. Đối chiếu live `webshop` (chỉ đọc, 2026-12-20)

| Mục | Live hiện tại | Backup lịch sử `...101000.sql` | Recovery `...T154205Z.sql` | Recovery `...T161142Z.sql` |
|-----|---------------|--------------------------------|----------------------------|----------------------------|
| Số bảng | **41** | 34 | 40 | 40 |
| `products` | 14 | 13 theo báo cáo restore 2026-11-28 | 0 lúc dump | có dữ liệu sản phẩm |
| `orders` | **0** | 29 theo báo cáo restore 2026-11-28 | không có INSERT orders | không có INSERT orders |
| `users` | 1 | 2 theo báo cáo restore 2026-11-28 | không có INSERT users | có |
| `admins` | 3 | có | 1 | có |
| `product_variants` | 95 | 86 theo báo cáo restore 2026-11-28 | không có INSERT variants | có |

Bảng live có thêm so với dump 40 bảng: `product_variant_expansions`.

Dump `webshop_full_20261128-101000.sql` **không** chứa các bảng phát sinh sau đó, gồm `ai_usage_logs`, `inventory_cost_layers`, `order_item_cost_allocations`, `product_sale_price_history`, `product_submission_history`, `product_variant_cost_price_history`, `product_variant_expansions`.

---

## 5. Golden Backup

**Chưa chọn Golden Backup cuối cùng.**

Lý do dừng, đúng yêu cầu “không tự ý chọn nếu chưa đủ điều kiện”:

1. Không file nào khớp schema live hiện tại (**41** bảng).
2. `webshop_full_20261128-101000.sql` toàn vẹn và SHA-256 khớp báo cáo cũ, nhưng là snapshot **34 bảng** ngày 2026-11-28, không phải dữ liệu live hôm nay.
3. Hai file recovery 40 bảng gần schema hơn, nhưng một bản dump lúc catalog trống, bản kia chưa được restore-verify trong lần này, và cả hai vẫn thiếu `product_variant_expansions`.
4. Live hiện `orders=0`, `users=1`, khác snapshot 2026-11-28 (`orders=29`, `users=2`). Không dùng backup cũ để suy ra dữ liệu hiện tại.

### Ứng viên lịch sử cần giữ nguyên

| Mục | Giá trị |
|-----|---------|
| File | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql` |
| SHA-256 hiện tại | `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b` |
| SHA-256 báo cáo 2026-11-28 | khớp |
| Loại | Full dump (`CREATE TABLE` + `INSERT`) |
| Dump completed | 2026-11-28 17:10:00 |
| Restore verification cũ | PASS trên DB phụ `webshop_backup_verify_20261128-101000` |

File này **không bị ghi đè**. Nó chưa đủ điều kiện làm bản backup gốc duy nhất để khôi phục `webshop` hiện tại.

Điều kiện đề xuất trước khi dọn về 1 file: tạo một full dump mới của live `webshop` hôm nay, restore thử sang DB phụ, ghi SHA-256, rồi mới lấy dump đó làm Golden Backup.

---

## 6. Đề xuất dọn dẹp — chưa thực hiện

| Nhóm | Hành động đề xuất | File |
|------|-------------------|------|
| Golden Backup hiện tại | **Chưa chốt.** Giữ ứng viên lịch sử | `...\backup_verification\webshop_full_20261128-101000.sql` |
| Backup trùng SHA-256 | Đề xuất xóa **1** bản sao, giữ 1 bản, **sau khi** có Golden mới | `...\backups\webshop_pre_fifo_staging_20261127-155245.sql` trùng `...\backups\webshop_pre_ai_model_manager_20261127-155244.sql` |
| Bản gần trùng | Đề xuất xóa sau phê duyệt; khác SHA chỉ vì dòng thời gian dump | `webshop_pre_ai_usage_20261128-101451.sql`, `webshop_pre_ai_usage_20261128-101508.sql` |
| Backup thử nghiệm / lỗi | Đề xuất xóa sau phê duyệt | `webshop_full_20261128-100722.sql`; `webshop_submission_staging_pre_phase11c_20261128_143237.sql`; `..._143320.sql`; `staging_rehearsal_20261128-100535.sql`; 3 file `.sql.err` rỗng; `phase9c_webshop_v2_cutover_20261021-140646.sql` (0 bảng) |
| Backup staging cũ | Đề xuất xóa sau phê duyệt, vì không phải DB live `webshop` | 5 dump `webshop_submission_staging_*.sql` còn dữ liệu |
| Backup recovery | **Giữ nguyên** cho đến khi có Golden Backup live mới | 2 file trong `laravel\storage\phase_r2b\recovery\` |
| Backup chưa xác minh | **Giữ nguyên** | Các dump trong `databaseaddphpmyadmin\` và `databaseaddphpmyadmin\backups\` |
| File báo cáo SHA-256 | **Giữ lại** | Các report trong `docs/reports/` |
| Schema / script / view bak | **Giữ lại**, ngoài phạm vi xóa backup | `v2-baseline.sql`, `local_for_hosting.sql`, `fix_hosting_urls.sql`, `message.blade.php.bak` |

Nếu chỉ xóa nhóm lỗi + sidecar + bản trùng SHA, dung lượng giảm rất ít. Phần lớn dung lượng nằm ở dump cũ/staging/recovery, chưa được phép xóa khi chưa có Golden Backup của DB hiện tại.

---

## 7. Danh sách file đã xóa

Không có. Giai đoạn 4 chưa chạy.

---

## 8. Danh sách file giữ lại

Giữ toàn bộ 29 dump, 3 sidecar `.err`, schema baseline, script SQL phụ, và báo cáo checksum.

---

## 9. Dung lượng tiết kiệm

**0 bytes.** Chưa xóa file.

---

## 10. Xác minh sau dọn

Chưa áp dụng. Checksum ứng viên lịch sử vẫn là `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b`. Checksum recovery Gate 6D.1 vẫn là `d187bb0a91d3a5a5b9cb4cc925dfe32f223de1e57c94a409c0e01895ccd0e635`.

---

## 11. Rủi ro và cảnh báo

1. Dọn về 1 file lúc này sẽ mất các snapshot schema/data khác nhau: CI3 29–30 bảng, V2 32–34 bảng, recovery 40 bảng, live 41 bảng.
2. Backup 2026-11-28 **không** khôi phục được `webshop` hiện tại nếu import thẳng.
3. Live đang `orders=0`. Cần xác nhận đây là trạng thái mong muốn trước khi lấy live làm nguồn Golden Backup mới.
4. Một số dump PDO không có dòng `-- Host: ... Database:` chuẩn mysqldump; nguồn `webshop` lấy từ header nội bộ file.
5. Dump staging `...143803.sql` chứa warning mysqldump về password trên command line. Không chép nội dung warning vào quy trình mới.
6. Các file backup chứa hash mật khẩu và dữ liệu khách. Không đưa nội dung dump vào chat/báo cáo công khai.
7. Chưa có bản backup off-site.

---

## 12. Việc cần phê duyệt

Chọn một hướng:

**A.** Tạo full dump mới của live `webshop` hiện tại, restore thử sang DB phụ, rồi mới lập danh sách xóa. Đây là hướng đủ điều kiện để còn 1 Golden Backup dùng được.

**B.** Chỉ xóa các file lỗi/rỗng/sidecar và 1 bản trùng SHA, vẫn giữ mọi dump còn dữ liệu. Chưa đạt tiêu chí “chỉ còn 01 Golden Backup”.

**C.** Giữ nguyên toàn bộ, chưa xóa gì.

Không xóa file cho đến khi có phê duyệt rõ danh sách đường dẫn.

# Webshop — Legacy Database Backup Cleanup Audit (Phase 6)

**Ngày:** 2026-12-20  
**Phạm vi:** `D:\webshop`  
**Trạng thái:** Chỉ kiểm kê và đề xuất. **Chưa xóa file nào.**  
**Approval gate:** Dừng. Chờ chủ dự án phê duyệt danh sách đường dẫn cụ thể.

Không thực hiện: xóa file, di chuyển/đổi tên/ghi đè Golden Backup, DROP/TRUNCATE/DELETE, migration, seed, PHPUnit, đổi `.env`, xóa `webshop_golden_restore_test`.

Đối chiếu live chỉ đọc. Credentials không ghi trong báo cáo này.

---

## 1. Tổng số backup tìm thấy

Phạm vi tìm: `.sql`, `.sql.gz`, `.dump`, `.bak`, `.sql.err`, thư mục backup/verification/staging/recovery/rehearsal.

| Nhóm | Số file | Dung lượng |
|------|--------:|-----------:|
| File tìm thấy trong dự án, không kể `vendor/` | **37** | **3,371,410 bytes** |
| Dump `.sql` ứng viên backup, gồm Golden Backup | **30** | **3,329,966 bytes** |
| Dump `.sql` cũ, không gồm Golden Backup | **29** | **3,205,453 bytes** |
| Sidecar `.sql.err` rỗng | 3 | 0 bytes |
| `.sql.gz` / `.dump` | 0 | 0 |
| File `.bak` không phải database | 1 | 295 bytes |

Không có file `.sql.gz` hoặc `.dump`.

File vendor ngoài phạm vi backup dự án:

| Đường dẫn | Size | SHA-256 |
|-----------|-----:|---------|
| `D:\webshop\laravel\vendor\laravel\sail\database\pgsql\create-testing-database.sql` | 108 | `eccfa6031f4748dbb7e7b4726d87ef5b18a66b8c7345dc2781a52142fd1e1e5b` |

File đã kiểm tra nhưng **không phải backup database**:

| Đường dẫn | Lý do giữ ngoài phạm vi xóa backup |
|-----------|-------------------------------------|
| `D:\webshop\laravel\database\schema\v2-baseline.sql` | Schema-only baseline của source |
| `D:\webshop\databaseaddphpmyadmin\local_for_hosting.sql` | Script dữ liệu một phần, không phải full dump |
| `D:\webshop\databaseaddphpmyadmin\fix_hosting_urls.sql` | Script `UPDATE` URL hosting |
| `D:\webshop\laravel\resources\views\layouts\admin\message.blade.php.bak` | Backup view Blade |

---

## 2. Tổng dung lượng

**3,371,410 bytes** cho 37 file kiểm kê trong dự án.

Trong đó 29 dump cũ: **3,205,453 bytes**. Golden Backup: **124,513 bytes**.

---

## 3. Danh sách chi tiết từng file

Cột **Bảng** = số `CREATE TABLE` đọc được.  
**Data status:** Có dữ liệu / Rỗng / Lỗi / Schema-only / Script / Không phải DB.  
Số đơn hàng/sản phẩm là số dòng `INSERT` đọc từ file, không phải kết quả restore lần này, trừ Golden Backup đã restore-verify.

| STT | File path | File name | Size | SHA-256 | Database source | Table count | Data status | Classification | Recommendation |
|----:|-----------|-----------|-----:|---------|-----------------|------------:|-------------|----------------|----------------|
| 1 | `D:\webshop\laravel\database\backups\webshop_golden_20261220.sql` | `webshop_golden_20261220.sql` | 124513 | `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2` | `webshop` | 41 | Có dữ liệu; `products=14`, `orders=0`; restore rehearsal PASS | A | **Giữ** |
| 2 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql` | `webshop_pre_ai_model_manager_20261127-155244.sql` | 133704 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `webshop` (PDO) | 34 | Có dữ liệu; `products=13`, `orders=29` | B | **Giữ** bản đại diện của cặp trùng SHA |
| 3 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql` | `webshop_pre_fifo_staging_20261127-155245.sql` | 133704 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `webshop` (PDO) | 34 | Có dữ liệu; trùng SHA chính xác với STT 2 | B | **Đề xuất xóa** sau phê duyệt |
| 4 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql` | `webshop_full_20261128-101000.sql` | 148636 | `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b` | `webshop` | 34 | Có dữ liệu; `products=13`, `orders=29`; restore-verify lịch sử PASS | E | **Giữ** — snapshot đơn hàng lịch sử, live hiện `orders=0` |
| 5 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql` | `webshop_pre_ai_usage_20261128-101451.sql` | 148636 | `0f4aae3477ad218047259fc2f17abe56a637791a490bccf7b33305518d1ea4bf` | `webshop` | 34 | Có dữ liệu; payload trùng STT 4, chỉ khác dòng `Dump completed` | C | **Đề xuất xóa** sau phê duyệt, vì STT 4 được giữ |
| 6 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql` | `webshop_pre_ai_usage_20261128-101508.sql` | 148636 | `d7949b178d3a92275b9707fa67031dcc93174c787ebf10300ea3d249627948a7` | `webshop` | 34 | Có dữ liệu; payload trùng STT 4, chỉ khác dòng `Dump completed` | C | **Đề xuất xóa** sau phê duyệt, vì STT 4 được giữ |
| 7 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-100722.sql` | `webshop_full_20261128-100722.sql` | 74 | `08e2035a4002801598053a78b1cb7c6b8e88a0ebebeb751eebbedbd8bc20377b` | — | 0 | Lỗi: mysqldump unknown variable | D | **Đề xuất xóa** sau phê duyệt |
| 8 | `D:\webshop\laravel\storage\backup_rehearsal\staging_rehearsal_20261128-100535.sql` | `staging_rehearsal_20261128-100535.sql` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | Rỗng | D | **Đề xuất xóa** sau phê duyệt |
| 9 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql.err` | `webshop_full_20261128-101000.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | Rỗng | D | **Đề xuất xóa** sau phê duyệt |
| 10 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql.err` | `webshop_pre_ai_usage_20261128-101451.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | Rỗng | D | **Đề xuất xóa** sau phê duyệt |
| 11 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql.err` | `webshop_pre_ai_usage_20261128-101508.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | — | 0 | Rỗng | D | **Đề xuất xóa** sau phê duyệt |
| 12 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143237.sql` | `webshop_submission_staging_pre_phase11c_20261128_143237.sql` | 100 | `a521d73ab2f41e6520a0a1e2f22ca6458d4e43622aa59cc6a9b002bfea8ca274` | — | 0 | Lỗi: mysqldump không có trong PATH | D | **Đề xuất xóa** sau phê duyệt |
| 13 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143320.sql` | `webshop_submission_staging_pre_phase11c_20261128_143320.sql` | 116 | `ece060a07a63899bf832fe5e1c94a5868a4bfd0cbf3c934503e58b725a22e262` | — | 0 | Lỗi: access denied | D | **Đề xuất xóa** sau phê duyệt |
| 14 | `D:\webshop\databaseaddphpmyadmin\backups\phase9c_webshop_v2_cutover_20261021-140646.sql` | `phase9c_webshop_v2_cutover_20261021-140646.sql` | 1626 | `152babdcf9531466d9829ce8843e067c346b86f6ca8e5cd8a4ac56e5ee219594` | `webshop_v2_cutover` | 0 | Dump hoàn tất nhưng không có bảng | D | **Đề xuất xóa** sau phê duyệt |
| 15 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase8.sql` | `webshop_submission_staging_pre_phase8.sql` | 158281 | `4f07d8a307c7f8cf3d419451dfd124394a5452c2892f3a4821c9b74855b21df6` | `webshop_submission_staging` | 35 | Có dữ liệu; `products=13`, `orders=29` | D | **Đề xuất xóa có điều kiện** |
| 16 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase9.sql` | `webshop_submission_staging_pre_phase9.sql` | 164210 | `ed3fc59342c387a6c892472bdc275dac062dcdffc5702bc00c621eb28d389d2d` | `webshop_submission_staging` | 37 | Có dữ liệu; `products=13`, `orders=29` | D | **Đề xuất xóa có điều kiện** |
| 17 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_post_phase9.sql` | `webshop_submission_staging_post_phase9.sql` | 170392 | `d067e41efae9eda6a1dfae45ba32389d5c2e13e256442f925f94f78076edeaba` | `webshop_submission_staging` | 38 | Có dữ liệu; `products=13`, `orders=29` | D | **Đề xuất xóa có điều kiện** |
| 18 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143334.sql` | `webshop_submission_staging_pre_phase11c_20261128_143334.sql` | 172579 | `012c3ff3ebddfdf080d6287e4504dba87962741773984ccc8853ce0a4e07f4e3` | `webshop_submission_staging` | 38 | Có dữ liệu đặc biệt; `products=18`, `orders=29`, `users=3` | E | **Giữ** |
| 19 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143803.sql` | `webshop_submission_staging_pre_phase11c_20261128_143803.sql` | 180398 | `ca1ad5a4b153f73dc197d1a1d702328b78f1d7b3ff805707d50c63585bf4699d` | `webshop_submission_staging` | 40 | Có dữ liệu đặc biệt; `products=13`, `orders=31`, `users=3`; có FIFO | E | **Giữ** |
| 20 | `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T154205Z.sql` | `webshop_pre_catalog_import_20261128T154205Z.sql` | 61651 | `d187bb0a91d3a5a5b9cb4cc925dfe32f223de1e57c94a409c0e01895ccd0e635` | `webshop` | 40 | Có dữ liệu một phần; catalog trống lúc dump; SHA khớp Gate 6D.1 | E | **Giữ** — recovery |
| 21 | `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T161142Z.sql` | `webshop_pre_catalog_import_20261128T161142Z.sql` | 98624 | `202328de17d85a51fb811c9855e1dceeaa1c33e9603fa79f2587b2c4464eaa48` | `webshop` | 40 | Có dữ liệu một phần; `products=13`, `orders=0`; chưa restore lần này | E | **Giữ** — recovery |
| 22 | `D:\webshop\databaseaddphpmyadmin\webshop.sql` | `webshop.sql` | 99646 | `f61592daf4da41a1577646494e06051772f29ebc141560953f7fe749275935bd` | phpMyAdmin ghi `webshop` | 29 | Có dữ liệu CI3; `product=13`, `transaction=16`, `user=4` | E | **Giữ** — schema cũ, chưa restore-verify |
| 23 | `D:\webshop\databaseaddphpmyadmin\webshop_backup_20261020-165552.sql` | `webshop_backup_20261020-165552.sql` | 104790 | `982dc61cb03bb42b6a55ada479a1a1cc264dfc6e0812f1f1e727792aaf6b59bd` | `webshop` | 30 | Có dữ liệu CI3; `product=13`, `transaction=28` | E | **Giữ** — lịch sử đơn hàng, chưa restore-verify lần này |
| 24 | `D:\webshop\databaseaddphpmyadmin\webshop_live_pre_v2_cutover_20261021-064901.sql` | `webshop_live_pre_v2_cutover_20261021-064901.sql` | 105050 | `08a64e2d8f4e45a93545791abee13297f947750b9ea1047687335ce8e7f9e164` | `webshop` | 30 | Có dữ liệu CI3; `product=13`, `transaction=28` | E | **Giữ** |
| 25 | `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_legacy_pre_v2_20261021-060713.sql` | `phase9a_webshop_legacy_pre_v2_20261021-060713.sql` | 105134 | `6d75b98d71e39c4072666c54ac8b40e65cc9eb9bc249f4cc4f78c84db0a738b3` | `webshop_legacy_pre_v2` | 30 | Có dữ liệu CI3; `product=13`, `transaction=28` | E | **Giữ** |
| 26 | `D:\webshop\databaseaddphpmyadmin\webshop_v2.sql` | `webshop_v2.sql` | 187311 | `bed758c69245320cd45ef091ff14559f4efb81fbbb1d85d97713b65927d49350` | `webshop_v2` | 32 | Có dữ liệu; `products=13`, `orders=28` | E | **Giữ** |
| 27 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_v2_post_cutover_20261021-121200.sql` | `webshop_v2_post_cutover_20261021-121200.sql` | 122823 | `d0854cbca27f483c21decc11baa7ef0371b05406fab6f49d57b3f516c5b3abc1` | `webshop` | 32 | Có dữ liệu; `products=13`, `orders=28` | E | **Giữ** |
| 28 | `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_phase2_audit_20261021-060713.sql` | `phase9a_webshop_phase2_audit_20261021-060713.sql` | 135599 | `5332b40a96e7c7881619e74d8f3abf5146ca6641a82862ca228b688580e1fe9a` | `webshop_phase2_audit` | 32 | Có dữ liệu đặc biệt; `products=17`, `orders=42`, `users=9` | E | **Giữ** |
| 29 | `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_restore_phase8a_20261021_121200_20261021-060713.sql` | `phase9a_webshop_restore_phase8a_20261021_121200_20261021-060713.sql` | 123226 | `9b0df18b86580b5682ee4c2fc36c7ed8872bc6dca5849cc5daf6b84c0c7ffdec` | `webshop_restore_phase8a_20261021_121200` | 32 | Có dữ liệu; `products=13`, `orders=28` | D | **Giữ** trong Phase 6; chưa restore-verify lại |
| 30 | `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_v2_migration_20261021-060713.sql` | `phase9a_webshop_v2_migration_20261021-060713.sql` | 122595 | `b79468e031c2d8cc54731935df7e650c98d81fb65b4dad3b21d7f1cca160037f` | `webshop_v2_migration` | 32 | Có dữ liệu; `products=13`, `orders=28` | D | **Giữ** trong Phase 6; chưa restore-verify lại |
| 31 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261126-151831.sql` | `webshop_pre_ai_model_manager_20261126-151831.sql` | 120737 | `b220d60f485216937f25aa2194c6148f24814f3045c868c14abd4521b5232f29` | `webshop` (PDO) | 32 | Có dữ liệu; `products=13`, `orders=29` | E | **Giữ** — chưa restore-verify |
| 32 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_live_ai_model_20261126-152419.sql` | `webshop_pre_live_ai_model_20261126-152419.sql` | 120721 | `e4a17478c0e59327fa79ab7acb018720a862ca91ad37e4978c4f8a75a643ad6f` | `webshop` (PDO) | 32 | Có dữ liệu; `products=13`, `orders=29` | E | **Giữ** — chưa restore-verify |
| 33 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261128-100722.sql` | `webshop_pre_ai_model_manager_20261128-100722.sql` | 136454 | `8a4a354f1fd81c1dcf8d50258debc60584ebc900643679de87676ba852935919` | `webshop` (PDO) | 34 | Có dữ liệu; `products=13`, `orders=29` | E | **Giữ** — chưa restore-verify |
| 34 | `D:\webshop\laravel\database\schema\v2-baseline.sql` | `v2-baseline.sql` | 29466 | `8853b45231b96b784e1bab7ace19fc5e688dd21872aed4fb855fefcc9682609b` | — | 31 | Schema-only | Ngoài phạm vi | **Giữ** |
| 35 | `D:\webshop\databaseaddphpmyadmin\local_for_hosting.sql` | `local_for_hosting.sql` | 11137 | `16cd5531a9fb9b6fe2fecdc56da5295a0a26d5f14275bb566bb4220a7e87af73` | — | 0 | Script | Ngoài phạm vi | **Giữ** |
| 36 | `D:\webshop\databaseaddphpmyadmin\fix_hosting_urls.sql` | `fix_hosting_urls.sql` | 546 | `b46b1a16d25500a448ac21b785da92c3b72e283dececf0337b92d6619b05491f` | — | 0 | Script | Ngoài phạm vi | **Giữ** |
| 37 | `D:\webshop\laravel\resources\views\layouts\admin\message.blade.php.bak` | `message.blade.php.bak` | 295 | `68dacf389039eb01c48dc1f7174a38c8567a27b3d70c532faebd5a1515bd95b1` | — | 0 | Không phải DB | Ngoài phạm vi | **Giữ** |

LastWriteTime dùng giờ máy +07. Golden Backup: 2026-12-20 12:00:31.

---

## 4. Phân loại A/B/C/D/E

### GROUP A — GOLDEN BACKUP

Bắt buộc giữ. Chỉ 1 file.

- `D:\webshop\laravel\database\backups\webshop_golden_20261220.sql`

### GROUP B — EXACT DUPLICATES

SHA-256 trùng chính xác:

1. `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e`
   - Giữ: `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql`
   - Đề xuất xóa: `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql`

2. `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855`  
   Đây là SHA của file rỗng. Bốn file cùng checksum này được xếp GROUP D vì không có dữ liệu để giữ một bản đại diện.

Không tự động xóa.

### GROUP C — OLD FULL BACKUPS

Backup đầy đủ nhưng cũ. Hai file dưới đây không trùng SHA với bản 101000, nhưng payload giống hệt sau khi bỏ dòng `Dump completed`. Bản 101000 đã restore-verify lịch sử và được giữ ở GROUP E.

- Đề xuất xóa: `webshop_pre_ai_usage_20261128-101451.sql`
- Đề xuất xóa: `webshop_pre_ai_usage_20261128-101508.sql`

Các full backup cũ khác còn `orders`/`transaction` trong khi live hiện `orders=0`. Chúng được xếp GROUP E và giữ.

### GROUP D — STAGING / TEST BACKUPS

Gồm dump staging, rehearsal, dump lỗi, sidecar rỗng, và bản sao DB thử nghiệm/migration.

Đề xuất xóa rủi ro thấp: file lỗi, rỗng, sidecar, dump 0 bảng.

Đề xuất xóa có điều kiện: 3 dump staging còn dữ liệu, schema staging, `orders=29`. Chỉ xóa nếu chủ dự án xác nhận không cần giữ snapshot staging.

Giữ trong Phase 6: 2 dump phase9a restore/migration chưa restore-verify lại.

### GROUP E — UNKNOWN / CRITICAL

Mặc định giữ nguyên.

- Recovery R2B
- Full backup lịch sử còn dữ liệu đơn hàng
- Dump CI3 / V2 cũ
- Dump PDO chưa restore-verify
- Dump staging có số liệu đặc biệt (`products=18` hoặc `orders=31`)
- Dump phpMyAdmin `webshop.sql`

Không có file backup không đọc được.

---

## 5. Danh sách file trùng SHA-256

| SHA-256 | File |
|---------|------|
| `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql` |
| `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql` |
| `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | `D:\webshop\laravel\storage\backup_rehearsal\staging_rehearsal_20261128-100535.sql` |
| `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql.err` |
| `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql.err` |
| `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql.err` |

Gần trùng, khác SHA chỉ vì dòng thời gian dump:

- `webshop_full_20261128-101000.sql`
- `webshop_pre_ai_usage_20261128-101451.sql`
- `webshop_pre_ai_usage_20261128-101508.sql`

Payload hash sau khi chuẩn hóa dòng `Dump completed`: `e1cec78fa823cba84118c5ee790f300fbc6b6618e629655ef2094b5bc41bf0ac`.

---

## 6. Danh sách file đề xuất xóa

Chưa xóa. Chỉ đề xuất.

### 6.1 Đề xuất xóa rủi ro thấp — 11 file, 432,892 bytes

| STT | Đường dẫn | Size | Lý do |
|----:|-----------|-----:|-------|
| 1 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql` | 133704 | Trùng SHA chính xác với bản AI model cùng ngày |
| 2 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql` | 148636 | Bản sao payload của dump 101000 đang giữ |
| 3 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql` | 148636 | Bản sao payload của dump 101000 đang giữ |
| 4 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-100722.sql` | 74 | Dump thất bại |
| 5 | `D:\webshop\laravel\storage\backup_rehearsal\staging_rehearsal_20261128-100535.sql` | 0 | File rỗng |
| 6 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql.err` | 0 | Sidecar rỗng |
| 7 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql.err` | 0 | Sidecar rỗng |
| 8 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql.err` | 0 | Sidecar rỗng |
| 9 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143237.sql` | 100 | Dump thất bại |
| 10 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143320.sql` | 116 | Dump thất bại |
| 11 | `D:\webshop\databaseaddphpmyadmin\backups\phase9c_webshop_v2_cutover_20261021-140646.sql` | 1626 | Dump 0 bảng |

### 6.2 Đề xuất xóa có điều kiện — 3 file, 492,883 bytes

Chỉ xóa nếu chủ dự án xác nhận không cần snapshot staging.

| STT | Đường dẫn | Size |
|----:|-----------|-----:|
| 1 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase8.sql` | 158281 |
| 2 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase9.sql` | 164210 |
| 3 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_post_phase9.sql` | 170392 |

Không đưa GROUP E vào danh sách xóa.

---

## 7. Danh sách file bắt buộc giữ

### Bắt buộc giữ tuyệt đối

- `D:\webshop\laravel\database\backups\webshop_golden_20261220.sql`

### Giữ vì GROUP E / dữ liệu lịch sử / recovery / chưa xác minh restore

- `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql`
- `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T154205Z.sql`
- `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T161142Z.sql`
- `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143334.sql`
- `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143803.sql`
- `D:\webshop\databaseaddphpmyadmin\webshop.sql`
- `D:\webshop\databaseaddphpmyadmin\webshop_backup_20261020-165552.sql`
- `D:\webshop\databaseaddphpmyadmin\webshop_live_pre_v2_cutover_20261021-064901.sql`
- `D:\webshop\databaseaddphpmyadmin\webshop_v2.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\webshop_v2_post_cutover_20261021-121200.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_legacy_pre_v2_20261021-060713.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_phase2_audit_20261021-060713.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261126-151831.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_live_ai_model_20261126-152419.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261128-100722.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_restore_phase8a_20261021_121200_20261021-060713.sql`
- `D:\webshop\databaseaddphpmyadmin\backups\phase9a_webshop_v2_migration_20261021-060713.sql`

### Giữ ngoài phạm vi xóa backup

- `D:\webshop\laravel\database\schema\v2-baseline.sql`
- `D:\webshop\databaseaddphpmyadmin\local_for_hosting.sql`
- `D:\webshop\databaseaddphpmyadmin\fix_hosting_urls.sql`
- `D:\webshop\laravel\resources\views\layouts\admin\message.blade.php.bak`
- `D:\webshop\laravel\vendor\laravel\sail\database\pgsql\create-testing-database.sql`
- Các báo cáo checksum trong `docs/reports/`

Database thử nghiệm `webshop_golden_restore_test` vẫn giữ.

---

## 8. Dung lượng dự kiến giải phóng

| Phương án | Số file | Bytes |
|-----------|--------:|------:|
| Chỉ nhóm rủi ro thấp | 11 | **432,892** |
| Thêm 3 dump staging có điều kiện | 14 | **925,775** |
| Nếu xóa toàn bộ 29 dump cũ | 29 | 3,205,453 — **không đề xuất** |

Phase 6 không giải phóng dung lượng. Chưa xóa file.

Nếu chỉ duyệt nhóm rủi ro thấp, vẫn còn nhiều hơn 1 Golden Backup. Điều đó đúng với yêu cầu giữ GROUP E.

---

## 9. SHA-256 Golden Backup trước và sau audit

| Thời điểm | SHA-256 | Size | Kết quả |
|-----------|---------|-----:|---------|
| Trước audit | `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2` | 124513 | Khớp giá trị đã xác minh |
| Sau audit | `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2` | 124513 | Khớp trước audit; LastWriteTime vẫn 2026-12-20 12:00:31 |

Golden Backup không bị sửa, di chuyển, đổi tên, ghi đè hay xóa.

Live `webshop` chỉ đọc, khớp Golden verification:

- 41 bảng
- 346 bản ghi
- 397 cột
- 143 indexes
- 44 foreign keys
- `products=14`
- `orders=0`

`webshop_golden_restore_test` vẫn tồn tại.

---

## 10. Kết luận và rủi ro

**Kết luận:** Kiểm kê Phase 6 hoàn tất. Golden Backup nguyên vẹn. Live không đổi. Không xóa file. Không xóa database thử nghiệm.

Đề xuất chờ phê duyệt:

1. Nhóm rủi ro thấp: 11 file, 432,892 bytes.
2. Nhóm staging có điều kiện: 3 file, 492,883 bytes.
3. Giữ Golden Backup và toàn bộ GROUP E.

### Rủi ro

1. Live và Golden Backup hiện `orders=0`. Nhiều dump cũ còn 16–42 đơn hàng. Xóa các dump đó sẽ mất lịch sử đơn hàng trên đĩa.
2. Dump 101000 là bản restore-verify lịch sử của `webshop` 34 bảng. Không dùng để khôi phục live 41 bảng hiện tại, nhưng vẫn giữ giá trị lịch sử.
3. Recovery 40 bảng thiếu `product_variant_expansions`. Giữ vì là recovery, không phải vì thay Golden Backup.
4. Dump staging `...143803.sql` và một số dump cũ chứa warning hoặc dữ liệu khách. Không đưa nội dung dump vào kênh công khai.
5. PDO dump chưa restore-verify trong Phase 6. Mặc định giữ.
6. Chưa có bản sao off-site của Golden Backup.
7. Tạo báo cáo này **không** phải sự cho phép xóa.

### Việc cần phê duyệt

Chủ dự án gửi danh sách đường dẫn được phép xóa. Không xóa 29 dump cũ nếu chưa có danh sách đó.

Không thực hiện cleanup cho đến khi có phê duyệt riêng.

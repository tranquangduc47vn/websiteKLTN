# Webshop — Database Backup Cleanup Phase 7

**Ngày:** 2026-12-20  
**Phạm vi:** xóa đúng 11 file rủi ro thấp đã duyệt từ Phase 6  
**Kết luận:** **PASS**

Nguồn danh sách: `docs/reports/WEBSHOP_LEGACY_BACKUP_CLEANUP_AUDIT_PHASE_6.md`, mục 6.1.

Không thực hiện: xóa wildcard, xóa thư mục, xóa file ngoài 11 đường dẫn, DROP/TRUNCATE/DELETE MySQL, migration, seed, đổi `.env`, xóa 3 file staging có điều kiện, xóa `webshop_golden_restore_test`.

---

## 1. Số file được duyệt

**11** file nhóm rủi ro thấp.

## 2. Số file thực tế xóa

**11** file. Không bỏ qua file nào.

## 3. Đường dẫn từng file đã xóa

Mỗi file đã qua kiểm tra trước khi xóa: tồn tại, SHA-256 khớp báo cáo Phase 6, đúng phân loại, không phải Golden Backup, không chứa dữ liệu lịch sử duy nhất, không bị khóa.

| STT | Đường dẫn | Size | SHA-256 trước khi xóa | Phân loại | Kết quả |
|----:|-----------|-----:|------------------------|-----------|---------|
| 1 | `D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_fifo_staging_20261127-155245.sql` | 133704 | `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e` | B | Đã xóa |
| 2 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql` | 148636 | `0f4aae3477ad218047259fc2f17abe56a637791a490bccf7b33305518d1ea4bf` | C | Đã xóa |
| 3 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql` | 148636 | `d7949b178d3a92275b9707fa67031dcc93174c787ebf10300ea3d249627948a7` | C | Đã xóa |
| 4 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-100722.sql` | 74 | `08e2035a4002801598053a78b1cb7c6b8e88a0ebebeb751eebbedbd8bc20377b` | D | Đã xóa |
| 5 | `D:\webshop\laravel\storage\backup_rehearsal\staging_rehearsal_20261128-100535.sql` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | D | Đã xóa |
| 6 | `D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | D | Đã xóa |
| 7 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101451.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | D | Đã xóa |
| 8 | `D:\webshop\laravel\storage\backup_verification\webshop_pre_ai_usage_20261128-101508.sql.err` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` | D | Đã xóa |
| 9 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143237.sql` | 100 | `a521d73ab2f41e6520a0a1e2f22ca6458d4e43622aa59cc6a9b002bfea8ca274` | D | Đã xóa |
| 10 | `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase11c_20261128_143320.sql` | 116 | `ece060a07a63899bf832fe5e1c94a5868a4bfd0cbf3c934503e58b725a22e262` | D | Đã xóa |
| 11 | `D:\webshop\databaseaddphpmyadmin\backups\phase9c_webshop_v2_cutover_20261021-140646.sql` | 1626 | `152babdcf9531466d9829ce8843e067c346b86f6ca8e5cd8a4ac56e5ee219594` | D | Đã xóa |

Bản giữ lại của cặp trùng SHA:

`D:\webshop\databaseaddphpmyadmin\backups\webshop_pre_ai_model_manager_20261127-155244.sql`  
SHA-256 vẫn `246822d7fcb21c438c04f272608b3e703e7b19e5682902bb208e7bdcf213759e`.

Bản giữ lại của snapshot 101000:

`D:\webshop\laravel\storage\backup_verification\webshop_full_20261128-101000.sql`  
SHA-256 vẫn `5fa29c543ef751348a52e404284ad5701caf2dc42cace9e84651677907565a6b`.

Hai file 101451 và 101508 có payload hash trùng bản 101000 sau khi chuẩn hóa dòng `Dump completed`: `e1cec78fa823cba84118c5ee790f300fbc6b6618e629655ef2094b5bc41bf0ac`.

## 4. Dung lượng giải phóng

**432,892 bytes**.

## 5. File bỏ qua và lý do

Không có. Cả 11 file đều đạt điều kiện kiểm tra.

Không xóa, đúng phạm vi giữ:

- Golden Backup
- Recovery R2B
- Backup còn lịch sử đơn hàng
- Backup chưa restore-verify
- Ba file staging có điều kiện
- Database `webshop_golden_restore_test`
- Báo cáo và checksum
- Code Laravel và migrations

Ba file staging vẫn còn, checksum không đổi:

| Đường dẫn | SHA-256 |
|-----------|---------|
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase8.sql` | `4f07d8a307c7f8cf3d419451dfd124394a5452c2892f3a4821c9b74855b21df6` |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_pre_phase9.sql` | `ed3fc59342c387a6c892472bdc275dac062dcdffc5702bc00c621eb28d389d2d` |
| `D:\webshop\laravel\storage\backup_verification\webshop_submission_staging_post_phase9.sql` | `d067e41efae9eda6a1dfae45ba32389d5c2e13e256442f925f94f78076edeaba` |

Recovery vẫn còn:

| Đường dẫn | SHA-256 |
|-----------|---------|
| `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T154205Z.sql` | `d187bb0a91d3a5a5b9cb4cc925dfe32f223de1e57c94a409c0e01895ccd0e635` |
| `D:\webshop\laravel\storage\phase_r2b\recovery\webshop_pre_catalog_import_20261128T161142Z.sql` | `202328de17d85a51fb811c9855e1dceeaa1c33e9603fa79f2587b2c4464eaa48` |

Các thư mục backup vẫn tồn tại. Không xóa thư mục.

## 6. SHA-256 Golden Backup trước/sau

| Thời điểm | SHA-256 | Size |
|-----------|---------|-----:|
| Trước xóa | `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2` | 124513 |
| Sau xóa | `64f41d47a20564faaff15b6816943e3b88849ab1423464547b36ce2291ca6cd2` | 124513 |

File: `D:\webshop\laravel\database\backups\webshop_golden_20261220.sql`  
LastWriteTime vẫn 2026-12-20 12:00:31.

## 7. Trạng thái database live

Đối chiếu chỉ đọc sau khi xóa file:

| Mục | Giá trị |
|-----|---------|
| Database | `webshop` |
| Bảng | 41 |
| Bản ghi | 346 |
| Cột | 397 |
| Indexes | 143 |
| Foreign keys | 44 |
| `products` | 14 |
| `orders` | 0 |
| `webshop_golden_restore_test` | vẫn tồn tại |

Live không đổi so với Golden verification.

## 8. Kết luận

# **PASS**

Đã xóa đúng 11 file được duyệt. Golden Backup nguyên vẹn. Live `webshop` không đổi. Database thử nghiệm còn. Recovery, lịch sử đơn hàng, và 3 file staging có điều kiện còn nguyên.

Dừng tại đây. Không xóa thêm file staging hoặc database thử nghiệm khi chưa có phê duyệt riêng.

# AI Usage — Production Migration Runbook

**DB production:** `webshop`  
**Migration:** `database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php`  
**Quyền dashboard:** `ai.manage`  
**Phê duyệt:** Bắt buộc trước khi thực hiện bất kỳ bước nào dưới đây trên live.

---

## 1. Pre-flight checklist

- [ ] Đã đọc [GEMINI_AI_USAGE_PRODUCTION_READINESS_REPORT.md](./GEMINI_AI_USAGE_PRODUCTION_READINESS_REPORT.md) và [GEMINI_AI_USAGE_PRODUCTION_PREPARATION_REPORT.md](./GEMINI_AI_USAGE_PRODUCTION_PREPARATION_REPORT.md).
- [ ] Staging real API smoke **PASS** ([GEMINI_AI_USAGE_REAL_API_STAGING_REPORT.md](./GEMINI_AI_USAGE_REAL_API_STAGING_REPORT.md)).
- [ ] Window vận hành đã thông báo (downtime dự kiến **~0**).
- [ ] Người phê duyệt migration đã xác nhận (ghi tên + ngày vào ticket nội bộ).
- [ ] `php artisan migrate:status` trên production: `create_ai_usage_logs` = **Pending**.
- [ ] Không có deploy code cũ thiếu `AiUsageRecorder` / migration file.

---

## 2. Backup production

```bash
# Trên server có mysqldump (khuyến nghị)
mysqldump -u … -p \
  --single-transaction --routines --triggers \
  webshop > webshop_pre_ai_usage_YYYYMMDD-HHMMSS.sql
```

- Lưu file tại kho backup quy định (off-site nếu có).
- Ghi **SHA-256** file (`sha256sum` / `Get-FileHash`).
- Ước lượng dung lượng: kích thước backup hiện tại `webshop` + ~0 MB (chỉ thêm bảng mới).

**Người chịu trách nhiệm:** DBA / DevOps phê duyệt + người thực thi (khác nhau nếu có thể).

---

## 3. Backup verification

- [ ] File backup > 0 bytes, mở đầu có `CREATE TABLE` / version MySQL.
- [ ] Checksum đã lưu vào ticket.
- [ ] **Restore thử** vào DB tạm (`webshop_restore_verify_…`) trên cùng major MySQL **8.0.x** (rehearsal staging đã PASS qua PDO copy — production nên dùng mysqldump thật).

---

## 4. Migration command

```bash
cd /path/to/laravel
php artisan migrate --path=database/migrations/2026_11_28_120000_create_ai_usage_logs_table.php --force
```

**Không** chạy `migrate:fresh` hoặc rollback toàn cục.

---

## 5. Schema verification

```sql
USE webshop;
SHOW TABLES LIKE 'ai_usage_logs';
SHOW CREATE TABLE ai_usage_logs;
SHOW INDEX FROM ai_usage_logs;
SELECT * FROM migrations WHERE migration LIKE '%ai_usage_logs%';
```

So sánh với staging (utf8mb4_unicode_ci, 4 secondary indexes + PRIMARY).

---

## 6. Permission verification

- Tài khoản **khách** → `GET /admin/ai-usage` → redirect login.
- Tài khoản admin **không** `ai.manage` → 403 / deny.
- Tài khoản có `ai.manage` → dashboard load (có thể trống dữ liệu).

---

## 7. Gemini Chat smoke (production)

- Một tin nhắn QA ngắn storefront (không PII).
- Xác nhận AI trả lời OK.

```sql
SELECT id, feature, success, model_id, input_tokens, output_tokens, created_at
FROM ai_usage_logs ORDER BY id DESC LIMIT 1;
```

Kỳ vọng: `feature = customer_chat`, `success = 1`.

---

## 8. Product Description smoke (production)

- Một lần tạo mô tả admin (text-only tối thiểu).
- Kỳ vọng: thêm **một** dòng `product_description`.

---

## 9. Dashboard vs SQL

- Mở `/admin/ai-usage?preset=today`.
- Đối chiếu:

```sql
SELECT COUNT(*) AS c,
       SUM(COALESCE(input_tokens,0)) AS inp,
       SUM(COALESCE(output_tokens,0)) AS outp
FROM ai_usage_logs
WHERE created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY;
```

---

## 10. Rollback decision tree

```
Migration lỗi?
  └─ Có → Không sửa tay. Khôi phục từ backup hoặc DROP TABLE nếu chưa có dữ liệu phụ thuộc.
Dashboard lỗi nhưng AI OK?
  └─ Có thể giữ bảng; tạm ẩn menu / fix forward (usage vẫn ghi).
Cần hoàn tác hoàn toàn?
  └─ DROP TABLE ai_usage_logs;
     DELETE FROM migrations WHERE migration LIKE '%create_ai_usage_logs%';
     (Chỉ khi không cần giữ log đã ghi.)
```

---

## 11. Post-migration monitoring (24–48h)

- `storage/logs/laravel.log`: `ai.usage.record_failed`
- Số dòng `ai_usage_logs` tăng theo traffic AI.
- Thời gian load `/admin/ai-usage` (admin có quyền).
- **Không** bật `AI_USAGE_LOG_RETENTION_DAYS` ngay — lập cron `php artisan ai:usage-prune` sau khi policy đã phê duyệt (`AI_USAGE_ALLOW_LIVE_PURGE` chỉ khi cần purge trên live).

---

## Cron purge (sau go-live, tùy chọn)

```env
AI_USAGE_LOG_RETENTION_DAYS=365
AI_USAGE_PRUNE_BATCH=500
# AI_USAGE_ALLOW_LIVE_PURGE=true   # CHỈ sau phê duyệt vận hành
```

```cron
0 3 * * * cd /path/to/laravel && php artisan ai:usage-prune --max-batches=40
```
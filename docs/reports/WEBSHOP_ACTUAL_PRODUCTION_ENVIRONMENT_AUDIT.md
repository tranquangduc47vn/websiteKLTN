# Webshop — Actual Production Environment Audit

**Ngày:** 2026-11-28  
**Phạm vi:** READ-ONLY (không migrate, không DML, không sửa cấu hình)

**Kết luận:** **1 — LOCAL SERVING PRODUCTION**  
Website người dùng truy cập qua `https://webshop.comm` được **ServBay trên máy local** phục vụ với document root `D:/webshop/laravel/public` và MySQL **127.0.0.1** database **`webshop`**.

**Artifact:** `laravel/storage/webshop_environment_readonly_audit.json`

---

## A — Website / vhost

| Bằng chứng | Nội dung |
|------------|----------|
| `C:\Windows\System32\drivers\etc\hosts` | `127.0.0.1 webshop.comm` — domain **không** trỏ DNS public |
| `C:\ServBay\etc\nginx\vhosts\webshop.comm.conf` | `server_name webshop.comm`; `root 'D:/webshop/laravel/public'`; PHP-FPM port `9082`; alias `/assets`, `/upload`, `/public` → `D:/webshop/...` |
| Ghi chú trong vhost | Laravel cutover **2026-10-20**; rollback backup `webshop.comm.conf.backup-20261020-222142` |
| Reverse proxy | **Không thấy** proxy ra server khác — ServBay Nginx terminate TLS local (cert `ServBay/ssl/.../webshop.comm`) |
| Repo docs | `PROJECT_CONTEXT.md`, `laravel/docs/PRODUCTION_READINESS.md`: *«Môi trường đang chạy local là https://webshop.comm»* |

**Phân loại:**

| Môi trường | Nhận diện |
|------------|-----------|
| **Production (đang phục vụ user qua domain)** | `https://webshop.comm` → **local ServBay** |
| **Staging DB** (chỉ QA) | `webshop_ai_model_staging`, `webshop_fifo_staging`, … — **không** phục vụ storefront |
| **Remote hosting** | **Không có** cấu hình trong repo / vhost / `.env` cho host MySQL hoặc docroot từ xa |

---

## B — Database

| Thuộc tính | Giá trị (từ Laravel config + MySQL, **không** in password) |
|------------|--------------------------------------------------------------|
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_DATABASE` | `webshop` |
| `DB_USERNAME` | `root` |
| `SELECT DATABASE()` | `webshop` |
| MySQL version | **8.0.46** |
| `@@hostname` | `DucTran` (máy local) |
| PHP CLI | `C:\ServBay\packages\php\current\php.exe` |

**So sánh phase trước:** Backup verification, AI Usage preflight và final preflight đều dùng **cùng** stack `127.0.0.1` / `webshop` — **khớp** môi trường đang phục vụ site.

**MySQL production remote:** **Không cấu hình** trong `.env` hiện tại; không có bằng chứng kết nối DB từ xa.

---

## C — Đối chiếu báo cáo

| Báo cáo | Đối chiếu audit này |
|---------|---------------------|
| [GEMINI_AI_USAGE_FINAL_PRODUCTION_PREFLIGHT.md](./GEMINI_AI_USAGE_FINAL_PRODUCTION_PREFLIGHT.md) | Cảnh báo *«chưa xác nhận hosting remote»* — audit này **xác nhận** traffic `webshop.comm` là **local ServBay**, không remote. Backup local **cùng MySQL instance** với site đang chạy. |
| [WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md](./WEBSHOP_PRODUCTION_BACKUP_VERIFICATION_REPORT.md) | Backup `webshop` @ `127.0.0.1` — **đúng DB** đang dùng bởi ứng dụng phục vụ domain. |
| [GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md](./GEMINI_AI_USAGE_PRODUCTION_MIGRATION_RUNBOOK.md) | Migrate chạy trên DB **`webshop` trên cùng host**; vẫn cần backup ngay trước migrate (đã có rehearsal). |

**Lưu ý ngữ nghĩa:** Tên *«production»* trong báo cáo trước = database **`webshop`** business + domain QA **`webshop.comm`**, **không** phải máy chủ cloud tách biệt. `APP_ENV=local`, `APP_DEBUG=true` — vận hành **dev-like** dù site là nguồn phục vụ thực tế cho user trên máy này.

---

## D — Kết luận theo ma trận yêu cầu

| # | Trường hợp | Áp dụng? |
|---|------------|----------|
| 1 | **LOCAL SERVING PRODUCTION** | **Có** |
| 2 | REMOTE HOSTING | **Không** (thiếu bằng chứng) |
| 3 | UNKNOWN | **Không** |

### Điều kiện còn lại (không chặn xác định môi trường)

- Nếu sau này deploy lên host khác: cần audit lại vhost + `APP_URL` + `DB_HOST`.
- Trước AI Usage migrate: backup **mysqldump** ngay trước cutover (rehearsal PASS **20261128-101000** trên cùng instance).

---

## E — Ràng buộc đã tuân thủ

Không migration, DML, backup/restore mới, sửa vhost/`.env`, không lộ credentials.

---

## F — Tóm tắt cho phê duyệt migration AI Usage

| Câu hỏi | Trả lời |
|---------|---------|
| Website user dùng URL nào? | `https://webshop.comm` |
| Chạy ở đâu? | **ServBay local**, docroot `D:/webshop/laravel/public` |
| DB nào? | **`webshop`** @ `127.0.0.1:3306` |
| Cần backup trên server remote? | **Không** (trừ khi stack thay đổi sau này) |
| Backup local đủ cho pre-migrate? | **Có** về mặt instance (đã verify); vẫn nên backup **mới** ngay trước migrate |
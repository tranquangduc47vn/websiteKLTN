# 09 — Giới hạn đã xác minh và hướng phát triển

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
Các giới hạn dưới đây được giữ công khai cho đồ án.

## 1. Giới hạn dữ liệu

### 1.1 42 đơn COD hoàn thành chưa có số tiền thu

SELECT live 2026-12-20:

- 42 đơn `orders.status = completed`, `payments.method = cod`, `payments.status = cod`
- Tổng `orders.total` = 34.692.000
- `payments.received_amount` **IS NULL** trên cả 42 dòng

Báo cáo Phase 5 và đề bài Phase 6 ghi `received_amount = 0`. Xác minh lại: giá trị lưu là NULL; `COALESCE(received_amount, 0)` ra 0. Cả hai cách đọc đều **không** chứng minh đã thu đủ tiền. Không sửa dữ liệu live.

30 đơn completed `paid` có `received_amount` tổng 19.866.000. Đó là tiền đã ghi nhận thu, tách khỏi 42 đơn COD.

### 1.2 51 variant thiếu lịch sử movement khớp tồn

51 biến thể live có `SUM(stock_movements.qty_change) <> product_variants.stock`. Báo cáo Phase 5 gắn với tồn đầu kỳ. Phase 6 xác nhận lại số 51. Không tự tạo movement, không sửa cost layer, không kết luận tồn sai.

Live hiện: tồn `SUM(stock) = 332`, FIFO remaining = 332.

### 1.3 Chưa tính được lợi nhuận ròng

Chưa có dữ liệu chi phí vận hành, vận chuyển, marketing. Báo cáo chỉ có lợi nhuận gộp = doanh thu hàng bán − COGS.

### 1.4 Chưa xác định chi phí AI

`config/ai.php` để `usage_pricing` trống. Dashboard hiện usage/token, không có đơn giá để ra tiền.

### 1.5 Model Gemini

Live mặc định: `gemini-3.5-flash`.  
Không mô tả model mặc định trong code/example là model production:

- `.env.example`: `GEMINI_MODEL=gemini-3.1-flash-lite`
- `config/ai.php` fallback: `gemini-3.5-flash-lite`

## 2. Giới hạn chức năng

- Live chưa có `order_status_histories`, `inventory_reconciliations`, `inventory_reconciliation_lines`, `admin_audit_logs`. Code đã có; live chưa migrate.
- Audit trên live bị bỏ qua vì thiếu bảng.
- Đối soát tồn trên live báo chưa có bảng.
- Timeline đơn trên live không có nguồn lịch sử.
- Checkout runtime working tree chỉ COD. Commit Phase 5 vẫn còn chuyển khoản/QR/SePay. Schema live còn enum `vnpay` và đơn lịch sử `bank_transfer`.
- Một số route admin còn `handlePath` và GET/POST kép.
- `SecurityHeaders` chưa đặt CSP/HSTS.
- Mod không duyệt nội dung đề xuất; quyền đó chỉ Admin. Tài liệu không nâng quyền Mod.
- User kho không nhập hàng và không kiểm đếm.

## 3. Giới hạn kiểm thử

- Phase 6 không có browser automation. UI các phase trước được kiểm bằng HTTP Feature Test.
- Không có GitHub Actions CI.
- Phase 6 không chạy lại full PHPUnit 512.
- Working tree bẩn làm `--list-tests` hiện 476 method; không dùng số này thay 512.
- Test không chứng minh dữ liệu live đã đủ để tính lợi nhuận ròng hay tiền COD đã thu.

## 4. Lệch tài liệu cũ

| Nguồn | Nội dung cũ | Xác minh Phase 6 |
|-------|-------------|------------------|
| Phase 5 report | COD completed `received_amount = 0` | Live lưu NULL, tổng vẫn 42 đơn / 34.692.000 |
| `laravel/README.md` | Migrate DB trống áp 8 migration | Repo hiện có nhiều migration hơn |
| `.env.example` | `DB_DATABASE=webshop` | Cài mới phải dùng DB riêng, không trỏ live |
| Commit Phase 5 | Còn route thanh toán QR/SePay | Working tree đã gỡ; chưa commit |

## 5. Hướng phát triển tương lai

Chỉ là hướng, chưa làm trong Phase 6:

1. Phê duyệt migrate live các bảng history, reconciliation, audit khi đã backup và kiểm tra.
2. Quy trình ghi nhận tiền COD khi hoàn thành, nếu nghiệp vụ yêu cầu.
3. Đối soát 51 biến thể bằng quy trình kiểm kê, không bịa movement lịch sử.
4. Bổ sung chi phí vận hành/vận chuyển/marketing nếu cần lợi nhuận ròng.
5. Điền `usage_pricing` khi có bảng giá nhà cung cấp đã xác minh.
6. Thêm GitHub Actions chạy PHPUnit trên DB test.
7. Bổ sung browser test cho luồng chính.
8. Thống nhất commit phần gỡ cổng thanh toán còn nằm ngoài Phase 5.
9. Cập nhật README số migration và tên DB mẫu cho môi trường mới.

## Liên kết

- [08_TESTING_DOCUMENTATION.md](08_TESTING_DOCUMENTATION.md)
- [05_DATABASE_DESIGN.md](05_DATABASE_DESIGN.md)
- [12_FINAL_DOCUMENTATION_AUDIT.md](12_FINAL_DOCUMENTATION_AUDIT.md)

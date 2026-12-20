# Slide bảo vệ đồ án — Webshop Laravel

Mỗi slide: tiêu đề, nội dung ngắn, gợi ý hình, speaker notes.  
Nguồn số liệu: xác minh 2026-12-20. Không đưa secret.

---

## Slide 1 — Trang bìa

**Tiêu đề:** Xây dựng website bán hàng thời trang trên Laravel 12

**Nội dung:**
- Đề tài tốt nghiệp
- qD Design
- Chuyển đổi từ CodeIgniter 3 sang Laravel

**Gợi ý hình:** Logo shop + ảnh trang chủ storefront

**Speaker notes:** Giới thiệu tên đề tài, phạm vi cửa hàng thời trang, và việc runtime hiện tại là Laravel trong thư mục `laravel/`. Nêu đây là đồ án nâng cấp hệ thống đã có, không phải viết lại từ số không.

---

## Slide 2 — Lý do chọn đề tài

**Tiêu đề:** Vì sao chọn đề tài

**Nội dung:**
- Cửa hàng cần biến thể màu/size, tồn kho, giá vốn
- Bản CI3 đã có storefront và admin
- Laravel hỗ trợ middleware, service, test, migration có kiểm soát

**Gợi ý hình:** Ảnh catalog sản phẩm và màn hình admin kho

**Speaker notes:** Nhấn nhu cầu nghiệp vụ thật: một mẫu áo có nhiều màu size, tồn theo biến thể, giá vốn theo lô nhập. Việc chuyển Laravel nhằm siết quyền, tách service và có PHPUnit bảo vệ database live.

---

## Slide 3 — Mục tiêu và phạm vi

**Tiêu đề:** Mục tiêu và phạm vi

**Nội dung:**
- Storefront: xem hàng, giỏ, đặt COD, tài khoản
- Admin: catalog, đơn, kho, báo cáo, AI
- Ngoài phạm vi hiện tại: lợi nhuận ròng, chi phí AI, CI GitHub

**Gợi ý hình:** Sơ đồ phạm vi hai khối Storefront / Admin

**Speaker notes:** Nói rõ chức năng đã có trong code. Nói luôn phần chưa làm: chưa tính lợi nhuận ròng, live chưa migrate đủ bảng Phase 2–4.

---

## Slide 4 — Công nghệ

**Tiêu đề:** Công nghệ sử dụng

**Nội dung:**
- PHP 8.2, Laravel 12, MySQL 8
- Blade, session `custom_cart`
- PHPUnit, mPDF, PhpSpreadsheet
- Gemini AI

**Gợi ý hình:** Bảng stack ngắn

**Speaker notes:** Môi trường xác minh: Windows, ServBay, Composer, Node/npm, Vite. Timezone ứng dụng là UTC; báo cáo đổi ngày Asia/Saigon sang UTC.

---

## Slide 5 — Kiến trúc

**Tiêu đề:** Kiến trúc hệ thống

**Nội dung:**
- Browser → Route → Middleware → Controller → Service → Model → MySQL
- AI gọi Gemini
- Ảnh lưu file

**Gợi ý hình:** Sơ đồ kiến trúc trong `04_SYSTEM_ARCHITECTURE.md`

**Speaker notes:** Controller không ôm hết nghiệp vụ. Checkout, FIFO, báo cáo, AI nằm ở service. Middleware kiểm đăng nhập và quyền trước khi vào controller.

---

## Slide 6 — Use Case tổng quan

**Tiêu đề:** Actor và Use Case

**Nội dung:**
- Guest, Customer
- User kho, Mod, Admin
- Quyền lấy từ `admins.level`

**Gợi ý hình:** Sơ đồ use case tổng quan trong `03_USE_CASES.md`

**Speaker notes:** User là nhân viên kho, không phải khách. Mod gửi đề xuất sản phẩm nhưng không duyệt nội dung. Chỉ Admin duyệt giá, publish, điều chỉnh kho, audit, export.

---

## Slide 7 — Database

**Tiêu đề:** Thiết kế dữ liệu

**Nội dung:**
- Live 41 bảng; test 45 bảng
- Catalog theo `product_variants`
- Đơn `orders` 1-n `order_items`
- FIFO: layers + allocations

**Gợi ý hình:** ERD catalog và ERD order/FIFO

**Speaker notes:** Nhấn live chưa có 4 bảng history, reconciliation, audit. Không bịa FK: lớp FIFO và allocation hiện chưa khai báo FK trên live, quan hệ là theo cột nghiệp vụ.

---

## Slide 8 — Đặt hàng COD

**Tiêu đề:** Quy trình đặt hàng COD

**Nội dung:**
- Đăng nhập → checkout COD → `pending`
- `confirmed` → `packed` → `completed`
- Hủy khi `pending` hoặc `confirmed`

**Gợi ý hình:** Sơ đồ trạng thái đơn

**Speaker notes:** Runtime hiện tại chỉ COD. FIFO trừ lớp lúc tạo đơn. 42 đơn COD hoàn thành trên live chưa có số tiền thu; không nói đã thu đủ.

---

## Slide 9 — Kho và FIFO

**Tiêu đề:** Kho và FIFO

**Nội dung:**
- Nhập hàng tạo movement và cost layer
- Xuất theo lớp cũ trước
- Một dòng đơn có thể lấy nhiều lớp
- Kiểm đếm không đổi tồn; Admin duyệt mới điều chỉnh

**Gợi ý hình:** Sơ đồ FIFO và sơ đồ đối soát

**Speaker notes:** COGS lấy allocation, không lấy giá bán. 51 biến thể live có tổng movement khác tồn; đồ án ghi giới hạn truy vết, không tự tạo lịch sử.

---

## Slide 10 — Phân quyền và bảo mật

**Tiêu đề:** RBAC và bảo mật

**Nội dung:**
- Admin 0, Mod 1, User 2
- Middleware backend, không chỉ ẩn nút
- CSRF, hash mật khẩu, guard test DB
- Audit log có trên code; live chưa có bảng

**Gợi ý hình:** Ma trận quyền rút gọn

**Speaker notes:** Phase 0b chặn User gọi thẳng `/admin/users` hay accept đơn. TestDatabaseGuard cấm PHPUnit vào `webshop`.

---

## Slide 11 — Báo cáo quản trị

**Tiêu đề:** Báo cáo

**Nội dung:**
- Doanh thu = tổng đơn `completed`
- Đơn hủy không cộng
- COGS từ allocation
- Lợi nhuận gộp ≠ lợi nhuận ròng

**Gợi ý hình:** Ảnh trang `/admin/report` hoặc bảng công thức

**Speaker notes:** Tiền đã thu chỉ gồm payment `paid`. Lọc ngày theo Asia/Saigon. Mod xem report; chỉ Admin export.

---

## Slide 12 — AI Gemini

**Tiêu đề:** Tích hợp AI

**Nội dung:**
- Chat hỗ trợ và bản nháp mô tả sản phẩm
- Model Manager, usage dashboard
- Người quản trị kiểm tra trước khi lưu
- Live mặc định `gemini-3.5-flash`

**Gợi ý hình:** Form tạo mô tả AI và dashboard usage

**Speaker notes:** Prompt cấm bịa chất liệu/thương hiệu. Key lưu mã hóa, không đưa ra slide. `usage_pricing` trống nên chưa có chi phí tiền. Không gọi model mặc định trong `.env.example` là model production.

---

## Slide 13 — Kiểm thử

**Tiêu đề:** Kiểm thử và kết quả

**Nội dung:**
- PHPUnit sqlite `:memory:` và MySQL test allowlist
- Phase 5: 512 passed, 0 failed, 0 skipped
- Không chạy test trên live `webshop`
- Chưa có GitHub Actions

**Gợi ý hình:** Ảnh kết quả PHPUnit Phase 5

**Speaker notes:** 512 chứng minh suite tự động trên cây Phase 5 pass. Không chứng minh UI đã click tay trong Phase 6, cũng không chứng minh dữ liệu live đủ để tính lợi nhuận ròng.

---

## Slide 14 — Hạn chế và hướng phát triển

**Tiêu đề:** Hạn chế

**Nội dung:**
- 42 đơn COD completed chưa có tiền thu
- 51 variant lệch movement/tồn
- Live chưa migrate 4 bảng
- Chưa có chi phí để tính lợi nhuận ròng
- Chưa có CI và browser automation

**Gợi ý hình:** Bảng hạn chế ngắn

**Speaker notes:** Không né. Nói rõ đã xác minh lại: `received_amount` của 42 đơn COD là NULL, báo cáo cũ ghi 0; cả hai đều không phải bằng chứng đã thu tiền.

---

## Slide 15 — Kết luận

**Tiêu đề:** Kết luận

**Nội dung:**
- Hệ thống Laravel đã có storefront, RBAC, đơn, FIFO, báo cáo, AI
- Tài liệu bám code và schema đã xác minh
- Còn việc migrate live và hoàn thiện dữ liệu thu/chi

**Gợi ý hình:** Ảnh trang chủ + admin dashboard

**Speaker notes:** Kết luận vừa đủ: đồ án hoàn thành các phase 0a–5 trên code và test; Phase 6 đóng gói tài liệu. Không merge PR, không migrate live, không deploy trong phần bảo vệ này nếu hội đồng không yêu cầu demo riêng.

---

## Liên kết

- [01_PROJECT_OVERVIEW.md](01_PROJECT_OVERVIEW.md)
- [11_DEFENSE_QA.md](11_DEFENSE_QA.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)

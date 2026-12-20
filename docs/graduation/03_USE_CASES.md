# 03 — Use Case

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
**Role:** Admin = 0, Mod = 1, User = 2. Không đổi ý nghĩa role.

## 1. Actor

| Actor | Điều kiện |
|-------|-----------|
| Guest | Chưa đăng nhập storefront |
| Customer | Đã đăng nhập `users` |
| User | Nhân viên kho, `admins.level = 2` |
| Mod | `admins.level = 1` |
| Admin | `admins.level = 0` |

User trong panel là nhân viên kho, không phải Customer.

## 2. Sơ đồ tổng quan

```mermaid
flowchart LR
  Guest((Guest))
  Customer((Customer))
  User((User kho))
  Mod((Mod))
  Admin((Admin))

  Guest --> UC01[UC-G01 Xem sản phẩm]
  Guest --> UC02[UC-G02 Tìm kiếm và lọc]
  Guest --> UC03[UC-G03 Xem chi tiết]
  Guest --> UC04[UC-G04 Đăng ký / đăng nhập]

  Customer --> UC11[UC-C01 Quản lý tài khoản]
  Customer --> UC12[UC-C02 Quản lý giỏ]
  Customer --> UC13[UC-C03 Đặt hàng COD]
  Customer --> UC14[UC-C04 Theo dõi đơn]
  Customer --> UC15[UC-C05 Xem lịch sử trạng thái]
  Customer --> UC16[UC-C06 Hủy đơn đủ điều kiện]
  Customer --> UC17[UC-C07 Voucher và loyalty]

  User --> UC21[UC-U01 Xem tồn / phiếu / biến động]
  Mod --> UC31[UC-M01 Đề xuất sản phẩm]
  Mod --> UC32[UC-M02 Quản lý nội dung]
  Mod --> UC33[UC-M03 Xử lý đơn]
  Mod --> UC34[UC-M04 Nhập hàng / kiểm đếm]
  Mod --> UC35[UC-M05 Xem báo cáo]
  Mod --> UC36[UC-M06 Quản lý AI]

  Admin --> UC41[UC-A01 Quản lý nhân viên]
  Admin --> UC42[UC-A02 Duyệt nội dung và giá]
  Admin --> UC43[UC-A03 Duyệt điều chỉnh kho]
  Admin --> UC44[UC-A04 Xem audit log]
  Admin --> UC45[UC-A05 Export báo cáo]
  Admin --> UC46[UC-A06 Quản lý voucher]
```

Admin kế thừa các use case quản trị của Mod khi permission cho phép, cộng các quyền chỉ Admin.

## 3. Guest

### UC-G01 — Xem sản phẩm

- **Actor:** Guest
- **Điều kiện trước:** Storefront hoạt động
- **Luồng chính:** Mở trang chủ hoặc danh mục; hệ thống lấy sản phẩm đủ điều kiện bán; hiển thị danh sách
- **Luồng thay thế:** Không có sản phẩm → danh sách trống
- **Điều kiện sau:** Guest vẫn chưa đăng nhập

### UC-G02 — Tìm kiếm và lọc sản phẩm

- **Actor:** Guest
- **Điều kiện trước:** Có từ khóa hoặc bộ lọc size/màu/giá
- **Luồng chính:** Vào `/tim-kiem` hoặc listing; hệ thống lọc theo query; trả kết quả phân trang
- **Luồng thay thế:** Không khớp → không có sản phẩm
- **Điều kiện sau:** Kết quả hiển thị theo bộ lọc

### UC-G03 — Xem chi tiết sản phẩm

- **Actor:** Guest
- **Điều kiện trước:** Có URL `{slug}-p{id}`
- **Luồng chính:** Mở chi tiết; chọn màu/size nếu có biến thể; xem giá, tồn, ảnh, mô tả
- **Luồng thay thế:** Sản phẩm không bán được → không vào luồng mua như hàng đang bán
- **Điều kiện sau:** Guest xem được thông tin công khai

### UC-G04 — Đăng ký và đăng nhập

- **Actor:** Guest
- **Điều kiện trước:** Chưa có phiên khách
- **Luồng chính:** Đăng ký `/dang-ky` hoặc đăng nhập `/dang-nhap`; hệ thống tạo phiên khách
- **Luồng thay thế:** Sai thông tin hoặc vượt rate limit đăng ký → từ chối
- **Điều kiện sau:** Trở thành Customer

## 4. Customer

### UC-C01 — Quản lý tài khoản

- **Actor:** Customer
- **Điều kiện trước:** Đã đăng nhập, qua `customer.auth`
- **Luồng chính:** Mở `/user*`; xem/sửa hồ sơ, địa chỉ, điện thoại theo chức năng tài khoản hiện có
- **Luồng thay thế:** Chưa đăng nhập → chuyển `/dang-nhap`
- **Điều kiện sau:** Thông tin tài khoản được cập nhật nếu lưu thành công

### UC-C02 — Quản lý giỏ hàng

- **Actor:** Customer
- **Điều kiện trước:** Đã đăng nhập; sản phẩm/biến thể còn bán
- **Luồng chính:** Thêm vào `custom_cart`; cập nhật số lượng; xóa dòng
- **Luồng thay thế:** Guest thêm giỏ → bị yêu cầu đăng nhập; lựa chọn có thể được nhớ để thêm sau khi login. Hết hàng hoặc biến thể không hợp lệ → không thêm / bị loại khi checkout sanitize
- **Điều kiện sau:** Session giỏ phản ánh số lượng hiện tại

### UC-C03 — Đặt hàng COD

- **Actor:** Customer
- **Điều kiện trước:** Đã đăng nhập; giỏ không trống; runtime checkout chỉ COD
- **Luồng chính:** Mở `/thanh-toan`; nhập thông tin nhận hàng; chọn COD; gửi đơn; `CheckoutService` khóa tồn, tạo `orders`/`order_items`/`payments`, phân bổ FIFO nếu bật
- **Luồng thay thế:** Chưa đăng nhập → yêu cầu đăng nhập. Giỏ lỗi tồn → về giỏ. Payment khác COD → từ chối
- **Điều kiện sau:** Đơn `pending`; payment COD; tồn đã trừ theo luồng checkout

### UC-C04 — Theo dõi đơn hàng

- **Actor:** Customer
- **Điều kiện trước:** Đã đăng nhập; đơn thuộc khách
- **Luồng chính:** Mở danh sách/chi tiết đơn của mình; xem trạng thái hiện tại
- **Luồng thay thế:** Đơn không thuộc khách → không xem được
- **Điều kiện sau:** Khách biết trạng thái đơn

### UC-C05 — Xem lịch sử trạng thái đơn

- **Actor:** Customer
- **Điều kiện trước:** Đơn thuộc khách; bảng `order_status_histories` tồn tại
- **Luồng chính:** Mở chi tiết đơn; hệ thống đọc lịch sử append-only
- **Luồng thay thế:** Live chưa có bảng → không có timeline lịch sử trên live. Không backfill đơn cũ
- **Điều kiện sau:** Nếu bảng có, khách thấy các lần đổi trạng thái đã ghi

### UC-C06 — Hủy đơn khi đủ điều kiện

- **Actor:** Customer
- **Điều kiện trước:** Đơn thuộc khách; trạng thái `pending` hoặc `confirmed`
- **Luồng chính:** Gửi hủy kèm lý do; service khóa dòng đơn; hoàn tồn/FIFO; ghi `cancelled`
- **Luồng thay thế:** `packed`/`completed`/`cancelled` → từ chối. Hủy lặp → từ chối, không hoàn kho lần hai
- **Điều kiện sau:** Đơn `cancelled` nếu hủy thành công

### UC-C07 — Voucher và loyalty

- **Actor:** Customer
- **Điều kiện trước:** Đã đăng nhập; voucher còn hiệu lực nếu dùng mã
- **Luồng chính:** Áp mã tại checkout; hệ thống kiểm hạn, hạn mức, hạng tối thiểu. Khi đơn hoàn thành, `LoyaltyService::creditOrderCompleted` cộng điểm
- **Luồng thay thế:** Chưa đăng nhập → không dùng voucher. Mã sai → báo lỗi, không áp
- **Điều kiện sau:** Đơn có giảm giá nếu mã hợp lệ; điểm đổi khi đơn hoàn thành hoặc hủy theo service

## 5. User — nhân viên kho

### UC-U01 — Xem chức năng kho theo permission

- **Actor:** User
- **Điều kiện trước:** Đăng nhập admin, `level = 2`
- **Luồng chính:** Mở tồn kho, tồn thấp, phiếu nhập, biến động kho nếu `inventory.view` / `stock.view`
- **Luồng thay thế:** Vào đơn hàng, CMS, report, users → bị middleware từ chối
- **Điều kiện sau:** User chỉ thấy dữ liệu kho được phép xem

### UC-U02 — Nhập hàng

- **Actor:** Không phải User
- **Điều kiện trước:** —
- **Luồng chính:** Không có. `stock.receipt` chỉ Admin và Mod
- **Luồng thay thế:** User gửi request nhập → bị từ chối
- **Điều kiện sau:** Tồn không đổi bởi User

### UC-U03 — Kiểm đếm tồn

- **Actor:** Không phải User
- **Luồng chính:** Không có. `inventory.count` chỉ Admin và Mod
- **Luồng thay thế:** User mở tạo phiếu đối soát → bị từ chối
- **Điều kiện sau:** Không tạo phiếu

### UC-U04 — Thao tác nghiệp vụ được cấp

- **Actor:** User
- **Luồng chính:** Xem dashboard panel và chat hỗ trợ (`panel.home`, `order.chat`); xem kho
- **Luồng thay thế:** Điều chỉnh tồn `inventory.adjust` → chỉ Admin
- **Điều kiện sau:** Không phát sinh quyền ngoài ma trận

## 6. Mod

### UC-M01 — Đề xuất sản phẩm

- **Actor:** Mod, Admin
- **Điều kiện trước:** Có `product.submit`
- **Luồng chính:** Tạo/sửa bản nháp; gửi duyệt; `submission_status` chuyển theo workflow
- **Luồng thay thế:** Sản phẩm không ở trạng thái người gửi được sửa → từ chối
- **Điều kiện sau:** Đề xuất ở `pending` nếu gửi thành công

### UC-M02 — Quản lý sản phẩm và nội dung theo permission

- **Actor:** Mod
- **Điều kiện trước:** `product.manage` hoặc `content.manage`
- **Luồng chính:** Vào danh sách sản phẩm, đánh giá, tin tức, banner, trang nội dung theo route staff
- **Luồng thay thế:** Ghi catalog trực tiếp `product.catalog_write`, duyệt giá, xóa hàng loạt → chỉ Admin
- **Điều kiện sau:** Nội dung staff được cập nhật trong phạm vi quyền

### UC-M03 — Duyệt đề xuất

- **Actor:** Admin, không phải Mod
- **Luồng chính:** Mod không có `product.review`. Duyệt/từ chối nội dung là việc của Admin
- **Luồng thay thế:** Mod gọi route review → bị từ chối
- **Điều kiện sau:** Trạng thái đề xuất không đổi bởi Mod

### UC-M04 — Thao tác đơn hàng

- **Actor:** Mod, Admin
- **Điều kiện trước:** `order.manage`
- **Luồng chính:** Xác nhận, chuyển giao, hoàn thành, hủy theo rule `OrderAdminService`
- **Luồng thay thế:** Sai trạng thái → thông báo lỗi, không đổi
- **Điều kiện sau:** Đơn sang trạng thái mới nếu hợp lệ; lịch sử ghi nếu bảng tồn tại

### UC-M05 — Nhập hàng và kiểm đếm

- **Actor:** Mod, Admin
- **Điều kiện trước:** `stock.receipt` hoặc `inventory.count`
- **Luồng chính:** Tạo/xác nhận phiếu nhập; lập phiếu kiểm đếm
- **Luồng thay thế:** Duyệt điều chỉnh kho → chỉ Admin
- **Điều kiện sau:** Phiếu nhập xác nhận làm tăng tồn; phiếu kiểm đếm chưa đổi tồn

### UC-M06 — Xem báo cáo và AI

- **Actor:** Mod, Admin
- **Luồng chính:** Xem `/admin/report`; dùng AI Model Manager / usage nếu `ai.manage`
- **Luồng thay thế:** Export file → chỉ Admin. Xem audit log → chỉ Admin
- **Điều kiện sau:** Mod xem số liệu, không export

## 7. Admin

### UC-A01 — Quản lý nhân viên và quyền

- **Actor:** Admin
- **Điều kiện trước:** `staff.manage`
- **Luồng chính:** Mở `/admin/admin`; tạo/sửa tài khoản admin theo chức năng hiện có
- **Luồng thay thế:** Mod/User vào → từ chối
- **Điều kiện sau:** Tài khoản nhân viên được cập nhật

### UC-A02 — Quản lý nội dung

- **Actor:** Admin
- **Luồng chính:** Như Mod, cộng quyền chỉ Admin khi route yêu cầu
- **Điều kiện sau:** Nội dung được cập nhật

### UC-A03 — Duyệt giá và công khai sản phẩm

- **Actor:** Admin
- **Điều kiện trước:** `product.price` / `product.publish`; nội dung đã `approved`
- **Luồng chính:** Nhập giá chờ duyệt; duyệt hoặc từ chối giá; publish khi hết blocker
- **Luồng thay thế:** Thiếu ảnh, biến thể, giá nhập, hoặc giá chưa duyệt → không publish
- **Điều kiện sau:** `sale_price_status = approved` và/hoặc `submission_status = published`

### UC-A04 — Quản lý kho và duyệt đối soát

- **Actor:** Admin
- **Luồng chính:** Xem kho, nhập hàng, lập kiểm đếm, duyệt phiếu; `adjustStock` tạo movement
- **Luồng thay thế:** Live chưa có bảng đối soát → trang báo chưa có bảng, không đổi tồn
- **Điều kiện sau:** Tồn đổi chỉ khi duyệt thành công trên DB có bảng

### UC-A05 — Xem audit log

- **Actor:** Admin
- **Điều kiện trước:** `audit.view`
- **Luồng chính:** Mở trang audit; lọc theo thời gian/actor/action nếu UI hỗ trợ
- **Luồng thay thế:** Live chưa có bảng → không có dữ liệu live. Mod/User/Guest bị từ chối
- **Điều kiện sau:** Admin đọc log; không có route sửa/xóa log

### UC-A06 — Xem báo cáo và export

- **Actor:** Admin
- **Luồng chính:** Xem report; export Excel/PDF
- **Điều kiện sau:** File export khớp định nghĩa `ReportService`

### UC-A07 — Quản lý AI configuration

- **Actor:** Admin; Mod cũng có `ai.manage`
- **Luồng chính:** Cấu hình model Gemini, FAQ, usage dashboard; tạo bản nháp mô tả sản phẩm
- **Luồng thay thế:** AI lỗi → không ghi đè mô tả cũ
- **Điều kiện sau:** Cấu hình/usage được cập nhật; mô tả chỉ vào sản phẩm sau khi người quản trị xác nhận trên form

## 8. Liên kết

- [02_REQUIREMENT_ANALYSIS.md](02_REQUIREMENT_ANALYSIS.md)
- [06_BUSINESS_PROCESSES.md](06_BUSINESS_PROCESSES.md)
- [07_FEATURE_DOCUMENTATION.md](07_FEATURE_DOCUMENTATION.md)

# Phase 7.2 — Order Return, Refund & Delivery Tracking

**Ngày audit:** 2026-12-20 (Asia/Saigon)  
**Nhánh:** `cursor/phase-6-graduation-docs-517f`  
**HEAD:** `a30cb01` — docs: add graduation documentation and defense materials  
**Kết luận:** **DỪNG TRƯỚC KHI CODE**

Phase 7.2 chưa triển khai. Không có migration, service, route, test hay thay đổi schema. Live `webshop` chỉ được đọc bằng `SELECT`. Không commit, không push, không deploy, không chuyển Phase 7.3.

Lý do dừng: chưa xác định được số tiền hoàn chính xác theo chính sách hiện có, và luồng hoàn kho hiện tại xung đột với yêu cầu kiểm tra hàng trả trước khi nhập lại tồn bán được. Đề bài yêu cầu báo cáo và đề xuất cách tính trước khi code, không tự giả định phân bổ giảm giá, phí vận chuyển, hay cost basis nhập kho.

---

## 1. Audit baseline

### 1.1 Git và working tree

Trước audit, working tree đã bẩn. Các thay đổi thanh toán chưa commit được giữ nguyên. Không `revert`, `reset`, hay `checkout` ghi đè.

Nhánh đang theo dõi `origin/cursor/phase-6-graduation-docs-517f`.

Nhóm thay đổi ngoài Phase 7.2, không đưa vào phạm vi:

- Xóa/sửa runtime VNPay, SePay, QR: controller, service, config, view, test, `docs/PAYMENT-WEBHOOK.md`
- Checkout, order, layout, CSS, auth views
- Ảnh upload chưa theo dõi
- Báo cáo chưa theo dõi trong `docs/reports/`
- `laravel/database/backups/`

Phase 7.2 không sửa các file đó.

### 1.2 Tài liệu đã đối chiếu

- `docs/reports/WEBSHOP_GRADUATION_PHASE_0A_TEST_ISOLATION_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_0A_1_TEST_STABILIZATION_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_0B_RBAC_HARDENING_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_2_ORDER_WORKFLOW_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_3_INVENTORY_FIFO_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_4_SECURITY_AUDIT_LOG_REPORT.md`
- `docs/reports/WEBSHOP_GRADUATION_PHASE_5_REPORTS_AI_REPORT.md`
- `docs/graduation/06_BUSINESS_PROCESSES.md`
- `docs/graduation/09_LIMITATIONS_AND_FUTURE_WORK.md`
- `docs/reports/STOCK_RECEIPT_FIFO_PHASE_6C_1_1_PARTIAL_RETURN_FIX_REPORT.md`

Phase 6 của đồ án là tài liệu tốt nghiệp trong `docs/graduation/`, không phải báo cáo `WEBSHOP_GRADUATION_PHASE_6_*`.

### 1.3 Live database — chỉ đọc

Database xác nhận: `webshop`.

| Chỉ số | Giá trị |
|---|---|
| Số bảng | 41 |
| orders | 102 |
| payments | 102 |
| `SUM(product_variants.stock)` | 332 |
| `order_item_cost_allocations` | 154 |
| Bảng return / refund / shipment / tracking | không có |
| `order_status_histories` trên live | không có |

Trạng thái đơn live:

| status | số đơn |
|---|---|
| pending | 3 |
| confirmed | 8 |
| packed | 8 |
| completed | 73 |
| cancelled | 10 |

Tiền đơn live:

- 0 đơn có `discount_amount > 0`
- 0 đơn có `shipping_fee > 0`
- 0 đơn lệch `total` so với `subtotal - discount_amount + shipping_fee`
- 0 đơn lệch `subtotal` so với tổng `order_items.line_subtotal`
- 73 đơn completed, tổng `orders.total` = 54.626.000
- 0 đơn completed không gắn `user_id`

Thanh toán của đơn completed:

| method | status | số đơn | received_amount | tổng orders.total |
|---|---|---|---|---|
| cod | cod | 42 | NULL trên cả 42 | 34.692.000 |
| bank_transfer | paid | 30 | tổng 19.866.000 | 19.866.000 |
| bank_transfer | pending | 1 | NULL | 68.000 |

FIFO live:

- Mọi dòng của đơn completed đều có allocation
- Cột allocation: `id`, `order_item_id`, `cost_layer_id`, `qty`, `qty_restored`, `unit_cost`, `line_cost`, `created_at`
- `SUM(qty) = 202`, `SUM(qty_restored) = 0`

Số liệu live không bị ghi. Không migrate `webshop`.

### 1.4 Trạng thái đơn và hủy đơn trong code

`Transaction` dùng 5 trạng thái: `pending`, `confirmed`, `packed`, `completed`, `cancelled`.

Admin/Mod qua `OrderAdminService`:

- `pending` → `confirmed`
- `confirmed` → `packed`
- `confirmed` hoặc `packed` → `completed`
- Hủy bị chặn khi đơn `packed` hoặc `completed`
- Hủy `pending`/`confirmed` gọi `releaseStock`, hoàn FIFO hoặc tồn, ghi lịch sử nếu bảng tồn tại

Khách hủy qua `CheckoutService::cancel` khi đơn `pending` hoặc `confirmed`.

Hoàn kho khi hủy cộng ngay vào tồn bán được. Đó là luồng hủy, không phải luồng nhận hàng trả sau khi đơn đã `completed`.

### 1.5 COD và `received_amount`

Working tree checkout hiện chỉ COD và yêu cầu đăng nhập. `CheckoutService` tạo payment:

- `method = cod`
- `status = cod`
- không ghi `received_amount`

`orders.shipping_fee` được ghi `0`. Voucher giảm trên `orders.discount_amount`. `order_items.line_subtotal = qty * unit_price`, không trừ phần giảm giá.

Live vẫn còn đơn lịch sử `bank_transfer`. Phase này không được tích hợp lại VNPay hoặc SePay. Working tree đã gỡ một phần runtime đó nhưng chưa commit; HEAD Phase 6 vẫn còn các file thanh toán đó.

### 1.6 FIFO

`FifoInventoryService::allocateForOrderItem` phân bổ lúc tạo dòng đơn.

`restorePartialForOrderItem`:

- Khóa dòng đơn và allocation
- Hoàn số lượng về đúng cost layer gốc, allocation mới hơn trước
- Tăng `qty_restored`
- Gọi `InventoryService::restoreForOrder`, cộng ngay `product_variants.stock`
- Ghi `stock_movements` loại `in`, reference `order`
- Kiểm tra tổng layer khớp tồn

`restoreForOrderItem` dùng cho hủy đơn và cũng cộng tồn bán được ngay.

`InventoryService::restoreForOrder` ghi movement với `REFERENCE_ORDER`. Các reference hiện có: `receipt`, `order`, `adjustment`, `manual`. Chưa có reference cho yêu cầu trả hàng.

Cost layer gốc và `unit_cost` của allocation xác định được giá vốn đã xuất. Chưa có hàm hoàn layer mà không cộng tồn bán được. Dùng `restorePartialForOrderItem` lúc nhận hàng trả sẽ làm hàng thành tồn bán được trước khi kiểm tra.

### 1.7 Quyền

- Admin = 0, Mod = 1, User = 2
- `order.manage`: Admin + Mod
- `inventory.view`, `stock.view`: Admin + Mod + User
- `inventory.count`, `stock.receipt`: Admin + Mod
- `inventory.adjust`, `inventory.manage`: chỉ Admin
- Route `/admin/orders*` nằm trong `admin.permission:order.manage`
- User kho vào được panel và xem tồn, không có `order.manage`

Khách xem đơn qua `customer.auth` và `AccountService::ownedTransaction`. Đơn có `user_id` chỉ chủ đơn xem được. Đơn không gắn user có thể xem bằng session access. Phase 7.2 yêu cầu khách đăng nhập và chỉ tạo yêu cầu trên đơn của chính mình; luồng session của đơn không gắn tài khoản không đủ điều kiện đó.

### 1.8 Upload

`UploadImage` kiểm tra phần mở rộng, MIME, dung lượng, và tên file khi xóa. Đây là helper admin, ghi vào thư mục `upload/` ở gốc repo. Chưa có luồng upload minh chứng đổi/trả cho khách. Có thể tái sử dụng kiểm tra an toàn sau khi được duyệt triển khai; chưa làm trong lần dừng này.

### 1.9 Test isolation

`phpunit.xml` mặc định sqlite `:memory:`. `TestDatabaseGuard` chỉ cho sqlite `:memory:` hoặc MySQL `webshop_variant_checkout_e2e_test`. Database `webshop` bị bảo vệ. Isolation đủ để chạy test sau này. Lần này không chạy PHPUnit vì chưa có code Phase 7.2.

---

## 2. Vì sao chưa triển khai

### 2.1 Số tiền hoàn chưa xác định được

Đề bài: ghi số tiền cần hoàn theo số lượng hàng được duyệt trả; nếu chưa đủ dữ liệu thì báo cáo và đề xuất cách tính trước khi code; không tự giả định phí vận chuyển hoặc khoản giảm giá được phân bổ.

Dữ liệu hiện có không đủ để chốt một công thức:

1. Giảm giá chỉ nằm trên `orders.discount_amount`. Dòng hàng giữ giá trước giảm. Live hiện 0 đơn giảm giá, nhưng checkout vẫn áp voucher. Trả một phần đơn có voucher không có số tiền dòng sau giảm.
2. `shipping_fee` có trên schema. Checkout hiện ghi 0. Live hiện 0. Không có chính sách hoàn hay giữ phí ship khi trả một phần.
3. 42 đơn COD completed có `received_amount` NULL, tổng 34.692.000. Không chứng minh đã thu tiền. Không được suy `received_amount` NULL thành đã thu đủ, và không được sửa `received_amount` của đơn cũ.
4. Còn 1 đơn completed `bank_transfer`/`pending`, `received_amount` NULL, tổng 68.000. Runtime mới là COD, nhưng đơn lịch sử này vẫn `completed` và đủ điều kiện trạng thái để khách yêu cầu trả nếu chỉ xét `completed`.
5. 30 đơn completed `bank_transfer`/`paid` có `received_amount` khớp `orders.total`. Phase yêu cầu hoàn tiền COD. Chưa có quyết định có nhận yêu cầu trả trên đơn chuyển khoản lịch sử hay không.

Vì vậy không tạo khoản hoàn và không code công thức hoàn.

### 2.2 Hoàn kho hiện tại xung đột với kiểm tra hàng trả

Đề bài: hàng trả không được cộng tồn bán được khi mới nhận; chỉ Admin duyệt đạt mới được nhập kho bán được; không dùng điều chỉnh tồn thường để che hàng hoàn; audit FIFO trước khi chọn cách nhập lại.

`restorePartialForOrderItem` và luồng hủy đơn cộng tồn bán được ngay, reference `order`. Gọi các hàm này lúc nhận hàng trả sẽ vi phạm bước kiểm tra.

Cost basis của hàng đã bán xác định được từ allocation gốc: `cost_layer_id` và `unit_cost`. Không được tạo layer mới với `cost_price` tùy ý, không ghi đè giá vốn variant.

Chưa có quyết định:

- Hoàn về đúng layer gốc sau khi Admin duyệt đạt, hay giữ hàng đạt ở trạng thái chờ nhập riêng
- Movement reference mới cho return request
- Hàng không đạt đi đâu, vì hệ thống chưa có kho chờ xử lý

Do đó không ghi nhận nhập kho thực tế.

### 2.3 Đổi hàng chưa có chính sách chênh lệch giá

Đề bài cho phép ghi nhận chênh lệch và yêu cầu báo cáo đề xuất trước khi thu hoặc hoàn phần chênh. Hệ thống không có chính sách thu thêm hoặc hoàn chênh. Không tạo payment gateway. Phần đổi hàng chưa code.

### 2.4 Các phần không bị chặn bởi số liệu, nhưng chưa làm vì phase dừng

Theo dõi vận chuyển nội bộ không phụ thuộc công thức hoàn tiền. Schema hiện tại không có bảng shipment. Có thể làm sau khi các quyết định dưới đây được duyệt, trên migration mới và chỉ trên database test. Lần này không tạo bảng, không migrate live.

---

## 3. Đề xuất chính sách — chờ phê duyệt

Các phương án dưới đây chưa được chọn và chưa được code.

### 3.1 Số tiền hoàn dự kiến

**Phương án A — chỉ trả đơn không giảm giá, không phí ship.**  
Số tiền dự kiến = tổng `unit_price * số lượng được duyệt trả`. Từ chối yêu cầu nếu `discount_amount > 0` hoặc `shipping_fee > 0`. Khớp dữ liệu live hiện tại, nhưng chặn đơn voucher phát sinh sau này.

**Phương án B — phân bổ giảm giá theo tỷ lệ dòng.**  
`line_net = line_subtotal / orders.subtotal * (orders.subtotal - orders.discount_amount)`. Hoàn theo số lượng duyệt trên `line_net`. Cần quy tắc làm tròn VND và xử lý phần dư để tổng hoàn không vượt `orders.total - shipping_fee` nếu ship không hoàn. Đây là giả định phân bổ, chỉ làm khi được duyệt rõ.

**Phương án C — hoàn theo số đã thu.**  
Chỉ tạo khoản hoàn khi `received_amount` có giá trị. 42 đơn COD completed hiện tại sẽ không tạo được khoản hoàn cho đến khi Admin ghi nhận số đã thu. Không sửa payment cũ trong phase này nếu chưa được phép.

Phí ship, nếu sau này khác 0: đề xuất mặc định không hoàn ship khi trả một phần; hoàn ship chỉ khi trả toàn bộ đơn và được duyệt. Chưa áp dụng.

Đơn `bank_transfer` lịch sử: đề xuất Phase 7.2 chỉ nhận yêu cầu trên đơn `payments.method = cod`. Đơn chuyển khoản xử lý sau, không mở lại cổng thanh toán.

COD `received_amount` NULL: đề xuất vẫn cho tạo yêu cầu trả trên đơn completed thuộc tài khoản, nhưng khoản hoàn dự kiến tách khỏi số đã thu. Admin xác nhận số thực hoàn ngoài hệ thống. Không đánh dấu đã thu trên payment cũ.

Ràng buộc giữ nguyên khi triển khai:

- Tách số dự kiến hoàn và số Admin xác nhận đã hoàn
- Không `refund_completed` lúc mới tạo khoản cần hoàn
- Mod không xác nhận hoàn tiền
- Không xác nhận vượt số được duyệt
- Retry không tạo hoàn tiền lần hai
- Không ghi đè lịch sử payment
- Không sửa `received_amount` tùy tiện

### 3.2 Nhập lại kho

Đề xuất, chưa code:

1. Nhận hàng: chỉ đổi trạng thái yêu cầu, không đổi `stock`, không đổi layer, không ghi movement.
2. Kiểm tra: đạt / không đạt / cần kiểm tra thêm. Không đạt thì không cộng tồn bán được, lưu lý do.
3. Admin duyệt đạt: hoàn đúng số lượng về `cost_layer_id` gốc của allocation, tăng `qty_restored`, cộng `product_variants.stock`, ghi `stock_movements` reference mới trỏ về return request.
4. Không gọi `restorePartialForOrderItem` ở bước nhận hàng, vì hàm đó cộng tồn ngay.
5. Không dùng `inventory.adjust`.
6. Không tạo layer mới và không đổi `product_variants.cost_price`.
7. Idempotency: unique theo return request item và lần nhập kho đã duyệt.

Cần duyệt reference movement mới trước khi code, vì enum/reference hiện tại chưa có giá trị return.

### 3.3 Đổi hàng

Đề xuất:

- Lưu variant gốc, variant muốn đổi, số lượng, đơn giá hai bên, chênh lệch
- Kiểm tra tồn variant mới lúc duyệt, không trừ kho lúc khách gửi yêu cầu
- Không tự thu thêm hoặc hoàn chênh
- Chênh lệch chỉ ghi nhận để xử lý ngoài hệ thống cho đến khi có chính sách

### 3.4 Vận chuyển

Đề xuất làm sau khi được duyệt, tách khỏi `orders.status`:

- Bảng shipment theo `order_id`
- Lịch sử cập nhật
- Không gọi API hãng vận chuyển
- Không sinh mã vận đơn giả
- Không có dữ liệu thì hiển thị chưa có dữ liệu
- Khách chỉ xem đơn của mình
- Admin/Mod cập nhật theo quyền; User kho không cập nhật nếu không có permission

### 3.5 Trạng thái yêu cầu đề xuất

`pending` → `approved` hoặc `rejected`  
`approved` → `awaiting_return`  
`awaiting_return` → `received`  
`received` → `inspecting`  
`inspecting` → `accepted` hoặc giữ kiểm tra / không đạt  
`accepted` → `refund_pending` với yêu cầu trả; đổi hàng đi luồng xuất variant mới sau khi duyệt  
`refund_pending` → `refund_completed` chỉ khi Admin xác nhận  
Sau hoàn tiền và sau quyết định nhập kho: `completed`  
Khách hủy khi còn `pending`: `cancelled`

Không bỏ qua `inspecting`. Transition sai bị chặn ở backend. Mỗi lần đổi trạng thái có actor, thời điểm, ghi chú, lịch sử, transaction, và chống gửi lặp.

---

## 4. Những gì chưa làm

- Return request, item, lịch sử, kiểm tra hàng
- Refund record và xác nhận hoàn tiền
- Restock sau kiểm tra
- Exchange
- Shipment tracking
- Permission mới
- Migration
- Feature/Unit test Phase 7.2
- PHPUnit full suite

Không có state machine chạy trong code. Không có route, controller, service mới.

---

## 5. An toàn live

Xác nhận sau audit chỉ đọc, 2026-12-20:

- Database đọc: `webshop`
- Số bảng vẫn 41
- orders 102, payments 102, tồn 332, allocations 154
- Không migrate `webshop`
- Không `migrate:fresh`, không `db:wipe`, không `Schema::dropAllTables()`
- Không sửa orders, payments, tồn, FIFO, allocation
- Không commit, không push
- Working tree thanh toán chưa commit được giữ nguyên

Script audit chỉ đọc nằm local tại `laravel/storage/golden_backup_20261220/phase72_audit_readonly.php` và `phase72_audit_readonly_2.php`. Không đưa vào commit.

---

## 6. Việc cần người dùng quyết định trước khi code lại

1. Chọn phương án tính tiền hoàn: A, B, C, hoặc công thức khác.
2. Phí ship khi trả một phần và khi trả cả đơn.
3. Có nhận yêu cầu trả trên 42 đơn COD `received_amount` NULL hay không.
4. Có nhận yêu cầu trả trên đơn `bank_transfer` lịch sử hay chỉ COD.
5. Duyệt cost basis hoàn về layer gốc sau khi Admin kiểm tra đạt.
6. Hàng kiểm tra không đạt lưu ở đâu.
7. Chênh lệch giá khi đổi hàng: chỉ ghi nhận, hay có bước thu/hoàn ngoài hệ thống.
8. Có cho làm riêng phần theo dõi vận chuyển trước khi chốt hoàn tiền và nhập kho hay không.

Phase 7.2 dừng tại đây. Chờ xem báo cáo và phê duyệt. Không chuyển Phase 7.3.

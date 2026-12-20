# 11 — Câu hỏi bảo vệ và gợi ý trả lời

Câu trả lời bám code và xác minh 2026-12-20. Không nhận chức năng chưa triển khai.

## Kiến trúc

**1. Vì sao chuyển từ CodeIgniter 3 sang Laravel?**  
Runtime cũ là CI3. Laravel 12 cho middleware, CSRF framework, service, migration guard và PHPUnit. URL cũ được giữ để tương thích.

**2. Vì sao dùng Service Layer?**  
Checkout, FIFO, đơn, báo cáo, AI cần transaction và tái sử dụng. Controller nhận request và gọi service như `CheckoutService`, `FifoInventoryService`, `ReportService`.

**3. Laravel Middleware có vai trò gì?**  
`admin.auth` bắt đăng nhập panel. `admin.permission` chặn quyền. `customer.auth` bảo vệ `/user*`. `SecurityHeaders` gắn header. `SyncCartSession` đồng bộ giỏ.

**4. Vì sao giữ nhiều URL CI3?**  
Route ghi rõ giữ URL cũ, kể cả hoa thường, để không gãy liên kết cũ.

**5. `handlePath` còn để làm gì?**  
Mô phỏng default routing CI3 `/admin/{ctrl}/{method}`. Đây là phần tương thích còn lại, chưa refactor hết.

## Database

**6. Vì sao cần Product Variant?**  
Một sản phẩm có nhiều màu/size, mỗi cặp có SKU, giá, tồn riêng. Unique `(product_id, color_name, size_name)` và unique `sku`.

**7. Quan hệ Order và OrderItem?**  
`orders` 1-n `order_items`. Dòng đơn snapshot tên, SKU, màu, size, giá, số lượng. FK `order_id → orders.id`.

**8. Vì sao cần transaction?**  
Đặt hàng, hủy đơn, nhập kho, duyệt phiếu phải cùng thành công hoặc cùng rollback: tồn, movement, FIFO, trạng thái đơn.

**9. Vì sao `Transaction` model lại dùng bảng `orders`?**  
Giữ tên model cũ khi chuyển sang schema V2. Bảng thật là `orders`.

**10. Live có đủ bảng như code không?**  
Không. Live 41 bảng. Test DB 45 bảng. Live thiếu history đơn, 2 bảng đối soát, audit log.

**11. FIFO có FK đầy đủ trên live không?**  
`inventory_cost_layers` và `order_item_cost_allocations` chưa thấy FK trong `information_schema`. Quan hệ dùng cột `variant_id`, `order_item_id`, `cost_layer_id`.

## Inventory / FIFO

**12. FIFO là gì?**  
First In, First Out: lấy lớp nhập cũ trước theo `received_at`, rồi `id`.

**13. Vì sao cần cost layer?**  
Mỗi lần nhập có đơn giá riêng. Lớp giữ `qty_remaining` và `unit_cost` để tính giá vốn đúng lô.

**14. Một order item lấy hàng từ nhiều layer thì xử lý thế nào?**  
Vòng lặp lấy `min(số còn cần, qty_remaining)` từng lớp, mỗi phần một dòng `order_item_cost_allocations`. Tổng giá vốn dòng là tổng các phần.

**15. Vì sao không lấy giá vốn gốc làm COGS trong mọi trường hợp?**  
`cost_price` biến thể là giá vốn gốc hiện tại. Lô cũ và lô mới có thể khác giá. Khi FIFO bật, COGS báo cáo lấy allocation.

**16. FIFO chạy lúc nào?**  
Lúc checkout tạo `order_item`, không đợi đơn `completed`.

**17. Hủy đơn thì FIFO ra sao?**  
`restoreForOrderItem` trả số lượng về lớp và cập nhật `qty_restored`.

**18. Kiểm đếm có tự sửa tồn không?**  
Không. Phiếu pending. Chỉ Admin duyệt mới `adjustStock`. Nếu tồn đã đổi sau kiểm đếm thì không áp số cũ.

## Security

**19. RBAC là gì?**  
Phân quyền theo role. Ở đây role là `admins.level`: Admin 0, Mod 1, User 2. Permission map trong `AdminPermission`.

**20. Vì sao không chỉ ẩn nút trên giao diện?**  
Người dùng vẫn gửi request trực tiếp. Phase 0b từng thấy User gọi được URL admin. Backend phải chặn.

**21. CSRF là gì?**  
Token chống request giả từ site khác. Form web Laravel dùng CSRF. Có test CSRF cho account, cart, order.

**22. Audit log giúp ích gì?**  
Ghi ai làm gì, trước/sau, không lưu secret. Chỉ Admin xem. Không có route sửa/xóa. Live chưa có bảng nên chưa ghi trên live.

**23. Làm sao bảo vệ database live khi test?**  
`phpunit.xml` ép sqlite `:memory:`. `TestDatabaseGuard` chỉ cho MySQL `webshop_variant_checkout_e2e_test` và cấm `webshop`.

**24. API key AI được bảo vệ ra sao?**  
Không đưa vào tài liệu/view. `ai_models.api_key_encrypted` lưu bản mã hóa. `.env` không commit.

## AI

**25. Vì sao chọn Gemini?**  
Cấu hình hiện tại `AI_PROVIDER=gemini`, manager mặc định chỉ Gemini. Live đang dùng model Gemini. Không có số liệu so sánh nhà cung cấp khác trong phase này.

**26. AI tạo mô tả hoạt động thế nào?**  
Admin/Mod gửi dữ liệu sản phẩm. Service gọi Gemini, làm sạch HTML, trả bản nháp. Người quản trị sửa rồi mới lưu form.

**27. Làm sao tránh AI tự bịa thông tin?**  
Prompt cấm thêm chất liệu, thương hiệu, xuất xứ nếu không có trong dữ liệu. Ảnh không được sửa tên/size/màu. Vẫn phải có người kiểm, vì prompt không bảo đảm tuyệt đối.

**28. AI lỗi thì sao?**  
Trả lỗi, không ghi đè mô tả cũ.

**29. Model production là gì?**  
Live mặc định `gemini-3.5-flash`. Không lấy `gemini-3.1-flash-lite` trong `.env.example` hay `gemini-3.5-flash-lite` trong config fallback làm model production.

## Testing

**30. Vì sao dùng SQLite test?**  
Nhanh, cô lập, mặc định `:memory:`. Một số case MySQL chạy trên DB allowlist vì cần hành vi MySQL.

**31. Làm sao bảo vệ live database?**  
Guard + phpunit force + MigrationSafetyGuard. Phase 6 chỉ SELECT live.

**32. Full PHPUnit 512 passed chứng minh điều gì?**  
Suite tự động trên cây Phase 5 pass hết, 0 fail, 0 skip, 3436 assertions.

**33. 512 passed không chứng minh điều gì?**  
Không chứng minh browser UI đã được click trong Phase 6, live đã migrate, COD đã thu tiền, hay không còn lỗi ngoài test đã viết.

**34. Vì sao Phase 6 không lấy 476 làm kết quả?**  
Đó là số method `--list-tests` trên working tree bẩn. Data provider nở thêm lúc chạy. Kết quả suite gần nhất vẫn là 512 của Phase 5.

## Giới hạn

**35. Vì sao chưa tính được lợi nhuận ròng?**  
Chưa có chi phí vận hành, vận chuyển, marketing. Hệ thống mới có lợi nhuận gộp.

**36. Vì sao 42 đơn COD có received_amount trống?**  
42 đơn completed, payment COD. Xác minh live: `received_amount` NULL. Báo cáo cũ ghi 0. Hệ thống chưa ghi số tiền COD đã thu khi hoàn thành. Không suy diễn đã thu đủ. Tổng đơn 34.692.000.

**37. Vì sao 51 variant thiếu lịch sử stock movement đầy đủ?**  
`SUM(qty_change)` khác `stock`, gắn tồn đầu kỳ theo báo cáo Phase 5. Phase 6 xác nhận lại 51. Không tự tạo movement.

**38. Vì sao chưa có usage cost AI?**  
`usage_pricing` trống. Dashboard chỉ có token/lượt gọi.

**39. Vì sao live chưa có audit log?**  
Migration Phase 4 chưa được chạy trên live. Service bỏ qua ghi nếu thiếu bảng.

**40. Checkout hiện tại có VNPay/SePay không?**  
Runtime working tree chỉ COD. Commit Phase 5 vẫn còn route cũ. Schema live còn enum `vnpay` và đơn lịch sử chuyển khoản. Không mô tả cổng đó là checkout mới đang chạy.

## Liên kết

- [WEBSHOP_GRADUATION_DEFENSE_SLIDES.md](WEBSHOP_GRADUATION_DEFENSE_SLIDES.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)
- [02_REQUIREMENT_ANALYSIS.md](02_REQUIREMENT_ANALYSIS.md)

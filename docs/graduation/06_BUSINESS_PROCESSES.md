# 06 — Quy trình nghiệp vụ

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
Sơ đồ khớp service hiện tại. Live chưa có một số bảng; chỗ đó ghi rõ.

## A. Product submission

Quyền thực tế: gửi đề xuất = Admin + Mod (`product.submit`). Duyệt nội dung, duyệt giá, publish = chỉ Admin.

```mermaid
flowchart TD
  A[Admin hoặc Mod tạo đề xuất] --> B[submission_status draft]
  B --> C[Gửi duyệt]
  C --> D[pending]
  D --> E{Admin duyệt nội dung?}
  E -->|Từ chối| F[rejected]
  F --> B
  E -->|Duyệt| G[approved]
  G --> H[Admin nhập / gửi giá]
  H --> I[sale_price_status pending_approval]
  I --> J{Admin duyệt giá?}
  J -->|Từ chối| K[Về pending_setup]
  J -->|Duyệt| L[sale_price_status approved]
  L --> M{Đủ điều kiện publish?}
  M -->|Thiếu ảnh / biến thể / giá nhập / giá chưa duyệt| N[Chưa published]
  M -->|Đủ| O[Admin publish]
  O --> P[submission_status published]
```

`ProductSubmissionService::publishBlockers` yêu cầu nội dung `approved`, ảnh đại diện, ít nhất một biến thể active, giá nhập > 0, giá bán `approved`, và `isSellable()`.

## B. Order workflow COD

Runtime checkout hiện tại chỉ COD. Đặt hàng yêu cầu đăng nhập.

```mermaid
flowchart TD
  A[Customer đặt COD] --> B[pending]
  B --> C[Admin/Mod xác nhận]
  C --> D[confirmed]
  D --> E[Admin/Mod chuyển giao]
  E --> F[packed]
  D --> G[Admin/Mod hoàn thành]
  F --> G
  G --> H[completed]
  B --> I{Hủy?}
  D --> I
  I -->|Customer hoặc Admin/Mod| J[cancelled]
  F --> K[Không hủy được]
  H --> K
```

Rule code:

- Accept: chỉ `pending → confirmed`
- Ship: chỉ `confirmed → packed`
- Complete: từ `confirmed` hoặc `packed`
- Admin/Mod cancel: không khi `packed` hoặc `completed`
- Customer cancel: chỉ `pending` hoặc `confirmed`
- FIFO phân bổ lúc tạo dòng đơn, không đợi complete
- Complete gọi `applyBuyed` và cộng loyalty

Lịch sử trạng thái ghi nếu có bảng `order_status_histories`. Live chưa có bảng này.

## C. Inventory receipt

Quyền ghi phiếu: `stock.receipt` = Admin + Mod. User chỉ xem.

```mermaid
flowchart TD
  A[Admin/Mod lập phiếu nhập] --> B{Nháp hay xác nhận ngay?}
  B -->|Nháp| C[stock_receipts draft]
  C --> D[Sửa hoặc hủy nháp]
  D --> E[Hủy nháp không đổi tồn]
  B -->|Xác nhận| F[Transaction]
  C --> F
  F --> G[InventoryService nhận hàng]
  G --> H[Tăng product_variants.stock]
  H --> I[Ghi stock_movements type in]
  I --> J[Tạo inventory_cost_layers]
  J --> K[Phiếu confirmed]
```

`StockReceiptService`: tạo từ form admin có thể xác nhận ngay và cộng tồn trong cùng transaction. Phiếu đã nhập không hoàn kho. Nhập kho không lấy giá bán làm giá vốn lớp FIFO; lớp dùng `unit_cost` dòng nhập.

## D. FIFO allocation

```mermaid
flowchart TD
  A[Checkout tạo order_item] --> B{FIFO bật?}
  B -->|Không| C[Ghi cost_method legacy]
  B -->|Có| D[Khóa lớp còn qty_remaining]
  D --> E[Sắp received_at rồi id]
  E --> F[Lấy lần lượt đến đủ qty]
  F --> G[Giảm qty_remaining]
  G --> H[Ghi order_item_cost_allocations]
  H --> I[Cập nhật fifo_cost_total và cost_price trung bình dòng]
  F --> J{Thiếu lớp?}
  J -->|Có| K[Rollback / lỗi không đủ lô FIFO]
  H --> L{Request lặp đã có allocation?}
  L -->|Đủ qty| M[Trả allocation cũ, không lấy lớp lần hai]
```

Một dòng lấy nhiều lớp: vòng lặp lấy `min(needed, qty_remaining)` từng lớp, mỗi phần một allocation. COGS dòng = tổng `unit_cost × qty` các lớp đã lấy. Không dùng giá vốn gốc cho mọi trường hợp khi FIFO đã bật.

Hủy đơn: `restoreForOrderItem` trả số lượng về lớp và cập nhật `qty_restored`.

## E. Inventory reconciliation

```mermaid
flowchart TD
  A[Admin/Mod lập phiếu kiểm đếm] --> B{Bảng đối soát có trên DB?}
  B -->|Live hiện không| C[Báo chưa có bảng, tồn không đổi]
  B -->|Có| D[Ghi system_qty, counted_qty, variance]
  D --> E[status pending, tồn chưa đổi]
  E --> F{Admin duyệt?}
  F -->|Mod/User| G[Từ chối]
  F -->|Admin| H{Tồn hiện tại còn bằng system_qty?}
  H -->|Không| I[Bắt lập phiếu mới]
  H -->|Có| J[adjustStock theo counted_qty]
  J --> K[Ghi stock_movements adjust]
  K --> L[Phiếu approved]
```

Chỉ Admin có `inventory.adjust`. Kiểm đếm dùng `inventory.count` của Admin + Mod.

## F. AI product description

```mermaid
flowchart TD
  A[Admin/Mod có product.manage yêu cầu AI] --> B[Rate limit]
  B --> C[ProductDescriptionService gửi dữ liệu hệ thống và ảnh]
  C --> D[Gemini trả HTML]
  D --> E[Chuẩn hóa và HtmlSanitizer]
  E --> F[Trả bản nháp JSON]
  F --> G[Người quản trị xem / sửa]
  G --> H[Chèn vào form sản phẩm]
  H --> I[Lưu theo quyền ghi sản phẩm hiện tại]
  D --> J[AI lỗi]
  J --> K[Không ghi đè mô tả cũ]
```

Prompt cấm tự thêm chất liệu, thương hiệu, xuất xứ nếu không có trong dữ liệu. AI không tự publish sản phẩm.

## G. Audit log

```mermaid
flowchart TD
  A[Actor gửi thao tác] --> B{admin.auth và permission?}
  B -->|Không| C[Từ chối, không ghi thành công]
  B -->|Có| D[Service thực hiện nghiệp vụ]
  D --> E{Thành công?}
  E -->|Không| F[Không ghi sự kiện thành công]
  E -->|Có| G{Bảng admin_audit_logs tồn tại?}
  G -->|Live hiện không| H[Bỏ qua ghi, nghiệp vụ vẫn xong]
  G -->|Có| I[Sanitizer loại secret]
  I --> J[Ghi append-only]
```

Không có route sửa/xóa log. `event_key` unique chống ghi trùng khi có.

## Liên kết

- [03_USE_CASES.md](03_USE_CASES.md)
- [05_DATABASE_DESIGN.md](05_DATABASE_DESIGN.md)
- [07_FEATURE_DOCUMENTATION.md](07_FEATURE_DOCUMENTATION.md)

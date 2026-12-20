# 05 — Thiết kế cơ sở dữ liệu và ERD

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)  
**Cách lấy schema:** `SHOW TABLES`, `SHOW COLUMNS`, `SHOW INDEX`, `information_schema.KEY_COLUMN_USAGE` trên MySQL. Không chạy migration.

## 1. Phạm vi schema

| Database | Vai trò | Số bảng |
|----------|---------|---------|
| `webshop` | Live, chỉ đọc | 41 |
| `webshop_variant_checkout_e2e_test` | PHPUnit MySQL | 45 |

Bảng chỉ có trên test DB, có trong migration, **chưa có trên live**:

- `order_status_histories`
- `inventory_reconciliations`
- `inventory_reconciliation_lines`
- `admin_audit_logs`

Live không có bảng nào mà test DB thiếu.

Bảng live: `admins`, `ai_conversations`, `ai_faqs`, `ai_feature_bindings`, `ai_messages`, `ai_models`, `ai_settings`, `ai_usage_logs`, `banners`, `categories`, `colors`, `content_pages`, `inventory_cost_layers`, `migrations`, `order_item_cost_allocations`, `order_items`, `orders`, `password_resets`, `payments`, `point_logs`, `product_images`, `product_reviews`, `product_sale_price_history`, `product_submission_history`, `product_variant_cost_price_history`, `product_variant_expansions`, `product_variants`, `products`, `sizes`, `sliders`, `stock_movements`, `stock_receipt_items`, `stock_receipts`, `stores`, `suppliers`, `user_addresses`, `user_phones`, `user_saved_carts`, `users`, `voucher_uses`, `vouchers`.

## 2. ERD theo module

### 2.1 Catalog

```mermaid
erDiagram
  categories ||--o{ categories : parent_id
  categories ||--o{ products : category_id
  products ||--o{ product_variants : product_id
  products ||--o{ product_images : product_id
  product_variants ||--o{ product_images : variant_id
  products ||--o{ product_reviews : product_id
  users ||--o{ product_reviews : user_id
  products ||--o{ product_submission_history : product_id
  products ||--o{ product_sale_price_history : product_id
  product_variants ||--o{ product_variant_cost_price_history : product_variant_id
  admins ||--o{ products : created_by
```

`colors` và `sizes` là bảng master tên màu/size, unique theo `name`. Live không khai báo FK từ `product_variants.color_name` / `size_name` sang hai bảng này.

`product_variant_expansions` có `product_id` nhưng live không thấy FK trong `information_schema`.

### 2.2 Order và payment

```mermaid
erDiagram
  users ||--o{ orders : user_id
  orders ||--o{ order_items : order_id
  products ||--o{ order_items : product_id
  product_variants ||--o{ order_items : variant_id
  orders ||--|| payments : order_id
  orders ||--o{ voucher_uses : order_id
  vouchers ||--o{ voucher_uses : voucher_id
  users ||--o{ voucher_uses : user_id
  users ||--o{ point_logs : user_id
  orders ||--o{ point_logs : order_id
  orders ||--o{ order_status_histories : order_id
```

`order_status_histories` chỉ có trên test DB.

### 2.3 Inventory và FIFO

```mermaid
erDiagram
  suppliers ||--o{ stock_receipts : supplier_id
  stock_receipts ||--o{ stock_receipt_items : receipt_id
  product_variants ||--o{ stock_receipt_items : variant_id
  product_variants ||--o{ stock_movements : variant_id
  admins ||--o{ stock_movements : created_by
  product_variants ||--o{ inventory_cost_layers : variant_id
  order_items ||--o{ order_item_cost_allocations : order_item_id
  inventory_cost_layers ||--o{ order_item_cost_allocations : cost_layer_id
  inventory_reconciliations ||--o{ inventory_reconciliation_lines : reconciliation_id
```

Xác minh FK live:

- `inventory_cost_layers` **không** có FK trong `information_schema`, dù có index `variant_id`, `product_id`, `stock_receipt_item_id`.
- `order_item_cost_allocations` **không** có FK; có index `(order_item_id, cost_layer_id)`.
- Quan hệ FIFO trên ERD là quan hệ nghiệp vụ theo cột, không phải constraint đã khai báo.

Bảng đối soát chỉ có trên test DB. `inventory_reconciliation_lines.variant_id` không có FK.

### 2.4 Admin, permission và audit

```mermaid
erDiagram
  admins {
    bigint id PK
    varchar email UK
    tinyint level
  }
  admin_audit_logs {
    bigint id PK
    bigint actor_id
    varchar action
    varchar event_key UK
  }
```

Permission không nằm ở bảng riêng. Role là `admins.level`. `admin_audit_logs` chỉ có trên test DB, không FK tới `admins` theo migration.

### 2.5 AI

```mermaid
erDiagram
  users ||--o{ ai_conversations : user_id
  admins ||--o{ ai_conversations : staff_id
  ai_conversations ||--o{ ai_messages : conversation_id
  ai_models ||--o{ ai_feature_bindings : ai_model_id
  ai_models ||--o{ ai_usage_logs : ai_model_id
```

`ai_usage_logs.ai_model_id` không thấy FK live. `ai_settings` độc lập, unique `setting_key`. `ai_faqs` độc lập.

## 3. Bảng và trường quan trọng

### 3.1 Users / Admins

**`users`** — PK `id`. Unique `email`. Trường: `password_hash`, `remember_token`, `loyalty_points`, `loyalty_lifetime_spend`, `loyalty_completed_orders`, `loyalty_tier` (`member|silver|gold|diamond`), `status` (`active|disabled`).

**`admins`** — PK `id`. Unique `email`. `password_hash`, `level` tinyint.

**`password_resets`** — PK `id`. Unique `token_hash`. FK `user_id → users.id`.

**`user_addresses`**, **`user_phones`**, **`user_saved_carts`** — thuộc `users`. Saved cart PK là `user_id`.

### 3.2 Products / variants / categories

**`categories`** — PK `id`. FK `parent_id → categories.id`. Index `parent_id`.

**`products`** — PK `id`. Unique `code`. FK `category_id → categories.id`. Trường nghiệp vụ: `list_price`, `discount_amount`, `status`, `submission_status`, `sale_price_status`, `pending_list_price`, `pending_discount_amount`, người tạo/gửi/duyệt.

**`product_variants`** — PK `id`. Unique `sku`. Unique `(product_id, color_name, size_name)`. FK `product_id → products.id`. Trường: `sale_price`, `cost_price`, `stock`, `min_stock`, `status`.

**`product_images`** — PK `id`. FK product và variant. `path`, `is_primary`.

**`product_reviews`** — PK `id`. Unique `(user_id, product_id)`, unique `(product_id, session_token)`. `stars`, `status` pending/approved/rejected.

### 3.3 Orders / items / payments

**`orders`** — PK `id`. FK `user_id → users.id`. Index `user_id`, `status`, `created_at`. `status` enum `pending|confirmed|packed|completed|cancelled`. Tiền: `subtotal`, `discount_amount`, `shipping_fee`, `total`. `voucher_code`, `cancel_reason`.

**`order_items`** — PK `id`. FK order/product/variant. Snapshot `product_name`, `sku`, `color_name`, `size_name`, `qty`, `unit_price`, `line_subtotal`, `cost_price`, `fifo_cost_total`, `cost_method`.

**`payments`** — PK `id`. Unique `order_id`, `reference`, `gateway_id`. FK `order_id → orders.id`. `method` enum live: `cod|bank_transfer|vnpay`. `status` enum: `cod|pending|paid|review|mismatch`. `received_amount`, `paid_at`.

**`order_status_histories`** (test DB) — PK `id`. FK `order_id → orders.id` cascade. Index `(order_id, created_at)`. `from_status`, `to_status`, `actor_type`, `actor_id`, `note`.

### 3.4 Inventory / FIFO

**`stock_receipts`** — PK `id`. Unique `receipt_code`. Status `draft|confirmed|cancelled`. FK supplier, created_by, confirmed_by.

**`stock_receipt_items`** — PK `id`. FK receipt, variant. `qty`, `unit_cost`, snapshot giá bán lúc nhập.

**`stock_movements`** — PK `id`. FK variant, created_by. `movement_type` `in|out|adjust`. `qty_change`, `before_qty`, `after_qty`, `reference_type`, `reference_id`.

**`inventory_cost_layers`** — PK `id`. Index FIFO `(variant_id, received_at, id)`. `qty_initial`, `qty_remaining`, `unit_cost`, `received_at`, `status`, `source_type`.

**`order_item_cost_allocations`** — PK `id`. `order_item_id`, `cost_layer_id`, `qty`, `qty_restored`, `unit_cost`, `line_cost`.

**`inventory_reconciliations`** (test DB) — PK `id`. Unique `code`. `status`, `counted_by`, `approved_by`.

**`inventory_reconciliation_lines`** (test DB) — PK `id`. FK về phiếu. `system_qty`, `counted_qty`, `variance`, `fifo_remaining`, `reason`, `stock_movement_id`.

### 3.5 Product submission / price history

**`product_submission_history`** — sự kiện duyệt nội dung. FK product, admin.

**`product_sale_price_history`** — lịch sử giá bán. FK product, admin.

**`product_variant_cost_price_history`** — đổi `cost_price` biến thể.

### 3.6 Admin audit logs

**`admin_audit_logs`** (test DB) — PK `id`. Unique `event_key`. Index thời gian, actor, action, target. Không FK. Cột secret không được lưu; sanitizer xử lý trước khi ghi.

### 3.7 AI usage logs

**`ai_usage_logs`** — PK `id`. `provider`, `model_id`, `feature`, token in/out/thinking/cached/total, `success`, `http_status`, `duration_ms`, `created_at`. Index theo thời gian, feature, model, success.

**`ai_models`** — `provider`, `model_id`, `api_key_encrypted`, `is_active`, `is_default`. Live hiện một model mặc định `gemini-3.5-flash`.

## 4. Unique và index quan trọng

| Bảng | Unique / index |
|------|----------------|
| `users.email`, `admins.email` | Unique đăng nhập |
| `products.code`, `product_variants.sku` | Unique mã |
| `product_variants(product_id, color_name, size_name)` | Một biến thể màu/size |
| `payments.order_id` | Một payment / đơn |
| `orders.status`, `orders.created_at` | Lọc đơn và báo cáo |
| `inventory_cost_layers(variant_id, received_at, id)` | Thứ tự FIFO |
| `vouchers.code` | Unique mã voucher |
| `admin_audit_logs.event_key` | Chống ghi trùng sự kiện |
| `stock_receipts.receipt_code` | Unique phiếu nhập |

## 5. Đối chiếu migration

Migration trong repo gồm baseline V2, VNPay enum, AI Model Manager, idle chat, duyệt giá, FIFO, usage log, lịch sử giá vốn, sale_price biến thể, submission, remember_token, variant expansion, order status history, reconciliation, audit log.

`2026_11_26_120000_add_vnpay_to_payments_method_enum.php` giải thích vì sao live enum còn `vnpay`. Đó là schema lịch sử, không phải bằng chứng checkout VNPay đang chạy.

README nói migrate database trống áp 8 migration đã lỗi thời so với danh sách hiện tại.

## 6. Liên kết

- [04_SYSTEM_ARCHITECTURE.md](04_SYSTEM_ARCHITECTURE.md)
- [06_BUSINESS_PROCESSES.md](06_BUSINESS_PROCESSES.md)
- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)

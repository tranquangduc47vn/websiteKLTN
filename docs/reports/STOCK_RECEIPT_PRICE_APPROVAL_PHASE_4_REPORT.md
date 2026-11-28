# Phase 3 Hardening + Phase 4 — Duyệt giá bán & gate storefront

**Dự án:** `D:\webshop\laravel`  
**Ngày:** 2026-11-27  
**Phase trước:** [STOCK_RECEIPT_PRICE_APPROVAL_PHASE_3_REPORT.md](./STOCK_RECEIPT_PRICE_APPROVAL_PHASE_3_REPORT.md)

---

## PHẦN A — Phase 3 Hardening

### Kết quả

| # | Yêu cầu | Trạng thái |
|---|---------|------------|
| 1 | Test rollback khi nhập kho lỗi giữa chừng | ✓ `test_multi_variant_receipt_rolls_back_on_second_stock_failure` |
| 2 | Rollback đồng thời phiếu, dòng, snapshot, tồn, movement | ✓ assert count = 0 / stock = 0 |
| 3 | Nhiều biến thể — lỗi dòng 2 | ✓ Mock `InventoryService::receiveStock` |
| 4 | Stale `margin_confirm_basis` phía server | ✓ test HTTP + unit validator |
| 5 | Server là nguồn tin cậy | ✓ (không đổi nghiệp vụ Phase 3) |

### File

- `tests/Feature/Admin/StockReceiptPhase3Test.php` — thêm 2 test (11 passed)

### Ghi chú

- Rollback `insertLines` riêng: vẫn nằm trong cùng `DB::transaction` với `receiveStock`; test mock inventory là đường thực tế nhất trên SQLite.
- Chưa mô phỏng lỗi SQL tại `insertLines` (cần hook production-only nếu cần sau).

---

## PHẦN B — Phase 4: Duyệt giá bán

### Nghiệp vụ

| Chức năng | Mô tả |
|-----------|--------|
| Đề xuất giá | Form admin → `ProductSalePriceService::applyAdminPriceInput` |
| Chờ duyệt | `sale_price_status = pending_approval`, `pending_*` |
| Duyệt | Admin/Mod POST `approve-price/{id}` → áp `list_price`, xóa `pending_*`, `approved`, audit |
| Từ chối | POST `reject-price/{id}` → xóa `pending_*`, giữ giá đang bán |
| Đổi giá sau duyệt | Giá cũ hiệu lực tới khi duyệt giá mới |
| Giá 0đ | Không duyệt (`approve()` từ chối final ≤ 0) |
| Tạo SP admin | Giá form → pending, không auto-approved |
| Lịch sử | `product_sale_price_history` (proposed / approved / rejected) |

### File chính

| File |
|------|
| `app/Services/Catalog/ProductSalePriceService.php` |
| `app/Services/ProductAdminService.php` |
| `app/Http/Controllers/Admin/ProductController.php` |
| `resources/views/admin/products/form.blade.php` |
| `app/Models/Product.php` (`isSellable`, `adminDisplay*`, scope fallback) |

---

## PHẦN C — Bảo vệ luồng bán

| Khu vực | Cơ chế |
|---------|--------|
| Danh mục / tìm kiếm / home / khuyến mãi | `->sellable()` trên query |
| Chi tiết SP | `isSellable()` → redirect |
| Giỏ hàng | `CartSessionService::add` + `sanitizeForCheckout` |
| Checkout | Làm sạch giỏ loại SP không sellable |
| Sitemap | `sellable()` |
| AI assistant / gợi ý SP | `sellable()` / `isSellable()` |
| Không có cột `sale_price_status` | Fallback: chỉ kiểm tra giá > 0 (tương thích pre-migration) |

---

## PHẦN D — Kiểm thử

```bash
cd laravel
php artisan test --filter=StockReceiptPhase3Test
php artisan test --filter=ProductSalePriceApprovalTest
php artisan test --filter=ProductSellableGateTest
php artisan test --filter=ProductSalePriceStatusTest
php artisan test --filter=ProductSalePriceApprovalMigrationTest
```

| Suite | Kết quả (SQLite) |
|-------|------------------|
| `StockReceiptPhase3Test` | 11 passed |
| `ProductSalePriceApprovalTest` | 5 passed |
| `ProductSellableGateTest` | 5 passed |
| Phase 2 unit tests | 3 passed |

### Coverage theo spec D

| Case | Test |
|------|------|
| SP mới chưa giá không bán | sellable gate pending_setup |
| Chờ duyệt không bán | pending_approval gate |
| Đã duyệt được mua | approved add cart |
| Giá mới chờ không thay giá cũ | `pending_change...` |
| Từ chối giữ giá cũ | `reject_price...` |
| Duyệt cập nhật giá | `approve_applies...` |
| inactive không bán | inactive gate |
| Giá 0 không duyệt | `cannot_approve_zero_price` |
| Inject giỏ / API | `sanitize_drops_unsellable` |
| Đơn/giỏ cũ | Checkout sanitize (logic tương tự CI3, không xóa đơn cũ) |

---

## PHẦN E — Giới hạn

- **Không** migrate staging/production (theo chỉ đạo).
- **Không** FIFO (Phase 5).
- MySQL chưa xác minh end-to-end; SQLite + migration Phase 2 in-memory.
- Storefront: chỉ chặn/logic backend + redirect chi tiết; không redesign UI.

---

## Vấn đề / Phase 5 gợi ý

1. Trang riêng «Duyệt giá chờ» trên admin (lọc `pending_approval`).
2. Thông báo Mod khi có đề xuất giá.
3. Sau migrate staging: smoke test giỏ + đơn thật.
4. FIFO / COGS (Phase 5).

---

*Phase 3 hardened + Phase 4 code-complete trên PHPUnit (SQLite). Vận hành: migrate DB có backup → QA admin duyệt giá → monitor storefront.*
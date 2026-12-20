# 08 — Tài liệu kiểm thử

**Ngày xác minh:** 2026-12-20 (Asia/Saigon)

## 1. Kết quả thực tế được dùng

Full PHPUnit gần nhất được báo cáo Phase 5, chạy trên cây cô lập Phase 5:

**512 passed, 0 failed, 0 skipped, 3436 assertions.**

Phase 6 **không chạy lại** full suite. Working tree hiện có thay đổi chưa commit, gồm xóa `PaymentWebhookTest` và các unit test VNPay. Vì vậy không lấy lần chạy trên working tree bẩn làm kết quả Phase 5.

`php vendor/bin/phpunit --list-tests` trên working tree hiện tại liệt kê **476** method. Con số này không thay thế 512, vì data provider nở thêm test lúc chạy và working tree đã khác commit Phase 5.

Các mốc suite trước đó, lấy từ báo cáo phase:

| Phase | Kết quả báo cáo |
|-------|-----------------|
| 0a | PASS WITH WARNINGS; còn 9 FAIL ngoài 5 lỗi gốc |
| 0a.1 | 408 passed, 0 failed, 0 skipped, 2770 assertions |
| 0b | 450 passed, 0 failed, 0 skipped, 3092 assertions |
| 2 | 464 passed, 0 failed, 0 skipped, 3189 assertions |
| 3 | 481 passed, 0 failed, 0 skipped, 3276 assertions |
| 4 | 494 passed, 0 failed, 0 skipped, 3346 assertions |
| 5 | 512 passed, 0 failed, 0 skipped, 3436 assertions |

## 2. Môi trường test

- PHPUnit mặc định: sqlite `:memory:` (`phpunit.xml`, `force="true"`)
- MySQL test allowlist: chỉ `webshop_variant_checkout_e2e_test`
- `TestDatabaseGuard` giữ nguyên
- Database bảo vệ: `webshop`, `webshop_legacy_pre_v2`, `webshop_v2_migration`, `webshop_v2_cutover`
- Không dùng live `webshop` để chạy test
- Không gọi API AI thật trong PHPUnit theo báo cáo Phase 5

## 3. Phân loại theo module

Không có số passed riêng từng module trong lần chạy 512, ngoài `Phase5ReportsAiTest` 18 test được ghi trong PR #8. Dưới đây là file test trên commit Phase 5, không phải số passed từng module.

| Module | File test tiêu biểu trên HEAD Phase 5 |
|--------|----------------------------------------|
| Authentication | `AccountTest`, `AuthThrottleTest`, `AccountCsrfTest` |
| RBAC | `AdminPermissionTest`, `RbacHardeningTest`, `AiModelManagerPermissionTest` |
| Product | `ProductCatalogTest`, `ProductSellableGateTest`, `UnifiedProductPricingTest` |
| Product approval | `ProductSubmissionPhase2Test` … `Phase5Test`, `ProductSalePriceApprovalTest`, `ProductSubmissionGateHttpTest` |
| Cart | `CartTest`, `CartCsrfTest`, `StorefrontRegressionTest` |
| Checkout COD | `OrderTest`, `VariantOverrideCheckoutRegressionTest` |
| Order | `OrderWorkflowPhase2Test`, `OrderCustomerTest`, `OrderCsrfTest` |
| Order history | `OrderWorkflowPhase2Test` |
| Inventory | `InventoryTest`, `InventoryPhase3AdminTest`, `StockReceiptPhase3Test` |
| FIFO | `FifoInventoryTest`, `InventoryFifoPhase3Test` |
| Reconciliation | `InventoryPhase3AdminTest`, `InventoryFifoPhase3Test` |
| Audit log | `SecurityAuditLogPhase4Test`, `AuditLogSanitizerTest` |
| Reports | `ReportTest`, `ReportExportTest`, `Phase5ReportsAiTest` |
| AI | `AiModelManagerTest`, `AiUsageTrackingTest`, `ProductAiDescriptionTest`, `AiChatTest`, `GeminiOnlyConfigurationTest` |
| Payment lịch sử trên HEAD | `PaymentWebhookTest`, `VNPayReferenceTest`, `VNPayServiceTest`, `VNPaySignatureTest` |

Working tree đã xóa 4 file payment ở nhóm cuối. Đó là thay đổi chưa commit, không thuộc commit Phase 5.

## 4. Unit test

Suite `tests/Unit`: permission matrix, sanitizer audit, pricing, FIFO/catalog helper, Gemini resolver/usage, `TestDatabaseGuard`, V2 baseline. Chạy sqlite memory trừ khi test tự chuyển kết nối.

## 5. Feature test

Suite `tests/Feature`: HTTP storefront/admin, RBAC, checkout, đơn, kho, báo cáo, AI. Một phần dùng `LegacyMysqlTestCase` trên DB allowlist.

## 6. Database test isolation

Phase 0a thêm guard fail-fast. PHPUnit từ chối sqlite khác `:memory:` và MySQL ngoài allowlist. Guard còn đối chiếu `DB_DATABASE` trong `.env` để test DB không trùng live.

## 7. Security test

Có test CSRF account/cart/order, RBAC hardening, audit log Phase 4, AI security, model fillable, throttle đăng ký. Đây là kiểm HTTP/backend, không phải pentest độc lập.

## 8. Regression test

Có `AccountRegressionTest`, `OrderRegressionTest`, `StorefrontRegressionTest`, `VariantOverrideCheckoutRegressionTest`. Full suite Phase 5 là hồi quy tổng sau các phase trước.

## 9. Những gì 512 passed chứng minh và không chứng minh

Chứng minh: trên cây test Phase 5, các case tự động đã viết đều pass; guard DB test hoạt động trong lần chạy đó.

Không chứng minh:

- UI đã được click trên trình duyệt trong Phase 6
- Live đã migrate đủ bảng Phase 2/3/4
- 42 đơn COD đã thu tiền
- 51 biến thể đã đủ lịch sử movement
- Không còn lỗi ngoài phạm vi test đã viết
- Working tree bẩn hiện tại vẫn 512 test

## 10. CI

Repository không có `.github/workflows`. Chưa có GitHub Actions CI.

## Liên kết

- [09_LIMITATIONS_AND_FUTURE_WORK.md](09_LIMITATIONS_AND_FUTURE_WORK.md)
- [10_INSTALLATION_GUIDE.md](10_INSTALLATION_GUIDE.md)
- [../reports/WEBSHOP_GRADUATION_PHASE_5_REPORTS_AI_REPORT.md](../reports/WEBSHOP_GRADUATION_PHASE_5_REPORTS_AI_REPORT.md)

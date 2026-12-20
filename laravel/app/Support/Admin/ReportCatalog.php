<?php

namespace App\Support\Admin;

use Illuminate\Support\Facades\Schema;

final class ReportCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            ['slug' => 'sales', 'title' => 'Sales Report', 'group' => 'Bán hàng', 'permission' => 'order.manage', 'schema' => null, 'summary' => 'Doanh thu đơn hoàn thành, tiền đã thu và lợi nhuận gộp FIFO.'],
            ['slug' => 'orders', 'title' => 'Order Report', 'group' => 'Bán hàng', 'permission' => 'order.manage', 'schema' => null, 'summary' => 'Danh sách đơn theo trạng thái, không kèm thông tin liên hệ.'],
            ['slug' => 'products', 'title' => 'Product Performance Report', 'group' => 'Bán hàng', 'permission' => 'order.manage', 'schema' => null, 'summary' => 'Số lượng bán và doanh thu dòng của đơn hoàn thành.'],
            ['slug' => 'customers', 'title' => 'Customer Report', 'group' => 'Bán hàng', 'permission' => 'users.manage', 'schema' => null, 'summary' => 'Khách mua hàng theo mã KH, không hiện email hay điện thoại.'],
            ['slug' => 'vouchers', 'title' => 'Voucher Report', 'group' => 'Bán hàng', 'permission' => 'voucher.manage', 'schema' => 'vouchers', 'summary' => 'Mã giảm giá và lượt dùng đã ghi nhận.'],
            ['slug' => 'inventory', 'title' => 'Inventory Report', 'group' => 'Kho', 'permission' => 'inventory.view', 'schema' => null, 'summary' => 'Tồn biến thể và giá trị FIFO còn lại.'],
            ['slug' => 'fifo', 'title' => 'FIFO & Cost Report', 'group' => 'Kho', 'permission' => 'order.manage', 'schema' => null, 'summary' => 'Giá vốn FIFO và lợi nhuận gộp dùng FifoProfitService.'],
            ['slug' => 'ai-usage', 'title' => 'AI Usage Report', 'group' => 'Hệ thống', 'permission' => 'ai.manage', 'schema' => 'ai_usage_logs', 'summary' => 'Lượt gọi AI, token và trạng thái thành công.'],
            ['slug' => 'returns', 'title' => 'Return Report', 'group' => 'Sau bán', 'permission' => 'order.manage', 'schema' => 'order_return_requests', 'summary' => 'Yêu cầu đổi trả.'],
            ['slug' => 'refunds', 'title' => 'Refund Report', 'group' => 'Sau bán', 'permission' => 'order.manage', 'schema' => 'order_refunds', 'summary' => 'Hoàn tiền COD.'],
            ['slug' => 'cod-verifications', 'title' => 'COD Verification Report', 'group' => 'Sau bán', 'permission' => 'order.manage', 'schema' => 'order_cod_verifications', 'summary' => 'Xác minh tiền COD đã thu.'],
            ['slug' => 'shipments', 'title' => 'Shipment Report', 'group' => 'Sau bán', 'permission' => 'order.manage', 'schema' => 'order_shipments', 'summary' => 'Vận đơn nội bộ.'],
            ['slug' => 'admin-activity', 'title' => 'Admin Activity Report', 'group' => 'Hệ thống', 'permission' => 'audit.view', 'schema' => 'admin_audit_logs', 'summary' => 'Nhật ký thao tác quản trị.'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        foreach (self::all() as $item) {
            if ($item['slug'] === $slug) {
                return $item;
            }
        }

        return null;
    }

    public static function deployed(array $item): bool
    {
        $schema = $item['schema'] ?? null;
        if ($schema === null || $schema === '') {
            return true;
        }

        return Schema::hasTable((string) $schema);
    }

    public static function allowed(array $item, mixed $admin): bool
    {
        return AdminPermission::isStaff($admin) && AdminPermission::can($admin, (string) $item['permission']);
    }
}

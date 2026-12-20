<?php

namespace App\Support\Admin;

use App\Models\Transaction;

/**
 * Trạng thái vận chuyển nội bộ. Tách khỏi orders.status.
 */
final class ShipmentStatus
{
    public const AWAITING = 'awaiting_shipment';

    public const SHIPPED = 'shipped';

    public const IN_TRANSIT = 'in_transit';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    /** @var list<string> */
    public const ALL = [
        self::AWAITING,
        self::SHIPPED,
        self::IN_TRANSIT,
        self::DELIVERED,
        self::FAILED,
    ];

    public static function label(?string $status): string
    {
        return match ((string) $status) {
            self::AWAITING => 'Chờ gửi hàng',
            self::SHIPPED => 'Đã gửi hàng',
            self::IN_TRANSIT => 'Đang vận chuyển',
            self::DELIVERED => 'Giao thành công',
            self::FAILED => 'Giao không thành công',
            default => 'Chưa có dữ liệu vận chuyển',
        };
    }

    /**
     * @return list<string>
     */
    public static function next(?string $current): array
    {
        return match ((string) $current) {
            '' => [self::AWAITING],
            self::AWAITING => [self::SHIPPED],
            self::SHIPPED => [self::IN_TRANSIT],
            self::IN_TRANSIT => [self::DELIVERED, self::FAILED],
            self::FAILED => [self::IN_TRANSIT],
            default => [],
        };
    }

    public static function orderAllowsTracking(string $orderStatus): bool
    {
        return in_array($orderStatus, [
            Transaction::STATUS_CONFIRMED,
            Transaction::STATUS_PACKED,
            Transaction::STATUS_COMPLETED,
        ], true);
    }
}

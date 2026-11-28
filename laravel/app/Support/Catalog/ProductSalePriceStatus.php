<?php

namespace App\Support\Catalog;

/** Trạng thái duyệt giá bán (tách khỏi products.status active/inactive). */
final class ProductSalePriceStatus
{
    /** Chưa thiết lập giá bán hợp lệ. */
    public const PENDING_SETUP = 'pending_setup';

    /** Có giá đề xuất hoặc giá chưa được duyệt chính thức. */
    public const PENDING_APPROVAL = 'pending_approval';

    /** Giá bán hiện tại (list_price − discount) đã được duyệt — đủ điều kiện bán (kèm gate khác). */
    public const APPROVED = 'approved';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::PENDING_SETUP, self::PENDING_APPROVAL, self::APPROVED];
    }

    public static function label(string $status): string
    {
        return match ($status) {
            self::PENDING_SETUP => 'Chờ thiết lập giá',
            self::PENDING_APPROVAL => 'Chờ duyệt giá',
            self::APPROVED => 'Đã duyệt giá',
            default => $status,
        };
    }
}
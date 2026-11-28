<?php

namespace App\Support\Catalog;

/** Trạng thái duyệt nội dung sản phẩm (tách khỏi sale_price_status và products.status kinh doanh). */
final class ProductSubmissionStatus
{
    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const REJECTED = 'rejected';

    public const APPROVED = 'approved';

    public const PUBLISHED = 'published';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::PENDING,
            self::REJECTED,
            self::APPROVED,
            self::PUBLISHED,
        ];
    }

    public static function label(string $status): string
    {
        return match ($status) {
            self::DRAFT => 'Bản nháp',
            self::PENDING => 'Chờ duyệt nội dung',
            self::REJECTED => 'Từ chối nội dung',
            self::APPROVED => 'Đã duyệt nội dung',
            self::PUBLISHED => 'Đã công khai',
            default => $status,
        };
    }

    /** Đủ điều kiện hiển thị storefront khi bật cổng submission (Phase 3+). */
    public static function storefrontVisible(string $status): bool
    {
        return $status === self::PUBLISHED;
    }
}
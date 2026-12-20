<?php

namespace App\Support\Storefront;

final class ReturnStatus
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const WAITING = 'waiting_for_customer';

    public const RECEIVED = 'received';

    public const INSPECTING = 'inspecting';

    public const PASSED = 'inspection_passed';

    public const FAILED = 'inspection_failed';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /** @var list<string> */
    public const RESERVED = [
        self::PENDING,
        self::ACCEPTED,
        self::WAITING,
        self::RECEIVED,
        self::INSPECTING,
        self::PASSED,
    ];

    /** @var list<string> */
    public const CUSTOMER_CANCEL = [
        self::PENDING,
        self::WAITING,
    ];

    public static function label(string $status): string
    {
        return match ($status) {
            self::PENDING => 'Chờ tiếp nhận',
            self::ACCEPTED => 'Đã tiếp nhận yêu cầu',
            self::WAITING => 'Chờ khách bổ sung thông tin',
            self::RECEIVED => 'Đã nhận hàng',
            self::INSPECTING => 'Đang kiểm tra',
            self::PASSED => 'Kiểm tra đạt',
            self::FAILED => 'Kiểm tra không đạt',
            self::REJECTED => 'Từ chối yêu cầu',
            self::CANCELLED => 'Đã hủy',
            default => $status,
        };
    }

    /**
     * @return list<string>
     */
    public static function staffNext(string $current): array
    {
        return match ($current) {
            self::PENDING => [self::ACCEPTED, self::WAITING, self::REJECTED],
            self::WAITING => [self::ACCEPTED, self::REJECTED],
            self::ACCEPTED => [self::RECEIVED],
            self::RECEIVED => [self::INSPECTING],
            self::INSPECTING => [self::PASSED, self::FAILED],
            default => [],
        };
    }
}

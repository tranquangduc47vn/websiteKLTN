<?php

namespace App\Support\Payment;

final class RefundStatus
{
    public const PENDING_VERIFICATION = 'pending_verification';

    public const VERIFIED = 'verified';

    public const REFUND_PENDING = 'refund_pending';

    public const REFUNDED = 'refunded';

    public const REJECTED = 'rejected';

    /** @var list<string> */
    public const HOLDS_AMOUNT = [
        self::PENDING_VERIFICATION,
        self::VERIFIED,
        self::REFUND_PENDING,
        self::REFUNDED,
    ];

    public static function label(string $status): string
    {
        return match ($status) {
            self::PENDING_VERIFICATION => 'Chờ xác minh tiền COD',
            self::VERIFIED => 'Đã xác minh tiền thu',
            self::REFUND_PENDING => 'Chờ xác nhận đã hoàn tiền',
            self::REFUNDED => 'Đã hoàn tiền',
            self::REJECTED => 'Từ chối hoàn tiền',
            default => $status,
        };
    }
}

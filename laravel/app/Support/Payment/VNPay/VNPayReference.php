<?php

namespace App\Support\Payment\VNPay;

/**
 * Mã tham chiếu giao dịch (vnp_TxnRef) — unique trong payments.reference (varchar 32).
 */
final class VNPayReference
{
    /** Giới hạn `payments.reference` (varchar 32) và vnp_TxnRef (VNPay ≤ 100). */
    public const MAX_LENGTH = 32;

    public static function forOrder(int $orderId): string
    {
        if ($orderId <= 0) {
            throw new \InvalidArgumentException('order_id phải lớn hơn 0.');
        }

        $ref = 'VN' . $orderId;
        if (strlen($ref) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(
                'Mã tham chiếu VNPay vượt quá ' . self::MAX_LENGTH . ' ký tự.'
            );
        }

        return $ref;
    }
}
<?php

namespace Tests\Unit\Payment;

use App\Support\Payment\VNPay\VNPayReference;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VNPayReferenceTest extends TestCase
{
    public function test_reference_format_and_uniqueness_per_order(): void
    {
        $this->assertSame('VN1', VNPayReference::forOrder(1));
        $this->assertSame('VN889', VNPayReference::forOrder(889));
        $this->assertNotSame(VNPayReference::forOrder(1), VNPayReference::forOrder(2));
    }

    public function test_reference_respects_max_length_for_large_int_order_id(): void
    {
        $ref = VNPayReference::forOrder(PHP_INT_MAX);
        $this->assertLessThanOrEqual(VNPayReference::MAX_LENGTH, strlen($ref));
        $this->assertSame('VN' . PHP_INT_MAX, $ref);
    }

    public function test_reference_digit_budget_matches_payments_column(): void
    {
        $this->assertSame(30, VNPayReference::MAX_LENGTH - strlen('VN'));
    }

    public function test_reference_rejects_non_positive_order_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        VNPayReference::forOrder(0);
    }
}
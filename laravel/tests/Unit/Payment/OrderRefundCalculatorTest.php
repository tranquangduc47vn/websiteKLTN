<?php

namespace Tests\Unit\Payment;

use App\Services\OrderRefundCalculator;
use App\Support\Payment\LargestRemainder;
use PHPUnit\Framework\TestCase;

class OrderRefundCalculatorTest extends TestCase
{
    public function test_largest_remainder_keeps_exact_total(): void
    {
        $allocated = LargestRemainder::allocate([10000, 20000, 30000], 10000);

        $this->assertSame([1667, 3333, 5000], $allocated);
        $this->assertSame(10000, array_sum($allocated));
    }

    public function test_partial_quantity_refunds_sum_to_line_net(): void
    {
        $calculator = new OrderRefundCalculator();
        $first = $calculator->refundMinorForQty(10000, 3, 0, 1);
        $rest = $calculator->refundMinorForQty(10000, 3, 1, 2);

        $this->assertSame(10000, $first + $rest);
        $this->assertSame(3334, $first);
    }
}

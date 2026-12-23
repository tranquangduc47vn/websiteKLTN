<?php

namespace Tests\Unit\Storefront;

use App\Support\Storefront\OrderStatus;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class OrderCreatedTimeTest extends TestCase
{
    public function test_order_time_is_shown_in_vietnam_time(): void
    {
        $utc = Carbon::parse('2026-12-23 06:40:00', 'UTC');

        $this->assertSame('13:40 23/12/2026', OrderStatus::formatCreated($utc->getTimestamp()));
    }
}

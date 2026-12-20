<?php

namespace Tests\Unit\Admin;

use App\Support\Admin\ReportPeriod;
use Tests\TestCase;

class ReportPeriodTest extends TestCase
{
    public function test_timezone_is_ho_chi_minh(): void
    {
        $this->assertSame('Asia/Ho_Chi_Minh', ReportPeriod::TZ);
    }

    public function test_local_day_bounds_convert_to_utc(): void
    {
        $period = ReportPeriod::resolve('', '2026-12-20', '2026-12-20');

        $this->assertSame('2026-12-19 17:00:00', $period['utc_start']);
        $this->assertSame('2026-12-20 16:59:59', $period['utc_end']);
        $this->assertSame('2026-12-20', ReportPeriod::saigonDateFromUtc('2026-12-19 17:00:00'));
        $this->assertSame('20/12/2026 00:00', ReportPeriod::formatUtc('2026-12-19 17:00:00'));
    }
}

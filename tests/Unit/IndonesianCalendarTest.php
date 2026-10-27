<?php

namespace Tests\Unit;

use App\Support\IndonesianCalendar;
use PHPUnit\Framework\TestCase;

class IndonesianCalendarTest extends TestCase
{
    public function test_compress_days(): void
    {
        $this->assertSame('1, 3-5, 8, 12, 13', IndonesianCalendar::compressDays([13, 1, 3, 4, 5, 8, 12]));
        $this->assertSame('—', IndonesianCalendar::compressDays([]));
    }

    public function test_clamp_range_stays_inside_month(): void
    {
        $this->assertSame([1, 28, '2026-02-01', '2026-02-28'], IndonesianCalendar::clampRange(2026, 2));
        $this->assertSame([5, 10, '2026-02-05', '2026-02-10'], IndonesianCalendar::clampRange(2026, 2, '2026-02-10', '2026-02-05'));
        $this->assertSame([1, 28, '2026-02-01', '2026-02-28'], IndonesianCalendar::clampRange(2026, 2, '2026-03-05', 'x'));
    }
}

<?php

namespace Tests\Unit\CashOut;

use App\Services\CashOut\DueDate;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DueDateTest extends TestCase
{
    public static function dates(): array
    {
        return [
            ['2026-11-30 10:00:00', '2026-12-01 10:00:00'],
            ['2026-12-04 15:00:00', '2026-12-07 15:00:00'],
            ['2026-12-05 11:00:00', '2026-12-08 00:00:00'],
            ['2026-12-06 23:00:00', '2026-12-08 00:00:00'],
        ];
    }

    #[DataProvider('dates')]
    public function test_due_date_adds_24_weekday_hours(string $start, string $expected): void
    {
        $createdAt = Carbon::parse($start, 'Asia/Kuala_Lumpur');
        $due = DueDate::for($createdAt);
        $this->assertSame($expected, $due->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Kuala_Lumpur', $due->timezoneName);
        $this->assertSame($start, $createdAt->format('Y-m-d H:i:s'));
    }
}

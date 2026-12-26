<?php

namespace AiSpamfilter\Tests\Unit;

use AiSpamfilter\Report;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase
{
    public function test_failing_after_two_errors_in_a_row(): void
    {
        $error = (object) ['verdict' => 'error'];
        $ham = (object) ['verdict' => 'ham'];
        $this->assertTrue(Report::is_failing([$error, $error]));
        $this->assertFalse(Report::is_failing([$error, $ham]));
        $this->assertFalse(Report::is_failing([$error]));
        $this->assertFalse(Report::is_failing([]));
    }

    public function test_new_week_starts_monday_at_eight(): void
    {
        $week = fn($time) => Report::due_week(new \DateTimeImmutable($time));
        $this->assertSame($week('2026-12-21 08:00'), $week('2026-12-28 07:59'));
        $this->assertNotSame($week('2026-12-28 07:59'), $week('2026-12-28 08:00'));
        $this->assertSame($week('2026-12-28 08:00'), $week('2027-01-02 12:00'));
    }
}

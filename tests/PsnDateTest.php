<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnDate;

require_once __DIR__ . '/TestCase.php';

final class PsnDateTest extends TestCase
{
    public function testADateIsWrittenAsInTheDatabase(): void
    {
        $this->assertSame('2024-06-15 10:30:05', PsnDate::toSql('2024-06-15T10:30:05Z'));
        $this->assertSame('2024-06-15 10:30:05', PsnDate::toSql('2024-06-15T10:30:05.123Z'));
    }

    public function testWhatIsNotADateIsNull(): void
    {
        foreach (['', 'not a date', '2024-15-45T10:30:05Z'] as $date) {
            $this->assertSame(null, PsnDate::toSql($date));
        }
    }
}

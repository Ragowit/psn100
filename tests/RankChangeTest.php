<?php

declare(strict_types=1);

use PSN100\Leaderboard\RankChange;

final class RankChangeTest extends TestCase
{
    public function testAPlayerWithoutARankLastWeekIsNew(): void
    {
        $change = RankChange::fromRanks(150, 0);

        $this->assertTrue($change->isNew());
        $this->assertFalse($change->isUp());
        $this->assertFalse($change->isDown());
        $this->assertSame('New!', $change->getText());
        $this->assertSame(null, $change->getColor());
        $this->assertSame('<span>(New!)</span>', $change->render());
    }

    public function testALowerNumberIsABetterRank(): void
    {
        $change = RankChange::fromRanks(90, 120);

        $this->assertFalse($change->isNew());
        $this->assertTrue($change->isUp());
        $this->assertFalse($change->isDown());
        $this->assertSame('+30', $change->getText());
        $this->assertSame('#0bd413', $change->getColor());
        $this->assertSame('<span style="color: #0bd413;">(+30)</span>', $change->render());
    }

    public function testAHigherNumberIsAWorseRank(): void
    {
        $change = RankChange::fromRanks(150, 120);

        $this->assertFalse($change->isNew());
        $this->assertFalse($change->isUp());
        $this->assertTrue($change->isDown());
        $this->assertSame('-30', $change->getText());
        $this->assertSame('#d40b0b', $change->getColor());
    }

    public function testTheSameRankAsLastWeek(): void
    {
        $change = RankChange::fromRanks(120, 120);

        $this->assertFalse($change->isNew());
        $this->assertFalse($change->isUp());
        $this->assertFalse($change->isDown());
        $this->assertSame('=', $change->getText());
        $this->assertSame('#0070d1', $change->getColor());
    }
}

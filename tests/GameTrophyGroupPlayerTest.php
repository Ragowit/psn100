<?php

declare(strict_types=1);

use PSN100\Game\GameTrophyGroupPlayer;

final class GameTrophyGroupPlayerTest extends TestCase
{
    public function testFromArrayCastsValuesAndProvidesAccessors(): void
    {
        $player = GameTrophyGroupPlayer::fromArray([
            'bronze' => '10',
            'silver' => '5',
            'gold' => '2',
            'platinum' => '1',
            'progress' => '75',
        ]);

        $this->assertSame(10, $player->getBronzeCount());
        $this->assertSame(5, $player->getSilverCount());
        $this->assertSame(2, $player->getGoldCount());
        $this->assertSame(1, $player->getPlatinumCount());
        $this->assertSame(75, $player->getProgress());
        $this->assertFalse($player->isComplete());
    }

    public function testIsCompleteReturnsTrueAtOrAboveHundredPercent(): void
    {
        $completePlayer = GameTrophyGroupPlayer::fromArray(['progress' => 100]);
        $overflowPlayer = GameTrophyGroupPlayer::fromArray(['progress' => 150]);

        $this->assertTrue($completePlayer->isComplete());
        $this->assertTrue($overflowPlayer->isComplete());
    }
}

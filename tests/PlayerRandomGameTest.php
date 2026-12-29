<?php

declare(strict_types=1);

use PSN100\PlayerRandomGame;

require_once __DIR__ . '/TestCase.php';

final class PlayerRandomGameTest extends TestCase
{
    public function testFromArrayNormalizesTypesAndDefaults(): void
    {
        $game = PlayerRandomGame::fromArray([
            'id' => '7',
            'name' => 'Example Game',
            'owners' => '15',
            'gold' => '2',
            'progress' => 0,
        ]);

        $this->assertSame(7, $game->getId());
        $this->assertSame('Example Game', $game->getName());
        $this->assertSame(15, $game->getOwners());
        $this->assertSame(2, $game->getGold());
        $this->assertSame('0', $game->getProgress());

        $gameWithoutProgress = PlayerRandomGame::fromArray([
            'id' => 9,
            'name' => 'Another Game',
        ]);

        $this->assertSame(null, $gameWithoutProgress->getProgress());
    }

    public function testGetPlatformsSplitsAndTrimsPlatformList(): void
    {
        $game = PlayerRandomGame::fromArray([
            'id' => 42,
            'name' => 'Example Game',
            'platform' => 'PS4, PS5 , , PSVITA ,,PSVR2,',
        ]);

        $this->assertSame(
            ['PS4', 'PS5', 'PSVITA', 'PSVR2'],
            $game->getPlatforms()
        );
    }

    public function testGetPlatformsReturnsEmptyArrayWhenPlatformMissing(): void
    {
        $game = PlayerRandomGame::fromArray([
            'id' => 42,
            'name' => 'Example Game',
            'platform' => '',
        ]);

        $this->assertSame([], $game->getPlatforms());

        $gameWithoutPlatformKey = PlayerRandomGame::fromArray([
            'id' => 42,
            'name' => 'Example Game',
        ]);

        $this->assertSame([], $gameWithoutPlatformKey->getPlatforms());
    }

    public function testGetIconUrlReturnsPlaceholderWhenIconMissingForPlayStation5Families(): void
    {
        $gamePs5 = PlayerRandomGame::fromArray([
            'id' => 1,
            'name' => 'Game',
            'icon_url' => '.png',
            'platform' => 'PS5, PS4',
        ]);

        $this->assertSame('../missing-ps5-game-and-trophy.png', $gamePs5->getIconUrl());

        $gamePsvr2 = PlayerRandomGame::fromArray([
            'id' => 2,
            'name' => 'Game',
            'icon_url' => '.png',
            'platform' => 'PSVR2',
        ]);

        $this->assertSame('../missing-ps5-game-and-trophy.png', $gamePsvr2->getIconUrl());

        $gamePs4 = PlayerRandomGame::fromArray([
            'id' => 3,
            'name' => 'Game',
            'icon_url' => '.png',
            'platform' => 'PS4',
        ]);

        $this->assertSame('../missing-ps4-game.png', $gamePs4->getIconUrl());

        $gameWithIcon = PlayerRandomGame::fromArray([
            'id' => 4,
            'name' => 'Game',
            'icon_url' => 'https://example.com/icon.png',
            'platform' => 'PS5',
        ]);

        $this->assertSame('https://example.com/icon.png', $gameWithIcon->getIconUrl());
    }

    public function testThePathHasTheGameAndThePlayer(): void
    {
        $game = PlayerRandomGame::fromArray([
            'id' => 321,
            'name' => 'Ratchet & Clank: Rift Apart',
        ]);

        $this->assertSame('/game/321-ratchet-and-clank-rift-apart/Player%20One', $game->getPath('Player One'));
    }
}

<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GameTrophyGroup;
use PSN100\GameAvailabilityStatus;
use PSN100\TrophyCounts;

require_once __DIR__ . '/TestCase.php';

final class GameTest extends TestCase
{
    private const array ROW = [
        'game_id' => '987',
        'game_name' => 'Ratchet & Clank: Rift Apart',
        'game_icon_url' => 'icon.png',
        'game_platform' => 'PS5',
        'game_status' => '0',
        'game_region' => '',
    ];

    public function testThePathHasTheIdTheNameAndThePlayer(): void
    {
        $game = Game::fromRow(self::ROW);

        $this->assertSame('/game/987-ratchet-and-clank-rift-apart', $game->getPath());
        $this->assertSame('/game/987-ratchet-and-clank-rift-apart/Player%20One', $game->getPath('Player One'));
    }

    public function testAGroupIsFoundOnThePageOfItsGame(): void
    {
        $row = ['group_name' => 'Pack', 'group_detail' => '', 'group_icon_url' => 'pack.png', 'gold' => 2];
        $game = Game::fromRow(self::ROW);
        $dlc = GameTrophyGroup::fromRow(['group_id' => '001'] + $row, $game);
        $base = GameTrophyGroup::fromRow(['group_id' => 'default'] + $row, $game);

        $this->assertSame('/game/987-ratchet-and-clank-rift-apart#001', $dlc->getPath());
        $this->assertSame('/img/group/pack.png', $dlc->getIconPath());
        $this->assertSame(2, $dlc->trophies->gold);
        $this->assertFalse($dlc->isBaseGame());
        $this->assertTrue($base->isBaseGame());
    }

    public function testEachPlatformIsABadge(): void
    {
        $badge = '<span class="badge rounded-pill text-bg-primary p-2 me-1">%s</span> ';

        $this->assertSame(
            sprintf($badge, 'PS4') . sprintf($badge, 'PS5'),
            new Game(1, 'Game', platform: ' PS4 , PS5 , ,')->renderPlatforms()
        );
        $this->assertSame('', new Game(1, 'Game')->renderPlatforms());
    }

    public function testThePicturesAreSquareSincePlayStation5(): void
    {
        foreach (['PS5' => '1', 'PS4,PS5' => '1', 'PSVR2' => '1', 'PS4' => '320 / 176', 'PS3,PSVITA' => '320 / 176'] as $platform => $ratio) {
            $this->assertSame($ratio, new Game(1, 'Game', platform: $platform)->getIconRatio());
        }
    }

    public function testOnlyAGameThatNobodyCanEarnTrophiesInHasAStatusBadge(): void
    {
        $game = Game::fromRow(['game_status' => GameAvailabilityStatus::DELISTED_AND_OBSOLETE->value] + self::ROW);

        $this->assertFalse($game->isCounted());
        $this->assertSame(
            '<span class="badge rounded-pill text-bg-warning" title="This game is delisted &amp; obsolete, no'
                . ' trophies will be accounted for on any leaderboard.">Delisted &amp; Obsolete</span>',
            $game->renderStatus()
        );
        $this->assertTrue(Game::fromRow(self::ROW)->isCounted());
        $this->assertSame('', Game::fromRow(self::ROW)->renderStatus());
        $this->assertSame('', new Game(1, 'Merged', status: GameAvailabilityStatus::MERGED)->renderStatus());
    }

    public function testAVersionIsToldFromTheOthersByItsPlatformsAndRegion(): void
    {
        $this->assertSame('PS4', new Game(1, 'Game', platform: 'PS4')->getVersionLabel());
        $this->assertSame('PS3/PSVITA (EU)', new Game(1, 'Game', platform: 'PS3,PSVITA', region: 'EU')->getVersionLabel());
    }

    public function testEmptyColumnsAreMissingValues(): void
    {
        $game = GameDetails::fromRow(self::ROW + [
            'np_communication_id' => 'NPWR00001_00',
            'set_version' => '01.00',
            'bronze' => 1,
            'silver' => 2,
            'gold' => 3,
            'platinum' => 1,
            'parent_np_communication_id' => null,
            'message' => null,
            'owners_completed' => 5,
            'owners' => 10,
            'difficulty' => '50.00',
            'rarity_points' => 100,
            'in_game_rarity_points' => 200,
            'obsolete_ids' => null,
        ]);

        $this->assertSame([null, null], [$game->region, $game->parentNpCommunicationId]);
        $this->assertSame(['', []], [$game->message, $game->obsoleteGameIds]);
        $this->assertTrue($game->trophies->equals(new TrophyCounts(1, 2, 3, 1)));
        $this->assertSame('/game/987-ratchet-and-clank-rift-apart', $game->getPath());
    }
}

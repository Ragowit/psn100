<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameListItem;
use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerRandomGamesService;
use PSN100\PlayerStatus;
use Random\Engine\Mt19937;
use Random\Randomizer;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerRandomGamesServiceTest extends MysqlTestCase
{
    public function testSuggestsGamesOnThePlatformsOfTheFilter(): void
    {
        foreach ([[Platform::Ps3, 7], [Platform::PsVr, 8], [Platform::PsVr2, 12], [Platform::Ps5, 60]] as $index => $group) {
            [$platform, $total] = $group;
            $this->addGames($total, $platform, 100 * ($index + 1));
        }

        foreach ([Platform::Ps3, Platform::PsVr, Platform::PsVr2] as $platform) {
            $games = $this->createService(1234)->getRandomGames(
                new Player(222, 'Player'),
                new PlatformFilter([$platform]),
                5
            );

            $this->assertCount(5, array_unique(self::getIds($games)));
            $this->assertSame(
                [$platform->label()],
                array_values(array_unique(
                    array_map(static fn (GameListItem $game): string => $game->game->platform, $games)
                ))
            );
        }
    }

    public function testEveryGameIsSuggestedAboutAsOften(): void
    {
        $this->addGames(10, Platform::Ps5);
        $selectionCounts = [];

        for ($seed = 1; $seed <= 1000; $seed++) {
            $games = $this->createService($seed)->getRandomGames(new Player(444, 'Player'), new PlatformFilter(), 1);

            $this->assertCount(1, $games);
            $id = $games[0]->game->id;
            $selectionCounts[$id] = ($selectionCounts[$id] ?? 0) + 1;
        }

        $this->assertCount(10, $selectionCounts);
        $this->assertTrue((max($selectionCounts) - min($selectionCounts)) <= 80);
    }

    public function testLeavesOutOnlyTheGamesThatCannotBeCompletedOrAlreadyAre(): void
    {
        $this->addGames(4, Platform::Ps5);
        $this->fixture->addGame('NPWR00005', ['id' => 5], ['status' => GameAvailabilityStatus::DELISTED->value]);
        $this->fixture->addProgress('NPWR00001', '555', ['progress' => 100]);
        $this->fixture->addProgress('NPWR00002', '555', ['progress' => 40]);
        $this->fixture->addProgress('NPWR00003', '666', ['progress' => 100]);

        $ids = self::getIds(
            $this->createService(1234)->getRandomGames(new Player(555, 'Player'), new PlatformFilter(), 10)
        );
        sort($ids);

        // Game 1 is completed by this player. Game 3 is completed only by someone else.
        $this->assertSame([2, 3, 4], $ids);
    }

    public function testThePlayersWhoseTrophiesAreNotShownGetNoGames(): void
    {
        $this->addGames(1, Platform::Ps5);

        foreach (PlayerStatus::cases() as $status) {
            $games = $this->createService(1234)->getRandomGames(new Player(1, 'Player', $status), new PlatformFilter());

            $this->assertCount($status->isRestricted() ? 0 : 1, $games);
        }
    }

    private function addGames(int $total, Platform $platform, int $firstId = 1): void
    {
        foreach (range($firstId, $firstId + $total - 1) as $id) {
            $this->fixture->addGame(
                sprintf('NPWR%05d', $id),
                ['id' => $id, 'platform' => $platform->label(), 'bronze' => 4]
            );
        }
    }

    private function createService(int $seed): PlayerRandomGamesService
    {
        return new PlayerRandomGamesService($this->database, new Randomizer(new Mt19937($seed)));
    }

    /**
     * @param list<GameListItem> $games
     * @return list<int>
     */
    private static function getIds(array $games): array
    {
        return array_map(static fn (GameListItem $game): int => $game->game->id, $games);
    }
}

<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameListItem;
use PSN100\HomepageContentService;
use PSN100\HomepagePopularGame;
use PSN100\HomepagePopularGamesFilter;

require_once __DIR__ . '/MysqlTestCase.php';

final class HomepageContentServiceTest extends MysqlTestCase
{
    private HomepageContentService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new HomepageContentService($this->database);
    }

    public function testTheLatestGamesComeFirstWithoutTheVersionsOfMergedGames(): void
    {
        $this->addGame(1, 'First Game', ['platinum' => 1]);
        $this->addGame(2, 'Second Game');
        $this->addGame(3, 'Merged Game', status: GameAvailabilityStatus::MERGED);
        $this->addGame(4, 'Latest Game');

        $this->assertSame(
            [['Latest Game', 0], ['Second Game', 0], ['First Game', 1]],
            array_map(
                static fn (GameListItem $game): array => [$game->game->name, $game->trophies->platinum],
                $this->service->getNewGames()
            )
        );
        $this->assertCount(2, $this->service->getNewGames(2));
    }

    public function testTheLatestAddOnsComeFirstWithoutTheVersionsOfMergedGames(): void
    {
        $this->addGame(1, 'Game');
        $this->addGame(2, 'Merged Game', status: GameAvailabilityStatus::MERGED);
        $this->addGroup(1, '001', 'First Add-on', ['bronze' => 3, 'silver' => 2, 'gold' => 1]);
        $this->addGroup(1, '002', 'Latest Add-on');
        $this->addGroup(1, 'default', 'Base Game');
        $this->addGroup(2, '001', 'Merged Add-on');

        [$latest, $first] = $this->service->getNewDlcs(5);

        $this->assertSame('Latest Add-on', $latest->name);
        $this->assertSame(['Game', 'First Add-on'], [$first->game->name, $first->name]);
        $this->assertSame('/game/1-game#001', $first->getPath());
        $this->assertSame([3, 2, 1, 0], array_values((array) $first->trophies));
        $this->assertCount(2, $this->service->getNewDlcs(5));
        $this->assertCount(1, $this->service->getNewDlcs(1));
    }

    public function testThePopularGamesAreThoseWithTheMostRecentPlayers(): void
    {
        $this->addPopularGame(1, 'PS4', 500);
        $this->addPopularGame(2, 'PS5', 1000, GameAvailabilityStatus::MERGED);
        $this->addPopularGame(3, 'PS5', 1500);
        $this->addPopularGame(4, 'PS5', 100);

        $this->assertSame(
            [['Game 3', 1500], ['Game 1', 500]],
            array_map(
                static fn (HomepagePopularGame $game): array => [$game->game->name, $game->recentPlayers],
                $this->service->getPopularGames(HomepagePopularGamesFilter::fromQuery([]), 2)
            )
        );
    }

    public function testThePopularGamesCanBeThoseOfOnePlatform(): void
    {
        foreach (['PS4', 'PS5', 'PS4,PS5', 'PSVR', 'PSVR2', 'PC'] as $index => $platform) {
            $this->addPopularGame($index + 1, $platform, 100 - $index);
        }
        $expected = [
            [['platform' => 'ps5'], ['PS5', 'PS4,PS5']],
            [['platform' => 'psvr'], ['PSVR']],
            [['platform' => 'pc'], ['PC']],
            [['exclusive' => 'true'], ['PS4', 'PS5', 'PSVR', 'PSVR2', 'PC']],
            [['platform' => 'ps5', 'exclusive' => 'true'], ['PS5']],
        ];

        foreach ($expected as [$query, $platforms]) {
            $this->assertSame(
                $platforms,
                array_map(
                    static fn (HomepagePopularGame $game): string => $game->game->platform,
                    $this->service->getPopularGames(HomepagePopularGamesFilter::fromQuery($query))
                )
            );
        }
    }

    /**
     * @param array<string, int|string> $columns of trophy_title
     * @param array<string, int> $meta columns of trophy_title_meta
     */
    private function addGame(
        int $id,
        string $name,
        array $columns = [],
        array $meta = [],
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
    ): void {
        $this->fixture->addGame(
            "NPWR0000{$id}_00",
            ['id' => $id, 'name' => $name, ...$columns],
            ['status' => $status->value, ...$meta]
        );
    }

    private function addPopularGame(
        int $id,
        string $platform,
        int $recentPlayers,
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
    ): void {
        $this->addGame($id, "Game {$id}", ['platform' => $platform], ['recent_players' => $recentPlayers], $status);
    }

    /**
     * @param array<string, int> $trophies number of each type
     */
    private function addGroup(int $gameId, string $groupId, string $name, array $trophies = []): void
    {
        $this->fixture->insert('trophy_group', [
            'np_communication_id' => "NPWR0000{$gameId}_00",
            'group_id' => $groupId,
            'name' => $name,
            ...$trophies,
        ]);
    }
}

<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameListFilter;
use PSN100\GameListItem;
use PSN100\GameListService;
use PSN100\GameListSort;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameListServiceTest extends MysqlTestCase
{
    private GameListService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GameListService($this->database);
    }

    public function testAPageAfterTheLastOneIsTheLastOne(): void
    {
        foreach (range(1, 45) as $id) {
            $this->addGame($id, sprintf('Game %02d', $id));
        }

        $filter = GameListFilter::fromQuery([]);
        $paginator = $this->service->createPaginator($filter, 5);

        $this->assertSame([2, 2], [$paginator->getCurrentPage(), $paginator->getLastPage()]);
        $this->assertSame(45, $paginator->getTotalCount());
        $this->assertSame(
            ['Game 05', 'Game 04', 'Game 03', 'Game 02', 'Game 01'],
            self::getNames($this->service->getGames($filter, $paginator))
        );
    }

    public function testThePagesTogetherListEveryGameOnceInEveryOrder(): void
    {
        foreach (range(1, 90) as $id) {
            $this->addGame($id, 'The Same Name');
        }

        foreach (GameListSort::cases() as $sort) {
            $filter = GameListFilter::fromQuery(['sort' => $sort->value, 'search' => 'same name']);
            $listed = [];

            foreach ([1, 2, 3] as $page) {
                $games = $this->service->getGames($filter, $this->service->createPaginator($filter, $page));
                array_push($listed, ...array_map(static fn (GameListItem $game): int => $game->game->id, $games));
            }

            sort($listed);
            $this->assertSame(range(1, 90), $listed, "Some are listed twice when sorted by {$sort->value}.");
        }
    }

    public function testEveryOrderHasItsOwnFirstGame(): void
    {
        $games = [
            1 => ['Delta', 1, 1, 1, 1],
            2 => ['Alpha', 2, 2, 1, 2],
            3 => ['Charlie', 2, 3, 2, 1],
            4 => ['Bravo', 2, 2, 2, 2],
        ];
        foreach ($games as $id => [$name, $difficulty, $owners, $rarityPoints, $inGameRarityPoints]) {
            $this->addGame($id, $name, meta: [
                'difficulty' => $difficulty,
                'owners' => $owners,
                'rarity_points' => $rarityPoints,
                'in_game_rarity_points' => $inGameRarityPoints,
            ]);
        }

        $expectedNames = [
            'added' => ['Bravo', 'Charlie', 'Alpha', 'Delta'],
            'completion' => ['Charlie', 'Alpha', 'Bravo', 'Delta'],
            'difficulty' => ['Alpha', 'Bravo', 'Charlie', 'Delta'],
            'name' => ['Alpha', 'Bravo', 'Charlie', 'Delta'],
            'owners' => ['Charlie', 'Alpha', 'Bravo', 'Delta'],
            'rarity' => ['Charlie', 'Bravo', 'Alpha', 'Delta'],
        ];
        foreach ($expectedNames as $sort => $names) {
            $filter = GameListFilter::fromQuery(['sort' => $sort]);

            $this->assertSame(
                $names,
                self::getNames($this->service->getGames($filter, $this->service->createPaginator($filter, 1))),
                "Sorted by {$sort}."
            );
        }
    }

    public function testMarksTheGamesThatThePlayerHasCompleted(): void
    {
        foreach (range(1, 45) as $id) {
            $this->addGame($id, "Game {$id}");
        }
        $this->fixture->addPlayer('100', ['online_id' => 'Hunter']);
        $this->fixture->addProgress('NPWR00044_00', '100', ['progress' => 100]);
        $this->fixture->addProgress('NPWR00004_00', '100', ['progress' => 100]);
        $this->fixture->addProgress('NPWR00003_00', '100', ['progress' => 99]);
        $this->fixture->addPlayer('200', ['online_id' => 'Gatherer']);
        $this->fixture->addProgress('NPWR00002_00', '200', ['progress' => 100]);

        foreach ([[1, 'Hunter', ['Game 44']], [2, 'Hunter', ['Game 4']], [2, null, []]] as [$page, $player, $names]) {
            $filter = GameListFilter::fromQuery([])->withPlayer($player);
            $games = $this->service->getGames($filter, $this->service->createPaginator($filter, $page));
            $completed = array_filter($games, static fn (GameListItem $game): bool => $game->isCompleted);

            $this->assertSame($names, self::getNames(array_values($completed)));
        }
    }

    public function testAListWithoutGamesHasOneEmptyPage(): void
    {
        $filter = GameListFilter::fromQuery([]);
        $paginator = $this->service->createPaginator($filter, 10);

        $this->assertSame([1, 1, 0], [$paginator->getCurrentPage(), $paginator->getLastPage(), $paginator->getTotalCount()]);
        $this->assertSame([], $this->service->getGames($filter, $paginator));
    }

    public function testThePlayerHasTheNameFromTheTable(): void
    {
        foreach (PlayerStatus::cases() as $status) {
            $this->fixture->addPlayer((string) ($status->value + 1), [
                'online_id' => "Hunter-{$status->value}",
                'status' => $status->value,
            ]);

            $this->assertSame(
                $status->isRestricted() ? null : "Hunter-{$status->value}",
                $this->service->resolvePlayer("hUNTER-{$status->value}")
            );
        }

        $this->assertSame(null, $this->service->resolvePlayer('Unknown'));
        $this->assertSame(null, $this->service->resolvePlayer(null));
    }

    public function testListsAndCountsTheGamesOfEachFilter(): void
    {
        $this->addGame(1, 'Completed PS5 Game');
        $this->addGame(2, 'Open PS5 Game');
        $this->addGame(3, 'PS4 Game Without Trophies', ['platform' => 'PS4', 'bronze' => 0]);
        $this->addGame(4, 'Merged Game', meta: ['status' => GameAvailabilityStatus::MERGED->value]);
        $this->fixture->addPlayer('100', ['online_id' => 'Hunter']);
        $this->fixture->addProgress('NPWR00001_00', '100', ['progress' => 100]);
        $this->fixture->addProgress('NPWR00002_00', '100', ['progress' => 99]);
        $this->fixture->addPlayer('200', ['online_id' => 'Gatherer']);
        $this->fixture->addProgress('NPWR00002_00', '200', ['progress' => 100]);

        $expectedNames = [
            [[], ['PS4 Game Without Trophies', 'Open PS5 Game', 'Completed PS5 Game']],
            [['sort' => 'completion'], ['Completed PS5 Game', 'Open PS5 Game']],
            [['ps5' => 'true'], ['Open PS5 Game', 'Completed PS5 Game']],
            [['player' => 'Hunter'], ['PS4 Game Without Trophies', 'Open PS5 Game', 'Completed PS5 Game']],
            [['player' => 'Hunter', 'filter' => 'true'], ['PS4 Game Without Trophies', 'Open PS5 Game']],
            [['player' => 'Hunter', 'filter' => 'true', 'ps5' => 'true'], ['Open PS5 Game']],
            [['player' => 'Hunter', 'filter' => 'true', 'ps4' => 'true'], ['PS4 Game Without Trophies']],
            [['search' => 'trophies'], ['PS4 Game Without Trophies']],
        ];

        foreach ($expectedNames as [$query, $names]) {
            $filter = GameListFilter::fromQuery($query);
            $paginator = $this->service->createPaginator($filter, 1);

            $this->assertSame($names, self::getNames($this->service->getGames($filter, $paginator)));
            $this->assertSame(count($names), $paginator->getTotalCount());
        }

        // Now the player has more games that aren't completed than games that are.
        $this->addGame(5, 'Another PS5 Game');
        $this->fixture->addProgress('NPWR00005_00', '100', ['progress' => 50]);
        $filter = GameListFilter::fromQuery(['player' => 'Hunter', 'filter' => 'true']);
        $this->assertSame(3, $this->service->createPaginator($filter, 1)->getTotalCount());
    }

    public function testTheBestMatchesOfASearchComeFirst(): void
    {
        $names = [
            'Racer',
            'A Final Fantasy',
            'The Final Fantasy VII',
            'FINAL FANTASY VII REMAKE',
            'Final Fantasy VII',
            'A Final Fantasy VII',
        ];
        foreach ($names as $index => $name) {
            $this->addGame($index + 1, $name);
        }
        $filter = GameListFilter::fromQuery(['search' => 'final fantasy 7']);

        $this->assertSame(
            [
                'Final Fantasy VII',
                'FINAL FANTASY VII REMAKE',
                'A Final Fantasy VII',
                'The Final Fantasy VII',
                'A Final Fantasy',
            ],
            self::getNames($this->service->getGames($filter, $this->service->createPaginator($filter, 1)))
        );
    }

    /**
     * @param array<string, int|string> $columns of trophy_title
     * @param array<string, int> $meta columns of trophy_title_meta
     */
    private function addGame(int $id, string $name, array $columns = [], array $meta = []): void
    {
        $this->fixture->addGame(
            sprintf('NPWR%05d_00', $id),
            ['id' => $id, 'name' => $name, 'bronze' => 1, ...$columns],
            $meta
        );
    }

    /**
     * @param list<GameListItem> $games
     * @return list<string>
     */
    private static function getNames(array $games): array
    {
        return array_map(static fn (GameListItem $game): string => $game->game->name, $games);
    }
}

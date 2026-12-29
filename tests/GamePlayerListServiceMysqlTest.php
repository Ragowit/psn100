<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayerList;
use PSN100\Game\GamePlayerListRow;
use PSN100\Game\GamePlayerListService;
use PSN100\PlayerListFilter;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class GamePlayerListServiceMysqlTest extends TestCase
{
    private const string LARGE_ACCOUNT_ID = '18446744073709551615';

    /**
     * Account id, ranking, status, country, avatar, progress, last updated, first trophy and last trophy.
     */
    private const array PLAYERS = [
        ['1', 1, 0, 'us', 'cat.png', 100, '2024-01-05', '2024-03-01 10:00:00', '2024-03-03 10:00:00'],
        ['2', 2, 0, 'se', 'cat.png', 100, '2024-01-04', '2024-05-01 10:00:00', '2024-05-01 12:00:00'],
        ['3', 3, 0, 'se', 'dog.png', 90, '2024-01-06', '2024-05-01 10:00:00', '2024-05-01 10:10:00'],
        // Completed the game without dates.
        ['4', 4, 0, 'us', 'dog.png', 100, '2024-01-07', null, null],
        [self::LARGE_ACCOUNT_ID, 10000, 0, 'us', 'cat.png', 100, '2024-01-03', '2024-06-01', '2024-06-01 02:00:00'],
        // Ranked too low, and a cheater.
        ['5', 10001, 0, 'us', 'cat.png', 100, '2024-01-08', '2024-01-01 10:00:00', '2024-01-01 10:00:01'],
        ['6', 6, 1, 'us', 'cat.png', 100, '2024-01-09', '2024-01-01 10:00:00', '2024-01-01 10:00:01'],
    ];

    public function testEachListHasItsOwnPlayersInItsOwnOrder(): void
    {
        $database = self::createPlayers();
        if ($database === null) {
            return;
        }

        $large = self::LARGE_ACCOUNT_ID;
        $lists = [
            // Those with the same progress in the order they got there.
            [GamePlayerList::Progress, [$large, '2', '1', '4', '3']],
            [GamePlayerList::Fastest, ['2', $large, '1']],
            [GamePlayerList::Recent, ['4', '3', '1', '2', $large]],
            [GamePlayerList::Completed, [$large, '2', '1']],
        ];

        foreach ($lists as [$list, $expected]) {
            $this->assertSame($expected, self::getAccountIds(self::getRows($database, $list)));
        }
    }

    public function testCountryAndAvatarFilterEveryList(): void
    {
        $database = self::createPlayers();
        if ($database === null) {
            return;
        }

        $filters = [
            // Country and avatar, then who has them, and who of them completed the game with dates.
            ['se', null, ['2', '3'], ['2']],
            [null, 'dog.png', ['3', '4'], []],
            ['se', 'cat.png', ['2'], ['2']],
            ['no', null, [], []],
        ];

        foreach ($filters as [$country, $avatar, $everyone, $completed]) {
            foreach (GamePlayerList::cases() as $list) {
                $accountIds = self::getAccountIds(
                    self::getRows($database, $list, new PlayerListFilter($country, $avatar))
                );
                sort($accountIds);

                $this->assertSame($list->isOfCompleted() ? $completed : $everyone, $accountIds);
            }
        }
    }

    public function testARowTellsAboutThePlayerAndTheGame(): void
    {
        $database = self::createPlayers();
        if ($database === null) {
            return;
        }

        $database->exec(
            'UPDATE trophy_title_player SET bronze = 9, silver = 8, gold = 7, platinum = 1 WHERE account_id = 1'
        );
        $database->exec('UPDATE player SET trophy_count_sony = 1 WHERE account_id = 1');

        $this->assertSame(
            [
                ['Player2', '2024-05-01 12:00:00', '2 hours'],
                ['Player709551615', '2024-06-01 02:00:00', '2 hours'],
                ['Player1', '2024-03-03 10:00:00', '2 days'],
            ],
            array_map(
                static fn (GamePlayerListRow $row): array => [$row->player->onlineId, $row->date, $row->completionTime],
                self::getRows($database, GamePlayerList::Fastest)
            )
        );

        // The platinum trophy puts player 1 before the others with the same progress.
        [$first, $second] = self::getRows($database, GamePlayerList::Progress);
        $this->assertTrue($first->player->hasHiddenTrophies);
        $this->assertFalse($second->player->hasHiddenTrophies);
        $this->assertSame(
            ['Player1', 'us', 'cat.png', [9, 8, 7, 1], 100, '2024-01-05 00:00:00', null],
            [
                $first->player->onlineId,
                $first->player->country,
                $first->player->avatarUrl,
                array_values((array) $first->progress->trophies),
                $first->progress->percent,
                $first->date,
                $first->completionTime,
            ]
        );
    }

    public function testOnlyTheRankingsHavePages(): void
    {
        $database = self::createPlayers();
        if ($database === null) {
            return;
        }

        $database->beginTransaction();
        for ($accountId = 101; $accountId <= 160; $accountId++) {
            self::addPlayer($database, [(string) $accountId, 100, 0, 'fi', '', 50, '2024-01-01', null, null]);
        }
        $database->commit();

        $pages = [
            // List, requested page; then the page, the last page, the number of players and of rows.
            [GamePlayerList::Progress, 1, [1, 2, 65, 50]],
            [GamePlayerList::Progress, 2, [2, 2, 65, 15]],
            [GamePlayerList::Progress, 99, [2, 2, 65, 15]],
            [GamePlayerList::Fastest, 99, [1, 1, 3, 3]],
            [GamePlayerList::Recent, 99, [1, 1, 10, 10]],
            [GamePlayerList::Completed, 99, [1, 1, 10, 3]],
        ];
        $service = new GamePlayerListService($database);
        $filter = new PlayerListFilter(null, null);

        foreach ($pages as [$list, $requestedPage, $expected]) {
            $paginator = $service->createPaginator(self::createGame(), $list, $filter, $requestedPage);

            $this->assertSame($expected, [
                $paginator->getCurrentPage(),
                $paginator->getLastPage(),
                $paginator->getTotalCount(),
                count($service->getRows(self::createGame(), $list, $filter, $paginator)),
            ]);
        }

        $nobody = $service->createPaginator(
            self::createGame(),
            GamePlayerList::Progress,
            new PlayerListFilter('no', null),
            9
        );
        $this->assertSame([1, 1, 0], [$nobody->getCurrentPage(), $nobody->getLastPage(), $nobody->getTotalCount()]);
    }

    private static function createGame(): GameDetails
    {
        return new GameDetails(1, 'Game', 'NPWR00001_00');
    }

    private static function createPlayers(): ?PDO
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        foreach (self::PLAYERS as $player) {
            self::addPlayer($database, $player);
        }

        // Has only played another game.
        self::addPlayer(
            $database,
            ['7', 7, 0, 'se', 'cat.png', 100, '2024-01-10', '2024-01-01', '2024-01-01'],
            'NPWR00002_00'
        );

        return $database;
    }

    /**
     * @param list<int|string|null> $player as in PLAYERS
     */
    private static function addPlayer(
        PDO $database,
        array $player,
        string $npCommunicationId = 'NPWR00001_00'
    ): void {
        [$accountId, $ranking, $status, $country, $avatar, $progress, $updated, $firstTrophy, $lastTrophy] = $player;
        $onlineId = 'Player' . substr((string) $accountId, -9);

        $database->prepare(
            "INSERT INTO player (account_id, online_id, country, avatar_url, status, plus, about_me)
            VALUES (?, ?, ?, ?, ?, 0, '')"
        )->execute([$accountId, $onlineId, $country, $avatar, $status]);
        $database->prepare('INSERT INTO player_ranking VALUES (?, ?, 1, 1, 1, 1, 1)')->execute([$accountId, $ranking]);
        $database->prepare('INSERT INTO trophy_title_player VALUES (?, ?, 0, 0, 0, 0, ?, ?, ?, ?)')
            ->execute([$npCommunicationId, $accountId, $progress, $updated, $firstTrophy, $lastTrophy]);
    }

    /**
     * @return list<GamePlayerListRow>
     */
    private static function getRows(PDO $database, GamePlayerList $list, ?PlayerListFilter $filter = null): array
    {
        $service = new GamePlayerListService($database);
        $filter ??= new PlayerListFilter(null, null);
        $paginator = $service->createPaginator(self::createGame(), $list, $filter, 1);

        return $service->getRows(self::createGame(), $list, $filter, $paginator);
    }

    /**
     * @param list<GamePlayerListRow> $rows
     *
     * @return list<string>
     */
    private static function getAccountIds(array $rows): array
    {
        return array_map(static fn (GamePlayerListRow $row): string => $row->player->accountId, $rows);
    }
}

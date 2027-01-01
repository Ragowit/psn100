<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayerList;
use PSN100\Game\GamePlayerListRow;
use PSN100\Game\GamePlayerListService;
use PSN100\PlayerListFilter;

require_once __DIR__ . '/MysqlTestCase.php';

final class GamePlayerListServiceTest extends MysqlTestCase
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

    private GamePlayerListService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PLAYERS as $player) {
            $this->addPlayer($player);
        }

        // Has only played another game.
        $this->addPlayer(['7', 7, 0, 'se', 'cat.png', 100, '2024-01-10', '2024-01-01', '2024-01-01'], 'NPWR00002_00');

        $this->service = new GamePlayerListService($this->database);
    }

    public function testEachListHasItsOwnPlayersInItsOwnOrder(): void
    {
        $large = self::LARGE_ACCOUNT_ID;
        $lists = [
            // Those with the same progress in the order they got there.
            [GamePlayerList::Progress, [$large, '2', '1', '4', '3']],
            [GamePlayerList::Fastest, ['2', $large, '1']],
            [GamePlayerList::Recent, ['4', '3', '1', '2', $large]],
            [GamePlayerList::Completed, [$large, '2', '1']],
        ];

        foreach ($lists as [$list, $expected]) {
            $this->assertSame($expected, self::getAccountIds($this->getRows($list)));
        }
    }

    public function testCountryAndAvatarFilterEveryList(): void
    {
        $filters = [
            // Country and avatar, then who has them, and who of them completed the game with dates.
            ['se', null, ['2', '3'], ['2']],
            [null, 'dog.png', ['3', '4'], []],
            ['se', 'cat.png', ['2'], ['2']],
            ['no', null, [], []],
        ];

        foreach ($filters as [$country, $avatar, $everyone, $completed]) {
            foreach (GamePlayerList::cases() as $list) {
                $accountIds = self::getAccountIds($this->getRows($list, new PlayerListFilter($country, $avatar)));
                sort($accountIds);

                $this->assertSame($list->isOfCompleted() ? $completed : $everyone, $accountIds);
            }
        }
    }

    public function testARowTellsAboutThePlayerAndTheGame(): void
    {
        $this->database->exec(
            'UPDATE trophy_title_player SET bronze = 9, silver = 8, gold = 7, platinum = 1 WHERE account_id = 1'
        );
        $this->database->exec('UPDATE player SET trophy_count_sony = 1 WHERE account_id = 1');

        $this->assertSame(
            [
                ['Player2', '2024-05-01 12:00:00', '2 hours'],
                ['Player709551615', '2024-06-01 02:00:00', '2 hours'],
                ['Player1', '2024-03-03 10:00:00', '2 days'],
            ],
            array_map(
                static fn (GamePlayerListRow $row): array => [$row->player->onlineId, $row->date, $row->completionTime],
                $this->getRows(GamePlayerList::Fastest)
            )
        );

        // The platinum trophy puts player 1 before the others with the same progress.
        [$first, $second] = $this->getRows(GamePlayerList::Progress);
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
        $this->database->beginTransaction();
        for ($accountId = 101; $accountId <= 160; $accountId++) {
            $this->addPlayer([(string) $accountId, 100, 0, 'fi', '', 50, '2024-01-01', null, null]);
        }
        $this->database->commit();

        $pages = [
            // List, requested page; then the page, the last page, the number of players and of rows.
            [GamePlayerList::Progress, 1, [1, 2, 65, 50]],
            [GamePlayerList::Progress, 2, [2, 2, 65, 15]],
            [GamePlayerList::Progress, 99, [2, 2, 65, 15]],
            [GamePlayerList::Fastest, 99, [1, 1, 3, 3]],
            [GamePlayerList::Recent, 99, [1, 1, 10, 10]],
            [GamePlayerList::Completed, 99, [1, 1, 10, 3]],
        ];
        $filter = new PlayerListFilter(null, null);

        foreach ($pages as [$list, $requestedPage, $expected]) {
            $paginator = $this->service->createPaginator(self::createGame(), $list, $filter, $requestedPage);

            $this->assertSame($expected, [
                $paginator->getCurrentPage(),
                $paginator->getLastPage(),
                $paginator->getTotalCount(),
                count($this->service->getRows(self::createGame(), $list, $filter, $paginator)),
            ]);
        }

        $nobody = $this->service->createPaginator(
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

    /**
     * @param list<int|string|null> $player as in PLAYERS
     */
    private function addPlayer(array $player, string $npCommunicationId = 'NPWR00001_00'): void
    {
        [$accountId, $ranking, $status, $country, $avatar, $progress, $updated, $firstTrophy, $lastTrophy] = $player;

        $this->fixture->addPlayer($accountId, [
            'online_id' => 'Player' . substr($accountId, -9),
            'country' => $country,
            'avatar_url' => $avatar,
            'status' => $status,
        ]);
        $this->fixture->insert('player_ranking', ['account_id' => $accountId, 'ranking' => $ranking]);
        $this->fixture->addProgress($npCommunicationId, $accountId, [
            'progress' => $progress,
            'last_updated_date' => $updated,
            'first_trophy_date' => $firstTrophy,
            'last_trophy_date' => $lastTrophy,
        ]);
    }

    /**
     * @return list<GamePlayerListRow>
     */
    private function getRows(
        GamePlayerList $list,
        PlayerListFilter $filter = new PlayerListFilter(null, null)
    ): array {
        $paginator = $this->service->createPaginator(self::createGame(), $list, $filter, 1);

        return $this->service->getRows(self::createGame(), $list, $filter, $paginator);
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

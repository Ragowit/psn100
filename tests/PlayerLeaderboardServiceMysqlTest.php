<?php

declare(strict_types=1);

use PSN100\AbstractPlayerLeaderboardService;
use PSN100\Cron\PlayerRankingUpdater;
use PSN100\Paginator;
use PSN100\PlayerDifficultyLeaderboardService;
use PSN100\PlayerLeaderboardFilter;
use PSN100\PlayerLeaderboardPage;
use PSN100\PlayerLeaderboardService;
use PSN100\PlayerRarityLeaderboardService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class PlayerLeaderboardServiceMysqlTest extends TestCase
{
    public function testThePagesTogetherListEveryPlayerOnceInOrder(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        // Forty more players share second place with players 2, 3, 4 and 6.
        $insert = $database->prepare(
            "INSERT INTO player (account_id, online_id, country, avatar_url, plus, about_me, status, points)
            VALUES (:account_id, :online_id, :country, :avatar_url, 0, '', 0, 500)"
        );
        $sharing = range(100, 139);
        foreach ($sharing as $accountId) {
            $insert->execute([
                ':account_id' => $accountId,
                ':online_id' => 'Player' . $accountId,
                ':country' => $accountId % 2 === 0 ? 'se' : 'us',
                ':avatar_url' => $accountId % 3 === 0 ? 'cat.png' : 'dog.png',
            ]);
        }
        new PlayerRankingUpdater($database)->recalculate();

        $swedish = array_filter($sharing, static fn (int $accountId): bool => $accountId % 2 === 0);
        $cats = array_filter($sharing, static fn (int $accountId): bool => $accountId % 3 === 0);
        $filters = [
            [null, null, [1, 2, 3, 4, 6, ...$sharing, 5]],
            ['se', null, [2, 4, 6, ...$swedish, 5]],
            [null, 'cat.png', [1, 2, 6, ...$cats]],
            ['se', 'cat.png', [2, 6, ...array_intersect($swedish, $cats)]],
            ['no', null, []],
        ];

        foreach ($filters as [$country, $avatar, $expected]) {
            // Both ways to read a country's page: along the ranking, and from the players.
            foreach ([1000, -1] as $deepOffset) {
                $service = new PlayerLeaderboardService($database, $deepOffset);
                $filter = PlayerLeaderboardFilter::create($country, $avatar, 1);
                $lastPage = new Paginator(1, count($expected), 7)->getLastPage();
                $listed = [];

                for ($page = 1; $page <= $lastPage; $page++) {
                    $players = $service->getPlayers($filter, new Paginator($page, count($expected), 7));
                    array_push($listed, ...array_column($players, 'account_id'));
                }

                $this->assertSame($expected, array_map(intval(...), $listed));
                $this->assertSame(count($expected), $service->countPlayers($filter));
            }
        }
    }

    public function testEveryLeaderboardUsesItsOwnRanking(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $filter = PlayerLeaderboardFilter::create(null, null, 1);
        $firstPlayers = static fn (AbstractPlayerLeaderboardService $service): array => array_map(
            static fn (array $row): array => [
                (int) $row['account_id'],
                (int) $row['ranking'],
                (int) $row['ranking_country'],
            ],
            $service->getPlayers($filter, new Paginator(1, 6, 2))
        );

        $this->assertSame([[1, 1, 1], [2, 2, 1]], $firstPlayers(new PlayerLeaderboardService($database)));
        $this->assertSame([[5, 1, 1], [1, 2, 1]], $firstPlayers(new PlayerRarityLeaderboardService($database)));
        $this->assertSame([[3, 1, 1], [1, 2, 2]], $firstPlayers(new PlayerDifficultyLeaderboardService($database)));
    }

    public function testAPlayerFlaggedSinceTheLastRankingDisappearsWithoutMovingTheOthers(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $database->exec('UPDATE player SET status = 1 WHERE account_id = 2');
        $service = new PlayerLeaderboardService($database);
        $filter = PlayerLeaderboardFilter::create(null, null, 1);
        $accountIds = static fn (int $page): array => array_map(
            intval(...),
            array_column($service->getPlayers($filter, new Paginator($page, 6, 2)), 'account_id')
        );

        $this->assertSame([[1], [3, 4], [6, 5]], [$accountIds(1), $accountIds(2), $accountIds(3)]);
    }

    public function testAPagePastTheEndShowsTheLastOne(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $page = new PlayerLeaderboardPage(
            new PlayerLeaderboardService($database),
            PlayerLeaderboardFilter::create('se', null, 99)
        );

        $paginator = $page->getPaginator();
        $this->assertSame(
            [1, 1, 4],
            [$paginator->getCurrentPage(), $paginator->getLastPage(), $paginator->getTotalCount()]
        );
        $this->assertSame([2, 4, 6, 5], array_map(intval(...), array_column($page->getPlayers(), 'account_id')));
    }

    private static function createRankedPlayers(): ?PDO
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        // Player 7 is private and not ranked.
        $database->exec(
            <<<'SQL'
            INSERT INTO player (
                account_id, online_id, country, avatar_url, plus, about_me, status, points, rarity_points, in_game_rarity_points
            ) VALUES
                (1, 'One', 'us', 'cat.png', 0, '', 0, 900, 80, 70),
                (2, 'Two', 'se', 'cat.png', 0, '', 0, 500, 10, 10),
                (3, 'Three', 'us', 'dog.png', 0, '', 0, 500, 10, 90),
                (4, 'Four', 'se', 'dog.png', 0, '', 0, 500, 10, 10),
                (5, 'Five', 'se', 'dog.png', 0, '', 0, 100, 90, 10),
                (6, 'Six', 'se', 'cat.png', 0, '', 0, 500, 10, 10),
                (7, 'Seven', 'se', 'cat.png', 0, '', 3, 999, 99, 99)
            SQL
        );
        new PlayerRankingUpdater($database)->recalculate();

        return $database;
    }
}

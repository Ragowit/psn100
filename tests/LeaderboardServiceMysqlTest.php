<?php

declare(strict_types=1);

use PSN100\Cron\PlayerRankingUpdater;
use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardPage;
use PSN100\Leaderboard\LeaderboardRow;
use PSN100\Leaderboard\LeaderboardService;
use PSN100\Paginator;
use PSN100\PlayerListFilter;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class LeaderboardServiceMysqlTest extends TestCase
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
                $service = new LeaderboardService($database, $deepOffset);
                $filter = new PlayerListFilter($country, $avatar);
                $lastPage = new Paginator(1, count($expected), 7)->getLastPage();
                $listed = [];

                for ($page = 1; $page <= $lastPage; $page++) {
                    $rows = $service->getRows(Leaderboard::Trophy, $filter, new Paginator($page, count($expected), 7));
                    array_push($listed, ...self::getOnlineIds($rows));
                }

                $this->assertSame(array_map(static fn (int $id): string => 'Player' . $id, $expected), $listed);
                $this->assertSame(count($expected), $service->countPlayers($filter));
            }
        }
    }

    public function testEveryLeaderboardHasItsOwnRanksPointsAndTrophies(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $database->exec(
            <<<'SQL'
            UPDATE player SET
                platinum = 1, gold = 2, silver = 3, bronze = 4,
                legendary = 11, epic = 12, rare = 13, uncommon = 14, common = 15,
                in_game_legendary = 21, in_game_epic = 22, in_game_rare = 23, in_game_uncommon = 24, in_game_common = 25,
                rank_last_week = 31, rarity_rank_last_week = 32, in_game_rarity_rank_last_week = 33,
                rank_country_last_week = 41, rarity_rank_country_last_week = 42, in_game_rarity_rank_country_last_week = 43
            SQL
        );
        $service = new LeaderboardService($database);
        $expected = [
            // Leaderboard, first player, points, trophies, change of rank; then the second American and that change.
            [Leaderboard::Trophy, 'Player1', 900, 10, '+30', 'Player3', 2, '+39'],
            [Leaderboard::Rarity, 'Player5', 90, 65, '+31', 'Player3', 2, '+40'],
            [Leaderboard::Difficulty, 'Player3', 90, 115, '+32', 'Player1', 2, '+41'],
        ];

        foreach ($expected as [$leaderboard, $first, $points, $trophies, $change, $american, $rank, $changeInCountry]) {
            $row = $service->getRows($leaderboard, new PlayerListFilter(null, null), new Paginator(1, 6, 2))[0];
            $this->assertSame(
                [$first, $points, $trophies, 1, $change],
                [$row->player->onlineId, $row->points, $row->trophies->getTotal(), $row->rank, $row->rankChange->getText()]
            );

            $row = $service->getRows($leaderboard, new PlayerListFilter('us', null), new Paginator(1, 2, 2))[1];
            $this->assertSame(
                [$american, $rank, $changeInCountry],
                [$row->player->onlineId, $row->rank, $row->rankChange->getText()]
            );
        }
    }

    public function testARowTellsAboutThePlayer(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $database->exec(
            'UPDATE player SET level = 123, progress = 45, trophy_count_npwr = 9, trophy_count_sony = 10
            WHERE account_id = 1'
        );
        [$first, $second] = new LeaderboardService($database)
            ->getRows(Leaderboard::Trophy, new PlayerListFilter(null, null), new Paginator(1, 6, 2));

        $this->assertSame(
            ['Player1', 'cat.png', 'us', 123, 45, true, true],
            [
                $first->player->onlineId,
                $first->player->avatarUrl,
                $first->player->country,
                $first->level,
                $first->progress,
                $first->player->hasHiddenTrophies,
                $first->rankChange->isNew(),
            ]
        );
        $this->assertFalse($second->player->hasHiddenTrophies);
    }

    public function testAPlayerFlaggedSinceTheLastRankingDisappearsWithoutMovingTheOthers(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $database->exec('UPDATE player SET status = 1 WHERE account_id = 2');
        $service = new LeaderboardService($database);
        $getPage = static fn (int $page): array => self::getOnlineIds(
            $service->getRows(Leaderboard::Trophy, new PlayerListFilter(null, null), new Paginator($page, 6, 2))
        );

        $this->assertSame(
            [['Player1'], ['Player3', 'Player4'], ['Player6', 'Player5']],
            [$getPage(1), $getPage(2), $getPage(3)]
        );
    }

    public function testPlayersAreOnlyCountedWhenTheirAvatarMatters(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        // Deliberately different from the ranked players, who are 2 in us and 4 in se.
        $database->exec("UPDATE player_ranking_total SET players = 40 WHERE country = 'us'");
        $service = new LeaderboardService($database);
        $count = static fn (?string $country, ?string $avatar): int
            => $service->countPlayers(new PlayerListFilter($country, $avatar));

        $this->assertSame(
            [44, 40, 0, 3, 1],
            [$count(null, null), $count('us', null), $count('no', null), $count(null, 'cat.png'), $count('us', 'cat.png')]
        );
    }

    public function testAPagePastTheEndShowsTheLastOne(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $page = new LeaderboardPage(
            Leaderboard::Trophy,
            new LeaderboardService($database),
            ['country' => 'se', 'page' => '99']
        );
        $paginator = $page->getPaginator();

        $this->assertSame(['country' => 'se'], $page->getFilter()->getFilterParameters());
        $this->assertSame(
            [1, 1, 4, LeaderboardService::PAGE_SIZE],
            [$paginator->getCurrentPage(), $paginator->getLastPage(), $paginator->getTotalCount(), $paginator->getLimit()]
        );
        $this->assertSame(['Player2', 'Player4', 'Player6', 'Player5'], self::getOnlineIds($page->getRows()));
    }

    public function testTheLinkToAPlayerHighlightsThatPlayer(): void
    {
        $database = self::createRankedPlayers();
        if ($database === null) {
            return;
        }

        $service = new LeaderboardService($database);
        $getHighlighted = static function (mixed $player) use ($service): array {
            $page = new LeaderboardPage(Leaderboard::Trophy, $service, ['player' => $player]);

            return self::getOnlineIds(array_values(array_filter($page->getRows(), $page->isHighlighted(...))));
        };

        $this->assertSame(['Player3'], $getHighlighted('  player3 '));

        foreach (['Player99', '   ', '', ['Player3'], null] as $player) {
            $this->assertSame([], $getHighlighted($player));
        }
    }

    /**
     * @param list<LeaderboardRow> $rows
     *
     * @return list<string>
     */
    private static function getOnlineIds(array $rows): array
    {
        return array_map(static fn (LeaderboardRow $row): string => $row->player->onlineId, $rows);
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
                (1, 'Player1', 'us', 'cat.png', 0, '', 0, 900, 80, 70),
                (2, 'Player2', 'se', 'cat.png', 0, '', 0, 500, 10, 10),
                (3, 'Player3', 'us', 'dog.png', 0, '', 0, 500, 10, 90),
                (4, 'Player4', 'se', 'dog.png', 0, '', 0, 500, 10, 10),
                (5, 'Player5', 'se', 'dog.png', 0, '', 0, 100, 90, 10),
                (6, 'Player6', 'se', 'cat.png', 0, '', 0, 500, 10, 10),
                (7, 'Player7', 'se', 'cat.png', 0, '', 3, 999, 99, 99)
            SQL
        );
        new PlayerRankingUpdater($database)->recalculate();

        return $database;
    }
}

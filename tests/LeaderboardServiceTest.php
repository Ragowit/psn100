<?php

declare(strict_types=1);

use PSN100\Cron\PlayerRankingCronJob;
use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\LeaderboardPage;
use PSN100\Leaderboard\LeaderboardRow;
use PSN100\Leaderboard\LeaderboardService;
use PSN100\Paginator;
use PSN100\PlayerListFilter;

require_once __DIR__ . '/MysqlTestCase.php';

final class LeaderboardServiceTest extends MysqlTestCase
{
    private LeaderboardService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Country, avatar, status, and the points of the three leaderboards. Player 7 is private and not ranked.
        $players = [
            1 => ['us', 'cat.png', 0, 900, 80, 70],
            2 => ['se', 'cat.png', 0, 500, 10, 10],
            3 => ['us', 'dog.png', 0, 500, 10, 90],
            4 => ['se', 'dog.png', 0, 500, 10, 10],
            5 => ['se', 'dog.png', 0, 100, 90, 10],
            6 => ['se', 'cat.png', 0, 500, 10, 10],
            7 => ['se', 'cat.png', 3, 999, 99, 99],
        ];
        foreach ($players as $accountId => $player) {
            $this->fixture->addPlayer((string) $accountId, [
                'online_id' => 'Player' . $accountId,
                ...array_combine(
                    ['country', 'avatar_url', 'status', 'points', 'rarity_points', 'in_game_rarity_points'],
                    $player
                ),
            ]);
        }
        new PlayerRankingCronJob($this->database)->run();

        $this->service = new LeaderboardService($this->database);
    }

    public function testThePagesTogetherListEveryPlayerOnceInOrder(): void
    {
        // Forty more players share second place with players 2, 3, 4 and 6.
        $sharing = range(100, 139);
        foreach ($sharing as $accountId) {
            $this->fixture->addPlayer((string) $accountId, [
                'online_id' => 'Player' . $accountId,
                'country' => $accountId % 2 === 0 ? 'se' : 'us',
                'avatar_url' => $accountId % 3 === 0 ? 'cat.png' : 'dog.png',
                'points' => 500,
            ]);
        }
        new PlayerRankingCronJob($this->database)->run();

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
                $service = new LeaderboardService($this->database, $deepOffset);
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
        $this->database->exec(
            <<<'SQL'
            UPDATE player SET
                platinum = 1, gold = 2, silver = 3, bronze = 4,
                legendary = 11, epic = 12, rare = 13, uncommon = 14, common = 15,
                in_game_legendary = 21, in_game_epic = 22, in_game_rare = 23, in_game_uncommon = 24, in_game_common = 25,
                rank_last_week = 31, rarity_rank_last_week = 32, in_game_rarity_rank_last_week = 33,
                rank_country_last_week = 41, rarity_rank_country_last_week = 42, in_game_rarity_rank_country_last_week = 43
            SQL
        );
        $expected = [
            // Leaderboard, first player, points, trophies, change of rank; then the second American and that change.
            [Leaderboard::Trophy, 'Player1', 900, 10, '+30', 'Player3', 2, '+39'],
            [Leaderboard::Rarity, 'Player5', 90, 65, '+31', 'Player3', 2, '+40'],
            [Leaderboard::Difficulty, 'Player3', 90, 115, '+32', 'Player1', 2, '+41'],
        ];

        foreach ($expected as [$leaderboard, $first, $points, $trophies, $change, $american, $rank, $changeInCountry]) {
            $row = $this->service->getRows($leaderboard, new PlayerListFilter(null, null), new Paginator(1, 6, 2))[0];
            $this->assertSame(
                [$first, $points, $trophies, 1, $change],
                [$row->player->onlineId, $row->points, $row->trophies->getTotal(), $row->rank, $row->rankChange->getText()]
            );

            $row = $this->service->getRows($leaderboard, new PlayerListFilter('us', null), new Paginator(1, 2, 2))[1];
            $this->assertSame(
                [$american, $rank, $changeInCountry],
                [$row->player->onlineId, $row->rank, $row->rankChange->getText()]
            );
        }
    }

    public function testARowTellsAboutThePlayer(): void
    {
        $this->database->exec(
            'UPDATE player SET level = 123, progress = 45, trophy_count_npwr = 9, trophy_count_sony = 10
            WHERE account_id = 1'
        );
        [$first, $second] = $this->service->getRows(
            Leaderboard::Trophy,
            new PlayerListFilter(null, null),
            new Paginator(1, 6, 2)
        );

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
        $this->database->exec('UPDATE player SET status = 1 WHERE account_id = 2');
        $getPage = fn (int $page): array => self::getOnlineIds(
            $this->service->getRows(Leaderboard::Trophy, new PlayerListFilter(null, null), new Paginator($page, 6, 2))
        );

        $this->assertSame(
            [['Player1'], ['Player3', 'Player4'], ['Player6', 'Player5']],
            [$getPage(1), $getPage(2), $getPage(3)]
        );
    }

    public function testPlayersAreOnlyCountedWhenTheirAvatarMatters(): void
    {
        // Deliberately different from the ranked players, who are 2 in us and 4 in se.
        $this->database->exec("UPDATE player_ranking_total SET players = 40 WHERE country = 'us'");
        $count = fn (?string $country, ?string $avatar): int
            => $this->service->countPlayers(new PlayerListFilter($country, $avatar));

        $this->assertSame(
            [44, 40, 0, 3, 1],
            [$count(null, null), $count('us', null), $count('no', null), $count(null, 'cat.png'), $count('us', 'cat.png')]
        );
    }

    public function testAPagePastTheEndShowsTheLastOne(): void
    {
        $page = new LeaderboardPage(
            Leaderboard::Trophy,
            $this->service,
            ['country' => 'se', 'page' => '99']
        );
        $paginator = $page->getPaginator();

        $this->assertSame(['country' => 'se'], $page->getFilter()->getQuery());
        $this->assertSame(
            [1, 1, 4, LeaderboardService::PAGE_SIZE],
            [$paginator->getCurrentPage(), $paginator->getLastPage(), $paginator->getTotalCount(), $paginator->getLimit()]
        );
        $this->assertSame(['Player2', 'Player4', 'Player6', 'Player5'], self::getOnlineIds($page->getRows()));
    }

    public function testTheLinkToAPlayerHighlightsThatPlayer(): void
    {
        $getHighlighted = function (mixed $player): array {
            $page = new LeaderboardPage(Leaderboard::Trophy, $this->service, ['player' => $player]);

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
}

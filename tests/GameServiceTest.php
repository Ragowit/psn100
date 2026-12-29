<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\GameLeaderboardService;
use PSN100\GameService;
use PSN100\GameTrophySort;
use PSN100\PlayerTrophy;
use PSN100\TrophyProgress;
use PSN100\TrophyService;

require_once __DIR__ . '/TestCase.php';

final class GameServiceTest extends TestCase
{
    public function testPlayerTrophiesUseTheFullUnsignedAccountId(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->exec(
            <<<'SQL'
            CREATE TABLE player (account_id TEXT, online_id TEXT, status INTEGER NOT NULL DEFAULT 0, private_since TEXT);
            CREATE TABLE trophy_title_player (
                np_communication_id TEXT, account_id TEXT,
                bronze INTEGER, silver INTEGER, gold INTEGER, platinum INTEGER, progress INTEGER
            );
            CREATE TABLE trophy_group (
                np_communication_id TEXT, group_id TEXT,
                bronze INTEGER, silver INTEGER, gold INTEGER, platinum INTEGER
            );
            CREATE TABLE trophy_earned (
                trophy_id INTEGER, account_id TEXT, earned_date TEXT, progress INTEGER, earned INTEGER
            );
            CREATE TABLE trophy (
                id INTEGER, np_communication_id TEXT, group_id TEXT, order_id INTEGER, type TEXT,
                name TEXT, detail TEXT, icon_url TEXT, progress_target_value INTEGER,
                reward_name TEXT, reward_image_url TEXT
            );
            CREATE TABLE trophy_meta (trophy_id INTEGER, rarity_percent REAL, in_game_rarity_percent REAL, status INTEGER);

            INSERT INTO player (account_id, online_id, status) VALUES ('18446744073709551615', 'LargeAccount', 0);
            INSERT INTO trophy_title_player VALUES ('NPWR00001_00', '18446744073709551615', 1, 0, 0, 0, 50);
            INSERT INTO trophy_group VALUES
                ('NPWR00001_00', 'default', 2, 0, 0, 0),
                ('NPWR00001_00', '001', 0, 0, 1, 0),
                ('NPWR00001_00', '002', 0, 0, 0, 0),
                ('NPWR00002_00', 'default', 1, 0, 0, 0);
            INSERT INTO trophy VALUES
                (1, 'NPWR00001_00', 'default', 0, 'bronze', 'First trophy', '', '', NULL, NULL, NULL),
                (2, 'NPWR00001_00', 'default', 1, 'bronze', 'Second trophy', '', '', NULL, NULL, NULL),
                (3, 'NPWR00001_00', 'default', 2, 'silver', 'Unobtainable trophy', '', '', NULL, NULL, NULL),
                (4, 'NPWR00001_00', '001', 3, 'gold', 'Trophy in progress', '', '', 10, NULL, NULL);
            INSERT INTO trophy_meta VALUES (1, 100, 100, 0), (2, 100, 100, 0), (3, 100, 100, 1), (4, 100, 100, 0);
            INSERT INTO trophy_earned VALUES
                (1, '18446744073709551615', '2026-01-01 00:00:00', NULL, 1),
                (2, '9223372036854775807', '2026-01-01 00:00:00', NULL, 1),
                (3, '18446744073709551615', '2026-01-01 00:00:00', NULL, 1),
                (4, '18446744073709551615', NULL, 5, 0);
            SQL
        );
        $service = new GameService($database);

        $accountId = $service->getPlayerAccountId('LargeAccount');
        $this->assertSame('18446744073709551615', $accountId);
        $this->assertSame(50, $service->getGamePlayer('NPWR00001_00', $accountId)?->percent);

        $groupPlayers = $service->getTrophyGroupPlayers('NPWR00001_00', $accountId);
        $this->assertSame(
            ['001' => [0, 0, 0], '002' => [0, 0, 100], 'default' => [1, 0, 50]],
            $this->summarizeGroupPlayers($groupPlayers),
            'Bronze and gold trophies earned and the progress, without the unobtainable trophy.'
        );

        $game = new GameDetails(1, 'Game', 'NPWR00001_00');
        $trophies = $service->getTrophies($game, $accountId, GameTrophySort::Default);
        $this->assertSame(
            ['default' => [1 => true, 2 => false, 3 => true], '001' => [4 => false]],
            array_map(
                static fn (array $group): array => array_column(
                    array_map(
                        static fn (PlayerTrophy $trophy): array => [$trophy->trophy->id, $trophy->isEarned],
                        $group
                    ),
                    1,
                    0
                ),
                $trophies
            )
        );
        $this->assertSame([5, 10], [$trophies['001'][0]->progress, $trophies['001'][0]->trophy->progressTarget]);
        $this->assertSame('2026-01-01 00:00:00', $trophies['default'][0]->earnedDate);
        $this->assertTrue($trophies['default'][0]->trophy->game === $game);
        $this->assertFalse($service->getTrophies($game, null, GameTrophySort::Date)['default'][0]->isEarned);
    }

    public function testPrivatePlayersAreNotFoundByAnyPageThatShowsANamedPlayer(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec(
            "CREATE TABLE player (account_id TEXT, online_id TEXT, status INTEGER NOT NULL, private_since TEXT);
            INSERT INTO player VALUES
                ('1', 'Open', 0, NULL),
                ('2', 'Closed', 3, NULL),
                ('3', 'Cheater', 1, NULL),
                ('4', 'ClosedCheater', 1, '2026-01-10 12:00:00');"
        );
        $services = [
            new GameService($database),
            new GameLeaderboardService($database),
            new TrophyService($database),
        ];

        foreach ($services as $service) {
            $this->assertSame('1', (string) $service->getPlayerAccountId('Open'), $service::class);
            $this->assertSame(null, $service->getPlayerAccountId('Closed'), $service::class);
            $this->assertSame('3', (string) $service->getPlayerAccountId('Cheater'), $service::class);
            $this->assertSame(null, $service->getPlayerAccountId('ClosedCheater'), $service::class);
        }
    }

    /**
     * @param array<string, TrophyProgress> $groupPlayers
     * @return array<string, list<int>>
     */
    private function summarizeGroupPlayers(array $groupPlayers): array
    {
        ksort($groupPlayers);

        return array_map(
            static fn (TrophyProgress $group): array => [
                $group->trophies->bronze,
                $group->trophies->gold,
                $group->percent,
            ],
            $groupPlayers
        );
    }
}

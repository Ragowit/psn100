<?php

declare(strict_types=1);

use PSN100\Paginator;
use PSN100\PlayerAdvisableTrophy;
use PSN100\PlayerAdvisorFilter;
use PSN100\PlayerAdvisorService;
use PSN100\PlayerAdvisorSort;
use PSN100\Utility;

final class PlayerAdvisorServiceTest extends TestCase
{
    private PDO $database;

    private PlayerAdvisorService $service;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->database->exec(
            'CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL,
                icon_url TEXT NOT NULL,
                platform TEXT NOT NULL,
                bronze INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                platinum INTEGER NOT NULL DEFAULT 0
            )'
        );

        $this->database->exec(
            'CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                owners INTEGER DEFAULT 0,
                difficulty REAL DEFAULT 0,
                message TEXT DEFAULT NULL,
                status INTEGER NOT NULL,
                recent_players INTEGER DEFAULT 0,
                owners_completed INTEGER DEFAULT 0,
                psnprofiles_id INTEGER DEFAULT NULL,
                parent_np_communication_id TEXT DEFAULT NULL,
                region TEXT DEFAULT NULL,
                obsolete_ids TEXT DEFAULT NULL,
                rarity_points INTEGER DEFAULT 0,
                in_game_rarity_points INTEGER DEFAULT 0
            )'
        );

        $this->database->exec(
            'CREATE TABLE trophy (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                np_communication_id TEXT NOT NULL,
                order_id INTEGER NOT NULL,
                type TEXT NOT NULL,
                name TEXT NOT NULL,
                detail TEXT NOT NULL,
                icon_url TEXT NOT NULL,
                progress_target_value INTEGER,
                reward_name TEXT,
                reward_image_url TEXT
            )'
        );

        $this->database->exec(
            'CREATE TABLE trophy_meta (
                trophy_id INTEGER PRIMARY KEY,
                rarity_percent REAL NOT NULL,
                in_game_rarity_percent REAL NOT NULL DEFAULT 0,
                rarity_point INTEGER NOT NULL DEFAULT 0,
                status INTEGER NOT NULL,
                owners INTEGER NOT NULL DEFAULT 0,
                rarity_name TEXT NOT NULL DEFAULT "NONE"
            )'
        );

        $this->database->exec(
            'CREATE TABLE trophy_title_player (
                np_communication_id TEXT NOT NULL,
                account_id INTEGER NOT NULL,
                bronze INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                platinum INTEGER NOT NULL DEFAULT 0,
                progress INTEGER NOT NULL DEFAULT 0,
                last_updated_date TEXT NOT NULL
            )'
        );

        $this->database->exec(
            'CREATE TABLE trophy_earned (
                trophy_id INTEGER NOT NULL,
                account_id INTEGER NOT NULL,
                earned INTEGER NOT NULL,
                progress REAL
            )'
        );

        $this->service = new PlayerAdvisorService($this->database, new Utility());
    }

    public function testCountAdvisableTrophiesIgnoresEarnedAndUnselectedPlatforms(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform, bronze) VALUES
                ('NPWR-PS5-1', 'Game PS5', 'game-ps5.png', 'PS5', 1),
                ('NPWR-PS5-2', 'Game PS5 Earned', 'game-ps5-earned.png', 'PS5', 1),
                ('NPWR-PS4-1', 'Game PS4', 'game-ps4.png', 'PS4', 1)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES
                ('NPWR-PS5-1', 0),
                ('NPWR-PS5-2', 0),
                ('NPWR-PS4-1', 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url, progress_target_value, reward_name, reward_image_url) VALUES
                (1, 'NPWR-PS5-1', 1, 'bronze', 'Unearned Trophy', 'Complete a task', 'trophy-1.png', NULL, NULL, NULL),
                (2, 'NPWR-PS5-2', 1, 'bronze', 'Earned Trophy', 'Already done', 'trophy-2.png', NULL, NULL, NULL),
                (3, 'NPWR-PS4-1', 1, 'bronze', 'Different Platform', 'Wrong platform', 'trophy-3.png', NULL, NULL, NULL)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_meta (trophy_id, rarity_percent, status) VALUES
                (1, 12.5, 0),
                (2, 20.0, 0),
                (3, 30.0, 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, last_updated_date) VALUES
                ('NPWR-PS5-1', 42, 0, '2024-01-01 10:00:00'),
                ('NPWR-PS5-2', 42, 1, '2024-01-01 11:00:00'),
                ('NPWR-PS4-1', 42, 0, '2024-01-01 12:00:00')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_earned (trophy_id, account_id, earned, progress)
                SELECT id, 42, 1, NULL FROM trophy WHERE np_communication_id = 'NPWR-PS5-2' AND order_id = 1
            SQL
        );

        $filter = PlayerAdvisorFilter::fromArray(['ps5' => '1']);

        $count = $this->service->countAdvisableTrophies(42, $filter);

        $this->assertSame(1, $count);
    }

    public function testCompletedGamesAreSkipped(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform, bronze) VALUES
                ('NPWR-1', 'Started Game', 'game-1.png', 'PS5', 1),
                ('NPWR-2', 'Completed Game', 'game-2.png', 'PS5', 1);
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES ('NPWR-1', 0), ('NPWR-2', 0);
            INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url) VALUES
                (1, 'NPWR-1', 1, 'bronze', 'Left', 'Not earned', 'trophy-1.png'),
                (2, 'NPWR-2', 1, 'bronze', 'Skipped', 'Not read', 'trophy-2.png');
            INSERT INTO trophy_meta (trophy_id, rarity_percent, status) VALUES (1, 10.0, 0), (2, 20.0, 0);
            INSERT INTO trophy_title_player (np_communication_id, account_id, progress, last_updated_date) VALUES
                ('NPWR-1', 42, 99, '2024-01-01 10:00:00'),
                ('NPWR-2', 42, 100, '2024-01-01 11:00:00')
            SQL
        );

        $filter = PlayerAdvisorFilter::fromArray([]);
        $trophies = $this->service->getAdvisableTrophies(42, $filter, new Paginator(1, 50, 50));

        $this->assertSame(1, $this->service->countAdvisableTrophies(42, $filter));
        $this->assertSame([1], array_map(static fn(PlayerAdvisableTrophy $t): int => $t->getTrophyId(), $trophies));
    }

    public function testGetAdvisableTrophiesReturnsOrderedTrophyCollection(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform) VALUES
                ('NPWR-1', 'First Game', 'game-1.png', 'PS4'),
                ('NPWR-2', 'Second Game', 'game-2.png', 'PS4'),
                ('NPWR-3', 'Third Game', 'game-3.png', 'PS4')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES
                ('NPWR-1', 0),
                ('NPWR-2', 0),
                ('NPWR-3', 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url, progress_target_value, reward_name, reward_image_url) VALUES
                (1, 'NPWR-1', 1, 'bronze', 'First Trophy', 'Description 1', 'trophy-1.png', NULL, NULL, NULL),
                (2, 'NPWR-2', 1, 'silver', 'Second Trophy', 'Description 2', 'trophy-2.png', NULL, NULL, NULL),
                (3, 'NPWR-3', 1, 'gold', 'Third Trophy', 'Description 3', 'trophy-3.png', 100, 'Reward', 'reward.png')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_meta (trophy_id, rarity_percent, status) VALUES
                (1, 15.0, 0),
                (2, 20.0, 0),
                (3, 15.0, 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_player (np_communication_id, account_id, last_updated_date) VALUES
                ('NPWR-1', 99, '2024-01-02 08:00:00'),
                ('NPWR-2', 99, '2024-01-01 09:00:00'),
                ('NPWR-3', 99, '2024-01-03 07:00:00')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_earned (trophy_id, account_id, earned, progress)
                SELECT id, 99, 0, 25.0 FROM trophy WHERE np_communication_id = 'NPWR-3' AND order_id = 1
            SQL
        );

        $filter = PlayerAdvisorFilter::fromArray([]);

        $trophies = $this->service->getAdvisableTrophies(99, $filter, new Paginator(1, 50, 50));

        $this->assertCount(3, $trophies);
        $this->assertSame(PlayerAdvisableTrophy::class, $trophies[0]::class);

        $this->assertSame(
            [2, 3, 1],
            [
                $trophies[0]->getTrophyId(),
                $trophies[1]->getTrophyId(),
                $trophies[2]->getTrophyId(),
            ]
        );

        $this->assertSame('25/100', $trophies[1]->getProgressTargetLabel());
    }

    public function testGetAdvisableTrophiesSortsByDifficultyWhenRequested(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform) VALUES
                ('NPWR-1', 'First Game', 'game-1.png', 'PS4'),
                ('NPWR-2', 'Second Game', 'game-2.png', 'PS4'),
                ('NPWR-3', 'Third Game', 'game-3.png', 'PS4')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES
                ('NPWR-1', 0),
                ('NPWR-2', 0),
                ('NPWR-3', 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url) VALUES
                (1, 'NPWR-1', 1, 'bronze', 'First Trophy', 'Description 1', 'trophy-1.png'),
                (2, 'NPWR-2', 1, 'bronze', 'Second Trophy', 'Description 2', 'trophy-2.png'),
                (3, 'NPWR-3', 1, 'bronze', 'Third Trophy', 'Description 3', 'trophy-3.png')
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_meta (trophy_id, rarity_percent, in_game_rarity_percent, status) VALUES
                (1, 30.0, 5.0, 0),
                (2, 10.0, 25.0, 0),
                (3, 5.0, 15.0, 0)
            SQL
        );

        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title_player (np_communication_id, account_id, last_updated_date) VALUES
                ('NPWR-1', 22, '2024-01-01 08:00:00'),
                ('NPWR-2', 22, '2024-01-01 09:00:00'),
                ('NPWR-3', 22, '2024-01-01 10:00:00')
            SQL
        );

        $filter = PlayerAdvisorFilter::fromArray(['sort' => PlayerAdvisorSort::Difficulty->value]);

        $trophies = $this->service->getAdvisableTrophies(22, $filter, new Paginator(1, 50, 50));

        $this->assertSame(
            [2, 3, 1],
            [
                $trophies[0]->getTrophyId(),
                $trophies[1]->getTrophyId(),
                $trophies[2]->getTrophyId(),
            ]
        );
        $this->assertSame(25.0, $trophies[0]->getInGameRarityPercent());
    }

    public function testPagesDoNotOverlapWhenTrophiesShareRarityAndDate(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform, bronze) VALUES
                ('NPWR-1', 'Game', 'game-1.png', 'PS5', 4);
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES ('NPWR-1', 0);
            INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url) VALUES
                (4, 'NPWR-1', 1, 'bronze', 'A', '', 'trophy-4.png'),
                (2, 'NPWR-1', 2, 'bronze', 'B', '', 'trophy-2.png'),
                (3, 'NPWR-1', 3, 'bronze', 'C', '', 'trophy-3.png'),
                (1, 'NPWR-1', 4, 'bronze', 'D', '', 'trophy-1.png');
            INSERT INTO trophy_meta (trophy_id, rarity_percent, status) VALUES (1, 5.0, 0), (2, 5.0, 0), (3, 5.0, 0), (4, 5.0, 0);
            INSERT INTO trophy_title_player (np_communication_id, account_id, last_updated_date) VALUES
                ('NPWR-1', 42, '2024-01-01 10:00:00')
            SQL
        );

        $filter = PlayerAdvisorFilter::fromArray([]);
        $trophyIds = fn(int $page): array => array_map(
            static fn(PlayerAdvisableTrophy $trophy): int => $trophy->getTrophyId(),
            $this->service->getAdvisableTrophies(42, $filter, new Paginator($page, 4, 2))
        );

        $this->assertSame([1, 2], $trophyIds(1));
        $this->assertSame([3, 4], $trophyIds(2));
    }

    public function testReadsOnlyIndexedColumnsOfTrophyEarnedToPickTheTrophies(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/PlayerAdvisorService.php');
        preg_match_all('/\bte\.(\w+)/', $source, $matches);
        $columns = array_values(array_unique($matches[1]));
        sort($columns);

        // All of them are in idx_te_account_trophy in database/psn100.sql.
        $this->assertSame(['account_id', 'earned', 'trophy_id'], $columns);
        $this->assertStringContainsString('/*+ JOIN_INDEX(te idx_te_account_trophy) */', $source);
    }
}

<?php

declare(strict_types=1);

use PSN100\Paginator;
use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerAdvisorService;
use PSN100\PlayerStatus;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;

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

        $this->service = new PlayerAdvisorService($this->database);
    }

    public function testCountIgnoresEarnedTrophiesAndOtherPlatforms(): void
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

        $paginator = $this->service->createPaginator(new Player(42, 'Player'), new PlatformFilter([Platform::Ps5]), 1);

        $this->assertSame(1, $paginator->getTotalCount());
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

        $this->assertSame(1, $this->service->createPaginator(new Player(42, 'Player'), new PlatformFilter(), 1)->getTotalCount());
        $this->assertSame([1], $this->fetchTrophyIds(new Player(42, 'Player')));
    }

    public function testTheMostCommonTrophiesComeFirst(): void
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

        $trophies = $this->service->getTrophies(
            new Player(99, 'Player'),
            new PlatformFilter(),
            RarityScale::Rarity,
            new Paginator(1, 50, 50)
        );

        $this->assertCount(3, $trophies);

        $this->assertSame(
            [2, 3, 1],
            [
                $trophies[0]->trophy->id,
                $trophies[1]->trophy->id,
                $trophies[2]->trophy->id,
            ]
        );

        $this->assertSame([25, 100], [$trophies[1]->progress, $trophies[1]->trophy->progressTarget]);
        $this->assertSame('Third Game', $trophies[1]->trophy->game->name);
    }

    public function testTheEasiestTrophiesComeFirstWhenSortedByDifficulty(): void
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

        $trophies = $this->service->getTrophies(
            new Player(22, 'Player'),
            new PlatformFilter(),
            RarityScale::Difficulty,
            new Paginator(1, 50, 50)
        );

        $this->assertSame(
            [2, 3, 1],
            [
                $trophies[0]->trophy->id,
                $trophies[1]->trophy->id,
                $trophies[2]->trophy->id,
            ]
        );
        $this->assertSame(25.0, $trophies[0]->trophy->inGameRarityPercent);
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

        $player = new Player(42, 'Player');

        $this->assertSame([1, 2], $this->fetchTrophyIds($player, new Paginator(1, 4, 2)));
        $this->assertSame([3, 4], $this->fetchTrophyIds($player, new Paginator(2, 4, 2)));
    }

    public function testAPageAfterTheLastOneIsTheLastOne(): void
    {
        $this->insertGameWithTrophies(55);
        $player = new Player(42, 'Player');
        $paginator = $this->service->createPaginator($player, new PlatformFilter(), 5);

        $this->assertSame([2, 2], [$paginator->getCurrentPage(), $paginator->getLastPage()]);
        $this->assertSame([5, 4, 3, 2, 1], $this->fetchTrophyIds($player, $paginator));
    }

    public function testThePlayersWhoseTrophiesAreNotShownGetNoAdvice(): void
    {
        $this->insertGameWithTrophies(3);

        foreach ([PlayerStatus::FLAGGED, PlayerStatus::PRIVATE_PROFILE] as $status) {
            $player = new Player(42, 'Player', $status);
            $paginator = $this->service->createPaginator($player, new PlatformFilter(), 1);

            $this->assertSame(0, $paginator->getTotalCount());
            $this->assertSame([], $this->fetchTrophyIds($player, $paginator));
        }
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

    /**
     * Adds a game where the player has no trophies yet. The trophy with the highest id is the most common one.
     */
    private function insertGameWithTrophies(int $trophies): void
    {
        $this->database->exec(
            <<<SQL
            INSERT INTO trophy_title (np_communication_id, name, icon_url, platform, bronze) VALUES
                ('NPWR-1', 'Game', 'game-1.png', 'PS5', {$trophies});
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES ('NPWR-1', 0);
            INSERT INTO trophy_title_player (np_communication_id, account_id, last_updated_date) VALUES
                ('NPWR-1', 42, '2024-01-01 10:00:00')
            SQL
        );

        for ($id = 1; $id <= $trophies; $id++) {
            $this->database->exec(
                <<<SQL
                INSERT INTO trophy (id, np_communication_id, order_id, type, name, detail, icon_url) VALUES
                    ({$id}, 'NPWR-1', {$id}, 'bronze', 'Trophy {$id}', '', 'trophy.png');
                INSERT INTO trophy_meta (trophy_id, rarity_percent, status) VALUES ({$id}, {$id}, 0)
                SQL
            );
        }
    }

    /**
     * @return list<int>
     */
    private function fetchTrophyIds(Player $player, Paginator $paginator = new Paginator(1, 50, 50)): array
    {
        return array_map(
            static fn (PlayerTrophy $trophy): int => $trophy->trophy->id,
            $this->service->getTrophies($player, new PlatformFilter(), RarityScale::Rarity, $paginator)
        );
    }
}

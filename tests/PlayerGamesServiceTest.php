<?php

declare(strict_types=1);

use PSN100\Platform;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerGamesService;
use PSN100\SearchQueryHelper;

final class PlayerGamesServiceTest extends TestCase
{
    private PDO $pdo;

    private PlayerGamesService $service;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL,
                icon_url TEXT,
                platform TEXT,
                bronze INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                platinum INTEGER NOT NULL DEFAULT 0
            )
            SQL
        );

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                status INTEGER,
                rarity_points INTEGER,
                in_game_rarity_points INTEGER NOT NULL DEFAULT 0,
                obsolete_ids TEXT,
                psnprofiles_id TEXT NULL
            )
            SQL
        );

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy_title_player (
                account_id INTEGER NOT NULL,
                np_communication_id TEXT NOT NULL,
                bronze INTEGER,
                silver INTEGER,
                gold INTEGER,
                platinum INTEGER,
                progress INTEGER,
                last_updated_date TEXT,
                rarity_points INTEGER,
                in_game_rarity_points INTEGER NOT NULL DEFAULT 0,
                in_game_common INTEGER NOT NULL DEFAULT 0,
                in_game_uncommon INTEGER NOT NULL DEFAULT 0,
                in_game_rare INTEGER NOT NULL DEFAULT 0,
                in_game_epic INTEGER NOT NULL DEFAULT 0,
                in_game_legendary INTEGER NOT NULL DEFAULT 0
            )
            SQL
        );

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy_group_player (
                account_id INTEGER NOT NULL,
                np_communication_id TEXT NOT NULL,
                group_id TEXT NOT NULL,
                progress INTEGER
            )
            SQL
        );

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                np_communication_id TEXT NOT NULL
            )
            SQL
        );

        $this->pdo->exec(
            <<<SQL
            CREATE TABLE trophy_earned (
                trophy_id INTEGER NOT NULL,
                account_id INTEGER NOT NULL,
                earned_date TEXT,
                earned INTEGER
            )
            SQL
        );

        $this->service = new PlayerGamesService($this->pdo, new SearchQueryHelper());
    }

    public function testCountPlayerGamesAppliesFilters(): void
    {
        $this->insertGame(
            id: 1,
            npCommunicationId: 'NPWR001',
            name: 'Alpha Game',
            platform: 'PS4, PS5',
            status: 0,
            accountId: 42,
            progress: 100,
            baseProgress: 100
        );

        $this->insertGame(
            id: 2,
            npCommunicationId: 'NPWR002',
            name: 'Beta Game',
            platform: 'PS4',
            status: 2,
            accountId: 42,
            progress: 100,
            baseProgress: 100
        );

        $this->insertGame(
            id: 3,
            npCommunicationId: 'NPWR003',
            name: 'Gamma Game',
            platform: 'PS5',
            status: 0,
            accountId: 42,
            progress: 100,
            baseProgress: 50
        );

        $filter = PlayerGamesFilter::fromArray([
            'completed' => '1',
            'base' => '1',
            Platform::Ps4->value => '1',
        ]);

        $count = $this->service->countPlayerGames(42, $filter);

        $this->assertSame(1, $count);
    }

    public function testCountPlayerGamesSkipsBaseGroupJoinWhenBaseFilterIsOff(): void
    {
        $this->insertGame(
            id: 4,
            npCommunicationId: 'NPWR004',
            name: 'Orphan Title Progress',
            platform: 'PS5',
            status: 0,
            accountId: 42,
            progress: 40,
            baseProgress: 0
        );
        $this->pdo->exec("DELETE FROM trophy_group_player WHERE np_communication_id = 'NPWR004'");

        $filter = PlayerGamesFilter::fromArray([]);

        $this->assertSame(1, $this->service->countPlayerGames(42, $filter));

        $baseOnly = PlayerGamesFilter::fromArray(['base' => '1']);
        $this->assertSame(0, $this->service->countPlayerGames(42, $baseOnly));
    }

    public function testGetPlayerGamesHydratesResultsAndCompletionLabel(): void
    {
        $this->insertGame(
            id: 10,
            npCommunicationId: 'NPWR777',
            name: 'Delta Game',
            platform: 'PS4',
            status: 0,
            accountId: 7,
            progress: 100,
            baseProgress: 100,
            bronze: 1,
            silver: 2,
            gold: 3,
            platinum: 1,
            lastUpdatedDate: '2024-03-10 12:34:56',
            rarityPoints: 321,
            maxRarityPoints: 654,
            inGameRarityPoints: 111,
            maxInGameRarityPoints: 222,
            maxBronze: 2,
            maxSilver: 3,
            maxGold: 4,
            maxPlatinum: 1
        );

        $this->insertTrophyEarned(7, 'NPWR777', '2024-03-01 10:00:00');
        $this->insertTrophyEarned(7, 'NPWR777', '2024-03-05 11:12:13');

        $filter = PlayerGamesFilter::fromArray([]);

        $games = $this->service->getPlayerGames(7, $filter);

        $this->assertCount(1, $games);

        $game = $games[0];
        $this->assertSame('Delta Game', $game->getName());
        $this->assertSame('NPWR777', $game->getNpCommunicationId());
        $this->assertSame(1, $game->getBronze());
        $this->assertSame(2, $game->getSilver());
        $this->assertSame(3, $game->getGold());
        $this->assertSame(1, $game->getPlatinum());
        $this->assertSame(100, $game->getProgress());
        $this->assertSame('2024-03-10 12:34:56', $game->getLastUpdatedDate());
        $this->assertSame(321, $game->getRarityPoints());
        $this->assertSame(111, $game->getInGameRarityPoints());
        $this->assertSame(654, $game->getMaxRarityPoints());
        $this->assertSame(222, $game->getMaxInGameRarityPoints());
        // 1*15 + 2*30 + 3*90 + 1*300 = 645
        $this->assertSame(645, $game->getTrophyPoints());
        // 2*15 + 3*30 + 4*90 + 1*300 = 780
        $this->assertSame(780, $game->getMaxTrophyPoints());
        $this->assertSame('Completed in 4 days and 1 hours', $game->getCompletionDurationLabel());
    }

    public function testFormatCompletionLabelIncludesCalendarUnits(): void
    {
        $method = new ReflectionMethod(PlayerGamesService::class, 'formatCompletionLabel');

        $label = $method->invoke($this->service, '2024-01-01 00:00:00', '2025-03-05 06:07:08');

        $this->assertSame('Completed in 1 years and 2 months', $label);
    }

    public function testGetPlayerGamesIgnoresInvalidCompletionDates(): void
    {
        $this->insertGame(
            id: 11,
            npCommunicationId: 'NPWR778',
            name: 'Epsilon Game',
            platform: 'PS5',
            status: 0,
            accountId: 8,
            progress: 100,
            baseProgress: 100
        );

        $this->insertTrophyEarned(8, 'NPWR778', 'not-a-date');
        $this->insertTrophyEarned(8, 'NPWR778', 'still-not-a-date');

        $filter = PlayerGamesFilter::fromArray([]);

        $games = $this->service->getPlayerGames(8, $filter);

        $this->assertCount(1, $games);
        $this->assertSame(null, $games[0]->getCompletionDurationLabel());
    }

    private function insertGame(
        int $id,
        string $npCommunicationId,
        string $name,
        string $platform,
        int $status,
        int $accountId,
        int $progress,
        int $baseProgress,
        int $bronze = 0,
        int $silver = 0,
        int $gold = 0,
        int $platinum = 0,
        string $lastUpdatedDate = '2024-01-01 00:00:00',
        int $rarityPoints = 0,
        int $maxRarityPoints = 0,
        int $inGameRarityPoints = 0,
        int $maxInGameRarityPoints = 0,
        int $maxBronze = 0,
        int $maxSilver = 0,
        int $maxGold = 0,
        int $maxPlatinum = 0
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO trophy_title (id, np_communication_id, name, icon_url, platform, bronze, silver, gold, platinum) '
            . 'VALUES (:id, :np, :name, :icon, :platform, :bronze, :silver, :gold, :platinum)'
        );
        $statement->execute([
            ':id' => $id,
            ':np' => $npCommunicationId,
            ':name' => $name,
            ':icon' => 'icon.png',
            ':platform' => $platform,
            ':bronze' => $maxBronze > 0 ? $maxBronze : $bronze,
            ':silver' => $maxSilver > 0 ? $maxSilver : $silver,
            ':gold' => $maxGold > 0 ? $maxGold : $gold,
            ':platinum' => $maxPlatinum > 0 ? $maxPlatinum : $platinum,
        ]);

        $statement = $this->pdo->prepare(
            'INSERT INTO trophy_title_meta (np_communication_id, status, rarity_points, in_game_rarity_points) '
            . 'VALUES (:np, :status, :rarity, :in_game_rarity_points)'
        );
        $statement->execute([
            ':np' => $npCommunicationId,
            ':status' => $status,
            ':rarity' => $maxRarityPoints,
            ':in_game_rarity_points' => $maxInGameRarityPoints,
        ]);

        $statement = $this->pdo->prepare(
            'INSERT INTO trophy_title_player (account_id, np_communication_id, bronze, silver, gold, platinum, progress, last_updated_date, rarity_points, in_game_rarity_points) '
            . 'VALUES (:account_id, :np, :bronze, :silver, :gold, :platinum, :progress, :last_updated_date, :rarity_points, :in_game_rarity_points)'
        );
        $statement->execute([
            ':account_id' => $accountId,
            ':np' => $npCommunicationId,
            ':bronze' => $bronze,
            ':silver' => $silver,
            ':gold' => $gold,
            ':platinum' => $platinum,
            ':progress' => $progress,
            ':last_updated_date' => $lastUpdatedDate,
            ':rarity_points' => $rarityPoints,
            ':in_game_rarity_points' => $inGameRarityPoints,
        ]);

        $statement = $this->pdo->prepare(
            'INSERT INTO trophy_group_player (account_id, np_communication_id, group_id, progress) '
            . 'VALUES (:account_id, :np, :group_id, :progress)'
        );
        $statement->execute([
            ':account_id' => $accountId,
            ':np' => $npCommunicationId,
            ':group_id' => 'default',
            ':progress' => $baseProgress,
        ]);
    }

    private function insertTrophyEarned(int $accountId, string $npCommunicationId, string $earnedDate): void
    {
        $this->pdo->prepare('INSERT INTO trophy (np_communication_id) VALUES (?)')->execute([$npCommunicationId]);
        $this->pdo
            ->prepare('INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) VALUES (?, ?, ?, 1)')
            ->execute([(int) $this->pdo->lastInsertId(), $accountId, $earnedDate]);
    }
}

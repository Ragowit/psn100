<?php

declare(strict_types=1);

use PSN100\GameListItem;
use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerRandomGamesService;
use PSN100\PlayerStatus;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class PlayerRandomGamesServiceTest extends TestCase
{
    private PDO $database;

    private PlayerRandomGamesService $service;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->database->exec(
            <<<SQL
            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL,
                icon_url TEXT,
                platform TEXT,
                platinum INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                bronze INTEGER NOT NULL DEFAULT 0
            )
            SQL
        );

        $this->database->exec(
            <<<SQL
            CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                status INTEGER NOT NULL,
                region TEXT,
                owners INTEGER NOT NULL DEFAULT 0,
                difficulty TEXT,
                rarity_points INTEGER NOT NULL DEFAULT 0,
                in_game_rarity_points INTEGER NOT NULL DEFAULT 0
            )
            SQL
        );

        $this->database->exec(
            <<<SQL
            CREATE TABLE trophy_title_player (
                account_id INTEGER NOT NULL,
                np_communication_id TEXT NOT NULL,
                progress INTEGER
            )
            SQL
        );

        $this->service = new PlayerRandomGamesService(
            $this->database,
            new Randomizer(new Mt19937(1234))
        );
    }

    public function testGetRandomGamesSamplesFromSparsePs3EligibleSet(): void
    {
        $this->insertEligibleGames(total: 7, platform: 'PS3', startingId: 10);
        $this->insertEligibleGames(total: 120, platform: 'PS5', startingId: 1000);

        $games = $this->service->getRandomGames(new Player(222, 'Player'), new PlatformFilter([Platform::Ps3]), 5);

        $this->assertCount(5, $games);
        foreach ($games as $game) {
            $this->assertTrue($game->game->platform === 'PS3');
        }
    }

    public function testGetRandomGamesPsvrFilterExcludesPsvr2Rows(): void
    {
        $this->insertEligibleGames(total: 8, platform: 'PSVR', startingId: 200);
        $this->insertEligibleGames(total: 12, platform: 'PSVR2', startingId: 400);

        $games = $this->service->getRandomGames(new Player(333, 'Player'), new PlatformFilter([Platform::PsVr]), 6);

        $this->assertCount(6, $games);
        foreach ($games as $game) {
            $this->assertSame('PSVR', $game->game->platform);
        }
    }

    public function testGetRandomGamesHasNearUniformVariabilityAcrossRepeatedSampling(): void
    {
        $this->insertEligibleGames(total: 10, platform: 'PS5');

        $selectionCounts = [];
        for ($seed = 1; $seed <= 1000; $seed++) {
            $service = $this->createServiceWithSeed($seed);
            $games = $service->getRandomGames(new Player(444, 'Player'), new PlatformFilter(), 1);

            $this->assertCount(1, $games);
            $id = $games[0]->game->id;
            $selectionCounts[$id] = ($selectionCounts[$id] ?? 0) + 1;
        }

        $this->assertCount(10, $selectionCounts);
        $this->assertTrue((max($selectionCounts) - min($selectionCounts)) <= 80);
    }

    public function testGetRandomGamesExcludesOnlyGamesThePlayerHasCompleted(): void
    {
        $this->insertEligibleGames(total: 4, platform: 'PS5', startingId: 1);
        $this->database->exec(
            "INSERT INTO trophy_title_player (account_id, np_communication_id, progress) VALUES "
            . "(555, 'NPWR00001', 100), (555, 'NPWR00002', 40), (666, 'NPWR00003', 100)"
        );

        $games = $this->service->getRandomGames(new Player(555, 'Player'), new PlatformFilter(), 10);

        $ids = array_map(static fn (GameListItem $game): int => $game->game->id, $games);
        sort($ids);

        // Game 1 is completed by this player. Game 3 is completed only by someone else.
        $this->assertSame([2, 3, 4], $ids);
    }

    public function testThePlayersWhoseTrophiesAreNotShownGetNoGames(): void
    {
        $this->insertEligibleGames(total: 1, platform: 'PS5');

        foreach (PlayerStatus::cases() as $status) {
            $games = $this->service->getRandomGames(new Player(1, 'Player', $status), new PlatformFilter());

            $this->assertCount($status->isRestricted() ? 0 : 1, $games);
        }
    }

    private function insertEligibleGames(int $total, string $platform, int $startingId = 1): void
    {
        $titleStatement = $this->database->prepare(
            'INSERT INTO trophy_title (id, np_communication_id, name, icon_url, platform, platinum, gold, silver, bronze) '
            . 'VALUES (:id, :np, :name, :icon_url, :platform, 1, 2, 3, 4)'
        );

        $metaStatement = $this->database->prepare(
            'INSERT INTO trophy_title_meta (np_communication_id, status, owners, difficulty, rarity_points, in_game_rarity_points) '
            . 'VALUES (:np, 0, 100, "3.50", 77, 33)'
        );

        for ($offset = 0; $offset < $total; $offset++) {
            $id = $startingId + $offset;
            $npCommunicationId = sprintf('NPWR%05d', $id);

            $titleStatement->bindValue(':id', $id, PDO::PARAM_INT);
            $titleStatement->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
            $titleStatement->bindValue(':name', 'Game ' . $id, PDO::PARAM_STR);
            $titleStatement->bindValue(':icon_url', 'icon.png', PDO::PARAM_STR);
            $titleStatement->bindValue(':platform', $platform, PDO::PARAM_STR);
            $titleStatement->execute();

            $metaStatement->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);
            $metaStatement->execute();
        }
    }

    private function createServiceWithSeed(int $seed): PlayerRandomGamesService
    {
        return new PlayerRandomGamesService(
            $this->database,
            new Randomizer(new Mt19937($seed))
        );
    }
}

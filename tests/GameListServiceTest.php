<?php

declare(strict_types=1);

use PSN100\GameListFilter;
use PSN100\GameListItem;
use PSN100\GameListService;
use PSN100\SearchQueryHelper;

require_once __DIR__ . '/TestCase.php';

final class GameListServiceTest extends TestCase
{
    private PDO $database;

    private GameListService $service;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            <<<'SQL'
            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL,
                icon_url TEXT NOT NULL DEFAULT '',
                platform TEXT NOT NULL DEFAULT 'PS4',
                platinum INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                bronze INTEGER NOT NULL DEFAULT 1
            );

            CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                status INTEGER NOT NULL DEFAULT 0,
                region TEXT,
                owners INTEGER NOT NULL DEFAULT 0,
                difficulty INTEGER NOT NULL DEFAULT 0,
                rarity_points INTEGER NOT NULL DEFAULT 0,
                in_game_rarity_points INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE player (
                online_id TEXT PRIMARY KEY COLLATE NOCASE,
                account_id TEXT,
                status INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE trophy_title_player (
                np_communication_id TEXT NOT NULL,
                account_id TEXT NOT NULL,
                progress INTEGER NOT NULL DEFAULT 0
            );
            SQL
        );

        $this->service = new GameListService($this->database, new SearchQueryHelper());
    }

    public function testAPageAfterTheLastOneIsTheLastOne(): void
    {
        for ($id = 1; $id <= 45; $id++) {
            $this->insertGame($id, sprintf('Game %02d', $id));
        }

        $filter = GameListFilter::fromQuery([]);
        $paginator = $this->service->createPaginator($filter, 5);

        $this->assertSame([2, 2], [$paginator->getCurrentPage(), $paginator->getLastPage()]);
        $this->assertSame(45, $paginator->getTotalCount());
        $this->assertSame(
            ['Game 05', 'Game 04', 'Game 03', 'Game 02', 'Game 01'],
            array_map(
                static fn (GameListItem $game): string => $game->game->name,
                $this->service->getGames($filter, $paginator)
            )
        );
    }

    public function testAListWithoutGamesHasOneEmptyPage(): void
    {
        $filter = GameListFilter::fromQuery([]);
        $paginator = $this->service->createPaginator($filter, 10);

        $this->assertSame([1, 1, 0], [$paginator->getCurrentPage(), $paginator->getLastPage(), $paginator->getTotalCount()]);
        $this->assertSame([], $this->service->getGames($filter, $paginator));
    }

    public function testThePlayerHasTheNameFromTheTable(): void
    {
        $this->database->exec("INSERT INTO player VALUES ('Hunter', '100', 0), ('Hidden', '101', 3), ('Cheater', '102', 1)");

        $this->assertSame('Hunter', $this->service->resolvePlayer('hUNTER'));

        foreach (['Hidden', 'Cheater', 'Unknown', null] as $onlineId) {
            $this->assertSame(null, $this->service->resolvePlayer($onlineId));
        }
    }

    public function testTotalMatchesTheListForEachFilter(): void
    {
        $this->insertGame(1, 'Completed PS5 Game');
        $this->insertGame(2, 'Open PS5 Game');
        $this->insertGame(3, 'PS4 Game Without Trophies');
        $this->insertGame(4, 'Merged Game');
        $this->database->exec("UPDATE trophy_title SET platform = 'PS5' WHERE id IN (1, 2)");
        $this->database->exec('UPDATE trophy_title SET bronze = 0 WHERE id = 3');
        $this->database->exec(
            'UPDATE trophy_title_meta SET status = 2 WHERE np_communication_id ='
            . ' (SELECT np_communication_id FROM trophy_title WHERE id = 4)'
        );
        $this->database->exec("INSERT INTO player VALUES ('Hunter', '100', 0)");
        $this->database->exec(
            "INSERT INTO trophy_title_player SELECT np_communication_id, '100', 100 FROM trophy_title WHERE id = 1"
        );

        $expectedTotals = [
            [[], 3],
            [['sort' => 'completion'], 2],
            [['ps5' => 'true'], 2],
            [['player' => 'Hunter'], 3],
            [['player' => 'Hunter', 'filter' => 'true'], 2],
            [['player' => 'Hunter', 'filter' => 'true', 'ps5' => 'true'], 1],
        ];

        foreach ($expectedTotals as [$query, $expectedTotal]) {
            $filter = GameListFilter::fromQuery($query);
            $paginator = $this->service->createPaginator($filter, 1);

            $this->assertSame($expectedTotal, $paginator->getTotalCount());
            $this->assertCount($expectedTotal, $this->service->getGames($filter, $paginator));
        }
    }

    private function insertGame(int $id, string $name): void
    {
        $npCommunicationId = sprintf('NPWR%05d_00', $id);

        $titleStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_title (
                id,
                np_communication_id,
                name
            ) VALUES (
                :id,
                :np_communication_id,
                :name
            )
            SQL
        );
        $titleStatement->execute([
            ':id' => $id,
            ':np_communication_id' => $npCommunicationId,
            ':name' => $name,
        ]);

        $metaStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_title_meta (
                np_communication_id
            ) VALUES (
                :np_communication_id
            )
            SQL
        );
        $metaStatement->execute([
            ':np_communication_id' => $npCommunicationId,
        ]);
    }
}

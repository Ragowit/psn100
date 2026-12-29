<?php

declare(strict_types=1);

use PSN100\Paginator;
use PSN100\TrophyListItem;
use PSN100\TrophyListService;

require_once __DIR__ . '/TestCase.php';

final class TrophyListServiceTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT, type TEXT, name TEXT, '
            . 'detail TEXT, icon_url TEXT, progress_target_value INTEGER, reward_name TEXT, reward_image_url TEXT)'
        );
        $this->database->exec(
            'CREATE TABLE trophy_meta (trophy_id INTEGER PRIMARY KEY, rarity_percent REAL, '
            . 'in_game_rarity_percent REAL, status INTEGER)'
        );
        $this->database->exec(
            'CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT, name TEXT, '
            . 'icon_url TEXT, platform TEXT)'
        );
        $this->database->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, status INTEGER)');

        $this->insertGame(1, 'NPWR00001_00', 0);
        $this->insertGame(2, 'NPWR00002_00', 1);
        $this->insertTrophy(1, 'NPWR00001_00', 12.5);
        $this->insertTrophy(2, 'NPWR00001_00', 90.0);
        $this->insertTrophy(3, 'NPWR00001_00', 50.0);
        $this->insertTrophy(4, 'NPWR00001_00', 50.0);
        $this->insertTrophy(5, 'NPWR00001_00', 99.0, 1);
        $this->insertTrophy(6, 'NPWR00002_00', 95.0);
        $this->insertTrophy(7, 'NPWR00002_00', 96.0, 1);
    }

    public function testCountsOnlyObtainableTrophiesInNormalGames(): void
    {
        $this->assertSame(4, new TrophyListService($this->database)->countTrophies());
    }

    public function testListsMostCommonTrophiesFirstWithAStableOrderForEqualRarity(): void
    {
        $trophies = new TrophyListService($this->database)->getTrophies(new Paginator(1, 4, 50));

        $this->assertSame([2, 4, 3, 1], $this->trophyIds($trophies));
        $this->assertSame('Trophy 2', $trophies[0]->getTrophyName());
        $this->assertSame(90.0, $trophies[0]->getRarityPercent());
        $this->assertSame(1, $trophies[0]->getGameId());
        $this->assertSame('Game 1', $trophies[0]->getGameName());
    }

    public function testPagesDoNotOverlapOnEitherSideOfTheDeepOffset(): void
    {
        $service = new TrophyListService($this->database, deepOffset: 1);

        $ids = [];
        for ($page = 1; $page <= 4; $page++) {
            $ids = [...$ids, ...$this->trophyIds($service->getTrophies(new Paginator($page, 4, 1)))];
        }

        $this->assertSame([2, 4, 3, 1], $ids);
    }

    /**
     * @param TrophyListItem[] $trophies
     * @return list<int>
     */
    private function trophyIds(array $trophies): array
    {
        return array_values(array_map(
            static fn(TrophyListItem $trophy): int => $trophy->getTrophyId(),
            $trophies
        ));
    }

    private function insertGame(int $id, string $npCommunicationId, int $status): void
    {
        $this->database->prepare('INSERT INTO trophy_title VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $npCommunicationId, 'Game ' . $id, 'game.png', 'PS5']);
        $this->database->prepare('INSERT INTO trophy_title_meta VALUES (?, ?)')
            ->execute([$npCommunicationId, $status]);
    }

    private function insertTrophy(int $id, string $npCommunicationId, float $rarity, int $status = 0): void
    {
        $this->database->prepare('INSERT INTO trophy VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, NULL)')
            ->execute([$id, $npCommunicationId, 'bronze', 'Trophy ' . $id, 'Detail', 'trophy.png']);
        $this->database->prepare('INSERT INTO trophy_meta VALUES (?, ?, ?, ?)')
            ->execute([$id, $rarity, $rarity, $status]);
    }
}

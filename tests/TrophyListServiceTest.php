<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Paginator;
use PSN100\PlayerTrophy;
use PSN100\TrophyListService;

require_once __DIR__ . '/MysqlTestCase.php';

final class TrophyListServiceTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame(
            'NPWR00001_00',
            ['id' => 1, 'name' => 'Game 1', 'bronze' => 1, 'silver' => 1, 'gold' => 1, 'platinum' => 1]
        );
        $this->fixture->addGame(
            'NPWR00002_00',
            ['id' => 2, 'bronze' => 1],
            ['status' => GameAvailabilityStatus::DELISTED->value]
        );
        // Game, rarity, and whether it can't be earned anymore.
        $trophies = [
            1 => ['NPWR00001_00', 12.5, 0],
            2 => ['NPWR00001_00', 90.0, 0],
            3 => ['NPWR00001_00', 50.0, 0],
            4 => ['NPWR00001_00', 50.0, 0],
            5 => ['NPWR00001_00', 99.0, 1],
            6 => ['NPWR00002_00', 95.0, 0],
            7 => ['NPWR00002_00', 96.0, 1],
        ];
        foreach ($trophies as $id => [$npCommunicationId, $rarity, $status]) {
            $this->fixture->addTrophy(
                $npCommunicationId,
                'default',
                $id,
                'bronze',
                ['id' => $id, 'name' => 'Trophy ' . $id],
                ['rarity_percent' => $rarity, 'status' => $status]
            );
        }
    }

    public function testCountsOnlyObtainableTrophiesInNormalGames(): void
    {
        $this->assertSame(4, new TrophyListService($this->database)->countTrophies());

        $this->fixture->execute('DELETE FROM trophy_title');
        $this->assertSame(0, new TrophyListService($this->database)->countTrophies());
    }

    public function testListsMostCommonTrophiesFirstWithAStableOrderForEqualRarity(): void
    {
        $trophies = new TrophyListService($this->database)->getTrophies(new Paginator(1, 4, 50));

        $this->assertSame([2, 4, 3, 1], $this->trophyIds($trophies));
        $this->assertSame('Trophy 2', $trophies[0]->trophy->name);
        $this->assertSame(90.0, $trophies[0]->trophy->rarityPercent);
        $this->assertSame(1, $trophies[0]->trophy->game->id);
        $this->assertSame('Game 1', $trophies[0]->trophy->game->name);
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
     * @param list<PlayerTrophy> $trophies
     * @return list<int>
     */
    private function trophyIds(array $trophies): array
    {
        return array_map(static fn (PlayerTrophy $trophy): int => $trophy->trophy->id, $trophies);
    }
}

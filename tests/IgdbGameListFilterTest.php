<?php

declare(strict_types=1);

use PSN100\GameListFilter;
use PSN100\GameListService;
use PSN100\GameListSort;
use PSN100\Igdb\IgdbEntityType;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbRelation;
use PSN100\Paginator;

require_once __DIR__ . '/MysqlTestCase.php';

final class IgdbGameListFilterTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Genres: 5 Shooter, 10 Racing, 31 Adventure. Developer 100.
        $this->addEntity(IgdbEntityType::Genre, 5, 'Shooter');
        $this->addEntity(IgdbEntityType::Genre, 10, 'Racing');
        $this->addEntity(IgdbEntityType::Genre, 31, 'Adventure');
        $this->addEntity(IgdbEntityType::Company, 100, 'Studio');

        $this->addGame('NPWR00001_00', 'Shooter Racer', 1, '2020-05-01', [5, 10], [100]);
        $this->addGame('NPWR00002_00', 'Shooter Racer Adventure', 2, '2022-01-01', [5, 10, 31], []);
        $this->addGame('NPWR00003_00', 'Shooter Only', 3, '2018-03-03', [5], [100]);
        $this->addGame('NPWR00004_00', 'Not Linked', null, null, [], []);
    }

    public function testParsesIdsPerRelationAndExactFlags(): void
    {
        $filter = IgdbGameListFilter::fromQuery([
            'genre' => '10, 5,5,abc,0,-3',
            'developer' => '100',
            'exact' => 'genre,unknown',
            'theme' => ['x' => ['1']],
        ]);

        $this->assertSame([IgdbRelation::Genre->value => [10, 5], IgdbRelation::Developer->value => [100]], $filter->getIdsByRelation());
        $listForm = IgdbGameListFilter::fromQuery(['genre' => ['10', '5', 'abc'], 'mode' => ['2'], 'exact' => ['mode', 'genre']]);
        $this->assertSame(['genre' => '10,5', 'mode' => '2', 'exact' => 'genre,mode'], $listForm->getQuery());
        $this->assertTrue($filter->isExact(IgdbRelation::Genre));
        $this->assertFalse($filter->isExact(IgdbRelation::Developer));
        $this->assertSame(['genre' => '10,5', 'developer' => '100', 'exact' => 'genre'], $filter->getQuery());
        $this->assertTrue(IgdbGameListFilter::fromQuery(['genre' => 'x', 'exact' => 'genre'])->isEmpty());
        $this->assertCount(20, IgdbGameListFilter::fromQuery(['genre' => implode(',', range(1, 30))])->getIdsByRelation()[1]);
        $this->assertSame(
            ['mode' => '1,2', 'exact' => 'mode'],
            IgdbGameListFilter::queryFor(IgdbRelation::GameMode, [1, 2], true)
        );
    }

    public function testFiltersOnOneValue(): void
    {
        $this->assertSame(
            ['Shooter Only', 'Shooter Racer Adventure', 'Shooter Racer'],
            $this->names(['genre' => '5'])
        );
        $this->assertSame(['Shooter Only', 'Shooter Racer'], $this->names(['developer' => '100']));
    }

    public function testRequiresEveryValueAndExactAllowsNothingElse(): void
    {
        $this->assertSame(['Shooter Racer Adventure', 'Shooter Racer'], $this->names(['genre' => '5,10']));
        $this->assertSame(['Shooter Racer'], $this->names(['genre' => '5,10', 'exact' => 'genre']));
        $this->assertSame(['Shooter Only'], $this->names(['genre' => '5', 'exact' => 'genre']));
        $this->assertSame(
            ['Shooter Racer', 'Shooter Only'],
            $this->names(['genre' => '5', 'developer' => '100', 'sort' => 'release'])
        );
    }

    public function testTheSameIdIsAnotherValueInAnotherRelation(): void
    {
        $this->addGame('NPWR00005_00', 'Horror Game', 5, '2019-01-01', [], []);
        $this->addValue(5, IgdbRelation::Theme, 5);
        $this->addValue(5, IgdbRelation::Publisher, 100);

        $this->assertSame(['Shooter Only', 'Shooter Racer Adventure', 'Shooter Racer'], $this->names(['genre' => '5']));
        $this->assertSame(['Horror Game'], $this->names(['theme' => '5']));
        $this->assertSame(['Shooter Only', 'Shooter Racer'], $this->names(['developer' => '100']));
        $this->assertSame(['Horror Game'], $this->names(['publisher' => '100']));
    }

    public function testCombinesWithTheOtherFilters(): void
    {
        $this->addGame('NPWR00005_00', 'PS5 Shooter', 5, '2019-01-01', [5], [], 'PS5');
        $this->fixture->addPlayer('100', ['online_id' => 'Hunter']);
        $this->fixture->addProgress('NPWR00001_00', '100', ['progress' => 100]);
        $query = ['genre' => '5', 'ps4' => 'true', 'player' => 'Hunter', 'filter' => 'true'];

        foreach (GameListSort::cases() as $sort) {
            $names = $this->names([...$query, 'search' => 'shooter', 'sort' => $sort->value]);
            sort($names);
            $this->assertSame(['Shooter Only', 'Shooter Racer Adventure'], $names, "Sorted by {$sort->value}.");
        }

        $this->assertSame(
            2,
            new GameListService($this->database)->createPaginator(GameListFilter::fromQuery($query), 1)->getTotalCount()
        );
    }

    public function testSortsByReleaseDateWithUnknownDatesLast(): void
    {
        $this->assertSame(
            ['Shooter Racer Adventure', 'Shooter Racer', 'Shooter Only', 'Not Linked'],
            $this->names(['sort' => 'release'])
        );
        $this->assertSame(
            ['Shooter Only', 'Shooter Racer', 'Shooter Racer Adventure', 'Not Linked'],
            $this->names(['sort' => 'release-oldest'])
        );
        $this->assertSame(
            ['Not Linked', 'Shooter Only', 'Shooter Racer', 'Shooter Racer Adventure'],
            $this->names(['sort' => 'name'])
        );

        $games = new GameListService($this->database)
            ->getGames(GameListFilter::fromQuery(['sort' => 'release']), new Paginator(1, 10, 10));
        $this->assertSame('2022-01-01', $games[0]->firstReleaseDate);
        $this->assertSame(null, $games[3]->firstReleaseDate);
    }

    public function testMergedListSortsByEarliestDateAmongItsChildrensGames(): void
    {
        // A merge child of "Shooter Racer Adventure" (2022) linked to a 2010 original; it is not a list row itself.
        $this->addGame('NPWR00009_00', 'Original', 9, '2010-06-01', [], []);
        $this->fixture->execute(
            "UPDATE trophy_title_meta SET status = 2, parent_np_communication_id = 'NPWR00002_00'
            WHERE np_communication_id = 'NPWR00009_00'"
        );

        $this->assertSame(
            ['Shooter Racer Adventure', 'Shooter Only', 'Shooter Racer', 'Not Linked'],
            $this->names(['sort' => 'release-oldest'])
        );
        $games = new GameListService($this->database)
            ->getGames(GameListFilter::fromQuery(['sort' => 'release-oldest']), new Paginator(1, 10, 10));
        $this->assertSame('2010-06-01', $games[0]->firstReleaseDate);
    }

    public function testSameDayListsAreOrderedByPlatform(): void
    {
        $this->database->exec('DELETE FROM trophy_title');
        foreach (
            [
                ['NPWR00011_00', 'A PSVR2', 'PSVR2'],
                ['NPWR00012_00', 'B PS5', 'PS5'],
                ['NPWR00013_00', 'C PS4 PSVR', 'PS4,PSVR'],
                ['NPWR00014_00', 'D PSVITA', 'PSVITA'],
                ['NPWR00015_00', 'E PS3 PS5', 'PS3,PS5'],
                ['NPWR00016_00', 'F PC', 'PC'],
            ] as $index => [$np, $name, $platform]
        ) {
            $this->addGame($np, $name, 50 + $index, '2020-01-01', [], [], $platform);
        }

        $this->assertSame(
            ['E PS3 PS5', 'D PSVITA', 'C PS4 PSVR', 'B PS5', 'A PSVR2', 'F PC'],
            $this->names(['sort' => 'release-oldest'])
        );
        $this->assertSame(
            ['A PSVR2', 'B PS5', 'E PS3 PS5', 'C PS4 PSVR', 'D PSVITA', 'F PC'],
            $this->names(['sort' => 'release'])
        );
    }

    public function testKeepsFilterInPaginationAndDescribesIt(): void
    {
        $filter = GameListFilter::fromQuery(['genre' => '10,5', 'exact' => 'genre', 'page' => '2', 'sort' => 'release']);

        $this->assertSame(GameListSort::ReleaseNewest, $filter->sort);
        $this->assertSame(
            ['sort' => 'release', 'genre' => '10,5', 'exact' => 'genre'],
            $filter->getQuery()
        );
        $this->assertSame(
            [['label' => 'Genres', 'names' => ['Racing', 'Shooter'], 'exact' => true]],
            new GameListService($this->database)->describeIgdbFilter($filter->igdb)
        );
        $this->assertSame(
            2,
            new GameListService($this->database)
                ->createPaginator(GameListFilter::fromQuery(['genre' => '5,10']), 1)
                ->getTotalCount()
        );
    }

    /**
     * @param array<string, string> $query
     * @return list<string>
     */
    private function names(array $query): array
    {
        $games = new GameListService($this->database)
            ->getGames(GameListFilter::fromQuery($query), new Paginator(1, 10, 10));

        return array_values(array_map(static fn ($game): string => $game->game->name, $games));
    }

    private function addEntity(IgdbEntityType $type, int $id, string $name): void
    {
        $this->fixture->insert('igdb_entity', ['type' => $type->value, 'id' => $id, 'name' => $name]);
    }

    /**
     * @param list<int> $genres
     * @param list<int> $developers
     */
    private function addGame(
        string $np,
        string $name,
        ?int $igdbId,
        ?string $release,
        array $genres,
        array $developers,
        string $platform = 'PS4',
    ): void {
        $this->fixture->addGame($np, ['name' => $name, 'platform' => $platform, 'bronze' => 1]);
        if ($igdbId === null) {
            return;
        }

        new IgdbLinkRepository($this->database)->save($np, $igdbId, IgdbLinkSource::Admin);
        $this->fixture->insert('igdb_game', ['id' => $igdbId, 'name' => $name, 'first_release_date' => $release]);
        foreach ([[IgdbRelation::Genre, $genres], [IgdbRelation::Developer, $developers]] as [$relation, $ids]) {
            foreach ($ids as $entityId) {
                $this->addValue($igdbId, $relation, $entityId);
            }
        }
    }

    private function addValue(int $igdbId, IgdbRelation $relation, int $entityId): void
    {
        $this->fixture->insert('igdb_game_entity', [
            'igdb_game_id' => $igdbId,
            'relation' => $relation->value,
            'entity_type' => $relation->entityType()->value,
            'entity_id' => $entityId,
        ]);
    }
}

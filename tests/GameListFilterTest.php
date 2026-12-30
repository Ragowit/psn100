<?php

declare(strict_types=1);

use PSN100\GameListFilter;
use PSN100\GameListSort;

require_once __DIR__ . '/TestCase.php';

final class GameListFilterTest extends TestCase
{
    public function testReadsTheAddress(): void
    {
        $filter = GameListFilter::fromQuery(
            ['player' => '  Alice ', 'search' => ' God of War ', 'sort' => 'OWNERS', 'filter' => 'true', 'ps4' => '1', 'ps5' => 'no']
        );

        $this->assertSame(['Alice', 'God of War', GameListSort::Owners], [$filter->player, $filter->search, $filter->sort]);
        $this->assertTrue($filter->uncompleted);
        $this->assertSame(
            ['player' => 'Alice', 'search' => 'God of War', 'sort' => 'owners', 'filter' => 'true', 'ps4' => 'true'],
            $filter->getQuery()
        );
    }

    public function testListsTheNewestGamesFirstWithoutASearchAndTheBestMatchesWithOne(): void
    {
        $this->assertSame(GameListSort::Added, GameListFilter::fromQuery([])->sort);
        $this->assertSame(GameListSort::Added, GameListFilter::fromQuery(['sort' => 'search', 'search' => ' '])->sort);
        $this->assertSame(GameListSort::Search, GameListFilter::fromQuery(['search' => 'Kratos'])->sort);
        $this->assertSame(GameListSort::Added, GameListFilter::fromQuery(['search' => 'Kratos', 'sort' => 'added'])->sort);

        $this->assertFalse(in_array(GameListSort::Search, GameListFilter::fromQuery([])->getSorts(), true));
        $this->assertSame(GameListSort::cases(), GameListFilter::fromQuery(['search' => 'Kratos'])->getSorts());
    }

    public function testALinkOnlyNeedsWhatDiffersFromThePlainList(): void
    {
        $this->assertSame([], GameListFilter::fromQuery(['player' => ' ', 'sort' => 'added', 'page' => '5'])->getQuery());
        $this->assertSame(['search' => '0'], GameListFilter::fromQuery(['search' => '0', 'sort' => 'search'])->getQuery());

        $filter = GameListFilter::fromQuery(['search' => 'Kratos', 'sort' => 'added', 'genre' => '5']);
        $this->assertSame(['search' => 'Kratos', 'sort' => 'added', 'genre' => '5'], $filter->getQuery());
        $this->assertSame(['search' => 'Kratos', 'sort' => 'added'], $filter->getQueryWithoutIgdb());
    }

    public function testOnlyAPlayerHasUncompletedGames(): void
    {
        $filter = GameListFilter::fromQuery(['player' => 'alice', 'filter' => 'true']);

        $this->assertSame('filter', array_last($filter->getCheckboxes())->name);
        $this->assertTrue(array_last($filter->getCheckboxes())->isChecked);
        $this->assertSame(['player' => 'Alice', 'filter' => 'true'], $filter->withPlayer('Alice')->getQuery());
        $this->assertSame('psvr2', array_last($filter->withPlayer(null)->getCheckboxes())->name);
    }
}

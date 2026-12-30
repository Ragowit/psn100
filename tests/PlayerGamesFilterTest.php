<?php

declare(strict_types=1);

use PSN100\FilterCheckbox;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerGamesSort;

require_once __DIR__ . '/TestCase.php';

final class PlayerGamesFilterTest extends TestCase
{
    public function testListsTheLatestGamesFirstWithoutASearchAndTheBestMatchesWithOne(): void
    {
        $this->assertSame(PlayerGamesSort::Date, PlayerGamesFilter::fromQuery([])->sort);
        $this->assertSame(PlayerGamesSort::Search, PlayerGamesFilter::fromQuery(['search' => 'Game'])->sort);
        $this->assertSame(
            PlayerGamesSort::Name,
            PlayerGamesFilter::fromQuery(['search' => 'Game', 'sort' => 'name'])->sort
        );
        $this->assertSame(PlayerGamesSort::Date, PlayerGamesFilter::fromQuery(['sort' => 'unknown'])->sort);
        $this->assertSame(PlayerGamesSort::Date, PlayerGamesFilter::fromQuery(['sort' => ['name']])->sort);
    }

    public function testCanOnlyListTheBestMatchesWhenThereIsASearch(): void
    {
        $withoutSearch = PlayerGamesFilter::fromQuery(['sort' => 'search', 'search' => ' ']);
        $withSearch = PlayerGamesFilter::fromQuery(['search' => ' Game ']);

        $this->assertSame(['', PlayerGamesSort::Date], [$withoutSearch->search, $withoutSearch->sort]);
        $this->assertFalse(in_array(PlayerGamesSort::Search, $withoutSearch->getSorts(), true));
        $this->assertSame('Game', $withSearch->search);
        $this->assertSame(PlayerGamesSort::cases(), $withSearch->getSorts());
    }

    public function testIgnoresASearchThatIsNotText(): void
    {
        $this->assertSame('', PlayerGamesFilter::fromQuery(['search' => ['Game']])->search);
    }

    public function testBothCompletedAndUncompletedGamesAreAllGames(): void
    {
        $this->assertSame([], PlayerGamesFilter::fromQuery(['completed' => 'true', 'uncompleted' => 'true'])->getQuery());
        $this->assertTrue(PlayerGamesFilter::fromQuery(['completed' => 'true'])->completed);
        $this->assertTrue(PlayerGamesFilter::fromQuery(['uncompleted' => 'true'])->uncompleted);
    }

    public function testALinkOnlyNeedsWhatDiffersFromThePlainList(): void
    {
        $this->assertSame([], PlayerGamesFilter::fromQuery(['sort' => 'date', 'ps5' => '', 'other' => 'x'])->getQuery());
        $this->assertSame(
            ['search' => '0'],
            PlayerGamesFilter::fromQuery(['search' => '0', 'sort' => 'search'])->getQuery()
        );

        $query = ['search' => 'Game', 'sort' => 'max-rarity', 'completed' => 'true', 'base' => 'true', 'ps4' => 'true'];
        $this->assertSame($query, PlayerGamesFilter::fromQuery($query)->getQuery());
    }

    public function testTheMenuShowsWhatIsChosen(): void
    {
        $checkboxes = PlayerGamesFilter::fromQuery(['base' => 'true', 'uncompleted' => 'true', 'psvr2' => 'true'])->getCheckboxes();

        $this->assertSame(
            ['completed', 'base', 'pc', 'ps3', 'ps4', 'ps5', 'psvita', 'psvr', 'psvr2', 'uncompleted'],
            array_column($checkboxes, 'name')
        );
        $this->assertSame(
            ['base', 'psvr2', 'uncompleted'],
            array_column(array_filter($checkboxes, static fn (FilterCheckbox $checkbox): bool => $checkbox->isChecked), 'name')
        );
    }
}

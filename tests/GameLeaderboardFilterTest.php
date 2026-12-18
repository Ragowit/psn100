<?php

declare(strict_types=1);

use PSN100\GameLeaderboardFilter;
use PSN100\GameLeaderboardSort;

require_once __DIR__ . '/TestCase.php';

final class GameLeaderboardFilterTest extends TestCase
{
    public function testWithPageNumberReturnsNewFilterInstance(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['page' => '2', 'country' => 'us']);

        $updated = $filter->withPageNumber(4);

        $this->assertSame(2, $filter->getPage());
        $this->assertSame(4, $updated->getPage());
        $this->assertSame('us', $updated->getCountry());
        $this->assertSame(150, $updated->getOffset(50));
    }

    public function testSortDefaultsToProgressAndIsLeftOutOfLinks(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['sort' => ['fastest'], 'country' => 'se']);

        $this->assertSame(GameLeaderboardSort::Progress, $filter->getSort());
        $this->assertSame(['country' => 'se'], $filter->getFilterParameters());
        $this->assertSame(['country' => 'se', 'page' => 3], $filter->withPage(3));
    }

    public function testFastestSortIsKeptInFilterAndPageLinks(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['sort' => ' Fastest ', 'country' => 'se', 'page' => '4']);

        $this->assertTrue($filter->isSort(GameLeaderboardSort::Fastest));
        $this->assertSame(['country' => 'se', 'sort' => 'fastest', 'page' => 2], $filter->withPage(2));
        $this->assertSame(
            ['country' => 'se', 'sort' => 'fastest', 'avatar' => 'a.png'],
            $filter->withAvatar('a.png')
        );
        $this->assertSame(['country' => 'se', 'sort' => 'fastest', 'page' => 4], $filter->toQueryParameters());
    }

    public function testWithSortSwitchesRankingAndStartsOnFirstPage(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['sort' => 'fastest', 'avatar' => 'a.png', 'page' => '4']);

        $this->assertSame(['avatar' => 'a.png'], $filter->withSort(GameLeaderboardSort::Progress));
        $this->assertSame(
            ['avatar' => 'a.png', 'sort' => 'fastest'],
            $filter->withSort(GameLeaderboardSort::Fastest)
        );
    }
}

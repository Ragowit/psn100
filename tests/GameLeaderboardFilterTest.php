<?php

declare(strict_types=1);

use PSN100\GameLeaderboardFilter;
use PSN100\GameLeaderboardSort;

require_once __DIR__ . '/TestCase.php';

final class GameLeaderboardFilterTest extends TestCase
{
    public function testSortDefaultsToProgressAndIsLeftOutOfLinks(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['sort' => ['fastest'], 'country' => 'se']);

        $this->assertSame(GameLeaderboardSort::Progress, $filter->getSort());
        $this->assertSame(['country' => 'se'], $filter->getFilterParameters());
    }

    public function testFastestSortIsKeptInFilterLinks(): void
    {
        $filter = GameLeaderboardFilter::fromArray(['sort' => ' Fastest ', 'country' => 'se', 'page' => '4']);

        $this->assertTrue($filter->isSort(GameLeaderboardSort::Fastest));
        $this->assertSame(4, $filter->getPage());
        $this->assertSame(['country' => 'se', 'sort' => 'fastest'], $filter->getFilterParameters());
        $this->assertSame(
            ['country' => 'se', 'sort' => 'fastest', 'avatar' => 'a.png'],
            $filter->withAvatar('a.png')
        );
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

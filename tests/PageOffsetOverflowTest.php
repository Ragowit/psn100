<?php

declare(strict_types=1);

use PSN100\GameLeaderboardFilter;
use PSN100\GameListFilter;
use PSN100\Paginator;
use PSN100\PlayerAdvisorFilter;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerLeaderboardFilter;

/**
 * A huge ?page= value used to overflow `(page - 1) * limit` into a float, which is a TypeError (HTTP 500) where an
 * int is expected.
 */
final class PageOffsetOverflowTest extends TestCase
{
    private const string HUGE_PAGE = '9223372036854775807';

    public function testHugePageNumbersShowTheLastPage(): void
    {
        $query = ['page' => self::HUGE_PAGE];
        $pages = [
            GameListFilter::fromArray($query)->getPage(),
            GameLeaderboardFilter::fromArray($query)->getPage(),
            PlayerAdvisorFilter::fromArray($query)->getPage(),
            PlayerLeaderboardFilter::fromArray($query)->getPage(),
            PlayerGamesFilter::fromArray($query)->getPage(),
        ];

        foreach ($pages as $page) {
            $this->assertSame(100, new Paginator($page, 120, 50)->getOffset());
        }
    }
}

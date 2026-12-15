<?php

declare(strict_types=1);

use PSN100\GameLeaderboardFilter;
use PSN100\GameListFilter;
use PSN100\PlayerAdvisorFilter;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerLeaderboardFilter;
use PSN100\PlayerLogFilter;
use PSN100\RequestParameter;
use PSN100\TrophyListFilter;

/**
 * A huge ?page= value used to overflow `(page - 1) * limit` into a float,
 * which made every getOffset(): int throw a TypeError (HTTP 500).
 */
final class PageOffsetOverflowTest extends TestCase
{
    private const string HUGE_PAGE = '9223372036854775807';

    public function testListFiltersReturnIntOffsetsForHugePageNumbers(): void
    {
        $query = ['page' => self::HUGE_PAGE];
        $expectedOffset = (RequestParameter::MAX_PAGE - 1) * 50;

        $this->assertSame($expectedOffset, GameListFilter::fromArray($query)->getOffset(50));
        $this->assertSame($expectedOffset, TrophyListFilter::fromArray($query)->getOffset(50));
        $this->assertSame($expectedOffset, PlayerLogFilter::fromArray($query)->getOffset(50));
        $this->assertSame($expectedOffset, GameLeaderboardFilter::fromArray($query)->getOffset(50));
        $this->assertSame($expectedOffset, PlayerAdvisorFilter::fromArray($query)->getOffset(50));
        $this->assertSame($expectedOffset, PlayerLeaderboardFilter::fromArray($query)->getOffset(50));
        $this->assertTrue(is_int(PlayerGamesFilter::fromArray($query)->getOffset()));
    }

    public function testWithPageNumberClampsHugePages(): void
    {
        $filter = TrophyListFilter::fromArray([])->withPageNumber(PHP_INT_MAX);

        $this->assertSame(RequestParameter::MAX_PAGE, $filter->getPage());
        $this->assertSame((RequestParameter::MAX_PAGE - 1) * 50, $filter->getOffset(50));
    }
}

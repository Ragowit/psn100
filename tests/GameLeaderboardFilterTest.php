<?php

declare(strict_types=1);

use PSN100\GameLeaderboardFilter;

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
}

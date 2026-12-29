<?php

declare(strict_types=1);

use PSN100\PlayerLeaderboardFilter;

final class PlayerLeaderboardFilterTest extends TestCase
{
    public function testCreateNormalizesInputs(): void
    {
        $filter = PlayerLeaderboardFilter::create('  US  ', "  cat-01  ", 0);

        $this->assertSame('US', $filter->getCountry());
        $this->assertSame('cat-01', $filter->getAvatar());
        $this->assertSame(1, $filter->getPage());
        $this->assertTrue($filter->hasCountry());
        $this->assertTrue($filter->hasAvatar());
    }

    public function testCreateTreatsEmptyStringsAsNull(): void
    {
        $filter = PlayerLeaderboardFilter::create('   ', "", 2);

        $this->assertSame(null, $filter->getCountry());
        $this->assertSame(null, $filter->getAvatar());
        $this->assertFalse($filter->hasCountry());
        $this->assertFalse($filter->hasAvatar());
    }

    public function testFromArrayCastsValuesAndHandlesInvalidPage(): void
    {
        $filter = PlayerLeaderboardFilter::fromArray([
            'country' => '  CA ',
            'avatar' => '  fox  ',
            'page' => '3',
        ]);

        $this->assertSame('CA', $filter->getCountry());
        $this->assertSame('fox', $filter->getAvatar());
        $this->assertSame(3, $filter->getPage());

        $invalidPageFilter = PlayerLeaderboardFilter::fromArray([
            'country' => 'FR',
            'page' => 'invalid',
        ]);

        $this->assertSame(1, $invalidPageFilter->getPage());
    }

    public function testGetFilterParametersOnlyIncludesDefinedFilters(): void
    {
        $filter = PlayerLeaderboardFilter::create(null, 'ghost', 4);

        $this->assertSame(['avatar' => 'ghost'], $filter->getFilterParameters());
    }
}

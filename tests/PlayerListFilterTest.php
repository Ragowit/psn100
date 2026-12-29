<?php

declare(strict_types=1);

use PSN100\PlayerListFilter;

final class PlayerListFilterTest extends TestCase
{
    public function testSpacesAroundTheValuesAreIgnored(): void
    {
        $filter = PlayerListFilter::fromArray(['country' => '  CA ', 'avatar' => '  fox  ', 'page' => '3']);

        $this->assertSame('CA', $filter->getCountry());
        $this->assertSame('fox', $filter->getAvatar());
        $this->assertTrue($filter->hasCountry());
        $this->assertTrue($filter->hasAvatar());
        $this->assertSame(['country' => 'CA', 'avatar' => 'fox'], $filter->getFilterParameters());
    }

    public function testEmptyValuesAndArraysDoNotFilter(): void
    {
        foreach ([[], ['country' => '   ', 'avatar' => ''], ['country' => ['CA'], 'avatar' => ['fox']]] as $query) {
            $filter = PlayerListFilter::fromArray($query);

            $this->assertSame(null, $filter->getCountry());
            $this->assertSame(null, $filter->getAvatar());
            $this->assertFalse($filter->hasCountry());
            $this->assertFalse($filter->hasAvatar());
            $this->assertSame([], $filter->getFilterParameters());
        }
    }

    public function testLinksReplaceOneFilterAndKeepTheOther(): void
    {
        $filter = new PlayerListFilter('CA', 'fox');

        $this->assertSame(['country' => 'SE', 'avatar' => 'fox'], $filter->withCountry('SE'));
        $this->assertSame(['avatar' => 'fox'], $filter->withCountry(null));
        $this->assertSame(['country' => 'CA', 'avatar' => 'cat'], $filter->withAvatar('cat'));
        $this->assertSame(['country' => 'CA'], $filter->withAvatar(null));
    }
    public function testLinksKeepTheOtherParameters(): void
    {
        $filter = PlayerListFilter::fromArray(['country' => 'se', 'page' => '4'], ['sort' => 'fastest']);

        $this->assertSame(['country' => 'se', 'sort' => 'fastest'], $filter->getFilterParameters());
        $this->assertSame(['country' => 'se', 'sort' => 'fastest', 'avatar' => 'cat'], $filter->withAvatar('cat'));
        $this->assertSame(['sort' => 'fastest'], $filter->withCountry(null));
    }
}
